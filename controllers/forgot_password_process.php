<?php

declare(strict_types=1);

/**
 * HTTP entry point for the "Forgot password" form (JSON).
 *   GET  ?action=csrf -> returns a CSRF token for the session
 *   POST              -> email, csrf_token, lang
 *                        verifies CSRF, looks the email up in `users`, stores a SHA-256
 *                        hashed 1-hour token in `password_resets` and e-mails the reset link.
 *
 * Whether or not the address is registered, the response is the same generic
 * message, so the form cannot be used to discover which e-mails have accounts.
 * Real problems (SMTP not configured, SMTP error) go to the Apache error log.
 */

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\PasswordResetMailer;
use Sanad\Controllers\SessionManager;
use Sanad\Models\PasswordResetMessages as Msg;
use Sanad\Models\PasswordResetRepository;
use Sanad\Models\UserRepository;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

/** @param array<string, mixed> $body */
function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$lang = ($_POST['lang'] ?? 'en') === 'ar' ? 'ar' : 'en';

try {
    $session = new SessionManager();
    $csrf = new CsrfGuard($session);

    if ($method === 'GET' && ($_GET['action'] ?? '') === 'csrf') {
        respond(200, ['csrf_token' => $csrf->token()]);
    }

    if ($method !== 'POST') {
        respond(405, ['success' => false, 'message' => Msg::get('method_not_allowed', $lang)]);
    }

    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;
    if (!$csrf->isValid($token)) {
        respond(403, ['success' => false, 'message' => Msg::get('csrf_invalid', $lang)]);
    }

    $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
    if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        respond(422, ['success' => false, 'message' => Msg::get('email_invalid', $lang)]);
    }

    $config = require dirname(__DIR__) . '/config/mail.php';
    $pdo = Database::getInstance()->getConnection(); // Singleton
    $users = new UserRepository($pdo);
    $resets = new PasswordResetRepository($pdo);

    $resets->purgeExpired();

    if ($users->emailExists($email) && !$resets->requestedRecently($email, (int) $config['reset']['cooldown_seconds'])) {
        $mailer = new PasswordResetMailer($config['smtp']);

        if (!$mailer->isConfigured()) {
            error_log('[SANAD forgot-password] Gmail address / App Password are still placeholders in config/mail.php');
        } else {
            $rawToken = bin2hex(random_bytes(32)); // 64 hex chars, only this goes into the e-mail
            $resets->replaceToken($email, hash('sha256', $rawToken), (int) $config['reset']['ttl_minutes']);

            $link = $config['reset']['link_base'] . '?token=' . $rawToken . ($lang === 'ar' ? '&lang=ar' : '');

            try {
                $name = $pdo->prepare('SELECT full_name FROM users WHERE email = :email LIMIT 1');
                $name->execute(['email' => $email]);
                $mailer->sendResetLink($email, (string) ($name->fetchColumn() ?: ''), $link, $lang);
            } catch (Throwable $mailError) {
                error_log('[SANAD forgot-password] mail failed: ' . $mailError->getMessage());
                $resets->deleteForEmail($email); // do not leave a token nobody received
            }
        }
    }

    respond(200, ['success' => true, 'message' => Msg::get('request_sent', $lang)]);
} catch (Throwable $exception) {
    error_log('[SANAD forgot-password] ' . $exception->getMessage());
    respond(500, ['success' => false, 'message' => Msg::get('server_error', $lang)]);
}
