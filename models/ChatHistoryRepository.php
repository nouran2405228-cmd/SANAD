<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;
use Throwable;

final class ChatHistoryRepository implements ChatHistoryStoreInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array{role:string,content:string}> */
    public function recentTurns(int $userId, int $limit = 12): array
    {
        if ($userId < 1) {
            throw new DashboardException('Invalid account.', 401);
        }

        $limit = max(2, min($limit, 20));
        $statement = $this->pdo->prepare(
            'SELECT role, content FROM (
                SELECT id, role, content, created_at
                  FROM chat_messages
                 WHERE user_id = ?
                 ORDER BY created_at DESC, id DESC
                 LIMIT ' . $limit . '
            ) recent_messages ORDER BY created_at, id'
        );
        $statement->execute([$userId]);

        return array_map(static fn (array $row): array => [
            'role' => (string) $row['role'],
            'content' => mb_substr((string) $row['content'], 0, 3000, 'UTF-8'),
        ], $statement->fetchAll());
    }

    public function saveTurn(int $userId, string $userMessage, string $assistantMessage): void
    {
        if ($userId < 1) {
            throw new DashboardException('Invalid account.', 401);
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO chat_messages (user_id, role, content) VALUES (?, ?, ?)'
            );
            $statement->execute([$userId, 'user', $userMessage]);
            $statement->execute([$userId, 'assistant', $assistantMessage]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
