<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'متد درخواست پشتیبانی نمی‌شود.'], 405);
}
$userId = require_login();
require_csrf();
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16000) {
    json_response(['error' => 'حجم درخواست بیش از حد مجاز است.'], 413);
}
$body = request_json();
$message = clean_text($body['message'] ?? '', (int) jgpt_config('max_message_chars', 1600));
$conversationId = clean_text($body['conversationId'] ?? '', 32);
if ($message === '') json_response(['error' => 'پیام خالی است.'], 422);
if ($conversationId !== '' && !preg_match('/^[a-f0-9]{32}$/', $conversationId)) {
    json_response(['error' => 'شناسه گفتگو معتبر نیست.'], 422);
}
if (!extension_loaded('curl')) json_response(['error' => 'افزونه cURL در PHP فعال نیست.'], 503);
if (!cloudflare_is_configured()) {
    json_response(['error' => 'Account ID یا API Token در config.php تنظیم نشده است.'], 503);
}

// Release the PHP session lock before database queueing and the long model request.
session_write_close();

// If the browser disconnects mid-answer, still finish: save the reply (or refund the quota)
// instead of letting PHP abort between the reservation and the save.
ignore_user_abort(true);

function jgpt_sse(string $event, array $payload): void
{
    echo 'event: ' . $event . "\n";
    echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
    if (ob_get_level() > 0) @ob_flush();
    flush();
}

function jgpt_provider_message(int $status, string $providerBody, string $curlError = ''): string
{
    if ($curlError !== '') return 'ارتباط با Cloudflare برقرار نشد. اتصال اینترنت، DNS و TLS سرور را بررسی کنید.';
    $decoded = json_decode($providerBody, true);
    $message = '';
    if (is_array($decoded)) {
        $message = (string) ($decoded['error']['message'] ?? $decoded['errors'][0]['message'] ?? $decoded['message'] ?? '');
    }
    if ($status === 401) return 'احراز هویت Cloudflare ناموفق بود. API Token را بررسی کنید.';
    if ($status === 403) return 'Cloudflare دسترسی این حساب یا مدل را نپذیرفت. مجوز توکن و دسترسی مدل را بررسی کنید.';
    if ($status === 404) return 'نشانی API یا شناسه مدل پیدا نشد. Account ID و شناسه مدل را بررسی کنید.';
    if ($status === 413) return 'درخواست برای سرویس هوش مصنوعی بیش از حد بزرگ است.';
    if ($status === 429) return 'محدودیت مصرف یا ظرفیت رایگان Cloudflare تکمیل شده است. بعداً دوباره تلاش کنید.';
    if ($status === 400) return 'ساختار درخواست یا پارامترهای مدل پذیرفته نشد. تنظیمات مدل را بررسی کنید.';
    if ($status >= 500) return 'سرویس هوش مصنوعی موقتاً با مشکل روبه‌رو است. کمی بعد دوباره تلاش کنید.';
    return $message !== '' ? clean_text($message, 220) : 'Cloudflare پاسخ معتبری برنگرداند.';
}

function jgpt_process_cloudflare_packet(array $packet, string &$assistantText, string &$providerBody, bool &$outputLimitReached): void
{
    $providerError = cloudflare_error_message($packet);
    if ($providerError !== '') {
        $providerBody = $providerError;
        return;
    }

    $completion = cloudflare_response_payload($packet);
    if (($completion['choices'][0]['finish_reason'] ?? '') === 'length') {
        $outputLimitReached = true;
    }
    $delta = $completion['choices'][0]['delta']['content'] ?? null;
    if ($delta === null) {
        $delta = $completion['choices'][0]['message']['content'] ?? $completion['response'] ?? null;
    }
    $text = cloudflare_extract_text($delta);
    if ($text !== '') {
        $assistantText .= $text;
        jgpt_sse('token', ['text' => $text]);
    }
}

$connection = null;
$lockAcquired = false;
$quotaReserved = false;
$quotaDate = gmdate('Y-m-d');
$providerStatus = 0;
$providerBody = '';
$curlError = '';
$assistantText = '';
$outputLimitReached = false;
$streamBuffer = '';
$rawProviderStream = '';

try {
    $connection = db();
    // The connection sits idle while the model answers; some shared hosts use a very short wait_timeout.
    $connection->query('SET SESSION wait_timeout = ' . (max(30, (int) jgpt_config('api_timeout', 100)) + 60));

    // A MySQL advisory lock provides a simple shared-host queue: one model call at a time.
    $queueWait = max(0, min(30, (int) jgpt_config('queue_wait_seconds', 20)));
    $lockStmt = $connection->prepare('SELECT GET_LOCK(?, ?) AS acquired');
    $lockName = inference_lock_name();
    $lockStmt->bind_param('si', $lockName, $queueWait);
    $lockStmt->execute();
    $lockAcquired = (int) ($lockStmt->get_result()->fetch_assoc()['acquired'] ?? 0) === 1;
    $lockStmt->close();
    if (!$lockAcquired) {
        json_response(['error' => 'درخواست‌های قبلی در حال پردازش‌اند. چند لحظه دیگر دوباره تلاش کنید.'], 503);
    }

    $quotaDate = gmdate('Y-m-d');
    $minuteCutoff = gmdate('Y-m-d H:i:s', time() - 60);
    // Keep operational counters bounded on a small shared-host database.
    $connection->query("DELETE FROM service_request_log WHERE created_at < (UTC_TIMESTAMP() - INTERVAL 2 DAY)");
    $connection->query("DELETE FROM daily_usage WHERE usage_date < (UTC_DATE() - INTERVAL 90 DAY)");
    $connection->query("DELETE FROM service_usage WHERE usage_date < (UTC_DATE() - INTERVAL 90 DAY)");
    $connection->begin_transaction();

    $stmt = $connection->prepare('INSERT INTO daily_usage (user_id, usage_date, questions_used) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE questions_used = questions_used');
    $stmt->bind_param('is', $userId, $quotaDate);
    $stmt->execute();
    $stmt->close();

    $stmt = $connection->prepare('SELECT questions_used FROM daily_usage WHERE user_id = ? AND usage_date = ? FOR UPDATE');
    $stmt->bind_param('is', $userId, $quotaDate);
    $stmt->execute();
    $userUsed = (int) ($stmt->get_result()->fetch_assoc()['questions_used'] ?? 0);
    $stmt->close();
    $userLimit = max(1, (int) jgpt_config('user_daily_limit', 10));
    if ($userUsed >= $userLimit) {
        $connection->rollback();
        release_inference_lock($connection);
        $lockAcquired = false;
        json_response(['error' => 'سهمیه امروز حساب شما تمام شده است. هر حساب روزانه حداکثر ' . persian_digits($userLimit) . ' سؤال دارد.', 'quotaReached' => true], 429);
    }

    $stmt = $connection->prepare('INSERT INTO service_usage (usage_date, requests_used) VALUES (?, 0) ON DUPLICATE KEY UPDATE requests_used = requests_used');
    $stmt->bind_param('s', $quotaDate);
    $stmt->execute();
    $stmt->close();

    $stmt = $connection->prepare('SELECT requests_used FROM service_usage WHERE usage_date = ? FOR UPDATE');
    $stmt->bind_param('s', $quotaDate);
    $stmt->execute();
    $siteUsed = (int) ($stmt->get_result()->fetch_assoc()['requests_used'] ?? 0);
    $stmt->close();
    $siteLimit = max(1, (int) jgpt_config('site_daily_request_limit', 20));
    if ($siteUsed >= $siteLimit) {
        $connection->rollback();
        release_inference_lock($connection);
        $lockAcquired = false;
        json_response(['error' => 'سقف محافظه‌کارانه درخواست روزانه سایت تکمیل شده است. سهمیه حساب شما مصرف نشده؛ بعداً دوباره امتحان کنید.', 'serviceLimitReached' => true], 429);
    }

    $stmt = $connection->prepare('SELECT COUNT(*) AS hits FROM service_request_log WHERE created_at >= ?');
    $stmt->bind_param('s', $minuteCutoff);
    $stmt->execute();
    $minuteUsed = (int) ($stmt->get_result()->fetch_assoc()['hits'] ?? 0);
    $stmt->close();
    $minuteLimit = max(1, (int) jgpt_config('site_per_minute_limit', 2));
    if ($minuteUsed >= $minuteLimit) {
        $connection->rollback();
        release_inference_lock($connection);
        $lockAcquired = false;
        json_response(['error' => 'درخواست‌های سایت در این لحظه زیاد است. حدود یک دقیقه دیگر تلاش کنید.'], 429);
    }

    if ($conversationId !== '') {
        $stmt = $connection->prepare('SELECT id FROM conversations WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->bind_param('si', $conversationId, $userId);
        $stmt->execute();
        $owned = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$owned) {
            $connection->rollback();
            release_inference_lock($connection);
            $lockAcquired = false;
            json_response(['error' => 'این گفتگو پیدا نشد یا متعلق به این حساب نیست.'], 404);
        }
    } else {
        $conversationId = new_conversation_id();
        $title = clean_text($message, 58);
        if ($title === '') $title = 'گفتگوی جدید';
        $stmt = $connection->prepare('INSERT INTO conversations (id, user_id, title) VALUES (?, ?, ?)');
        $stmt->bind_param('sis', $conversationId, $userId, $title);
        $stmt->execute();
        $stmt->close();
    }

    $stmt = $connection->prepare('INSERT INTO messages (conversation_id, user_id, role, content) VALUES (?, ?, \'user\', ?)');
    $stmt->bind_param('sis', $conversationId, $userId, $message);
    $stmt->execute();
    $stmt->close();
    $stmt = $connection->prepare('UPDATE conversations SET updated_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ?');
    $stmt->bind_param('si', $conversationId, $userId);
    $stmt->execute();
    $stmt->close();

    $stmt = $connection->prepare('UPDATE daily_usage SET questions_used = questions_used + 1 WHERE user_id = ? AND usage_date = ?');
    $stmt->bind_param('is', $userId, $quotaDate);
    $stmt->execute();
    $stmt->close();
    $stmt = $connection->prepare('UPDATE service_usage SET requests_used = requests_used + 1 WHERE usage_date = ?');
    $stmt->bind_param('s', $quotaDate);
    $stmt->execute();
    $stmt->close();
    $connection->query('INSERT INTO service_request_log (created_at) VALUES (UTC_TIMESTAMP())');
    $connection->commit();
    $quotaReserved = true;

    $historyCount = max(2, min(12, (int) jgpt_config('history_messages', 8)));
    $historyChars = max(200, min(2000, (int) jgpt_config('history_message_chars', 1200)));
    $stmt = $connection->prepare('SELECT role, content FROM messages WHERE conversation_id = ? AND user_id = ? ORDER BY id DESC LIMIT ' . $historyCount);
    $stmt->bind_param('si', $conversationId, $userId);
    $stmt->execute();
    $historyRows = array_reverse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));
    $stmt->close();

    $systemPrompt = 'تو JGPT هستی؛ یک دستیار هوش مصنوعی فارسی‌زبان، دقیق، صبور و کاربردی. معمولاً به زبان کاربر پاسخ بده. مفاهیم را روشن و مرحله‌به‌مرحله توضیح بده. برای سؤال‌های آموزشی، مراحل اصلی و مثال ضروری را کامل کن و وسط مطلب ناخواسته پایان نده. برای برنامه‌نویسی کد قابل اجرا و متناسب با سؤال ارائه کن. اگر پاسخ طولانی است، آن را با تیترها و بخش‌بندی منظم بنویس. اگر پاسخ را نمی‌دانی، صادقانه بگو و اطلاعات ساختگی نساز. ادعای دسترسی به وب، فایل یا ابزارهایی که در اختیار نداری نکن. اطلاعات خصوصی یا کلیدهای محرمانه را درخواست نکن. از تکرار بی‌دلیل و حاشیه‌روی پرهیز کن.';
    $messages = [['role' => 'system', 'content' => $systemPrompt]];
    foreach ($historyRows as $row) {
        if (in_array((string) $row['role'], ['user', 'assistant'], true)) {
            $messages[] = [
                'role' => (string) $row['role'],
                'content' => clean_text((string) $row['content'], $historyChars),
            ];
        }
    }

    @set_time_limit(max(30, (int) jgpt_config('api_timeout', 100) + 10));
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-store, private');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no');
    @ini_set('output_buffering', 'off');
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) @ob_end_flush();
    jgpt_sse('meta', ['conversationId' => $conversationId]);

    $accountId = (string) jgpt_config('cloudflare_account_id', '');
    $apiToken = (string) jgpt_config('cloudflare_api_token', '');
    $model = (string) jgpt_config('cloudflare_model', '@cf/zai-org/glm-4.7-flash');
    $endpoint = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode($accountId) . '/ai/v1/chat/completions';
    $payload = [
        'model' => $model,
        'messages' => $messages,
        'stream' => true,
        'max_completion_tokens' => max(256, min(4096, (int) jgpt_config('max_completion_tokens', 2048))),
        'temperature' => 0.65,
        'store' => false,
        'chat_template_kwargs' => ['enable_thinking' => (bool) jgpt_config('enable_thinking', false)],
        'user' => hash_hmac('sha256', 'jgpt-user|' . $userId, (string) jgpt_config('app_secret', '')),
    ];

    $curl = curl_init($endpoint);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiToken,
            'Content-Type: application/json',
            'Accept: text/event-stream',
        ],
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => max(5, (int) jgpt_config('api_connect_timeout', 15)),
        CURLOPT_TIMEOUT => max(30, (int) jgpt_config('api_timeout', 100)),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $headerLine) use (&$providerStatus): int {
            $length = strlen($headerLine);
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $headerLine, $matches)) {
                $providerStatus = (int) $matches[1];
            }
            return $length;
        },
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$streamBuffer, &$rawProviderStream, &$providerBody, &$assistantText, &$providerStatus, &$outputLimitReached): int {
            if ($providerStatus >= 400) {
                if (strlen($providerBody) < 12000) $providerBody .= substr($chunk, 0, 12000 - strlen($providerBody));
                return strlen($chunk);
            }
            if (strlen($rawProviderStream) < 2097152) {
                $rawProviderStream .= substr($chunk, 0, 2097152 - strlen($rawProviderStream));
            }
            $streamBuffer .= $chunk;
            while (($newline = strpos($streamBuffer, "\n")) !== false) {
                $line = rtrim(substr($streamBuffer, 0, $newline), "\r");
                $streamBuffer = substr($streamBuffer, $newline + 1);
                if ($line === '' || str_starts_with($line, ':') || !str_starts_with($line, 'data:')) continue;
                $data = trim(substr($line, 5));
                if ($data === '[DONE]') continue;
                $packet = json_decode($data, true);
                if (!is_array($packet)) continue;
                jgpt_process_cloudflare_packet($packet, $assistantText, $providerBody, $outputLimitReached);
            }
            return strlen($chunk);
        },
    ]);

    $curlResult = curl_exec($curl);
    if ($curlResult === false) $curlError = curl_error($curl);
    $curlHttpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($providerStatus === 0) $providerStatus = $curlHttpStatus;
    unset($curl); // curl_close() is a no-op since PHP 8.0 and deprecated in 8.5.

    // Process a final SSE data line even when the provider did not end it with a newline.
    $tailLine = trim($streamBuffer);
    if ($providerStatus >= 200 && $providerStatus < 300 && str_starts_with($tailLine, 'data:')) {
        $tailData = trim(substr($tailLine, 5));
        if ($tailData !== '' && $tailData !== '[DONE]') {
            $tailPacket = json_decode($tailData, true);
            if (is_array($tailPacket)) {
                jgpt_process_cloudflare_packet($tailPacket, $assistantText, $providerBody, $outputLimitReached);
            }
        }
    }

    // Fallback for non-SSE JSON responses and Cloudflare's wrapped `result` envelope.
    if ($providerStatus >= 200 && $providerStatus < 300 && trim($assistantText) === '' && trim($rawProviderStream) !== '') {
        $jsonResponse = json_decode(trim($rawProviderStream), true);
        if (is_array($jsonResponse)) {
            jgpt_process_cloudflare_packet($jsonResponse, $assistantText, $providerBody, $outputLimitReached);
        }
    }

    $providerOk = $curlError === '' && $providerStatus >= 200 && $providerStatus < 300 && trim($assistantText) !== '' && $providerBody === '';
    if ($providerOk) {
        $stmt = $connection->prepare('INSERT INTO messages (conversation_id, user_id, role, content) VALUES (?, ?, \'assistant\', ?)');
        $stmt->bind_param('sis', $conversationId, $userId, $assistantText);
        $stmt->execute();
        $stmt->close();
        $stmt = $connection->prepare('UPDATE conversations SET updated_at = UTC_TIMESTAMP() WHERE id = ? AND user_id = ?');
        $stmt->bind_param('si', $conversationId, $userId);
        $stmt->execute();
        $stmt->close();

        $stmt = $connection->prepare('SELECT questions_used FROM daily_usage WHERE user_id = ? AND usage_date = ?');
        $stmt->bind_param('is', $userId, $quotaDate);
        $stmt->execute();
        $usedNow = (int) ($stmt->get_result()->fetch_assoc()['questions_used'] ?? 0);
        $stmt->close();
        $userLimit = max(1, (int) jgpt_config('user_daily_limit', 10));
        jgpt_sse('done', [
            'ok' => true,
            'used' => $usedNow,
            'limit' => $userLimit,
            'remaining' => max(0, $userLimit - $usedNow),
            'outputLimitReached' => $outputLimitReached,
        ]);
    } else {
        if ($quotaReserved) {
            $connection->begin_transaction();
            $stmt = $connection->prepare('UPDATE daily_usage SET questions_used = IF(questions_used > 0, questions_used - 1, 0) WHERE user_id = ? AND usage_date = ?');
            $stmt->bind_param('is', $userId, $quotaDate);
            $stmt->execute();
            $stmt->close();
            $connection->commit();
        }
        error_log('JGPT Cloudflare error: status=' . $providerStatus . ' curl=' . $curlError . ' body=' . substr($providerBody, 0, 1500));
        $friendly = jgpt_provider_message($providerStatus, $providerBody, $curlError);
        jgpt_sse('error', ['message' => $friendly, 'httpStatus' => $providerStatus]);
    }
} catch (Throwable $exception) {
    if ($connection instanceof mysqli) {
        try { $connection->rollback(); } catch (Throwable $ignored) {}
        if ($quotaReserved) {
            try {
                $refund = $connection->prepare('UPDATE daily_usage SET questions_used = IF(questions_used > 0, questions_used - 1, 0) WHERE user_id = ? AND usage_date = ?');
                $refund->bind_param('is', $userId, $quotaDate);
                $refund->execute();
                $refund->close();
            } catch (Throwable $refundError) {
                error_log('JGPT quota refund failed: ' . $refundError->getMessage());
            }
        }
        if ($lockAcquired) release_inference_lock($connection);
        $lockAcquired = false;
    }
    error_log('JGPT chat exception: ' . $exception->getMessage());
    if (!headers_sent()) {
        json_response(['error' => 'خطای داخلی در پردازش درخواست رخ داد. تنظیمات PHP و دیتابیس را بررسی کنید.'], 500);
    }
    jgpt_sse('error', ['message' => 'پردازش درخواست با خطای داخلی روبه‌رو شد.']);
} finally {
    if ($lockAcquired && $connection instanceof mysqli) {
        release_inference_lock($connection);
    }
}
