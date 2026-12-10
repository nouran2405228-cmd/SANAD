<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;
use Throwable;

/**
 * SQL for the `password_resets` table (id, email, token_hash, expires_at, created_at).
 * Only the SHA-256 hash of a token is ever stored. All time comparisons use the
 * database clock (NOW()) so PHP/MySQL timezone differences cannot break expiry.
 */
class PasswordResetRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** True when a reset e-mail was already requested for this address within $seconds. */
    public function requestedRecently(string $email, int $seconds): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM password_resets
              WHERE email = :email AND created_at > DATE_SUB(NOW(), INTERVAL :seconds SECOND)
              LIMIT 1'
        );
        $statement->bindValue('email', $email);
        $statement->bindValue('seconds', $seconds, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    /** Replaces any older token for the address with a new one that expires in $ttlMinutes. */
    public function replaceToken(string $email, string $tokenHash, int $ttlMinutes): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM password_resets WHERE email = :email')
                ->execute(['email' => $email]);

            $insert = $this->pdo->prepare(
                'INSERT INTO password_resets (email, token_hash, expires_at, created_at)
                 VALUES (:email, :hash, DATE_ADD(NOW(), INTERVAL :minutes MINUTE), NOW())'
            );
            $insert->bindValue('email', $email);
            $insert->bindValue('hash', $tokenHash);
            $insert->bindValue('minutes', $ttlMinutes, PDO::PARAM_INT);
            $insert->execute();

            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function deleteForEmail(string $email): void
    {
        $this->pdo->prepare('DELETE FROM password_resets WHERE email = :email')
            ->execute(['email' => $email]);
    }

    /** True when the hash belongs to a token that has not expired yet. */
    public function isValid(string $tokenHash): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM password_resets WHERE token_hash = :hash AND expires_at > NOW() LIMIT 1'
        );
        $statement->execute(['hash' => $tokenHash]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Atomically: re-check the token, update users.password_hash, delete the token
     * (and any other token for that address). Returns false if the token is invalid/expired.
     */
    public function consume(string $tokenHash, string $newPasswordHash): bool
    {
        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare(
                'SELECT email FROM password_resets
                  WHERE token_hash = :hash AND expires_at > NOW()
                  LIMIT 1 FOR UPDATE'
            );
            $select->execute(['hash' => $tokenHash]);
            $email = $select->fetchColumn();

            if ($email === false) {
                $this->pdo->rollBack();

                return false;
            }

            $this->pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE email = :email')
                ->execute(['password_hash' => $newPasswordHash, 'email' => $email]);

            $this->pdo->prepare('DELETE FROM password_resets WHERE email = :email')
                ->execute(['email' => $email]);

            $this->pdo->commit();

            return true;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** Housekeeping: removes tokens that have already expired. */
    public function purgeExpired(): void
    {
        $this->pdo->exec('DELETE FROM password_resets WHERE expires_at <= NOW()');
    }
}
