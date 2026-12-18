<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Models\UserRepository;

$csrfToken = (new CsrfGuard(new SessionManager()))->token();
header('Cache-Control: no-store');

// Departments for the Doctor sign-up dropdown (departments table)
try {
    $departments = (new UserRepository(Database::getInstance()->getConnection()))->listActiveDepartments();
} catch (Throwable $exception) {
    error_log('[SANAD signup] departments: ' . $exception->getMessage());
    $departments = [];
}
$departmentsJson = json_encode(
    $departments,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
);
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
  <script>(() => { const t = localStorage.getItem('sanad_theme') || 'light'; if(t === 'dark'){ document.documentElement.classList.add('dark'); document.documentElement.setAttribute('data-theme', 'dark'); } })();</script>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
  <script type="application/json" id="departmentsData"><?= $departmentsJson ?></script>
  <meta name="theme-color" content="#f6f8f4">
  <title>Create Your Account | Sanad</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&family=Noto+Sans+Arabic:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/theme.css">
  <link rel="stylesheet" href="css/auth.css">
  <link rel="stylesheet" href="css/chatbot.css">
  <script src="../models/translations.js"></script>
  <script src="language.js"></script>
  <script src="../controllers/auth.js" defer></script>
  <script src="signup-bridge.js" defer></script>
</head>
<body data-auth-page="signup"><div id="authRoot"></div><script src="site-ui.js"></script></body>
</html>
