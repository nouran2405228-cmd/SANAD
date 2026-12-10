<?php

declare(strict_types=1);

namespace Sanad\Controllers;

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
}
