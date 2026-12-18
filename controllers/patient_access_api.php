<?php

declare(strict_types=1);

/**
 * HTTP entry point for the Patient Access Manager dashboard (JSON, read-only).
 *   GET ?action=init|overview|records|visits|assigned_doctors|admissions|analytics
 * Same conventions as hr_manager_api.php / admin_dashboard_api.php.
 */

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\PatientAccessFactory;
use Sanad\Controllers\SessionManager;
use Sanad\Models\DashboardException;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $controller = PatientAccessFactory::controller(
        new SessionManager(),
        Database::getInstance()->getConnection()
    );
    $body = ['success' => true] + $controller->handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $_GET
    );
} catch (DashboardException $exception) {
    http_response_code($exception->getCode());
    $body = ['success' => false, 'message' => $exception->getMessage()];
} catch (Throwable $exception) {
    error_log('[SANAD patient access] ' . $exception->getMessage());
    http_response_code(500);
    $body = ['success' => false, 'message' => 'Server error.'];
}

echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
