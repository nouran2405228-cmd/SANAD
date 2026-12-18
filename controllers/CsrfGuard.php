<?php

declare(strict_types=1);

namespace Sanad\Controllers;

/** Generates and verifies the per-session CSRF token. */
class CsrfGuard
{
    private const KEY = 'csrf_token';

    public function __construct(private readonly SessionManager $session)
    {
    }

    public function token(): string
    {
        $this->session->start();

        if (empty($_SESSION[self::KEY]) || !is_string($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::KEY];
    }

    public function isValid(?string $submitted): bool
    {
        $this->session->start();
        $expected = $_SESSION[self::KEY] ?? null;

        return is_string($expected) && $submitted !== null && hash_equals($expected, $submitted);
    }
}
