<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\{CsrfGuard, NurseDashboardController, SessionManager};
use Sanad\Models\{DashboardException, NurseDashboardRepository, NurseDashboardValidator};

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $db = Database::getInstance()->getConnection();
    $session = new SessionManager();
    $controller = new NurseDashboardController(
        new NurseDashboardRepository($db), new NurseDashboardValidator(), $session, new CsrfGuard($session)
    );
    $body = ['success' => true] + $controller->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_POST);
} catch (DashboardException $e) {
    http_response_code($e->getCode());
    $body = ['success' => false, 'message' => $e->getMessage()];
} catch (Throwable $e) {
    error_log('[SANAD nurse] ' . $e->getMessage());
    http_response_code(500);
    $body = ['success' => false, 'message' => 'Server error.'];
}
echo json_encode($body, JSON_UNESCAPED_UNICODE);
