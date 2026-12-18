<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;
use Throwable;

final class ProfileRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{full_name:string, phone_number:string, image_url:?string}|null */
    public function find(int $userId, string $role): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT u.full_name, u.phone_number,
                    CASE WHEN u.role = 'DOCTOR' THEN dp.image_url ELSE NULL END AS image_url
               FROM users u
          LEFT JOIN doctor_profiles dp ON dp.user_id = u.user_id
              WHERE u.user_id = :user_id
                AND u.role = :role
                AND u.account_status = 'ACTIVE'
                AND (u.role = 'PATIENT' OR u.approval_status = 'approved')
                AND (
                    (u.role = 'PATIENT' AND EXISTS (
                        SELECT 1 FROM patients p WHERE p.user_id = u.user_id
                    ))
                    OR (u.role = 'DOCTOR' AND EXISTS (
                        SELECT 1 FROM doctors d
                         WHERE d.user_id = u.user_id AND d.status = 'ACTIVE'
                    ))
                    OR (u.role = 'NURSE' AND EXISTS (
                        SELECT 1 FROM nurses n
                         WHERE n.user_id = u.user_id AND n.status = 'ACTIVE'
                    ))
                    OR (u.role = 'ADMIN' AND EXISTS (
                        SELECT 1 FROM admins a WHERE a.user_id = u.user_id
                    ))
                )
              LIMIT 1"
        );
        $statement->execute(['user_id' => $userId, 'role' => $role]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'full_name' => (string) $row['full_name'],
            'phone_number' => (string) ($row['phone_number'] ?? ''),
            'image_url' => $row['image_url'] === null ? null : (string) $row['image_url'],
        ];
    }

    public function save(int $userId, string $fullName, string $phoneNumber, ?string $imageUrl): void
    {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare(
                'UPDATE users
                    SET full_name = :full_name, phone_number = :phone_number
                  WHERE user_id = :user_id'
            );
            $statement->execute([
                'full_name' => $fullName,
                'phone_number' => $phoneNumber,
                'user_id' => $userId,
            ]);

            if ($imageUrl !== null) {
                $statement = $this->pdo->prepare(
                    'INSERT INTO doctor_profiles (user_id, image_url)
                     VALUES (:user_id, :image_url)
                     ON DUPLICATE KEY UPDATE image_url = VALUES(image_url)'
                );
                $statement->execute(['user_id' => $userId, 'image_url' => $imageUrl]);
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
