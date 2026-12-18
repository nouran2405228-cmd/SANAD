<?php

declare(strict_types=1);

/**
 * Replaces models/mock-data.js. Reads the data from MySQL and prints the very
 * same JavaScript globals (DOCTORS, SERVICES, PATIENT_*), so the pages keep
 * working unchanged:
 *   <script src="../controllers/site_data.php"></script>
 *
 * Doctors and services are public (shown on the home page). Patient medical
 * data is only included for an active, approved patient_access_manager with a
 * valid PHP session.
 */

require_once dirname(__DIR__) . '/config/autoload.php';

use Sanad\Config\Database;
use Sanad\Controllers\PatientAccessFactory;
use Sanad\Controllers\SessionManager;
use Sanad\Models\CatalogRepository;
use Sanad\Models\DashboardException;

header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
$data = [
    'DOCTORS' => [],
    'SERVICES' => [],
    'PATIENT_MEDICAL_RECORDS' => [],
    'PATIENT_UPCOMING_VISITS' => [],
    'PATIENT_ASSIGNED_DOCTORS' => [],
    'PATIENT_ADMISSION_LOGS' => [],
];

try {
    $pdo = Database::getInstance()->getConnection();
    $catalog = new CatalogRepository($pdo);
    $data['DOCTORS'] = $catalog->doctors();
    $data['SERVICES'] = $catalog->services();

    $session = new SessionManager();
    try {
        PatientAccessFactory::guard($session, $pdo)->authorize();

        $patientAccess = PatientAccessFactory::service($pdo);
        $data['PATIENT_MEDICAL_RECORDS'] = $patientAccess->patientRecords();
        $data['PATIENT_UPCOMING_VISITS'] = $patientAccess->upcomingVisits();
        $data['PATIENT_ASSIGNED_DOCTORS'] = $patientAccess->assignedDoctors();
        $data['PATIENT_ADMISSION_LOGS'] = $patientAccess->admissionLogs();
    } catch (DashboardException) {
        // Not a signed-in Patient Access Manager: the patient lists stay empty.
    }
} catch (Throwable $exception) {
    error_log('[SANAD site_data] ' . $exception->getMessage());
    echo "console.error('SANAD: could not load data from the database. Is MySQL running in XAMPP?');\n";
}

foreach ($data as $name => $value) {
    echo 'const ', $name, ' = ', json_encode($value, $flags), ";\n";
}

// Same derived fields mock-data.js used to add.
echo <<<'JS'
DOCTORS.forEach(doctor => {
  doctor.name_en = doctor.name;
  doctor.name_ar = doctor.arName;
  doctor.specialty_en = doctor.specialty;
  doctor.specialty_ar = doctor.arSpecialty;
  doctor.title_en = doctor.title;
  doctor.title_ar = doctor.arTitle;
  doctor.bio_en = doctor.bio;
  doctor.bio_ar = doctor.arBio;
  doctor.price = `${Number(doctor.fee).toLocaleString('en-US')} EGP`;
});

SERVICES.forEach(service => {
  service.priceValue = Number(service.price);
  service.name_en = service.name;
  service.name_ar = service.arName;
  service.description_en = service.description;
  service.description_ar = service.arDescription;
  service.price = `${service.priceValue.toLocaleString('en-US')} EGP`;
});

JS;
