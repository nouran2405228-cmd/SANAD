<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\AdminDashboardController;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Models\AdminDashboardRepository;
use Sanad\Models\AdminDashboardValidator;
use Sanad\Models\DashboardException;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $db = Database::getInstance()->getConnection();
    $session = new SessionManager();
    $controller = new AdminDashboardController(
        new AdminDashboardRepository($db),
        $session,
        new CsrfGuard($session),
        new AdminDashboardValidator()
    );
    $body = ['success' => true] + $controller->handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $_GET,
        $_POST
    );
} catch (DashboardException $exception) {
    http_response_code($exception->getCode());
    $body = ['success' => false, 'message' => $exception->getMessage()];
} catch (Throwable $exception) {
    error_log('[SANAD admin dashboard] ' . $exception->getMessage());
    http_response_code(500);
    $body = ['success' => false, 'message' => 'Server error.'];
}

echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
