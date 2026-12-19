<?php

declare(strict_types=1);

namespace Sanad\Tests;

use PDO ;
use PHPUnit\Framework\TestCase;
use Sanad\Config\Database;
use Sanad\Models\DashboardException;
use Sanad\Models\DoctorDashboardRepository;
use Sanad\Models\NurseDashboardRepository;

/**
 * Doctor + nurse dashboard data tests against the real `sanad_hospital` database.
 * Rows created here are removed in tearDown.
 */
final class DoctorDashboardTest extends TestCase
{
    private PDO $pdo;
    private DoctorDashboardRepository $repository;
    /** @var list<int> */
    private array $createdPrescriptions = [];
    /** @var array{id:int,status:string,patient:int}|null */
    private ?array $touchedAppointment = null;
    private ?string $savedLastVisit = null;

    protected function setUp(): void
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->repository = new DoctorDashboardRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdPrescriptions as $id) {
            $this->pdo->prepare('DELETE FROM prescription_items WHERE prescription_id = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM prescriptions WHERE prescription_id = ?')->execute([$id]);
        }
        if ($this->touchedAppointment !== null) {
            $this->pdo->prepare('UPDATE appointments SET status = ? WHERE appointment_id = ?')
                ->execute([$this->touchedAppointment['status'], $this->touchedAppointment['id']]);
            $this->pdo->prepare('UPDATE patient_medical_records SET last_visit = ? WHERE user_id = ?')
                ->execute([$this->savedLastVisit, $this->touchedAppointment['patient']]);
        }
    }

    /** @return list<int> */
    private function doctorIds(): array
    {
        return array_map('intval', $this->pdo->query("SELECT user_id FROM doctors WHERE status = 'ACTIVE' ORDER BY user_id")->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testEveryPatientHasACompleteProfile(): void
    {
        $incomplete = $this->pdo->query("SELECT u.full_name FROM patients p JOIN users u ON u.user_id = p.user_id
            LEFT JOIN patient_medical_records r ON r.user_id = p.user_id
            WHERE p.date_of_birth IS NULL OR p.sex IS NULL OR p.blood_type IS NULL OR u.phone_number IS NULL
               OR r.user_id IS NULL OR r.allergies IS NULL OR r.conditions_text IS NULL")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame([], $incomplete, 'Patients with missing age / sex / blood type / phone / record: ' . implode(', ', $incomplete));
    }

    public function testEveryDoctorHasPatientsAndAppointmentsInAllThreeMonths(): void
    {
        foreach ($this->doctorIds() as $doctor) {
            $stats = $this->repository->monthlyStats($doctor);
            $this->assertCount(3, $stats['months']);
            foreach ($stats['progress'] as $index => $progress) {
                $this->assertGreaterThan(0, $progress['total'], "doctor {$doctor} has no appointments in {$stats['months'][$index]}");
            }
            $this->assertNotEmpty($this->repository->patientRecords($doctor), "doctor {$doctor} has no patients");
        }
    }

    public function testMonthsAreNotCopiesOfEachOther(): void
    {
        foreach ($this->doctorIds() as $doctor) {
            $patients = [];
            foreach ([0, 1, 2] as $back) {
                $month = (new \DateTimeImmutable('first day of this month'))->modify("-{$back} month")->format('Y-m');
                $q = $this->pdo->prepare("SELECT patient_id FROM appointments WHERE doctor_id = ? AND DATE_FORMAT(appointment_date, '%Y-%m') = ? ORDER BY patient_id");
                $q->execute([$doctor, $month]);
                $patients[$back] = array_values(array_unique($q->fetchAll(PDO::FETCH_COLUMN)));
            }
            $this->assertNotSame($patients[0], $patients[1], "doctor {$doctor}: current month and previous month have identical patients");
            $this->assertNotSame($patients[1], $patients[2], "doctor {$doctor}: the two previous months have identical patients");
        }
    }

    public function testDoctorStatisticsAreInternallyConsistent(): void
    {
        foreach ($this->doctorIds() as $doctor) {
            $stats = $this->repository->monthlyStats($doctor);
            foreach ($stats['months'] as $i => $month) {
                $this->assertLessThanOrEqual($stats['progress'][$i]['total'], $stats['progress'][$i]['completed']);
                $this->assertSame($stats['progress'][$i]['total'], array_sum($stats['weekdayLoad'][$i]), "weekday load of {$doctor} {$month}");
                $this->assertSame($stats['progress'][$i]['total'], array_sum($stats['visitTypes'][$i]));
                $this->assertSame($stats['progress'][$i]['total'], array_sum($stats['outcomes'][$i]) - $this->cancelled($doctor, $month));
                $this->assertGreaterThanOrEqual(0.0, $stats['cancellationRates'][$i]);
                $this->assertLessThanOrEqual(100.0, $stats['followUpRates'][$i]);
            }
        }
    }

    public function testFeesAreConsultationPriceTimesCompletedVisits(): void
    {
        $doctor = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = 'doctor@sanad.com'")->fetchColumn();
        $price = (float) $this->pdo->query("SELECT consultation_price FROM doctors WHERE user_id = {$doctor}")->fetchColumn();
        $this->assertGreaterThan(0.0, $price, 'Dr. Lina Hassan must have a consultation price');
        $stats = $this->repository->monthlyStats($doctor);
        foreach ($stats['progress'] as $i => $progress) {
            $this->assertSame((int) round($progress['completed'] * $price), $stats['fees'][$i]);
        }
    }

    public function testNurseStatisticsFollowTheAssignedDoctors(): void
    {
        $nurse = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = 'nurse@sanad.com'")->fetchColumn();
        $repository = new NurseDashboardRepository($this->pdo);
        $doctors = $repository->doctors($nurse);
        $stats = $repository->snapshot($doctors)['stats'];
        $this->assertCount(3, $stats['dailyProgress']);
        foreach ($stats['dailyProgress'] as $i => $perDoctor) {
            $this->assertCount(count($doctors), $perDoctor);
            // The nurse's per-doctor load adds up to the sum of the doctors' own monthly totals.
            $expected = 0;
            foreach ($doctors as $doctorId) {
                $expected += $this->repository->monthlyStats($doctorId)['progress'][$i]['total'];
            }
            $this->assertSame($expected, array_sum($stats['doctorLoads'][$i]));
        }
    }

    public function testCompletingAVisitUpdatesTheLastVisitAndPrescriptionsAreLinkedToTheVisit(): void
    {
        $doctor = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = 'doctor@sanad.com'")->fetchColumn();
        $row = $this->pdo->query("SELECT appointment_id, patient_id, status FROM appointments
            WHERE doctor_id = {$doctor} AND appointment_date = CURDATE() AND status = 'SCHEDULED' ORDER BY appointment_time LIMIT 1")->fetch();
        if (!$row) {
            $this->markTestSkipped('No scheduled appointment today for the demo doctor.');
        }
        $patient = (int) $row['patient_id'];
        $this->touchedAppointment = ['id' => (int) $row['appointment_id'], 'status' => $row['status'], 'patient' => $patient];
        $this->savedLastVisit = $this->pdo->query("SELECT last_visit FROM patient_medical_records WHERE user_id = {$patient}")->fetchColumn() ?: null;

        $this->repository->updateStatus($doctor, (int) $row['appointment_id'], 'COMPLETED');
        $lastVisit = $this->pdo->query("SELECT last_visit FROM patient_medical_records WHERE user_id = {$patient}")->fetchColumn();
        $this->assertSame((string) $this->pdo->query('SELECT CURDATE()')->fetchColumn(), (string) $lastVisit);

        $id = $this->repository->createPrescription($doctor, $patient, [[
            'medication' => 'Test drug', 'dosage' => '1 mg', 'frequency' => 'once', 'duration' => '1 day', 'instructions' => '',
        ]], 'Test diagnosis');
        $this->createdPrescriptions[] = $id;
        $saved = $this->pdo->query("SELECT appointment_id, diagnosis FROM prescriptions WHERE prescription_id = {$id}")->fetch();
        $this->assertNotNull($saved['appointment_id']);
        $this->assertSame('Test diagnosis', $saved['diagnosis']);
    }

    public function testDoctorSeesTheVitalsNursesRecordedForOwnPatientsOnly(): void
    {
        $doctor = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = 'doctor@sanad.com'")->fetchColumn();
        $nurse = (int) $this->pdo->query('SELECT user_id FROM nurses LIMIT 1')->fetchColumn();
        $own = (int) $this->pdo->query("SELECT patient_id FROM appointments WHERE doctor_id = {$doctor} LIMIT 1")->fetchColumn();
        $stranger = (int) $this->pdo->query("SELECT p.user_id FROM patients p WHERE NOT EXISTS
            (SELECT 1 FROM appointments a WHERE a.patient_id = p.user_id AND a.doctor_id = {$doctor}) LIMIT 1")->fetchColumn();
        $this->assertGreaterThan(0, $own);
        $this->assertGreaterThan(0, $stranger);

        $insert = $this->pdo->prepare("INSERT INTO patient_vitals (patient_id, vital_type, reading, recorded_by, recorded_at)
            VALUES (?, 'hr', '{\"hr\":71}', ?, UTC_TIMESTAMP())");
        $insert->execute([$own, $nurse]);
        $ownId = (int) $this->pdo->lastInsertId();
        $insert->execute([$stranger, $nurse]);
        $strangerId = (int) $this->pdo->lastInsertId();
        try {
            $ids = array_map('intval', array_column($this->repository->patientVitals($doctor), 'id'));
            $this->assertContains($ownId, $ids);
            $this->assertNotContains($strangerId, $ids);
        } finally {
            $this->pdo->exec("DELETE FROM patient_vitals WHERE vital_id IN ({$ownId}, {$strangerId})");
        }
    }

    public function testADoctorCannotTouchAnotherDoctorsPatient(): void
    {
        $doctor = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = 'doctor@sanad.com'")->fetchColumn();
        $stranger = (int) $this->pdo->query("SELECT p.user_id FROM patients p WHERE NOT EXISTS
            (SELECT 1 FROM appointments a WHERE a.patient_id = p.user_id AND a.doctor_id = {$doctor}) LIMIT 1")->fetchColumn();
        $this->assertGreaterThan(0, $stranger);
        $this->expectException(DashboardException::class);
        $this->repository->createPrescription($doctor, $stranger, [[
            'medication' => 'x', 'dosage' => 'x', 'frequency' => 'x', 'duration' => 'x', 'instructions' => '',
        ]]);
    }

    private function cancelled(int $doctor, string $month): int
    {
        $q = $this->pdo->prepare("SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND status = 'CANCELLED' AND DATE_FORMAT(appointment_date, '%Y-%m') = ?");
        $q->execute([$doctor, $month]);
        return (int) $q->fetchColumn();
    }
}
