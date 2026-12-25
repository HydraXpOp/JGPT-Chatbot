<?php
require_once __DIR__ . '/api/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}
$sent = is_string($_POST['_csrf'] ?? null) ? $_POST['_csrf'] : '';
$known = (string) ($_SESSION['csrf_token'] ?? '');
if ($sent === '' || $known === '' || !hash_equals($known, $sent)) {
    http_response_code(419);
    exit('درخواست معتبر نیست. صفحه را تازه‌سازی کنید.');
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}
session_destroy();
header('Location: auth.php?mode=login');
exit;
