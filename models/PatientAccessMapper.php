<?php

declare(strict_types=1);

namespace Sanad\Models;

/**
 * DESIGN PATTERN - DATA MAPPER
 *
 * Turns database rows into the exact shapes the dashboard JavaScript reads.
 */
final class PatientAccessMapper
{
    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function patientRecord(array $row): array
    {
        return [
            'id' => $this->patientKey($row),
            'name' => (string) $row['full_name'],
            'phone' => (string) $row['phone_number'],
            'birthDate' => $row['date_of_birth'],
            'age' => $row['age'] === null ? null : (int) $row['age'],
            'bloodType' => (string) $row['blood_type'],
            'allergies' => (string) $row['allergies'],
            'conditions' => (string) $row['conditions_text'],
            'medications' => (string) $row['medications'],
            'lastVisit' => $row['last_visit'],
        ];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function upcomingVisit(array $row): array
    {
        return [
            'id' => 'visit-' . $row['appointment_id'],
            'patientId' => $this->patientKey($row),
            'patient' => (string) $row['patient'],
            'date' => (string) $row['appointment_date'],
            'time' => substr((string) $row['appointment_time'], 0, 5),
            'doctor' => (string) $row['doctor'],
            'reason' => (string) $row['reason'],
        ];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function assignedDoctor(array $row): array
    {
        return [
            'id' => 'assignment-' . $row['doctor_id'],
            'doctor' => (string) $row['doctor'],
            'specialty' => (string) $row['specialty'],
            'patientCount' => (int) $row['patient_count'],
            'nextVisit' => $row['next_visit'],
        ];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    public function admissionLog(array $row): array
    {
        return [
            'id' => 'admission-' . $row['admission_id'],
            'patientId' => $this->patientKey($row),
            'patient' => (string) $row['patient'],
            'admitted' => (string) $row['admitted_on'],
            'discharged' => $row['discharged_on'],
            'department' => (string) $row['department'],
            'outcome' => (string) $row['outcome'],
        ];
    }
    //patientkey//

    /** "MRN-20260101-1001" -> "patient-1001". @param array<string, mixed> $row */
    private function patientKey(array $row): string
    {
        $number = (string) $row['medical_record_number'];
        $position = strrpos($number, '-');

        return 'patient-' . ($position === false ? (string) $row['user_id'] : substr($number, $position + 1));
    }
}
