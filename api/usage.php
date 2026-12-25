<?php
require_once __DIR__ . '/bootstrap.php';
$userId = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['error' => 'متد درخواست پشتیبانی نمی‌شود.'], 405);
}
try {
    $connection = db();
    $date = gmdate('Y-m-d');

    $stmt = $connection->prepare('SELECT questions_used FROM daily_usage WHERE user_id = ? AND usage_date = ? LIMIT 1');
    $stmt->bind_param('is', $userId, $date);
    $stmt->execute();
    $used = (int) (($stmt->get_result()->fetch_assoc()['questions_used'] ?? 0));
    $stmt->close();

    $stmt = $connection->prepare('SELECT requests_used FROM service_usage WHERE usage_date = ? LIMIT 1');
    $stmt->bind_param('s', $date);
    $stmt->execute();
    $siteUsed = (int) (($stmt->get_result()->fetch_assoc()['requests_used'] ?? 0));
    $stmt->close();

    $limit = max(1, (int) jgpt_config('user_daily_limit', 10));
    $siteLimit = max(1, (int) jgpt_config('site_daily_request_limit', 20));
    json_response([
        'used' => $used,
        'limit' => $limit,
        'remaining' => max(0, $limit - $used),
        'resetTimezone' => 'UTC',
        'serviceAvailable' => $siteUsed < $siteLimit,
        'siteUsed' => $siteUsed,
        'siteLimit' => $siteLimit,
        'model' => (string) jgpt_config('cloudflare_model', '@cf/zai-org/glm-4.7-flash'),
    ]);
} catch (Throwable $exception) {
    error_log('JGPT usage error: ' . $exception->getMessage());
    json_response(['error' => 'دریافت سهمیه ممکن نشد.'], 500);
}
