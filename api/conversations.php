<?php
require_once __DIR__ . '/bootstrap.php';
$userId = require_login();

try {
    $connection = db();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $connection->prepare(
            'SELECT c.id, c.title, UNIX_TIMESTAMP(c.updated_at) AS updatedAt,
                    (SELECT COUNT(*) FROM messages m WHERE m.conversation_id = c.id AND m.user_id = c.user_id) AS messageCount
             FROM conversations c WHERE c.user_id = ? ORDER BY c.updated_at DESC LIMIT 100'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = [
                'id' => (string) $row['id'],
                'title' => (string) ($row['title'] ?? 'گفتگوی جدید'),
                'updatedAt' => (int) ($row['updatedAt'] ?? 0),
                'messageCount' => (int) ($row['messageCount'] ?? 0),
            ];
        }
        $stmt->close();
        json_response(['conversations' => $items]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(['error' => 'متد درخواست پشتیبانی نمی‌شود.'], 405);
    }
    require_csrf();
    $body = request_json();
    $action = is_string($body['action'] ?? null) ? $body['action'] : '';
    $id = clean_text($body['id'] ?? '', 32);
    if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
        json_response(['error' => 'شناسه گفتگو معتبر نیست.'], 422);
    }

    if ($action === 'read') {
        $stmt = $connection->prepare('SELECT id, title, UNIX_TIMESTAMP(created_at) AS createdAt, UNIX_TIMESTAMP(updated_at) AS updatedAt FROM conversations WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->bind_param('si', $id, $userId);
        $stmt->execute();
        $conversation = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$conversation) {
            json_response(['error' => 'این گفتگو پیدا نشد.'], 404);
        }

        $stmt = $connection->prepare(
            'SELECT role, content, UNIX_TIMESTAMP(created_at) AS createdAt
             FROM (
                 SELECT id, role, content, created_at
                 FROM messages
                 WHERE conversation_id = ? AND user_id = ?
                 ORDER BY id DESC
                 LIMIT 200
             ) AS recent_messages
             ORDER BY id ASC'
        );
        $stmt->bind_param('si', $id, $userId);
        $stmt->execute();
        $messages = [];
        $messageResult = $stmt->get_result();
        while ($row = $messageResult->fetch_assoc()) {
            $messages[] = [
                'role' => (string) $row['role'],
                'content' => (string) ($row['content'] ?? ''),
                'createdAt' => (int) ($row['createdAt'] ?? 0),
            ];
        }
        $stmt->close();

        json_response([
            'conversation' => [
                'id' => (string) $conversation['id'],
                'title' => (string) ($conversation['title'] ?? 'گفتگوی جدید'),
                'createdAt' => (int) ($conversation['createdAt'] ?? 0),
                'updatedAt' => (int) ($conversation['updatedAt'] ?? 0),
                'messages' => $messages,
            ],
        ]);
    }

    if ($action === 'delete') {
        $connection->begin_transaction();
        try {
            $stmt = $connection->prepare('SELECT id FROM conversations WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->bind_param('si', $id, $userId);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$exists) {
                $connection->rollback();
                json_response(['error' => 'این گفتگو پیدا نشد.'], 404);
            }

            // Always remove messages first so FK constraints cannot block conversation deletion.
            $stmt = $connection->prepare('DELETE FROM messages WHERE conversation_id = ? AND user_id = ?');
            $stmt->bind_param('si', $id, $userId);
            $stmt->execute();
            $stmt->close();

            $stmt = $connection->prepare('DELETE FROM conversations WHERE id = ? AND user_id = ?');
            $stmt->bind_param('si', $id, $userId);
            $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();

            if ($deleted < 1) {
                $connection->rollback();
                json_response(['error' => 'این گفتگو پیدا نشد.'], 404);
            }

            $connection->commit();
            json_response(['ok' => true, 'id' => $id]);
        } catch (Throwable $inner) {
            $connection->rollback();
            throw $inner;
        }
    }

    json_response(['error' => 'عملیات درخواستی معتبر نیست.'], 400);
} catch (Throwable $exception) {
    error_log('JGPT conversations error: ' . $exception->getMessage());
    json_response(['error' => 'مدیریت گفتگوها با خطا روبه‌رو شد.'], 500);
}
