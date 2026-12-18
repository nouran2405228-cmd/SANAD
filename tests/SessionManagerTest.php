<?php

declare(strict_types=1);

namespace Sanad\Tests;

use PHPUnit\Framework\TestCase;
use Sanad\Controllers\SessionManager;

final class SessionManagerTest extends TestCase
{
    public function testLogoutDestroysSessionAndClearsSessionData(): void
    {
        $originalName = session_name();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        try {
            session_name('SANAD_TEST_SESSION');
            $session = new SessionManager();
            $session->start();
            $_SESSION = ['user_id' => 42, 'role' => 'ADMIN'];

            $session->logout();

            $this->assertSame(PHP_SESSION_NONE, session_status());
            $this->assertSame([], $_SESSION);
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_abort();
            }
            session_name($originalName);
        }
    }
}
