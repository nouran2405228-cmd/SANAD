<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Sanad\Models\{DashboardException, NurseDashboardValidator, VitalReading};

final class NurseDashboardTest extends TestCase
{
    public function testValidReadingsAreAccepted(): void
    {
        $this->assertSame(['blood' => 'O-'], VitalReading::make('blood')->validate(['blood' => 'O-']));
        $this->assertSame(['systolic' => 120, 'diastolic' => 80], VitalReading::make('bp')->validate(['systolic' => '120', 'diastolic' => '80']));
    }

    public function testInvalidBloodTypeIsRejected(): void
    {
        $this->expectException(DashboardException::class);
        VitalReading::make('blood')->validate(['blood' => 'C+']);
    }

    public function testPastDateIsRejected(): void
    {
        $this->expectException(DashboardException::class);
        (new NurseDashboardValidator())->futureDate('2000-01-01');
    }
}
