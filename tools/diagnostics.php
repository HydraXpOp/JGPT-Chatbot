<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../api/bootstrap.php';

function report(string $label, bool $ok, string $detail = ''): void
{
    echo ($ok ? '[OK] ' : '[FAIL] ') . $label;
    if ($detail !== '') echo ' — ' . $detail;
    echo PHP_EOL;
}

echo "JGPT diagnostics\n================\n";
report('PHP 8.1+', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION);
report('MySQLi extension', extension_loaded('mysqli'));
report('cURL extension', extension_loaded('curl'));
report('mysqlnd (mysqli get_result)', function_exists('mysqli_get_client_info') && stripos(mysqli_get_client_info(), 'mysqlnd') !== false, function_exists('mysqli_get_client_info') ? mysqli_get_client_info() : 'unavailable');
report('mbstring extension (optional)', extension_loaded('mbstring'), extension_loaded('mbstring') ? 'enabled' : 'fallback character handling will be used');
report('Cloudflare Account ID configured', cloudflare_is_configured() && !str_contains((string) jgpt_config('cloudflare_account_id'), 'REPLACE_'));
report('Cloudflare model ID', (string) jgpt_config('cloudflare_model', '') === '@cf/zai-org/glm-4.7-flash', (string) jgpt_config('cloudflare_model', 'not set'));

try {
    $connection = db();
    report('MySQL connection', true, 'connected');
    $requiredTables = ['users', 'conversations', 'messages', 'daily_usage', 'service_usage', 'service_request_log', 'auth_attempts'];
    $tableResult = $connection->query('SHOW TABLES');
    $existing = [];
    while ($row = $tableResult->fetch_row()) $existing[] = (string) $row[0];
    foreach ($requiredTables as $table) report('Table ' . $table, in_array($table, $existing, true));
} catch (Throwable $exception) {
    report('MySQL connection', false, $exception->getMessage());
}

echo "\nبرای تست واقعی API (با مصرف مقدار کمی از سهمیه)، اجرا کنید:\nphp tools/test_cloudflare.php\n";
