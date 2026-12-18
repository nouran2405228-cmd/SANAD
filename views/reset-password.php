<?php

declare(strict_types=1);

/**
 * Reset-password page (opened from the e-mail link):
 *   GET  ?token=...  -> validates the token against password_resets; shows the form or an error
 *   POST             -> token, password, confirm_password, csrf_token
 *                       updates users.password_hash (bcrypt) and deletes the used token
 */

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Models\PasswordResetMessages as Msg;
use Sanad\Models\PasswordResetRepository;

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer'); // the token is in the URL: never leak it through Referer
header('X-Content-Type-Options: nosniff');

$lang = (($_POST['lang'] ?? $_GET['lang'] ?? 'en') === 'ar') ? 'ar' : 'en';
$dir = $lang === 'ar' ? 'rtl' : 'ltr';
$h = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

$ui = [
    'en' => [
        'brand' => 'Sanad Hospital', 'brand_sub' => 'CARE, CONNECTED', 'back' => 'Back to Home',
        'visual_title' => 'Your care,<br>connected.',
        'visual_body' => 'Specialist care, thoughtful technology, and a clearer way to manage every visit.',
        'support' => 'Care team available 24/7',
        'kicker' => 'Account recovery', 'title' => 'Reset your password',
        'intro' => 'Choose a new password for your account.',
        'password' => 'New password *', 'confirm' => 'Confirm new password *',
        'hint' => 'At least 8 characters.', 'submit' => 'Reset password',
        'show' => 'Show password', 'hide' => 'Hide password',
        'login' => 'Log In', 'request_new' => 'Request a new link', 'back_login' => 'Back to Log In',
        'invalid_title' => 'Link not valid', 'done_title' => 'Password changed',
    ],
    'ar' => [
        'brand' => 'مستشفى سند', 'brand_sub' => 'نظام إدارة الرعاية الصحية', 'back' => 'العودة للرئيسية',
        'visual_title' => 'رعاية متصلة،<br>في كل خطوة.',
        'visual_body' => 'رعاية متخصصة وتقنيات مدروسة وطريقة أوضح لإدارة كل زيارة.',
        'support' => 'فريق الرعاية متاح على مدار الساعة',
        'kicker' => 'استعادة الحساب', 'title' => 'إعادة تعيين كلمة المرور',
        'intro' => 'اختر كلمة مرور جديدة لحسابك.',
        'password' => 'كلمة المرور الجديدة *', 'confirm' => 'تأكيد كلمة المرور الجديدة *',
        'hint' => '8 أحرف على الأقل.', 'submit' => 'إعادة تعيين كلمة المرور',
        'show' => 'إظهار كلمة المرور', 'hide' => 'إخفاء كلمة المرور',
        'login' => 'تسجيل الدخول', 'request_new' => 'طلب رابط جديد', 'back_login' => 'العودة إلى تسجيل الدخول',
        'invalid_title' => 'الرابط غير صالح', 'done_title' => 'تم تغيير كلمة المرور',
    ],
][$lang];

$rawToken = '';
if (isset($_POST['token']) && is_string($_POST['token'])) {
    $rawToken = $_POST['token'];
} elseif (isset($_GET['token']) && is_string($_GET['token'])) {
    $rawToken = $_GET['token'];
}
$tokenWellFormed = preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1;
$tokenHash = $tokenWellFormed ? hash('sha256', $rawToken) : '';

$state = 'form';   // form | invalid | done
$error = '';

try {
    $session = new SessionManager();
    $csrf = new CsrfGuard($session);
    $resets = new PasswordResetRepository(Database::getInstance()->getConnection());

    if (!$tokenWellFormed || !$resets->isValid($tokenHash)) {
        $state = 'invalid';
        $error = Msg::get('token_invalid', $lang);
    } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
        $submitted = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null;

        if (!$csrf->isValid($submitted)) {
            $error = Msg::get('csrf_invalid', $lang);
        } elseif (strlen($password) < 8) {
            $error = Msg::get('password_short', $lang);
        } elseif (strlen($password) > 72) { // bcrypt only uses the first 72 bytes
            $error = Msg::get('password_long', $lang);
        } elseif (!hash_equals($password, $confirm)) {
            $error = Msg::get('password_mismatch', $lang);
        } elseif ($resets->consume($tokenHash, password_hash($password, PASSWORD_BCRYPT))) {
            $state = 'done';
        } else {
            $state = 'invalid';
            $error = Msg::get('token_invalid', $lang);
        }
    }

    $csrfToken = $csrf->token();
} catch (Throwable $exception) {
    error_log('[SANAD reset-password] ' . $exception->getMessage());
    $state = 'invalid';
    $error = Msg::get('server_error', $lang);
    $csrfToken = '';
}

$langQuery = '?lang=' . $lang;
$title = $state === 'invalid' ? $ui['invalid_title'] : ($state === 'done' ? $ui['done_title'] : $ui['title']);
?>
<!doctype html>
<html lang="<?= $h($lang) ?>" dir="<?= $h($dir) ?>">
<head>
  <script>(() => { const t = localStorage.getItem('sanad_theme') || 'light'; if(t === 'dark'){ document.documentElement.classList.add('dark'); document.documentElement.setAttribute('data-theme', 'dark'); document.addEventListener('DOMContentLoaded', () => document.body.classList.add('dark')); } })();</script>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#f6f8f4">
  <title><?= $h($title) ?> | Sanad Hospital</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&family=Noto+Sans+Arabic:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/theme.css">
  <link rel="stylesheet" href="css/auth.css">
</head>
<body data-auth-page="reset-password">
<header class="auth-topbar">
  <a class="auth-brand" href="index.html<?= $h($langQuery) ?>">
    <span class="brand-mark"><svg viewBox="0 0 32 32" fill="none"><path d="M23.8 7.7c-2-2-5.8-2.5-9.2-.6-2.6 1.5-3.6 4.2-2.1 6.2 1.2 1.7 4.1 2.1 6.6 2.7 3.1.7 4.6 2.3 4 4.4-.8 2.9-5.2 4.4-9 3.1-2-.7-3.4-2-4.2-3.6" stroke="currentColor" stroke-width="2.7" stroke-linecap="round"/><path d="M16 8.5v7m-3.5-3.5h7" stroke="#b8ead6" stroke-width="2.2" stroke-linecap="round"/></svg></span>
    <span><?= $h($ui['brand']) ?><small><?= $h($ui['brand_sub']) ?></small></span>
  </a>
</header>
<main class="auth-layout">
  <aside class="auth-visual">
    <a class="auth-back" href="index.html<?= $h($langQuery) ?>"><span class="icon-directional" aria-hidden="true"><?= $lang === 'ar' ? '→' : '←' ?></span><?= $h($ui['back']) ?></a>
    <div class="auth-visual-copy"><h2><?= $ui['visual_title'] ?></h2><p><?= $h($ui['visual_body']) ?></p></div>
    <div class="auth-visual-foot"><span class="live-dot"></span><?= $h($ui['support']) ?></div>
  </aside>
  <section class="auth-panel">
    <div class="auth-kicker"><?= $h($ui['kicker']) ?></div>
    <h1><?= $h($title) ?></h1>

<?php if ($state === 'done'): ?>
    <div class="auth-form">
      <div class="auth-feedback"><div class="status-message" role="status"><?= $h(Msg::get('reset_done', $lang)) ?></div></div>
      <div class="auth-field full"><a class="auth-submit" style="display:flex;align-items:center;justify-content:center;text-decoration:none" href="login.html<?= $h($langQuery) ?>"><?= $h($ui['login']) ?></a></div>
    </div>

<?php elseif ($state === 'invalid'): ?>
    <div class="auth-form">
      <div class="auth-feedback"><div class="status-message" role="alert"><?= $h($error) ?></div></div>
      <div class="auth-field full"><a class="auth-submit" style="display:flex;align-items:center;justify-content:center;text-decoration:none" href="forgot-password.html<?= $h($langQuery) ?>"><?= $h($ui['request_new']) ?></a></div>
    </div>
    <div class="auth-switch"><a href="login.html<?= $h($langQuery) ?>"><?= $h($ui['back_login']) ?></a></div>

<?php else: ?>
    <p class="auth-intro"><?= $h($ui['intro']) ?></p>
    <form class="auth-form" id="resetForm" method="post" action="reset-password.php" novalidate>
      <input type="hidden" name="token" value="<?= $h($rawToken) ?>">
      <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
      <input type="hidden" name="lang" value="<?= $h($lang) ?>">
      <div class="auth-field full">
        <label for="newPassword"><?= $h($ui['password']) ?></label>
        <div class="password-control">
          <input class="auth-input" id="newPassword" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
          <button class="password-toggle" type="button" data-target="newPassword" aria-label="<?= $h($ui['show']) ?>" title="<?= $h($ui['show']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg></button>
        </div>
        <span class="auth-hint"><?= $h($ui['hint']) ?></span>
      </div>
      <div class="auth-field full">
        <label for="confirmPassword"><?= $h($ui['confirm']) ?></label>
        <div class="password-control">
          <input class="auth-input" id="confirmPassword" name="confirm_password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
          <button class="password-toggle" type="button" data-target="confirmPassword" aria-label="<?= $h($ui['show']) ?>" title="<?= $h($ui['show']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg></button>
        </div>
      </div>
      <div class="auth-field full"><button class="auth-submit" type="submit"><?= $h($ui['submit']) ?></button></div>
      <div class="auth-feedback" id="authFeedback" aria-live="polite"><?php if ($error !== ''): ?><div class="status-message" role="alert"><?= $h($error) ?></div><?php endif; ?></div>
    </form>
    <div class="auth-switch"><a href="login.html<?= $h($langQuery) ?>"><?= $h($ui['back_login']) ?></a></div>
    <script>
    (() => {
      const messages = <?= json_encode([
          'short' => Msg::get('password_short', $lang),
          'mismatch' => Msg::get('password_mismatch', $lang),
          'show' => $ui['show'],
          'hide' => $ui['hide'],
      ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
      const form = document.getElementById('resetForm');
      const feedback = document.getElementById('authFeedback');
      const show = text => {
        const notice = document.createElement('div');
        notice.className = 'status-message';
        notice.setAttribute('role', 'alert');
        notice.textContent = text;
        feedback.replaceChildren(notice);
      };
      document.querySelectorAll('.password-toggle').forEach(button => button.addEventListener('click', () => {
        const field = document.getElementById(button.dataset.target);
        const reveal = field.type === 'password';
        field.type = reveal ? 'text' : 'password';
        const label = reveal ? messages.hide : messages.show;
        button.title = label;
        button.setAttribute('aria-label', label);
      }));
      // Friendly client-side checks; the server repeats every one of them.
      form.addEventListener('submit', event => {
        const a = form.password.value;
        const b = form.confirm_password.value;
        if (a.length < 8) { event.preventDefault(); show(messages.short); return; }
        if (a !== b) { event.preventDefault(); show(messages.mismatch); }
      });
    })();
    </script>
<?php endif; ?>
  </section>
</main>
</body>
</html>
