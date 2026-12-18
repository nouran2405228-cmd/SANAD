<?php

declare(strict_types=1);

namespace Sanad\Models;

use DateTimeImmutable;

/**
 * Immutable value object: the calendar months shown by the analytics cards,
 * newest first (the same order as the month selector in analytics.js).
 */
final class ReportingPeriod
{
    /** @param non-empty-list<DateTimeImmutable> $monthStarts */
    private function __construct(private readonly array $monthStarts)
    {
    }

    public static function lastMonths(int $count = 3, ?DateTimeImmutable $today = null): self
    {
        $current = ($today ?? new DateTimeImmutable())->modify('first day of this month');
        $monthStarts = [];
        for ($back = 0; $back < max(1, $count); $back++) {
            $monthStarts[] = $current->modify("-{$back} month");
        }

        return new self($monthStarts);
    }

    /** @return list<string> "YYYY-MM", newest first */
    public function months(): array
    {
        return array_map(static fn (DateTimeImmutable $start): string => $start->format('Y-m'), $this->monthStarts);
    }

    /** Oldest month, "YYYY-MM". */
    public function firstMonth(): string
    {
        return $this->monthStarts[count($this->monthStarts) - 1]->format('Y-m');
    }

    /** Newest month, "YYYY-MM". */
    public function lastMonth(): string
    {
        return $this->monthStarts[0]->format('Y-m');
    }
}
