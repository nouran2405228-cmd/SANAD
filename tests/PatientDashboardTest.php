<?php

declare(strict_types=1);

namespace Sanad\Tests;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\PatientDashboardController;
use Sanad\Controllers\SessionManager;
use Sanad\Models\DashboardException;
use Sanad\Models\MenuRepository;
use Sanad\Models\PatientBookingValidator;
use Sanad\Models\PatientDashboardRepository;

/** SessionManager that does not touch PHP's real session (CLI has no headers to send). */
final class NullSession extends SessionManager
{
    public function start(): void
    {
    }
}

/**
 * Patient dashboard tests: validation (no database), repository (real `sanad_hospital`
 * database, every row created here is removed in tearDown) and the controller.
 */
final class PatientDashboardTest extends TestCase
{
    private PDO $pdo;
    private PatientDashboardRepository $repository;
    private PatientBookingValidator $validator;
    private int $patientId;
    private int $otherPatientId;
    private int $doctorId;

    protected function setUp(): void
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->repository = new PatientDashboardRepository($this->pdo);
        // Fixed clock: Wednesday 9 Dec 2026, 12:00.
        $this->validator = new PatientBookingValidator(new DateTimeImmutable('2026-12-09 12:00:00'));
        $this->patientId = $this->createPatient();
        $this->otherPatientId = $this->createPatient();
        $this->doctorId = (int) $this->pdo->query(
            "SELECT d.user_id FROM doctors d JOIN doctor_profiles p ON p.user_id = d.user_id ORDER BY d.user_id LIMIT 1"
        )->fetchColumn();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        // appointments, bookings, reviews, prescriptions cascade from users.
        $this->pdo->exec("DELETE FROM users WHERE email LIKE 'phpunit\\_patient\\_%@example.test'");
        $_SESSION = [];
    }

    private function createPatient(): int
    {
        $tag = bin2hex(random_bytes(5));
        $this->pdo->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES ('PHPUnit Patient', ?, 'x', 'PATIENT')")
            ->execute(["phpunit_patient_{$tag}@example.test"]);
        $id = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO patients (user_id, medical_record_number) VALUES (?, ?)')->execute([$id, "MRN-PHPUNIT-{$tag}"]);
        return $id;
    }

    private function appointmentInput(array $override = []): array
    {
        return array_merge(['doctor_id' => '5', 'month' => '12', 'day' => '20', 'time' => '09:00', 'reason' => 'Checkup'], $override);
    }

    private function assertRejected(callable $action, int $status): void
    {
        try {
            $action();
        } catch (DashboardException $e) {
            $this->assertSame($status, $e->getCode(), $e->getMessage());
            return;
        }
        $this->fail("Expected a DashboardException with status {$status}.");
    }

    /* ------------------------- validator (no database) ------------------------- */

    public function testValidAppointmentIsNormalised(): void
    {
        $result = $this->validator->appointment($this->appointmentInput(['reason' => '  Headache  ']));
        $this->assertSame(['doctor_id' => 5, 'date' => '2026-12-20', 'time' => '09:00', 'reason' => 'Headache'], $result);
    }

    public function testPastDayRollsToNextYear(): void
    {
        $this->assertSame('2027-10-18', $this->validator->appointment($this->appointmentInput(['month' => '10', 'day' => '18']))['date']);
        // Today at 09:00 is already over at 12:00, so it moves to next year; 14:00 is still today.
        $this->assertSame('2027-12-09', $this->validator->appointment($this->appointmentInput(['month' => '12', 'day' => '9']))['date']);
        $this->assertSame('2026-12-09', $this->validator->appointment($this->appointmentInput(['month' => '12', 'day' => '9', 'time' => '14:00']))['date']);
    }

    public function testFebruary29UsesTheNextLeapYear(): void
    {
        $this->assertSame('2028-02-29', $this->validator->appointment($this->appointmentInput(['month' => '2', 'day' => '29']))['date']);
    }

    public function testImpossibleDatesAreRejected(): void
    {
        foreach ([['4', '31'], ['2', '30'], ['13', '1'], ['0', '5'], ['x', '5'], ['', '']] as [$month, $day]) {
            $this->assertRejected(fn () => $this->validator->appointment($this->appointmentInput(['month' => $month, 'day' => $day])), 422);
        }
    }

    public function testAppointmentFieldsAreValidated(): void
    {
        $bad = [
            ['doctor_id' => 'abc'], ['doctor_id' => '0'], ['doctor_id' => ''],
            ['time' => '08:30'], ['time' => ''],            // 08:30 is a service slot, not an appointment slot
            ['reason' => ''], ['reason' => '   '], ['reason' => str_repeat('a', 141)],
        ];
        foreach ($bad as $override) {
            $this->assertRejected(fn () => $this->validator->appointment($this->appointmentInput($override)), 422);
        }
        $this->assertSame(140, mb_strlen($this->validator->appointment($this->appointmentInput(['reason' => str_repeat('ا', 140)]))['reason']));
    }

    public function testServiceValidation(): void
    {
        $ok = $this->validator->service(['service_code' => 'cbc', 'month' => '12', 'day' => '20', 'time' => '08:30', 'notes' => '']);
        $this->assertSame(['service_code' => 'cbc', 'date' => '2026-12-20', 'time' => '08:30', 'notes' => null], $ok);
        $this->assertSame('Fasting', $this->validator->service(['service_code' => 'cbc', 'month' => '12', 'day' => '20', 'time' => '15:00', 'notes' => 'Fasting'])['notes']);

        foreach ([['service_code' => ''], ['service_code' => "x'; DROP"], ['time' => '09:00'], ['notes' => str_repeat('n', 141)]] as $override) {
            $input = array_merge(['service_code' => 'cbc', 'month' => '12', 'day' => '20', 'time' => '08:30', 'notes' => ''], $override);
            $this->assertRejected(fn () => $this->validator->service($input), 422);
        }
    }

    public function testReviewValidation(): void
    {
        $ok = $this->validator->review(['kind' => 'service', 'ref_id' => '7', 'rating' => '4', 'feedback' => ' Great ']);
        $this->assertSame(['kind' => 'service', 'ref_id' => 7, 'rating' => 4, 'feedback' => 'Great'], $ok);

        foreach ([['rating' => '0'], ['rating' => '6'], ['rating' => 'x'], ['rating' => ''], ['kind' => 'nurse'],
                  ['ref_id' => '-1'], ['feedback' => ''], ['feedback' => str_repeat('a', 601)]] as $override) {
            $input = array_merge(['kind' => 'appointment', 'ref_id' => '1', 'rating' => '5', 'feedback' => 'ok'], $override);
            $this->assertRejected(fn () => $this->validator->review($input), 422);
        }
    }

    /* ------------------------------ repository ------------------------------ */

    public function testBookAppointmentSavesAndBlocksDoubleBooking(): void
    {
        $booking = ['doctor_id' => $this->doctorId, 'date' => '2031-05-05', 'time' => '09:00', 'reason' => 'Checkup'];
        $id = $this->repository->bookAppointment($this->patientId, $booking);

        $row = $this->pdo->query("SELECT * FROM appointment_requests WHERE request_id = {$id}")->fetch();
        $this->assertSame('PENDING', $row['status']);
        $this->assertSame('09:00:00', $row['requested_time']);

        // Same doctor + slot, different patient.
        $this->assertRejected(fn () => $this->repository->bookAppointment($this->otherPatientId, $booking), 409);
        // A doctor id that does not exist.
        $this->assertRejected(fn () => $this->repository->bookAppointment($this->patientId, ['doctor_id' => 999999] + $booking), 404);

        // A rejected slot becomes free again.
        $this->pdo->exec("UPDATE appointment_requests SET status = 'REJECTED' WHERE request_id = {$id}");
        $this->assertGreaterThan($id, $this->repository->bookAppointment($this->otherPatientId, $booking));
    }

    public function testAccountsThatAreNotDoctorsCannotBeBooked(): void
    {
        $this->assertRejected(fn () => $this->repository->bookAppointment(
            $this->patientId, ['doctor_id' => $this->otherPatientId, 'date' => '2031-05-05', 'time' => '09:00', 'reason' => 'x']
        ), 404);
    }

    public function testBookServiceStoresTheServiceNameAndBlocksDuplicates(): void
    {
        $booking = ['service_code' => 'cbc', 'date' => '2031-05-05', 'time' => '08:30', 'notes' => 'Fasting'];
        $id = $this->repository->bookService($this->patientId, $booking);
        $row = $this->pdo->query("SELECT * FROM service_bookings WHERE booking_id = {$id}")->fetch();
        $this->assertSame('Complete blood count', $row['service_name_en']);
        $this->assertSame('Fasting', $row['notes']);

        $this->assertRejected(fn () => $this->repository->bookService($this->patientId, $booking), 409);
        $this->assertRejected(fn () => $this->repository->bookService($this->patientId, ['service_code' => 'nope'] + $booking), 404);
        // Another patient may book the same service and time.
        $this->assertGreaterThan($id, $this->repository->bookService($this->otherPatientId, $booking));
    }

    public function testHistoryListsOnlyCompletedItemsNewestFirstAndReviewsUpdateInPlace(): void
    {
        $upcoming = $this->repository->bookAppointment($this->patientId, ['doctor_id' => $this->doctorId, 'date' => '2031-05-05', 'time' => '09:00', 'reason' => 'Later']);
        $done = $this->repository->bookAppointment($this->patientId, ['doctor_id' => $this->doctorId, 'date' => '2031-05-06', 'time' => '09:00', 'reason' => 'Review me']);
        // The nurse approves both requests, which creates the real appointments.
        $nurse = new \Sanad\Models\NurseDashboardRepository($this->pdo);
        $nurseId = (int) $this->pdo->query('SELECT user_id FROM nurses LIMIT 1')->fetchColumn();
        foreach ([&$upcoming, &$done] as &$ref) {
            $nurse->decideRequest($nurseId, $ref, [$this->doctorId], 'approve', null, null);
            $ref = (int) $this->pdo->query("SELECT appointment_id FROM appointment_requests WHERE request_id = {$ref}")->fetchColumn();
        }
        unset($ref);
        $service = $this->repository->bookService($this->patientId, ['service_code' => 'cbc', 'date' => '2031-05-07', 'time' => '08:30', 'notes' => null]);
        $this->pdo->exec("UPDATE appointments SET status = 'COMPLETED', visit_summary = 'All good' WHERE appointment_id = {$done}");
        $this->pdo->exec("UPDATE service_bookings SET status = 'COMPLETED', result_text = 'Normal' WHERE booking_id = {$service}");

        $history = $this->repository->history($this->patientId);
        $this->assertCount(2, $history);
        $this->assertSame(['service', 'appointment'], array_column($history, 'kind'));
        $this->assertSame('All good', $history[1]['result']);
        $this->assertNull($history[1]['rating']);

        $review = ['kind' => 'appointment', 'ref_id' => $done, 'rating' => 4, 'feedback' => 'Good'];
        $this->repository->saveReview($this->patientId, $review);
        $this->repository->saveReview($this->patientId, ['rating' => 2, 'feedback' => 'Changed my mind'] + $review);
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM patient_reviews WHERE appointment_id = {$done}")->fetchColumn());
        $saved = $this->repository->history($this->patientId)[1];
        $this->assertSame([2, 'Changed my mind'], [(int) $saved['rating'], $saved['feedback']]);

        $this->repository->saveReview($this->patientId, ['kind' => 'service', 'ref_id' => $service, 'rating' => 5, 'feedback' => 'Fast']);

        // Not completed, someone else's, or missing -> refused.
        $this->assertRejected(fn () => $this->repository->saveReview($this->patientId, ['ref_id' => $upcoming] + $review), 404);
        $this->assertRejected(fn () => $this->repository->saveReview($this->otherPatientId, $review), 404);
        $this->assertRejected(fn () => $this->repository->saveReview($this->patientId, ['ref_id' => 999999] + $review), 404);
    }

    public function testPrescriptionsAreOnlyThePatientsOwnNewestFirst(): void
    {
        $insert = function (int $patient, string $created, string $drug): void {
            $this->pdo->prepare('INSERT INTO prescriptions (doctor_id, patient_id, diagnosis, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$this->doctorId, $patient, 'Dx', $created]);
            $this->pdo->prepare("INSERT INTO prescription_items (prescription_id, medication, dosage, frequency, duration) VALUES (?, ?, '5 mg', 'daily', '5 days')")
                ->execute([(int) $this->pdo->lastInsertId(), $drug]);
        };
        $insert($this->patientId, '2030-01-01 10:00:00', 'Old');
        $insert($this->patientId, '2031-01-01 10:00:00', 'New');
        $insert($this->otherPatientId, '2032-01-01 10:00:00', 'NotMine');

        $this->assertSame(['New', 'Old'], array_column($this->repository->prescriptions($this->patientId), 'medication'));
    }

    public function testDemoPatientStillHasEverythingTheOldPageShowed(): void
    {
        $demo = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = 'patient@sanad.com'")->fetchColumn();
        $this->assertGreaterThan(0, $demo, 'Seed data / patient_dashboard_tables.sql is not imported.');

        $prescriptions = array_map(
            static fn (array $r): array => [$r['doctor'], substr($r['created_at'], 0, 10), $r['diagnosis'], $r['medication'], trim($r['dosage'] . ' ' . $r['frequency'])],
            $this->repository->prescriptions($demo)
        );
        $this->assertSame([
            ['Dr. Lina Hassan', '2026-10-18', 'Migraine', 'Sumatriptan', '50 mg as needed'],
            ['Dr. Salma Fathy', '2026-10-09', 'Vitamin D deficiency', 'Cholecalciferol', '2,000 IU once daily'],
            ['Dr. Omar Farouk', '2026-09-22', 'Seasonal allergy', 'Cetirizine', '10 mg once daily'],
        ], $prescriptions);

        $history = array_map(
            static fn (array $r): array => [$r['kind'], $r['event_date'], $r['title'], $r['result']],
            $this->repository->history($demo)
        );
        $this->assertSame([
            ['appointment', '2026-10-18', 'Dr. Lina Hassan', 'Migraine follow-up; symptoms improved'],
            ['service', '2026-10-09', 'Vitamin D test', 'Vitamin D level: 24 ng/mL'],
            ['appointment', '2026-09-22', 'Dr. Omar Farouk', 'Seasonal allergy review; treatment plan updated'],
            ['service', '2026-09-12', 'Complete blood count', 'Results within expected reference ranges'],
        ], $history);

        $menu = (new MenuRepository($this->pdo))->activeForRole('PATIENT');
        $this->assertSame(['appointments', 'services', 'my-requests', 'prescriptions', 'history'], array_column($menu, 'section_key'));
    }

    public function testEverySeededPatientHasTheirOwnRecords(): void
    {
        $emails = ['mariam.hassan', 'youssef.adel', 'nadia.farouk', 'omar.nabil'];
        foreach ($emails as $name) {
            $id = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = '{$name}@patients.sanad.com'")->fetchColumn();
            $this->assertGreaterThan(0, $id, $name);
            $this->assertNotEmpty($this->repository->prescriptions($id), "{$name} has no prescriptions - import database/sample_patient_records.sql");
            $this->assertNotEmpty($this->repository->history($id), "{$name} has no history - import database/sample_patient_records.sql");
        }
        // Records stay private: Mariam sees only her own prescriptions, newest first.
        $mariam = (int) $this->pdo->query("SELECT user_id FROM users WHERE email = 'mariam.hassan@patients.sanad.com'")->fetchColumn();
        $this->assertSame(['Ferrous sulfate', 'Sumatriptan'], array_column($this->repository->prescriptions($mariam), 'medication'));
    }

    /* ------------------------------- controller ------------------------------- */

    private function controller(): PatientDashboardController
    {
        $session = new NullSession();
        return new PatientDashboardController(
            $this->repository, new MenuRepository($this->pdo), $this->validator, $session, new CsrfGuard($session)
        );
    }

    private function signIn(int $id, string $role = 'PATIENT'): void
    {
        $_SESSION = ['user_id' => $id, 'role' => $role];
    }

    public function testAnonymousAndWrongRoleAreRefused(): void
    {
        $this->assertRejected(fn () => $this->controller()->handle('GET', ['action' => 'menu'], []), 401);
        $this->signIn($this->doctorId, 'DOCTOR');
        $this->assertRejected(fn () => $this->controller()->handle('GET', ['action' => 'menu'], []), 403);
        $this->signIn(PHP_INT_MAX);   // role says PATIENT but no such account
        $this->assertRejected(fn () => $this->controller()->handle('GET', ['action' => 'menu'], []), 403);
    }

    public function testReadActions(): void
    {
        $this->signIn($this->patientId);
        $controller = $this->controller();
        $this->assertCount(5, $controller->handle('GET', ['action' => 'menu'], [])['menu']);
        $this->assertSame('PHPUnit Patient', $controller->handle('GET', ['action' => 'profile'], [])['profile']['full_name']);
        $this->assertSame([], $controller->handle('GET', ['action' => 'prescriptions'], [])['prescriptions']);
        $this->assertSame([], $controller->handle('GET', ['action' => 'history'], [])['history']);
        $this->assertRejected(fn () => $controller->handle('GET', ['action' => 'nope'], []), 404);
        $this->assertRejected(fn () => $controller->handle('DELETE', [], []), 405);
    }

    public function testWritesNeedAValidCsrfTokenAndValidInput(): void
    {
        $this->signIn($this->patientId);
        $controller = $this->controller();
        $post = ['action' => 'book_appointment', 'doctor_id' => (string) $this->doctorId, 'month' => '12', 'day' => '20', 'time' => '10:30', 'reason' => 'Checkup'];

        $this->assertRejected(fn () => $controller->handle('POST', [], $post), 419);
        $this->assertRejected(fn () => $controller->handle('POST', [], $post + ['csrf_token' => 'forged']), 419);

        $token = $controller->handle('GET', ['action' => 'csrf'], [])['csrf_token'];
        $post['csrf_token'] = $token;
        $result = $controller->handle('POST', [], $post);
        $this->assertGreaterThan(0, $result['request_id']);
        $this->assertRejected(fn () => $controller->handle('POST', [], ['reason' => ''] + $post), 422);
        $this->assertRejected(fn () => $controller->handle('POST', [], ['action' => 'nope', 'csrf_token' => $token]), 404);
    }
}
