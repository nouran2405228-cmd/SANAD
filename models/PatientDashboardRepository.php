<?php
declare(strict_types=1);
namespace Sanad\Models;

use PDO;
use Throwable;

/**
 * Every database query of the patient dashboard (PDO, prepared statements only).
 * Each method is scoped to the logged-in patient id, so a patient can never read
 * or change another patient's data.
 */
final class PatientDashboardRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return list<array<string,mixed>> */
    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    private function execute(string $sql, array $params = []): void
    {
        $this->db->prepare($sql)->execute($params);
    }

    public function profile(int $patientId): ?array
    {
        return $this->rows(
            "SELECT u.full_name, u.email, p.medical_record_number AS mrn
               FROM patients p JOIN users u ON u.user_id = p.user_id
              WHERE p.user_id = ? AND u.role = 'PATIENT' AND u.account_status = 'ACTIVE'",
            [$patientId]
        )[0] ?? null;
    }

    /** One row per medication, newest prescription first. */
    public function prescriptions(int $patientId): array
    {
        return $this->rows(
            "SELECT pr.prescription_id, du.full_name AS doctor, pr.created_at, pr.diagnosis,
                    i.medication, i.dosage, i.frequency
               FROM prescriptions pr
               JOIN users du ON du.user_id = pr.doctor_id
               JOIN prescription_items i ON i.prescription_id = pr.prescription_id
              WHERE pr.patient_id = ?
              ORDER BY pr.created_at DESC, pr.prescription_id DESC, i.item_id",
            [$patientId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function upcomingAppointments(int $patientId): array
    {
        return $this->rows(
            "SELECT a.appointment_date, TIME_FORMAT(a.appointment_time, '%H:%i') AS time,
                    a.reason, u.full_name AS doctor
               FROM appointments a
               JOIN users u ON u.user_id = a.doctor_id
              WHERE a.patient_id = ? AND a.status IN ('SCHEDULED', 'CONFIRMED', 'POSTPONED')
                AND a.appointment_date >= CURDATE()
              ORDER BY a.appointment_date, a.appointment_time
              LIMIT 20",
            [$patientId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function recentPrescriptions(int $patientId): array
    {
        return $this->rows(
            "SELECT pr.created_at, i.medication, i.dosage, i.frequency
               FROM prescriptions pr
               JOIN prescription_items i ON i.prescription_id = pr.prescription_id
              WHERE pr.patient_id = ?
              ORDER BY pr.created_at DESC, pr.prescription_id DESC, i.item_id
              LIMIT 20",
            [$patientId]
        );
    }

    /** Completed appointments and completed services together, newest first, with any saved review. */
    public function history(int $patientId): array
    {
        return $this->rows(
            "SELECT 'appointment' AS kind, a.appointment_id AS ref_id, a.appointment_date AS event_date,
                    du.full_name AS title, COALESCE(a.visit_summary, a.reason) AS result,
                    r.rating, r.feedback
               FROM appointments a
               JOIN users du ON du.user_id = a.doctor_id
               LEFT JOIN patient_reviews r ON r.appointment_id = a.appointment_id
              WHERE a.patient_id = ? AND a.status = 'COMPLETED'
             UNION ALL
             SELECT 'service', b.booking_id, b.booking_date, b.service_name_en, b.result_text,
                    r.rating, r.feedback
               FROM service_bookings b
               LEFT JOIN patient_reviews r ON r.booking_id = b.booking_id
              WHERE b.patient_id = ? AND b.status = 'COMPLETED'
              ORDER BY event_date DESC, kind, ref_id DESC",
            [$patientId, $patientId]
        );
    }

    /**
     * @param array{doctor_id:int, date:string, time:string, reason:string} $booking validated
     * @return int the new request_id (waits for the nurse's decision)
     */
    public function bookAppointment(int $patientId, array $booking): int
    {
        $this->db->beginTransaction();
        try {
            // Locking the doctor row makes "check slot, then insert" safe against double booking.
            $doctor = $this->rows(
                "SELECT d.user_id FROM doctors d
                   JOIN users u ON u.user_id = d.user_id
                  WHERE d.user_id = ? AND u.account_status = 'ACTIVE'
                    AND u.approval_status = 'approved' FOR UPDATE",
                [$booking['doctor_id']]
            );
            if ($doctor === []) {
                throw new DashboardException('Doctor not found.', 404);
            }
            $busy = $this->rows(
                "SELECT 1 FROM appointments
                  WHERE appointment_date = ? AND appointment_time = ? AND status <> 'CANCELLED'
                    AND (doctor_id = ? OR patient_id = ?)
                 UNION ALL
                 SELECT 1 FROM appointment_requests
                  WHERE requested_date = ? AND requested_time = ? AND status IN ('PENDING','RESCHEDULED')
                    AND (doctor_id = ? OR patient_id = ?) LIMIT 1",
                [$booking['date'], $booking['time'] . ':00', $booking['doctor_id'], $patientId,
                 $booking['date'], $booking['time'] . ':00', $booking['doctor_id'], $patientId]
            );
            if ($busy !== []) {
                throw new DashboardException('That time is already taken. Please choose another time.', 409);
            }
            $this->execute(
                'INSERT INTO appointment_requests (patient_id, doctor_id, requested_date, requested_time, reason)
                 VALUES (?, ?, ?, ?, ?)',
                [$patientId, $booking['doctor_id'], $booking['date'], $booking['time'] . ':00', $booking['reason']]
            );
            $id = (int) $this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * @param array{service_code:string, date:string, time:string, notes:?string} $booking validated
     * @return int the new booking_id
     */
    public function bookService(int $patientId, array $booking): int
    {
        $service = $this->rows('SELECT name_en, name_ar FROM services WHERE service_code = ?', [$booking['service_code']])[0] ?? null;
        if ($service === null) {
            throw new DashboardException('Service not found.', 404);
        }
        $busy = $this->rows(
            "SELECT 1 FROM service_bookings
              WHERE patient_id = ? AND booking_date = ? AND booking_time = ? AND status NOT IN ('CANCELLED','REJECTED') LIMIT 1",
            [$patientId, $booking['date'], $booking['time'] . ':00']
        );
        if ($busy !== []) {
            throw new DashboardException('You already have a booking at that time.', 409);
        }
        $this->execute(
            'INSERT INTO service_bookings (patient_id, service_code, service_name_en, service_name_ar, booking_date, booking_time, notes, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'PENDING\')',
            [$patientId, $booking['service_code'], $service['name_en'], $service['name_ar'],
             $booking['date'], $booking['time'] . ':00', $booking['notes']]
        );
        return (int) $this->db->lastInsertId();
    }

    /**
     * Everything the patient asked for, with its current state. Once approved, the live appointment
     * wins, so later changes by the nurse or doctor (new time, cancellation) show up too.
     */
    public function requests(int $patientId): array
    {
        return $this->rows(
            "SELECT 'appointment' AS kind, q.request_id AS id, u.full_name AS title, u.full_name AS title_ar,
                    COALESCE(a.appointment_date, q.requested_date) AS date,
                    TIME_FORMAT(COALESCE(a.appointment_time, q.requested_time), '%H:%i') AS time,
                    CASE WHEN q.status = 'APPROVED' AND a.appointment_id IS NULL THEN 'CANCELLED'
                         WHEN a.status IN ('CANCELLED','COMPLETED','POSTPONED') THEN a.status
                         ELSE q.status END AS status
               FROM appointment_requests q
               JOIN users u ON u.user_id = q.doctor_id
               LEFT JOIN appointments a ON a.appointment_id = q.appointment_id
              WHERE q.patient_id = ?
             UNION ALL
             SELECT 'visit', a.appointment_id, u.full_name, u.full_name, a.appointment_date,
                    TIME_FORMAT(a.appointment_time, '%H:%i'),
                    IF(a.status IN ('SCHEDULED','CONFIRMED'), 'APPROVED', a.status)
               FROM appointments a
               JOIN users u ON u.user_id = a.doctor_id
              WHERE a.patient_id = ? AND a.appointment_date >= CURDATE()
                AND NOT EXISTS (SELECT 1 FROM appointment_requests q WHERE q.appointment_id = a.appointment_id)
             UNION ALL
             SELECT 'service', b.booking_id, b.service_name_en, b.service_name_ar, b.booking_date,
                    TIME_FORMAT(b.booking_time, '%H:%i'), IF(b.status = 'SCHEDULED', 'APPROVED', b.status)
               FROM service_bookings b
              WHERE b.patient_id = ?
              ORDER BY date DESC, time DESC
              LIMIT 50",
            [$patientId, $patientId, $patientId]
        );
    }

    /**
     * Creates the review, or updates it if this patient already reviewed the same visit/service.
     * Only the patient's own COMPLETED items can be reviewed.
     *
     * @param array{kind:string, ref_id:int, rating:int, feedback:string} $review validated
     */
    public function saveReview(int $patientId, array $review): void
    {
        $isAppointment = $review['kind'] === 'appointment';
        $owned = $isAppointment
            ? $this->rows("SELECT 1 FROM appointments WHERE appointment_id = ? AND patient_id = ? AND status = 'COMPLETED'", [$review['ref_id'], $patientId])
            : $this->rows("SELECT 1 FROM service_bookings WHERE booking_id = ? AND patient_id = ? AND status = 'COMPLETED'", [$review['ref_id'], $patientId]);
        if ($owned === []) {
            throw new DashboardException('This item cannot be reviewed.', 404);
        }
        $this->execute(
            'INSERT INTO patient_reviews (patient_id, appointment_id, booking_id, rating, feedback)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), feedback = VALUES(feedback)',
            [$patientId, $isAppointment ? $review['ref_id'] : null, $isAppointment ? null : $review['ref_id'],
             $review['rating'], $review['feedback']]
        );
    }
}
