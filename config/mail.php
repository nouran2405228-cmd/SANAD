<?php

declare(strict_types=1);

/**
 * Mail + password-reset settings.
 *
 * >>> FILL IN THE TWO PLACEHOLDERS BELOW <<<
 *   username  : your full Gmail address
 *   password  : a 16-character Google *App Password* (NOT your normal Gmail password).
 *               Create one at https://myaccount.google.com/apppasswords
 *               (2-Step Verification must be ON). Spaces are ignored, so you may
 *               paste it exactly as Google shows it ("abcd efgh ijkl mnop").
 *
 * Both can also be supplied as environment variables (SANAD_MAIL_USER / SANAD_MAIL_PASS)
 * so the secret never has to live in this file.
 */
$env = static fn (string $key, string $default): string => getenv($key) !== false ? (string) getenv($key) : $default;

return [
    'smtp' => [
        'host' => 'smtp.gmail.com',
        'port' => 587,                                            // STARTTLS
        'username' => $env('SANAD_MAIL_USER', 'dinakhaled366@gmail.com'),
        'password' => $env('SANAD_MAIL_PASS', 'dpnj fulx aglb urcr'),
        'from_name' => 'Sanad Hospital',
        'debug' => 0, // set to 2 to write the full SMTP conversation to the Apache error log
    ],
    'reset' => [
        'link_base' => 'http://localhost/SANAD_MVC_frontend/views/reset-password.php',
        'ttl_minutes' => 60,
        'cooldown_seconds' => 60, // minimum gap between two reset e-mails for the same address
    ],
];