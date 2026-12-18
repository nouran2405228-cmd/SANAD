<?php

declare(strict_types=1);

namespace Sanad\Models;

interface ChatHistoryStoreInterface
{
    /** @return list<array{role:string,content:string}> */
    public function recentTurns(int $userId, int $limit = 12): array;

    public function saveTurn(int $userId, string $userMessage, string $assistantMessage): void;
}
