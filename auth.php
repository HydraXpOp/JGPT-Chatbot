<?php
require_once __DIR__ . '/api/bootstrap.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ./');
    exit;
}

$mode = ($_GET['mode'] ?? 'login') === 'register' ? 'register' : 'login';
$error = '';
$token = csrf_token();
$usernameValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Array-shaped fields (username[]=x) must not turn into the string "Array".
    $field = static fn (string $key): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    $mode = $field('mode') === 'register' ? 'register' : 'login';
    $sentToken = $field('_csrf');
    $username = trim($field('username'));
    $usernameValue = $username;
    $password = $field('password');

    if ($sentToken === '' || !hash_equals($token, $sentToken)) {
        $error = 'درخواست معتبر نیست. صفحه را تازه‌سازی کنید.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,24}$/', $username)) {
        $error = 'نام کاربری باید ۳ تا ۲۴ نویسه و شامل حروف انگلیسی، عدد یا زیرخط باشد.';
    } elseif (strlen($password) < 10 || strlen($password) > 72) {
        $error = 'رمز عبور باید حداقل ۱۰ و حداکثر ۷۲ بایت باشد.';
    } else {
        try {
            $connection = db();
            $bucket = $mode === 'register' ? client_bucket_hash('register') : client_bucket_hash('login|' . strtolower($username));
            $connection->query("DELETE FROM auth_attempts WHERE attempted_at < (UTC_TIMESTAMP() - INTERVAL 2 DAY)");
            $windowSeconds = $mode === 'register' ? 86400 : 900;
            $limit = $mode === 'register' ? 4 : 8;
            $cutoff = gmdate('Y-m-d H:i:s', time() - $windowSeconds);

            // Serialize attempts per client so parallel requests cannot all pass the count check.
            // The lock is released when this request's connection closes.
            $authLock = 'jgpt_auth_' . substr(client_bucket_hash('auth-lock'), 0, 32);
            $stmt = $connection->prepare('SELECT GET_LOCK(?, 5)');
            $stmt->bind_param('s', $authLock);
            $stmt->execute();
            $gotAuthLock = (int) $stmt->get_result()->fetch_row()[0] === 1;
            $stmt->close();
            if (!$gotAuthLock) {
                throw new RuntimeException('auth lock timeout');
            }

            // Failed logins across all usernames from one address (password spraying).
            $ipBucket = client_bucket_hash('login-ip');
            $ipFailures = 0;
            if ($mode === 'login') {
                $stmt = $connection->prepare('SELECT COUNT(*) FROM auth_attempts WHERE bucket_hash = ? AND attempted_at >= ?');
                $stmt->bind_param('ss', $ipBucket, $cutoff);
                $stmt->execute();
                $ipFailures = (int) $stmt->get_result()->fetch_row()[0];
                $stmt->close();
            }

            $stmt = $connection->prepare('SELECT COUNT(*) FROM auth_attempts WHERE bucket_hash = ? AND attempted_at >= ?');
            $stmt->bind_param('ss', $bucket, $cutoff);
            $stmt->execute();
            $attemptCount = (int) $stmt->get_result()->fetch_row()[0];
            $stmt->close();

            if ($attemptCount >= $limit || $ipFailures >= 40) {
                $error = $mode === 'register'
                    ? 'تعداد تلاش‌های ثبت‌نام زیاد بوده است. بعداً دوباره امتحان کنید.'
                    : 'تلاش‌های ورود بیش از حد بوده است. ۱۵ دقیقه دیگر دوباره امتحان کنید.';
            } else {
                $stmt = $connection->prepare('INSERT INTO auth_attempts (bucket_hash) VALUES (?)');
                $stmt->bind_param('s', $bucket);
                $stmt->execute();
                $stmt->close();

                if ($mode === 'register') {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $connection->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
                    $stmt->bind_param('ss', $username, $passwordHash);
                    try {
                        $stmt->execute();
                        $newUserId = (int) $connection->insert_id;
                        $stmt->close();
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $newUserId;
                        $_SESSION['username'] = $username;
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        header('Location: ./');
                        exit;
                    } catch (mysqli_sql_exception $exception) {
                        $stmt->close();
                        if ((int) $exception->getCode() === 1062) {
                            $error = 'این نام کاربری قبلاً ثبت شده است.';
                        } else {
                            throw $exception;
                        }
                    }
                } else {
                    $stmt = $connection->prepare('SELECT id, username, password_hash FROM users WHERE username = ? LIMIT 1');
                    $stmt->bind_param('s', $username);
                    $stmt->execute();
                    $user = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
                        $error = 'نام کاربری یا رمز عبور اشتباه است.';
                        $failed = $connection->prepare('INSERT INTO auth_attempts (bucket_hash) VALUES (?)');
                        $failed->bind_param('s', $ipBucket);
                        $failed->execute();
                        $failed->close();
                    } else {
                        $userId = (int) $user['id'];
                        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                            $newHash = password_hash($password, PASSWORD_DEFAULT);
                            $rehash = $connection->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                            $rehash->bind_param('si', $newHash, $userId);
                            $rehash->execute();
                            $rehash->close();
                        }
                        $lastLogin = $connection->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?');
                        $lastLogin->bind_param('i', $userId);
                        $lastLogin->execute();
                        $lastLogin->close();
                        $clearAttempts = $connection->prepare('DELETE FROM auth_attempts WHERE bucket_hash = ?');
                        $clearAttempts->bind_param('s', $bucket);
                        $clearAttempts->execute();
                        $clearAttempts->close();

                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $userId;
                        $_SESSION['username'] = (string) $user['username'];
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        header('Location: ./');
                        exit;
                    }
                }
            }
        } catch (Throwable $exception) {
            error_log('JGPT auth error: ' . $exception->getMessage());
            $error = 'عملیات حساب کاربری انجام نشد. اتصال MySQL و جدول‌های دیتابیس را بررسی کنید.';
        }
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#FFF8F9">
  <title><?= $mode === 'register' ? 'ساخت حساب' : 'ورود' ?> | JGPT</title>
  <link rel="stylesheet" href="assets/css/app.css">
  <script src="assets/js/theme.js"></script>
</head>
<body class="auth-page">
  <main class="auth-shell">
    <section class="auth-card">
      <div class="auth-card-top">
        <a class="brand auth-brand" href="./" aria-label="JGPT">
          <span class="brand-mark"><span></span><span></span><span></span></span>
          <span class="brand-name">JGPT<span class="brand-period">.</span></span>
        </a>
        <button class="icon-button theme-button auth-theme-button" id="themeButton" data-theme-toggle type="button" aria-label="تغییر پوسته" title="تغییر پوسته" aria-pressed="false">☾</button>
      </div>
      <div class="auth-eyebrow">YOUR PERSONAL AI WORKSPACE</div>
      <h1><?= $mode === 'register' ? 'حساب خودت را بساز' : 'به JGPT خوش آمدی' ?></h1>
      <p class="auth-description"><?= $mode === 'register' ? 'برای نگهداری خصوصی گفتگوها یک حساب بساز.' : 'برای ادامه وارد فضای شخصی خودت شو.' ?></p>
      <?php if ($error !== ''): ?><div class="auth-error" role="alert"><?= html_escape($error) ?></div><?php endif; ?>
      <form method="post" action="auth.php?mode=<?= html_escape($mode) ?>" class="auth-form" autocomplete="on">
        <input type="hidden" name="_csrf" value="<?= html_escape($token) ?>">
        <input type="hidden" name="mode" value="<?= html_escape($mode) ?>">
        <label for="username">نام کاربری</label>
        <input id="username" name="username" type="text" autocomplete="username" minlength="3" maxlength="24" required value="<?= html_escape($usernameValue) ?>" placeholder="مثلاً jgpt_user" dir="ltr">
        <label for="password">رمز عبور</label>
        <input id="password" name="password" type="password" autocomplete="<?= $mode === 'register' ? 'new-password' : 'current-password' ?>" minlength="10" maxlength="72" required placeholder="حداقل ۱۰ نویسه" dir="ltr">
        <button class="auth-submit" type="submit"><?= $mode === 'register' ? 'ساخت حساب رایگان' : 'ورود به JGPT' ?></button>
      </form>
      <div class="auth-switch">
        <?php if ($mode === 'register'): ?>حساب داری؟ <a href="auth.php?mode=login">وارد شو</a>
        <?php else: ?>هنوز حساب نداری؟ <a href="auth.php?mode=register">ثبت‌نام رایگان</a><?php endif; ?>
      </div>
      <p class="auth-note">گفتگوها به حساب کاربری متصل‌اند. برای تولید پاسخ، متن پیام به سرویس هوش مصنوعی Cloudflare ارسال می‌شود.</p>
    </section>
  </main>
</body>
</html>
