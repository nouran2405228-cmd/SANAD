<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;

/**
 * Read-only queries that feed the dashboards (doctors, services, patient
 * records). They return arrays in exactly the shape the front-end used to get
 * from models/mock-data.js, so the JavaScript does not have to change.
 * Every query uses PDO; none takes user input.
 */
class CatalogRepository
{
    private const DOCTOR_PHOTOS = [
        '11' => 'assets/doctors/doctor-11.jpg',
        '12' => 'assets/doctors/doctor-12.jpg',
        '13' => 'assets/doctors/doctor-13.jpg',
        '14' => 'assets/doctors/doctor-14.jpg',
        '15' => 'assets/doctors/doctor-15.jpg',
        '16' => 'assets/doctors/doctor-16.jpg',
        '17' => 'assets/doctors/doctor-17.jpg',
        '18' => 'assets/doctors/doctor-18.jpg',
        '19' => 'assets/doctors/doctor-19.jpg',
        '21' => 'assets/doctors/doctor-21.jpg',
        '56' => 'assets/doctors/doctor-56.jpg',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function doctors(): array
    {
        $rows = $this->pdo->query(
            "SELECT d.user_id, u.full_name, dep.name AS department, d.title, d.about,
                    d.years_experience, d.consultation_price,
                    p.full_name_ar, p.specialty_ar, p.title_ar, p.about_ar,
                    p.clinic_en, p.clinic_ar, p.experience_ar, p.rating, p.visits_label, p.image_url
               FROM doctors d
               JOIN users u ON u.user_id = d.user_id
               JOIN departments dep ON dep.department_id = d.department_id
               LEFT JOIN doctor_profiles p ON p.user_id = d.user_id
              WHERE u.account_status = 'ACTIVE' AND u.approval_status = 'approved'
              ORDER BY d.user_id"
        )->fetchAll();

        $doctors = [];
        foreach ($rows as $r) {
            $id = (string) $r['user_id'];
            $name = (string) $r['full_name'];
            $image = self::DOCTOR_PHOTOS[$id] ?? trim((string) $r['image_url']);

            $doctors[] = [
                'id' => $id,
                'name' => $name,
                'arName' => (string) ($r['full_name_ar'] ?: $name),
                'specialty' => (string) $r['department'],
                'arSpecialty' => (string) ($r['specialty_ar'] ?: $r['department']),
                'title' => (string) $r['title'],
                'arTitle' => (string) $r['title_ar'],
                'bio' => (string) $r['about'],
                'arBio' => (string) $r['about_ar'],
                'fee' => (float) $r['consultation_price'],
                'rating' => (float) $r['rating'],
                'visits' => (string) $r['visits_label'],
                'image' => $image,
                'clinic' => (string) $r['clinic_en'],
                'arClinic' => (string) $r['clinic_ar'],
                'experience' => $r['years_experience'] . ' years',
                'arExperience' => (string) $r['experience_ar'],
            ];
        }

        return $doctors;
    }

    /** @return list<array<string, mixed>> */
    public function services(): array
    {
        $rows = $this->pdo->query(
            "SELECT * FROM services
              ORDER BY FIELD(category, 'tests', 'scans', 'surgery'), price, service_code"
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'id' => (string) $r['service_code'],
            'name' => (string) $r['name_en'],
            'arName' => (string) $r['name_ar'],
            'description' => (string) $r['description_en'],
            'arDescription' => (string) $r['description_ar'],
            'price' => (float) $r['price'],
            'rating' => (float) $r['rating'],
            'reviews' => (int) $r['reviews_count'],
            'icon' => (string) $r['icon'],
            'category' => (string) $r['category'],
            'preparation' => (string) $r['preparation_en'],
            'arPreparation' => (string) $r['preparation_ar'],
            'duration' => (string) $r['duration'],
            'clinic' => (string) $r['clinic_en'],
            'arClinic' => (string) $r['clinic_ar'],
            'specialist' => (string) $r['specialist_en'],
            'arSpecialist' => (string) $r['specialist_ar'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function patientRecords(): array
    {
        $rows = $this->pdo->query(
            "SELECT pt.user_id, pt.medical_record_number, pt.date_of_birth, pt.blood_type,
                    u.full_name, u.phone_number,
                    TIMESTAMPDIFF(YEAR, pt.date_of_birth, CURDATE()) AS age,
                    r.allergies, r.conditions_text, r.medications, r.last_visit
               FROM patients pt
               JOIN users u ON u.user_id = pt.user_id
               JOIN patient_medical_records r ON r.user_id = pt.user_id
              ORDER BY pt.medical_record_number"
        )->fetchAll();

        return array_map(fn (array $r): array => [
            'id' => $this->patientKey($r),
            'name' => (string) $r['full_name'],
            'phone' => (string) $r['phone_number'],
            'birthDate' => $r['date_of_birth'],
            'age' => $r['age'] === null ? null : (int) $r['age'],
            'bloodType' => (string) $r['blood_type'],
            'allergies' => (string) $r['allergies'],
            'conditions' => (string) $r['conditions_text'],
            'medications' => (string) $r['medications'],
            'lastVisit' => $r['last_visit'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function upcomingVisits(): array
    {
        $rows = $this->pdo->query(
            "SELECT a.appointment_id, a.appointment_date, a.appointment_time, a.reason,
                    pt.user_id, pt.medical_record_number,
                    pu.full_name AS patient, du.full_name AS doctor
               FROM appointments a
               JOIN patients pt ON pt.user_id = a.patient_id
               JOIN users pu ON pu.user_id = a.patient_id
               JOIN users du ON du.user_id = a.doctor_id
              WHERE a.status IN ('SCHEDULED', 'CONFIRMED')
              ORDER BY a.appointment_date, a.appointment_time"
        )->fetchAll();

        return array_map(fn (array $r): array => [
            'id' => 'visit-' . $r['appointment_id'],
            'patientId' => $this->patientKey($r),
            'patient' => (string) $r['patient'],
            'date' => (string) $r['appointment_date'],
            'time' => substr((string) $r['appointment_time'], 0, 5),
            'doctor' => (string) $r['doctor'],
            'reason' => (string) $r['reason'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function assignedDoctors(): array
    {
        $rows = $this->pdo->query(
            "SELECT a.doctor_id, du.full_name AS doctor, dep.name AS specialty,
                    COUNT(DISTINCT a.patient_id) AS patient_count,
                    MIN(a.appointment_date) AS next_visit
               FROM appointments a
               JOIN users du ON du.user_id = a.doctor_id
               JOIN doctors d ON d.user_id = a.doctor_id
               JOIN departments dep ON dep.department_id = d.department_id
              WHERE a.status IN ('SCHEDULED', 'CONFIRMED') AND a.appointment_date >= CURDATE()
              GROUP BY a.doctor_id, du.full_name, dep.name
              ORDER BY next_visit, du.full_name"
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'id' => 'assignment-' . $r['doctor_id'],
            'doctor' => (string) $r['doctor'],
            'specialty' => (string) $r['specialty'],
            'patientCount' => (int) $r['patient_count'],
            'nextVisit' => (string) $r['next_visit'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function admissionLogs(): array
    {
        $rows = $this->pdo->query(
            "SELECT l.admission_id, l.admitted_on, l.discharged_on, l.outcome,
                    pt.user_id, pt.medical_record_number,
                    u.full_name AS patient, dep.name AS department
               FROM admission_logs l
               JOIN patients pt ON pt.user_id = l.patient_id
               JOIN users u ON u.user_id = l.patient_id
               JOIN departments dep ON dep.department_id = l.department_id
              ORDER BY l.admitted_on DESC"
        )->fetchAll();

        return array_map(fn (array $r): array => [
            'id' => 'admission-' . $r['admission_id'],
            'patientId' => $this->patientKey($r),
            'patient' => (string) $r['patient'],
            'admitted' => (string) $r['admitted_on'],
            'discharged' => $r['discharged_on'],
            'department' => (string) $r['department'],
            'outcome' => (string) $r['outcome'],
        ], $rows);
    }

    /** "MRN-20260101-1001" -> "patient-1001" (same ids the front-end used before). */
    private function patientKey(array $row): string
    {
        $mrn = (string) $row['medical_record_number'];
        $pos = strrpos($mrn, '-');

        return 'patient-' . ($pos === false ? (string) $row['user_id'] : substr($mrn, $pos + 1));
    }
}
