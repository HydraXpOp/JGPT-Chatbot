<?php
require_once __DIR__ . '/api/bootstrap.php';
$userId = require_login();
$user = current_user();
$csrfToken = csrf_token();
// Keep the visible limits in step with config.php.
$dailyLimit = persian_digits(max(1, (int) jgpt_config('user_daily_limit', 10)));
$maxChars = max(1, (int) jgpt_config('max_message_chars', 1600));
$usernameInitial = function_exists('mb_substr') ? mb_substr((string) $user['username'], 0, 1, 'UTF-8') : substr((string) $user['username'], 0, 1);
?>
<!doctype html>
<html lang="fa" dir="rtl" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#FFF8F9">
  <meta name="csrf-token" content="<?= html_escape($csrfToken) ?>">
  <meta name="description" content="JGPT؛ فضای شخصی گفت‌وگو با دستیار هوش مصنوعی.">
  <title>JGPT | دستیار هوشمند شخصی</title>
  <link rel="stylesheet" href="assets/css/app.css">
  <link rel="icon" href="/JGPT/favicon.ico" sizes="any">
<meta name="theme-color" content="#223C3A">
  <script src="assets/js/theme.js"></script>
</head>
<body>
  <div class="app-shell">
    <div class="mobile-backdrop" id="mobileBackdrop"></div>
    <aside class="sidebar" id="sidebar" aria-label="نوار کناری">
      <div class="sidebar-top">
        <a class="brand" href="./" aria-label="صفحه اصلی JGPT">
          <span class="brand-mark"><span></span><span></span><span></span></span>
          <span class="brand-name">JGPT<span class="brand-period">.</span></span>
        </a>
        <button class="icon-button sidebar-close" id="sidebarClose" type="button" aria-label="بستن منو">×</button>
      </div>

      <button class="new-chat-button" id="newChatButton" type="button">
        <span class="plus-icon">＋</span><span>گفتگوی جدید</span><span class="new-chat-shortcut">Ctrl K</span>
      </button>

      <div class="history-heading">گفتگوهای اخیر</div>
      <div class="conversation-list" id="conversationList"><div class="history-empty">در حال دریافت گفتگوها…</div></div>

      <div class="sidebar-bottom">
        <div class="privacy-badge"><span class="privacy-dot"></span><span>حافظه خصوصی حساب</span><span class="privacy-lock">◆</span></div>
        <div class="sidebar-caption">گفتگوهای هر حساب از کاربران دیگر جداست.</div>
        <section class="quota-card" aria-label="سهمیه روزانه">
          <div class="quota-card-top"><span>سهمیه امروز</span><strong id="quotaText"><?= $dailyLimit ?> از <?= $dailyLimit ?></strong></div>
          <div class="quota-track"><span id="quotaFill"></span></div>
          <div class="quota-card-note">بازنشانی روزانه · ساعت ۰۰:۰۰ UTC</div>
          <button type="button" class="plans-button" id="plansButton"><span>پلن‌های JGPT</span><span>به‌زودی</span></button>
        </section>
        <div class="account-row">
          <div class="account-avatar"><?= html_escape($usernameInitial) ?></div>
          <div class="account-name"><strong><?= html_escape((string) $user['username']) ?></strong><span>حساب رایگان</span></div>
          <form method="post" action="logout.php">
            <input type="hidden" name="_csrf" value="<?= html_escape($csrfToken) ?>">
            <button type="submit" class="logout-button" title="خروج از حساب">خروج</button>
          </form>
        </div>
      </div>
    </aside>

    <main class="main-panel">
      <header class="topbar">
        <div class="topbar-right">
          <button class="icon-button mobile-menu-button" id="mobileMenuButton" type="button" aria-label="باز کردن منو" aria-controls="sidebar" aria-expanded="false">☰</button>
          <div class="topbar-title">فضای هوشمند شخصی</div>
        </div>
        <div class="topbar-actions">
          <div class="model-pill"><span class="model-dot"></span><span>GLM-4.7 Flash</span><small>Cloudflare AI</small></div>
          <span class="connection-status" id="connectionStatus"><span class="status-dot"></span><span>در حال بررسی</span></span>
          <button class="icon-button theme-button" id="themeButton" data-theme-toggle type="button" aria-label="تغییر پوسته" title="تغییر پوسته" aria-pressed="false">☾</button>
        </div>
      </header>

      <section class="chat-scroll" id="chatScroll">
        <div class="welcome-screen" id="welcomeScreen">
          <div class="welcome-orb" id="welcomeOrb" data-state="idle" aria-hidden="true">
            <span class="orb-aura aura-one"></span><span class="orb-aura aura-two"></span>
            <span class="orb-ring ring-one"></span><span class="orb-ring ring-two"></span>
            <span class="orb-spark spark-one"></span><span class="orb-spark spark-two"></span><span class="orb-spark spark-three"></span>
            <div class="orb-core"><span class="brand-mark welcome-brand-mark"><span></span><span></span><span></span></span></div>
          </div>
          <div class="eyebrow"><span class="eyebrow-line"></span> YOUR PERSONAL AI ASSISTANT <span class="eyebrow-line"></span></div>
          <h1>سلام، من <span>JGPT</span> هستم.</h1>
          <p class="welcome-description">فضایی برای فکر کردن، یاد گرفتن و ساختن.<br>امروز <?= $dailyLimit ?> سؤال در سهمیه حساب تو قرار دارد.</p>
          <div class="suggestion-grid">
            <button class="suggestion-card" type="button" data-prompt="مفهوم برنامه‌نویسی شی‌گرا را از پایه و با یک مثال ساده توضیح بده."><span class="suggestion-icon">&lt;/&gt;</span><span class="suggestion-title">یادگیری برنامه‌نویسی</span><span class="suggestion-subtitle">مفاهیم سخت را ساده یاد بگیر</span><span class="suggestion-arrow">↙</span></button>
            <button class="suggestion-card" type="button" data-prompt="برای امروز یک برنامه مطالعه واقع‌بینانه و منظم پیشنهاد بده."><span class="suggestion-icon">▦</span><span class="suggestion-title">برنامه‌ریزی و تمرکز</span><span class="suggestion-subtitle">ایده‌ها را به برنامه تبدیل کن</span><span class="suggestion-arrow">↙</span></button>
            <button class="suggestion-card" type="button" data-prompt="یک موضوع علمی جالب انتخاب کن و مرحله‌به‌مرحله توضیح بده."><span class="suggestion-icon">✳</span><span class="suggestion-title">کشف یک موضوع جدید</span><span class="suggestion-subtitle">کنجکاوی‌ات را دنبال کن</span><span class="suggestion-arrow">↙</span></button>
            <button class="suggestion-card" type="button" data-prompt="برای ساخت یک پروژه وب کوچک و کاربردی چند ایده بده."><span class="suggestion-icon">⌘</span><span class="suggestion-title">ساخت یک پروژه</span><span class="suggestion-subtitle">از ایده تا پیاده‌سازی</span><span class="suggestion-arrow">↙</span></button>
          </div>
          <div class="welcome-footnote"><span>◆</span> گفتگوها به حساب تو متصل‌اند و از دیگر کاربران جدا هستند.</div>
        </div>
        <div class="messages" id="messages" aria-live="polite" aria-relevant="additions text" hidden></div>
      </section>

      <footer class="composer-area">
        <form class="composer" id="chatForm">
          <textarea id="messageInput" rows="1" placeholder="پیامت رو برای JGPT بنویس…" aria-label="متن پیام" maxlength="<?= $maxChars ?>"></textarea>
          <div class="composer-bottom">
            <div class="composer-hint"><span class="keyboard-key">Enter</span> ارسال <span class="hint-divider">·</span> <span class="keyboard-key">Shift + Enter</span> خط جدید</div>
            <div class="composer-actions"><span class="char-counter" id="charCounter">۰ / <?= persian_digits($maxChars) ?></span><button class="send-button" id="sendButton" type="submit" aria-label="ارسال پیام"><span>↑</span></button></div>
          </div>
        </form>
        <div class="composer-disclaimer">پاسخ‌ها با GLM-4.7 Flash تولید می‌شوند؛ اطلاعات حساس و رمزهای عبور را ارسال نکن.</div>
      </footer>
    </main>
  </div>
  <script src="assets/js/app.js" defer></script>
</body>
</html>
