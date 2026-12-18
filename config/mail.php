<?php

declare(strict_types=1);

/**
 * Mail + password-reset settings.
 * Supply the SMTP password through SANAD_MAIL_PASS; never store it in this file.
 */
$env = static fn (string $key, string $default): string => getenv($key) !== false ? (string) getenv($key) : $default;

return [
    'smtp' => [
        'host' => 'smtp.gmail.com',
        'port' => 587,                                            // STARTTLS
        'username' => $env('SANAD_MAIL_USER', 'dinakhaled366@gmail.com'),
        'password' => $env('SANAD_MAIL_PASS', ''),
        'from_name' => 'Sanad Hospital',
        'debug' => 0, // set to 2 to write the full SMTP conversation to the Apache error log
    ],
    'reset' => [
        'link_base' => 'http://localhost/sanad_hospital/views/reset-password.php',
        'ttl_minutes' => 60,
        'cooldown_seconds' => 60, // minimum gap between two reset e-mails for the same address
    ],
];