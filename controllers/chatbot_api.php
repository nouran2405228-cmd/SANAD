<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\{ChatbotController, CsrfGuard, SessionManager};
use Sanad\Models\{ChatContextFactory, ChatHistoryRepository, DashboardException, FallbackLLMProvider, GeminiAdapter, GroqAdapter};

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$configuredErrorLog = ini_get('error_log');
if (is_string($configuredErrorLog)
    && trim($configuredErrorLog) !== ''
    && !is_dir(dirname($configuredErrorLog))
    && ini_set('error_log', '') !== false
) {
    error_log('[SANAD chatbot] Configured PHP error_log directory is unavailable; using the SAPI error logger.');
}

try {
    $pdo = Database::getInstance()->getConnection();
    $session = new SessionManager();
    $controller = new ChatbotController(
        $pdo,
        new ChatHistoryRepository($pdo),
        new ChatContextFactory(),
        new FallbackLLMProvider(new GroqAdapter(), new GeminiAdapter()),
        $session,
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
    error_log('[SANAD chatbot] ' . $exception->getMessage());
    http_response_code(500);
    $body = ['success' => false, 'message' => 'Server error.'];
}

echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
