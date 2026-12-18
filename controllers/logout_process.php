<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Controllers\{CsrfGuard, SessionManager};

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    $session = new SessionManager();
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!(new CsrfGuard($session))->isValid($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
        exit;
    }

    $session->logout();
    $status = 200;
    $body = ['success' => true];
} catch (Throwable $exception) {
    error_log('[SANAD logout] ' . $exception->getMessage());
    $status = 500;
    $body = ['success' => false, 'message' => 'Could not log out. Please try again.'];
}

http_response_code($status);
echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
