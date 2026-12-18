<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;

interface ChatContextStrategyInterface
{
    public function buildContext(?int $userId, PDO $pdo): string;
}
