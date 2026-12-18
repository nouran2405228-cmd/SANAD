<?php

declare(strict_types=1);

/**
 * HTTP entry point for the HR Manager dashboard (JSON).
 *   GET  ?action=init|overview|analytics|staff_requests|staff|staff_member|doctors|nurses|departments|menu|csrf
 *   POST action=approve_staff_request|reject_staff_request|create_staff|update_staff|
 *               toggle_staff_active|delete_staff|create_doctor|update_doctor|delete_doctor|
 *               create_nurse|update_nurse|delete_nurse|create_department  (+ csrf_token)
 * Same conventions as admin_dashboard_api.php / doctor_dashboard_api.php.
 */

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\HrManagerDashboardController;
use Sanad\Controllers\HrManagerRoleGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Models\DashboardException;
use Sanad\Models\HrManagerRepository;
use Sanad\Models\HrManagerService;
use Sanad\Models\HrManagerValidator;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $session = new SessionManager();
    $repository = new HrManagerRepository(Database::getInstance()->getConnection());
    $controller = new HrManagerDashboardController(
        new HrManagerService($repository, new HrManagerValidator()),
        new HrManagerRoleGuard($session, $repository),
        new CsrfGuard($session)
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
    error_log('[SANAD hr manager] ' . $exception->getMessage());
    http_response_code(500);
    $body = ['success' => false, 'message' => 'Server error.'];
}

echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
