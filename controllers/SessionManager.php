<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use RuntimeException;
use Sanad\Models\User;

/** Wraps PHP session handling so it can be replaced by a mock in tests. */
class SessionManager
{
    public function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => !empty($_SERVER['HTTPS']),
            ]);
            session_start();
        }
    }

    /** Stores the authenticated user in the session. */
    public function loginUser(User $user): void
    {
        $this->start();
        session_regenerate_id(true); // prevents session fixation

        $_SESSION['user_id'] = $user->userId;
        $_SESSION['full_name'] = $user->fullName;
        $_SESSION['role'] = $user->role->value;
    }

    /** Clears the authenticated session and expires its browser cookie. */
    public function logout(): void
    {
        $this->start();
        $cookie = session_get_cookie_params();
        $_SESSION = [];

        $cookieCleared = true;
        if (ini_get('session.use_cookies')) {
            $cookieCleared = setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $cookie['path'],
                'domain' => $cookie['domain'],
                'secure' => $cookie['secure'],
                'httponly' => $cookie['httponly'],
                'samesite' => $cookie['samesite'] ?? 'Lax',
            ]);
        }

        if (!session_destroy()) {
            throw new RuntimeException('Could not destroy the PHP session.');
        }
        if (!$cookieCleared) {
            throw new RuntimeException('Could not clear the PHP session cookie.');
        }
    }
}
