<?php
declare(strict_types=1);
namespace Sanad\Models;

use PDO;
use Throwable;

/** All SQL used by the nurse dashboard. */
final class NurseDashboardRepository
{
    public function __construct(private readonly PDO $db) {}

    private function rows(string $sql, array $params = []): array
    {
        $query = $this->db->prepare($sql);
        $query->execute($params);
        return $query->fetchAll();
    }

    public function profile(int $nurseId): ?array
    {
        return $this->rows("SELECT u.full_name FROM nurses n JOIN users u ON u.user_id = n.user_id
            WHERE n.user_id = ? AND n.status = 'ACTIVE' AND u.account_status = 'ACTIVE' AND u.approval_status = 'approved'", [$nurseId])[0] ?? null;
    }

    /** Menu tree built from the self-referencing parent_id column. */
    public function menu(): array
    {
        $items = $this->rows("SELECT menu_id, parent_id, section_key, label_en, label_ar FROM dashboard_menus
            WHERE role = 'NURSE' AND is_active = 1 ORDER BY sort_order, menu_id");
        $branch = static function (?int $parent) use (&$branch, $items): array {
            $nodes = [];
            foreach ($items as $item) {
                if (($item['parent_id'] === null ? null : (int) $item['parent_id']) === $parent) {
                    $nodes[] = $item + ['children' => $branch((int) $item['menu_id'])];
                }
            }
            return $nodes;
        };
        return $branch(null);
    }

    /** @return array<string,int> label => id. Every nurse covers every approved doctor. */
    public function doctors(): array
    {
        $doctors = [];
        foreach ($this->rows("SELECT u.user_id, u.full_name FROM doctors d JOIN users u ON u.user_id = d.user_id
            WHERE u.account_status = 'ACTIVE' AND u.approval_status = 'approved' ORDER BY u.full_name, u.user_id") as $row) {
            $name = $row['full_name'];
            // Two doctors may share a name; neither may disappear from the list.
            $doctors[isset($doctors[$name]) ? "$name #{$row['user_id']}" : $name] = (int) $row['user_id'];
        }
        return $doctors;
    }

    private function in(array $ids): string
    {
        return implode(',', array_map('intval', $ids)) ?: '0';
    }

    public function snapshot(array $doctors): array
    {
        $in = $this->in($doctors);
        $labels = array_flip($doctors);
        $named = static fn(array $rows): array => array_map(
            static fn(array $r): array => ['doctor' => $labels[(int) $r['doctor']]] + $r, $rows);
        return [
            'appointments' => $named($this->rows("SELECT CAST(a.appointment_id AS CHAR) id, p.full_name patient, a.doctor_id doctor, a.appointment_date date,
                TIME_FORMAT(a.appointment_time,'%H:%i') time, IF(a.status='CONFIRMED','scheduled',LOWER(a.status)) status
                FROM appointments a JOIN users p ON p.user_id = a.patient_id WHERE a.doctor_id IN ($in)")),
            'requests' => $named($this->rows("SELECT CAST(q.request_id AS CHAR) id, p.full_name patient, q.doctor_id doctor, q.requested_date date,
                TIME_FORMAT(q.requested_time,'%H:%i') time, LOWER(q.status) status
                FROM appointment_requests q JOIN users p ON p.user_id = q.patient_id WHERE q.doctor_id IN ($in)")),
            // Lab tests and services have no doctor; SCHEDULED means the nurse approved it.
            'serviceRequests' => $this->rows("SELECT CAST(b.booking_id AS CHAR) id, p.full_name patient, b.service_name_en service,
                b.service_name_ar service_ar, b.booking_date date, TIME_FORMAT(b.booking_time,'%H:%i') time,
                IF(b.status='SCHEDULED','approved',LOWER(b.status)) status
                FROM service_bookings b JOIN users p ON p.user_id = b.patient_id
                WHERE b.status IN ('PENDING','RESCHEDULED','SCHEDULED','REJECTED') ORDER BY b.booking_id DESC"),
            'patients' => $this->rows("SELECT p.user_id patient_id, COALESCE(r.display_code, p.medical_record_number) code,
                p.medical_record_number mrn, u.full_name name, p.blood_type
                FROM patients p JOIN users u ON u.user_id = p.user_id LEFT JOIN nurse_patient_roster r ON r.patient_id = p.user_id
                WHERE r.patient_id IS NOT NULL
                   OR EXISTS (SELECT 1 FROM appointments a WHERE a.patient_id = p.user_id AND a.doctor_id IN ($in) AND a.appointment_date >= CURDATE())
                ORDER BY r.display_code IS NULL, r.display_code, u.full_name"),
            'vitals' => $this->rows("SELECT v.vital_id id, v.patient_id, v.vital_type type, v.reading,
                DATE_FORMAT(v.recorded_at,'%Y-%m-%dT%H:%i:%sZ') recordedAt, u.full_name recorder
                FROM patient_vitals v LEFT JOIN users u ON u.user_id = v.recorded_by ORDER BY v.recorded_at DESC, v.vital_id DESC"),
            'stats' => $this->stats(array_values(array_map('intval', $doctors))),
        ];
    }

    /**
     * Statistics for the assigned doctors, calculated from `appointments` and `appointment_requests`.
     * Same shape analytics.js uses: one entry per month (newest first), one value per assigned doctor.
     *
     * @param list<int> $doctorIds assigned doctors in display order
     */
    private function stats(array $doctorIds): array
    {
        $today = new \DateTimeImmutable((string) $this->rows('SELECT CURDATE() AS d')[0]['d']);
        $months = [];
        for ($i = 0; $i < 3; $i++) {
            $months[] = $today->modify('first day of this month')->modify("-{$i} month")->format('Y-m');
        }
        $in = $this->in($doctorIds);
        $from = $months[2] . '-01';
        $to = $today->modify('first day of next month')->format('Y-m-d');
        $appointments = $this->rows("SELECT DATE_FORMAT(appointment_date, '%Y-%m') AS month, doctor_id, status
            FROM appointments WHERE doctor_id IN ($in) AND appointment_date >= ? AND appointment_date < ?", [$from, $to]);
        $requests = $this->rows("SELECT DATE_FORMAT(requested_date, '%Y-%m') AS month, doctor_id, status
            FROM appointment_requests WHERE doctor_id IN ($in) AND requested_date >= ? AND requested_date < ?", [$from, $to]);

        $stats = ['months' => $months, 'approvalRates' => [], 'rescheduledRates' => [], 'dailyProgress' => [],
            'pendingRequests' => [], 'doctorLoads' => [], 'weeklyStatus' => []];
        foreach ($months as $month) {
            $monthAppointments = array_filter($appointments, static fn(array $r): bool => $r['month'] === $month && $r['status'] !== 'CANCELLED');
            $monthRequests = array_filter($requests, static fn(array $r): bool => $r['month'] === $month);
            $count = static fn(array $rows, int $doctor, array $statuses): int => count(array_filter(
                $rows, static fn(array $r): bool => (int) $r['doctor_id'] === $doctor && ($statuses === [] || in_array($r['status'], $statuses, true))));
            $progress = $pending = $loads = $completed = $changed = [];
            foreach ($doctorIds as $doctor) {
                $done = $count($monthAppointments, $doctor, ['COMPLETED']);
                $total = $count($monthAppointments, $doctor, []);
                $progress[] = [$done, $total];
                $pending[] = $count($monthRequests, $doctor, ['PENDING', 'RESCHEDULED']);
                $loads[] = $total;
                $completed[] = $done;
                $changed[] = $count($monthAppointments, $doctor, ['POSTPONED'])
                    + count(array_filter($appointments, static fn(array $r): bool => $r['month'] === $month
                        && (int) $r['doctor_id'] === $doctor && $r['status'] === 'CANCELLED'));
            }
            $requestTotal = count($monthRequests);
            $approved = count(array_filter($monthRequests, static fn(array $r): bool => $r['status'] === 'APPROVED'));
            $postponed = count(array_filter($monthAppointments, static fn(array $r): bool => $r['status'] === 'POSTPONED'));
            $stats['approvalRates'][] = $requestTotal ? round($approved / $requestTotal * 100, 1) : 0.0;
            $stats['rescheduledRates'][] = $monthAppointments ? round($postponed / count($monthAppointments) * 100, 1) : 0.0;
            $stats['dailyProgress'][] = $progress;
            $stats['pendingRequests'][] = $pending;
            $stats['doctorLoads'][] = $loads;
            $stats['weeklyStatus'][] = ['completed' => $completed, 'changed' => $changed];
        }
        return $stats;
    }

    private function assertFree(int $doctorId, string $date, string $time, int $exceptId): void
    {
        if ($this->rows("SELECT 1 FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND appointment_time = ?
            AND status <> 'CANCELLED' AND appointment_id <> ?", [$doctorId, $date, $time, $exceptId])) {
            throw new DashboardException('This doctor already has an appointment at that time.', 409);
        }
    }

    private function patientId(string $name): int
    {
        $found = $this->rows('SELECT p.user_id FROM patients p JOIN users u ON u.user_id = p.user_id
            LEFT JOIN nurse_patient_roster r ON r.patient_id = p.user_id WHERE u.full_name = ?
            ORDER BY r.patient_id IS NULL, p.user_id LIMIT 1', [$name]);
        if ($found) {
            return (int) $found[0]['user_id'];
        }
        // Walk-in patient: registered without a usable password.
        $this->rows("INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, '!', 'PATIENT')",
            [$name, 'walkin-' . bin2hex(random_bytes(6)) . '@patients.sanad.com']);
        $id = (int) $this->db->lastInsertId();
        $this->rows('INSERT INTO patients (user_id, medical_record_number) VALUES (?, ?)', [$id, 'P-' . (20000 + $id)]);
        return $id;
    }

    public function createAppointment(string $patient, int $doctorId, string $date, string $time): void
    {
        $this->transaction(function () use ($patient, $doctorId, $date, $time): void {
            $this->assertFree($doctorId, $date, $time, 0);
            // A reason is always stored, so the doctor's list never shows an empty one.
            $this->rows('INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, reason) VALUES (?, ?, ?, ?, ?)',
                [$this->patientId($patient), $doctorId, $date, $time, 'General consultation']);
        });
    }

    private function appointment(int $id, array $doctors): array
    {
        return $this->rows("SELECT * FROM appointments WHERE appointment_id = ? AND doctor_id IN ({$this->in($doctors)})", [$id])[0]
            ?? throw new DashboardException('Appointment not found.', 404);
    }

    public function updateAppointment(int $id, array $doctors, int $doctorId, string $date, string $time, string $status): void
    {
        $old = $this->appointment($id, $doctors);
        if ($status === 'COMPLETED' && $date > $this->rows('SELECT CURDATE() AS d')[0]['d']) {
            throw new DashboardException('A visit cannot be completed before its date.', 422);
        }
        if ($status !== 'CANCELLED') {
            $this->assertFree($doctorId, $date, $time, $id);
        }
        $this->rows('UPDATE appointments SET doctor_id = ?, appointment_date = ?, appointment_time = ?, status = ? WHERE appointment_id = ?',
            [$doctorId, $date, $time, $status, $id]);
        // The newest completed visit is the patient's "last visit" (patient records and doctor's chart).
        if ($status === 'COMPLETED' || $old['status'] === 'COMPLETED') {
            $this->rows("INSERT INTO patient_medical_records (user_id, last_visit)
                SELECT ?, MAX(appointment_date) FROM appointments WHERE patient_id = ? AND status = 'COMPLETED'
                ON DUPLICATE KEY UPDATE last_visit = VALUES(last_visit)", [$old['patient_id'], $old['patient_id']]);
        }
    }

    public function deleteAppointment(int $id, array $doctors): void
    {
        $this->appointment($id, $doctors);
        if ($this->rows('SELECT 1 FROM prescriptions WHERE appointment_id = ?
            UNION SELECT 1 FROM patient_reviews WHERE appointment_id = ?', [$id, $id])) {
            throw new DashboardException('This visit has medical records. Set it to Cancelled instead.', 409);
        }
        $this->rows('DELETE FROM appointments WHERE appointment_id = ?', [$id]);
    }

    public function decideRequest(int $nurseId, int $id, array $doctors, string $decision, ?string $date, ?string $time): void
    {
        $this->transaction(function () use ($nurseId, $id, $doctors, $decision, $date, $time): void {
            $request = $this->rows("SELECT * FROM appointment_requests WHERE request_id = ? AND doctor_id IN ({$this->in($doctors)})
                AND status IN ('PENDING','RESCHEDULED') FOR UPDATE", [$id])[0]
                ?? throw new DashboardException('Open request not found.', 404);
            $this->rows('UPDATE appointment_requests SET handled_by = ? WHERE request_id = ?', [$nurseId, $id]);
            if ($decision === 'reschedule') {
                $this->assertFree((int) $request['doctor_id'], $date, $time, 0);
                $this->rows("UPDATE appointment_requests SET status = 'RESCHEDULED', requested_date = ?, requested_time = ? WHERE request_id = ?", [$date, $time, $id]);
            } elseif ($decision === 'reject') {
                $this->rows("UPDATE appointment_requests SET status = 'REJECTED' WHERE request_id = ?", [$id]);
            } else {
                $this->assertFree((int) $request['doctor_id'], $request['requested_date'], $request['requested_time'], 0);
                $this->rows('INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, reason) VALUES (?, ?, ?, ?, ?)',
                    [$request['patient_id'], $request['doctor_id'], $request['requested_date'], $request['requested_time'],
                     $request['reason'] ?: 'General consultation']);
                $this->rows("UPDATE appointment_requests SET status = 'APPROVED', appointment_id = ? WHERE request_id = ?", [$this->db->lastInsertId(), $id]);
            }
        });
    }

    public function decideService(int $id, string $decision, ?string $date, ?string $time): void
    {
        $this->transaction(function () use ($id, $decision, $date, $time): void {
            $booking = $this->rows("SELECT patient_id FROM service_bookings WHERE booking_id = ?
                AND status IN ('PENDING','RESCHEDULED') FOR UPDATE", [$id])[0]
                ?? throw new DashboardException('Open request not found.', 404);
            if ($decision === 'reschedule') {
                if ($this->rows("SELECT 1 FROM service_bookings WHERE patient_id = ? AND booking_date = ? AND booking_time = ?
                    AND status NOT IN ('CANCELLED','REJECTED') AND booking_id <> ?", [$booking['patient_id'], $date, $time, $id])) {
                    throw new DashboardException('The patient already has a booking at that time.', 409);
                }
                $this->rows("UPDATE service_bookings SET status = 'RESCHEDULED', booking_date = ?, booking_time = ? WHERE booking_id = ?", [$date, $time, $id]);
            } else {
                $this->rows('UPDATE service_bookings SET status = ? WHERE booking_id = ?', [$decision === 'approve' ? 'SCHEDULED' : 'REJECTED', $id]);
            }
        });
    }

    public function recordVital(int $nurseId, int $patientId, VitalReading $vital, array $values): void
    {
        $this->transaction(function () use ($nurseId, $patientId, $vital, $values): void {
            if (!$this->rows('SELECT 1 FROM patients WHERE user_id = ?', [$patientId])) {
                throw new DashboardException('Patient not found.', 404);
            }
            $this->rows('INSERT INTO patient_vitals (patient_id, vital_type, reading, recorded_by, recorded_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())',
                [$patientId, $vital->type(), json_encode($values), $nurseId]);
            if ($vital->type() === 'blood') {
                $this->rows('UPDATE patients SET blood_type = ? WHERE user_id = ?', [$values['blood'], $patientId]);
            }
        });
    }

    private function transaction(callable $work): void
    {
        $this->db->beginTransaction();
        try {
            $work();
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
