<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;

final class LimitedRoleContextStrategy implements ChatContextStrategyInterface
{
    public function buildContext(?int $userId, PDO $pdo): string
    {
        return (new GuestContextStrategy())->buildContext(null, $pdo)
            . "\nRole-specific database records are not connected for Nurse and Admin accounts yet.";
    }
}
