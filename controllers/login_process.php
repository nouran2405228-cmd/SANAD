<?php

declare(strict_types=1);

/**
 * HTTP entry point for the login form (JSON).
 *   GET  ?action=csrf -> returns a CSRF token for the session
 *   POST              -> checks the credentials against the database
 */

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\LoginController;
use Sanad\Controllers\SessionManager;
use Sanad\Models\SignUpMessages;
use Sanad\Models\UserRepository;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $session = new SessionManager();
    $csrf = new CsrfGuard($session);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['action'] ?? '') === 'csrf') {
        echo json_encode(['csrf_token' => $csrf->token()]);
        exit;
    }

    $repository = new UserRepository(Database::getInstance()->getConnection());
    $result = (new LoginController($repository, $session, $csrf))->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_POST);
} catch (Throwable $exception) {
    error_log('[SANAD login] ' . $exception->getMessage());
    $lang = ($_POST['lang'] ?? 'en') === 'ar' ? 'ar' : 'en';
    $result = [
        'status' => 500,
        'body' => ['success' => false, 'code' => 'error', 'message' => SignUpMessages::get('server_error', $lang)],
    ];
}

http_response_code($result['status']);
echo json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
