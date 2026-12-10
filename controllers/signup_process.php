<?php

declare(strict_types=1);

/**
 * HTTP entry point for the sign-up form (POST only, JSON response).
 * Kept deliberately thin: it wires the objects together and delegates to
 * SignUpController.
 */

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Controllers\SignUpController;
use Sanad\Models\SignUpMessages;
use Sanad\Models\SignUpValidator;
use Sanad\Models\UserFactory;
use Sanad\Models\UserRepository;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $pdo = Database::getInstance()->getConnection(); // Singleton
    $repository = new UserRepository($pdo);
    $session = new SessionManager();

    $controller = new SignUpController(
        new SignUpValidator($repository),
        new UserFactory($pdo, $repository), // Factory
        $session,
        new CsrfGuard($session)
    );

    $result = $controller->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_POST);
} catch (Throwable $exception) {
    error_log('[SANAD signup] ' . $exception->getMessage());
    $lang = ($_POST['lang'] ?? 'en') === 'ar' ? 'ar' : 'en';
    $result = [
        'status' => 500,
        'body' => [
            'success' => false,
            'message' => SignUpMessages::get('server_error', $lang),
            'errors' => [],
        ],
    ];
}

http_response_code($result['status']);
echo json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
