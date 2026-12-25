<?php
require_once __DIR__ . '/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['error' => 'متد درخواست پشتیبانی نمی‌شود.'], 405);
}
$configured = extension_loaded('curl') && cloudflare_is_configured();
json_response([
    'configured' => $configured,
    'model' => (string) jgpt_config('cloudflare_model', '@cf/zai-org/glm-4.7-flash'),
    'provider' => 'Cloudflare Workers AI',
    'label' => $configured ? 'تنظیمات وارد شده؛ اتصال هنگام ارسال بررسی می‌شود' : 'Account ID یا API Token تنظیم نشده است',
]);
