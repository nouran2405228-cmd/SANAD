<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\{CsrfGuard, ProfileController, SessionManager};
use Sanad\Models\{DashboardException, ProfileRepository, UserRepository};

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $db = Database::getInstance()->getConnection();
    $session = new SessionManager();
    $controller = new ProfileController(
        new ProfileRepository($db),
        new UserRepository($db),
        $session,
        new CsrfGuard($session)
    );
    $body = ['success' => true] + $controller->handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $_GET,
        $_POST,
        $_FILES
    );
} catch (DashboardException $exception) {
    http_response_code($exception->getCode());
    $body = ['success' => false, 'message' => $exception->getMessage()];
} catch (Throwable $exception) {
    error_log('[SANAD profile] ' . $exception->getMessage());
    http_response_code(500);
    $body = ['success' => false, 'message' => 'Server error.'];
}

echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
