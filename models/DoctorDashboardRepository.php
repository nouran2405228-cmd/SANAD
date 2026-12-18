<?php
declare(strict_types=1);
namespace Sanad\Models;

use PDO;
use Throwable;

final class DoctorDashboardRepository
{
    public function __construct(private readonly PDO $db) {}

    private function rows(string $sql, array $params = []): array
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q->fetchAll();
    }

    public function profile(int $doctorId): ?array
    {
        return $this->rows("SELECT u.full_name, u.email, d.title, d.years_experience, dp.full_name_ar,
              dp.title_ar, dp.image_url, dep.name AS department
            FROM doctors d JOIN users u ON u.user_id = d.user_id
            JOIN departments dep ON dep.department_id = d.department_id
            LEFT JOIN doctor_profiles dp ON dp.user_id = d.user_id
            WHERE d.user_id = ? AND u.role = 'DOCTOR' AND d.status = 'ACTIVE'
              AND u.account_status = 'ACTIVE' AND u.approval_status = 'approved'", [$doctorId])[0] ?? null;
    }

    public function appointments(int $doctorId): array
    {
        return $this->rows("SELECT a.appointment_id, a.patient_id, p.medical_record_number AS mrn, u.full_name,
              a.appointment_date, TIME_FORMAT(a.appointment_time, '%H:%i') AS time, a.reason, a.status,
              a.appointment_date = CURDATE() AS is_today, a.appointment_date >= CURDATE() AS is_upcoming
            FROM appointments a JOIN patients p ON p.user_id = a.patient_id
            JOIN users u ON u.user_id = p.user_id
            WHERE a.doctor_id = ? ORDER BY a.appointment_date, a.appointment_time", [$doctorId]);
    }

    /** Only patients who have an appointment with this doctor. */
    public function patientRecords(int $doctorId): array
    {
        $patients = $this->rows('SELECT p.user_id AS patient_id, p.medical_record_number AS mrn, u.full_name,
              TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) AS age, p.sex, p.blood_type,
              r.allergies, r.conditions_text, r.medications, r.last_visit
            FROM patients p JOIN users u ON u.user_id = p.user_id
            LEFT JOIN patient_medical_records r ON r.user_id = p.user_id
            WHERE EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = p.user_id AND a.doctor_id = ?)
            ORDER BY u.full_name', [$doctorId]);
        $items = $this->rows('SELECT pr.patient_id, i.medication, i.dosage, i.frequency, i.duration, i.instructions
            FROM prescriptions pr JOIN prescription_items i ON i.prescription_id = pr.prescription_id
            WHERE pr.doctor_id = ? ORDER BY pr.created_at, i.item_id', [$doctorId]);
        foreach ($patients as &$patient) {
            $patientId = (int) $patient['patient_id'];
            $patient['prescriptions'] = array_values(array_filter(
                $items, static fn(array $i): bool => (int) $i['patient_id'] === $patientId
            ));
        }
        return $patients;
    }

    /**
     * Vitals the nurses recorded (table `patient_vitals`) for this doctor's own patients, newest first.
     * `recordedAt` is UTC in ISO-8601, as the dashboard script expects.
     */
    public function patientVitals(int $doctorId): array
    {
        return $this->rows("SELECT v.vital_id AS id, p.medical_record_number AS mrn, v.vital_type AS type, v.reading,
              DATE_FORMAT(v.recorded_at, '%Y-%m-%dT%H:%i:%sZ') AS recordedAt, u.full_name AS recorder
            FROM patient_vitals v
            JOIN patients p ON p.user_id = v.patient_id
            LEFT JOIN users u ON u.user_id = v.recorded_by
            WHERE EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = v.patient_id AND a.doctor_id = ?)
            ORDER BY v.recorded_at DESC, v.vital_id DESC", [$doctorId]);
    }

    public function nurses(): array
    {
        return $this->rows("SELECT n.user_id AS nurse_id, u.full_name FROM nurses n
            JOIN users u ON u.user_id = n.user_id
            WHERE u.account_status = 'ACTIVE' AND u.approval_status = 'approved' ORDER BY u.full_name");
    }

    public function updateStatus(int $doctorId, int $appointmentId, string $status): void
    {
        $appointment = $this->rows('SELECT patient_id, appointment_date FROM appointments WHERE appointment_id = ? AND doctor_id = ?',
            [$appointmentId, $doctorId])[0] ?? null;
        if ($appointment === null) {
            throw new DashboardException('Appointment not found.', 404);
        }
        $this->db->beginTransaction();
        try {
            $this->rows('UPDATE appointments SET status = ? WHERE appointment_id = ? AND doctor_id = ?',
                [$status, $appointmentId, $doctorId]);
            // A completed visit becomes the patient's "last visit" (shown on the doctor's chart and the patient's record).
            $this->rows('INSERT INTO patient_medical_records (user_id, last_visit)
                SELECT ?, MAX(appointment_date) FROM appointments WHERE patient_id = ? AND status = \'COMPLETED\'
                ON DUPLICATE KEY UPDATE last_visit = VALUES(last_visit)', [$appointment['patient_id'], $appointment['patient_id']]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Statistics for the doctor's own appointments, for the current month and the two before it
     * (index 0 = current month). Everything is calculated from the `appointments` table.
     *
     * total          = appointments booked in the month (cancelled ones excluded)
     * fees           = consultation price x completed visits
     * cancellation   = cancelled / all appointments of the month
     * follow-up      = visits of patients this doctor had already seen before / total
     *
     * @return array<string,mixed>
     */
    public function monthlyStats(int $doctorId): array
    {
        $today = new \DateTimeImmutable((string) $this->rows('SELECT CURDATE() AS d')[0]['d']);
        $months = [];
        for ($i = 0; $i < 3; $i++) {
            $months[] = $today->modify('first day of this month')->modify("-{$i} month")->format('Y-m');
        }
        $price = (float) ($this->rows('SELECT consultation_price FROM doctors WHERE user_id = ?', [$doctorId])[0]['consultation_price'] ?? 0);
        $rows = $this->rows("SELECT DATE_FORMAT(a.appointment_date, '%Y-%m') AS month, a.appointment_date AS day, a.status,
              EXISTS (SELECT 1 FROM appointments b WHERE b.doctor_id = a.doctor_id AND b.patient_id = a.patient_id
                      AND b.appointment_date < a.appointment_date AND b.status <> 'CANCELLED') AS is_follow_up
            FROM appointments a
            WHERE a.doctor_id = ? AND a.appointment_date >= ? AND a.appointment_date < ?",
            [$doctorId, $months[2] . '-01', $today->modify('first day of next month')->format('Y-m-d')]);

        $weekdayOrder = [6, 0, 1, 2, 3, 4]; // Saturday .. Thursday (PHP "w": 0 = Sunday)
        $stats = ['months' => $months, 'progress' => [], 'fees' => [], 'cancellationRates' => [], 'followUpRates' => [],
            'weekdayLoad' => [], 'visitTypes' => [], 'outcomes' => []];
        foreach ($months as $month) {
            $all = array_values(array_filter($rows, static fn(array $r): bool => $r['month'] === $month));
            $booked = array_values(array_filter($all, static fn(array $r): bool => $r['status'] !== 'CANCELLED'));
            $completed = count(array_filter($booked, static fn(array $r): bool => $r['status'] === 'COMPLETED'));
            $cancelled = count($all) - count($booked);
            $postponed = count(array_filter($booked, static fn(array $r): bool => $r['status'] === 'POSTPONED'));
            $followUps = count(array_filter($booked, static fn(array $r): bool => (int) $r['is_follow_up'] === 1));
            $load = array_fill(0, 6, 0);
            foreach ($booked as $r) {
                $slot = array_search((int) (new \DateTimeImmutable($r['day']))->format('w'), $weekdayOrder, true);
                if ($slot !== false) {
                    $load[$slot]++;
                }
            }
            $stats['progress'][] = ['completed' => $completed, 'total' => count($booked)];
            $stats['fees'][] = (int) round($completed * $price);
            $stats['cancellationRates'][] = $all ? round($cancelled / count($all) * 100, 1) : 0.0;
            $stats['followUpRates'][] = $booked ? round($followUps / count($booked) * 100, 1) : 0.0;
            $stats['weekdayLoad'][] = $load;
            $stats['visitTypes'][] = [count($booked) - $followUps, $followUps];
            $stats['outcomes'][] = [$completed, count($booked) - $completed - $postponed, $postponed + $cancelled];
        }
        return $stats;
    }

    private function assertOwnPatient(int $doctorId, int $patientId): void
    {
        if (!$this->rows('SELECT 1 FROM appointments WHERE doctor_id = ? AND patient_id = ? LIMIT 1', [$doctorId, $patientId])) {
            throw new DashboardException('This patient is not assigned to you.', 403);
        }
    }

    /** @param list<array<string,string>> $items validated by the controller */
    public function createPrescription(int $doctorId, int $patientId, array $items, ?string $diagnosis = null): int
    {
        $this->assertOwnPatient($doctorId, $patientId);
        // Attach the prescription to this doctor's most recent visit with the patient (today or earlier).
        $visit = $this->rows("SELECT appointment_id FROM appointments WHERE doctor_id = ? AND patient_id = ?
            AND appointment_date <= CURDATE() AND status <> 'CANCELLED'
            ORDER BY appointment_date DESC, appointment_time DESC LIMIT 1", [$doctorId, $patientId])[0]['appointment_id'] ?? null;
        $this->db->beginTransaction();
        try {
            $this->rows('INSERT INTO prescriptions (doctor_id, patient_id, appointment_id, diagnosis) VALUES (?, ?, ?, ?)',
                [$doctorId, $patientId, $visit, $diagnosis]);
            $id = (int) $this->db->lastInsertId();
            foreach ($items as $i) {
                $this->rows('INSERT INTO prescription_items
                    (prescription_id, medication, dosage, frequency, duration, instructions) VALUES (?, ?, ?, ?, ?, ?)',
                    [$id, $i['medication'], $i['dosage'], $i['frequency'], $i['duration'], $i['instructions']]);
            }
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Allergies, conditions and medications of one of this doctor's own patients. last_visit is left as it is. */
    public function saveMedicalRecord(int $doctorId, int $patientId, ?string $allergies, ?string $conditions, ?string $medications): void
    {
        $this->assertOwnPatient($doctorId, $patientId);
        $this->rows('INSERT INTO patient_medical_records (user_id, allergies, conditions_text, medications) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE allergies = VALUES(allergies), conditions_text = VALUES(conditions_text), medications = VALUES(medications)',
            [$patientId, $allergies, $conditions, $medications]);
    }

    public function assignTask(int $doctorId, int $nurseId, int $patientId, string $description): int
    {
        $this->assertOwnPatient($doctorId, $patientId);
        $validNurseIds = array_map('intval', array_column($this->nurses(), 'nurse_id'));
        if (!in_array($nurseId, $validNurseIds, true)) {
            throw new DashboardException('Nurse not found.', 404);
        }
        $this->rows('INSERT INTO nurse_tasks (doctor_id, nurse_id, patient_id, description) VALUES (?, ?, ?, ?)',
            [$doctorId, $nurseId, $patientId, $description]);
        return (int) $this->db->lastInsertId();
    }
}