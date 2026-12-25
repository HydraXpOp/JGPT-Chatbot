<?php
declare(strict_types=1);

// Never print PHP errors into pages, JSON or the SSE stream; keep them in the server log.
// (.user.ini is ignored by mod_php, e.g. XAMPP.)
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Prefer a private config outside the public document root on cPanel.
$projectConfig = dirname(__DIR__) . '/config.php';
$configCandidates = [];
$explicitConfig = getenv('JGPT_CONFIG_PATH');
if (is_string($explicitConfig) && $explicitConfig !== '') {
    $configCandidates[] = $explicitConfig;
}
$homeDirectory = (string) (getenv('HOME') ?: ($_SERVER['HOME'] ?? ''));
if ($homeDirectory !== '') {
    $configCandidates[] = rtrim($homeDirectory, '/\\') . DIRECTORY_SEPARATOR . 'jgpt-private' . DIRECTORY_SEPARATOR . 'config.php';
}
$documentRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
if ($documentRoot !== '') {
    $resolvedDocumentRoot = realpath($documentRoot);
    if ($resolvedDocumentRoot !== false) {
        $configCandidates[] = dirname($resolvedDocumentRoot) . DIRECTORY_SEPARATOR . 'jgpt-private' . DIRECTORY_SEPARATOR . 'config.php';
    }
}
$configCandidates[] = $projectConfig; // Protected by the project's .htaccess as fallback.
$configFile = '';
foreach (array_unique($configCandidates) as $candidate) {
    if (is_file($candidate) && is_readable($candidate)) {
        $configFile = $candidate;
        break;
    }
}
if ($configFile === '') {
    http_response_code(503);
    exit('JGPT پیکربندی نشده است. فایل خصوصی config.php را ایجاد کنید.');
}
$JGPT_CONFIG = require $configFile;
if (!is_array($JGPT_CONFIG)) {
    http_response_code(500);
    exit('فایل تنظیمات JGPT معتبر نیست.');
}

function jgpt_config(string $key, mixed $default = null): mixed
{
    global $JGPT_CONFIG;
    return $JGPT_CONFIG[$key] ?? $default;
}

$timezone = (string) jgpt_config('timezone', 'UTC');
if (!in_array($timezone, timezone_identifiers_list(), true)) {
    $timezone = 'UTC';
}
date_default_timezone_set($timezone);

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off');
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$isLocalHost = preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', $host) === 1;
if (jgpt_config('force_https', false) === true && !$isHttps && !$isLocalHost) {
    if ($host === '' || !preg_match('/^[a-zA-Z0-9.\-:\[\]]+$/', $host)) {
        http_response_code(400);
        exit('نام میزبان معتبر نیست.');
    }
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    if (!str_starts_with($uri, '/')) $uri = '/';
    header('Location: https://' . $host . $uri, true, 301);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('JGPTSESSID');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('Cache-Control: no-store, private');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=15552000');
}

function db(): mysqli
{
    static $connection = null;
    if ($connection instanceof mysqli) return $connection;

    if (!extension_loaded('mysqli')) {
        throw new RuntimeException('افزونه MySQLi در PHP فعال نیست. آن را در XAMPP یا cPanel فعال کنید.');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $host = (string) jgpt_config('db_host', 'localhost');
    $port = (int) jgpt_config('db_port', 3306);
    $name = (string) jgpt_config('db_name', '');
    $user = (string) jgpt_config('db_user', '');
    $pass = (string) jgpt_config('db_pass', '');
    $secret = (string) jgpt_config('app_secret', '');

    if (strlen($secret) < 64 || str_contains($secret, 'REPLACE_')) {
        throw new RuntimeException('app_secret باید با مقدار تصادفی حداقل ۶۴ نویسه‌ای جایگزین شود.');
    }
    if ($name === '' || $user === '' || str_contains($name, 'REPLACE_') || str_contains($user, 'REPLACE_') || str_contains($name, 'YOUR_')) {
        throw new RuntimeException('تنظیمات پایگاه داده در config.php تکمیل نشده است.');
    }

    $connection = new mysqli($host, $user, $pass, $name, $port);
    $connection->set_charset('utf8mb4');
    $connection->query("SET time_zone = '+00:00'");
    return $connection;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function request_json(): array
{
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '{}', true);
    return is_array($decoded) ? $decoded : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $known = (string) ($_SESSION['csrf_token'] ?? '');
    if ($sent === '' || $known === '' || !hash_equals($known, $sent)) {
        json_response(['error' => 'نشست امنیتی منقضی شده است. صفحه را تازه‌سازی کنید.'], 419);
    }
}

function require_login(): int
{
    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id <= 0) {
        if (str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/api/')) {
            json_response(['error' => 'برای استفاده از JGPT ابتدا وارد حساب شوید.'], 401);
        }
        header('Location: auth.php?mode=login');
        exit;
    }
    return $id;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) return null;
    return [
        'id' => (int) $_SESSION['user_id'],
        'username' => (string) ($_SESSION['username'] ?? ''),
    ];
}

function clean_text(mixed $value, int $maxLength = 2000): string
{
    if (!is_string($value)) return '';
    $value = trim(str_replace("\0", '', $value));
    if (function_exists('mb_substr')) return mb_substr($value, 0, $maxLength, 'UTF-8');
    $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($characters) ? implode('', array_slice($characters, 0, $maxLength)) : substr($value, 0, $maxLength);
}

function html_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function persian_digits(int|string $value): string
{
    return strtr((string) $value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

function client_bucket_hash(string $prefix = ''): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return hash_hmac('sha256', $prefix . '|' . $ip, (string) jgpt_config('app_secret', ''));
}

function new_conversation_id(): string
{
    return bin2hex(random_bytes(16));
}

function cloudflare_is_configured(): bool
{
    $account = (string) jgpt_config('cloudflare_account_id', '');
    $token = (string) jgpt_config('cloudflare_api_token', '');
    return $account !== '' && $token !== ''
        && !str_contains($account, 'REPLACE_')
        && !str_contains($token, 'REPLACE_');
}

/**
 * Cloudflare may wrap OpenAI-compatible completion data inside a top-level
 * `result` object. Normalize both wrapped and unwrapped responses.
 */
function cloudflare_response_payload(array $payload): array
{
    for ($depth = 0; $depth < 3; $depth++) {
        if (isset($payload['result']) && is_array($payload['result'])) {
            $payload = $payload['result'];
            continue;
        }
        break;
    }
    return $payload;
}

/** Extract only user-facing text; never expose reasoning_content/reasoning. */
function cloudflare_extract_text(mixed $content): string
{
    if (is_string($content)) return $content;
    if (!is_array($content)) return '';

    $text = '';
    foreach ($content as $part) {
        if (is_string($part)) {
            $text .= $part;
        } elseif (is_array($part)) {
            if (($part['type'] ?? '') === 'text' && isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            } elseif (isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            } elseif (isset($part['content'])) {
                $text .= cloudflare_extract_text($part['content']);
            }
        }
    }
    return $text;
}

function cloudflare_error_message(array $payload): string
{
    $message = (string) ($payload['error']['message'] ?? '');
    if ($message !== '') return $message;
    if (isset($payload['errors'][0]['message'])) return (string) $payload['errors'][0]['message'];
    if (isset($payload['message']) && is_string($payload['message'])) return $payload['message'];
    $result = cloudflare_response_payload($payload);
    $message = (string) ($result['error']['message'] ?? '');
    if ($message !== '') return $message;
    if (isset($result['errors'][0]['message'])) return (string) $result['errors'][0]['message'];
    return '';
}

function inference_lock_name(): string
{
    return 'jgpt_cf_' . substr(hash('sha256', (string) jgpt_config('db_name', 'default')), 0, 20);
}

function release_inference_lock(mysqli $connection): void
{
    try {
        $name = inference_lock_name();
        $stmt = $connection->prepare('SELECT RELEASE_LOCK(?)');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $ignored) {
        // The connection closing also releases the named lock.
    }
}
