<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../api/bootstrap.php';

if (!extension_loaded('curl')) {
    fwrite(STDERR, "[FAIL] افزونه cURL فعال نیست.\n");
    exit(1);
}
if (!cloudflare_is_configured()) {
    fwrite(STDERR, "[FAIL] ابتدا Account ID و API Token را در config.php تنظیم کنید.\n");
    exit(1);
}

$accountId = (string) jgpt_config('cloudflare_account_id');
$apiToken = (string) jgpt_config('cloudflare_api_token');
$model = (string) jgpt_config('cloudflare_model', '@cf/zai-org/glm-4.7-flash');
$url = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode($accountId) . '/ai/v1/chat/completions';
$payload = [
    'model' => $model,
    'messages' => [
        ['role' => 'system', 'content' => 'Reply briefly in Persian.'],
        ['role' => 'user', 'content' => 'فقط بنویس: اتصال JGPT موفق است.'],
    ],
    'stream' => false,
    // GLM-4.7-Flash is a reasoning model; disable extended thinking for this
    // tiny connectivity probe so the short test budget is reserved for output.
    'chat_template_kwargs' => ['enable_thinking' => false],
    'max_completion_tokens' => 256,
    'temperature' => 0.2,
    'store' => false,
];

$curl = curl_init($url);
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $apiToken,
        'Content-Type: application/json',
        'Accept: application/json',
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT => 45,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
]);
$response = curl_exec($curl);
$curlError = $response === false ? curl_error($curl) : '';
$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
unset($curl);

if ($curlError !== '') {
    fwrite(STDERR, "[FAIL] اتصال شبکه برقرار نشد: {$curlError}\n");
    exit(1);
}
$data = json_decode((string) $response, true);
if ($status >= 200 && $status < 300 && is_array($data)) {
    $completion = cloudflare_response_payload($data);
    $content = $completion['choices'][0]['message']['content'] ?? $completion['response'] ?? '';
    $text = trim(cloudflare_extract_text($content));
    if ($text !== '') {
        echo "[OK] Cloudflare Workers AI پاسخ داد.\n";
        echo "Model: {$model}\n";
        echo "Response: {$text}\n";
        exit(0);
    }

    // Safe shape diagnostics: show keys and lengths only, never tokens or full body.
    echo "[FAIL] HTTP {$status} دریافت شد، اما متن نهایی در مسیرهای شناخته‌شده پیدا نشد.\n";
    echo 'Top-level keys: ' . implode(', ', array_keys($data)) . "\n";
    echo 'Completion keys: ' . implode(', ', array_keys($completion)) . "\n";
    $choice = $completion['choices'][0] ?? null;
    if (is_array($choice)) {
        echo 'Choice keys: ' . implode(', ', array_keys($choice)) . "\n";
        $message = $choice['message'] ?? null;
        if (is_array($message)) echo 'Message keys: ' . implode(', ', array_keys($message)) . "\n";
        if (isset($choice['finish_reason'])) echo 'Finish reason: ' . (string) $choice['finish_reason'] . "\n";
    }
    $errorMessage = cloudflare_error_message($data);
    if ($errorMessage !== '') echo 'Provider message: ' . substr($errorMessage, 0, 400) . "\n";
    exit(1);
}

$errorMessage = is_array($data) ? cloudflare_error_message($data) : '';
fwrite(STDERR, "[FAIL] HTTP {$status}\n");
if ($errorMessage !== '') fwrite(STDERR, "Cloudflare: " . substr($errorMessage, 0, 500) . "\n");
if ($status === 401) fwrite(STDERR, "راهنما: API Token و مجوز Workers AI Read را بررسی کنید.\n");
if ($status === 403) fwrite(STDERR, "راهنما: دسترسی حساب، مدل و محدودیت‌های سرویس را بررسی کنید.\n");
if ($status === 404) fwrite(STDERR, "راهنما: Account ID، مسیر API و شناسه مدل را بررسی کنید.\n");
if ($status === 429) fwrite(STDERR, "راهنما: سهمیه رایگان روزانه یا ظرفیت لحظه‌ای تکمیل شده است.\n");
exit(1);
