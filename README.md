# SANAD Hospital - Sign-Up backend (PHP / MySQL / XAMPP)

The database lives in XAMPP (MySQL / phpMyAdmin, database `sanad_hospital`). No SQL files are kept in this project.
The `users` table needs the `license_number` and `approval_status` columns (added once in phpMyAdmin).

## Setup
1. Copy this folder to `C:\xampp\htdocs\SANAD_MVC_frontend`; start **Apache** and **MySQL** in XAMPP.
2. Open `http://localhost/SANAD_MVC_frontend/views/signup.php`
   (`signup.html` links are rewritten to it by `views/.htaccess`).
3. DB credentials: `config/config.php` (localhost / root / empty password).
4. Doctor sign-up shows a dropdown filled from the `departments` table; nurses still type the department name.
5. Doctor profile photo processing requires the GD extension. Enable `extension=gd` in XAMPP's `php.ini` and restart Apache.

## Tests
```
composer install
vendor/bin/phpunit
```
Tests use the same database and remove the rows they create.

## Structure
- `config/` Database (Singleton), config, autoloader
- `models/` UserFactory (Factory), UserRepository, CatalogRepository, SignUpValidator, SignUpRequest, User, UserRole, messages, exceptions
- `controllers/` `site_data.php` (doctors/services/patient data from MySQL, replaces mock-data.js), SignUpController, CsrfGuard, SessionManager, `signup_process.php` (POST endpoint)
- `views/` `signup.php` (original markup + CSRF meta + 1 script tag), `signup-bridge.js`
- `tests/SignUpTest.php`

## Database (kept OUTSIDE this folder)
The SQL file is not part of the project folder. Import `sanad_hospital_updated.sql` in phpMyAdmin into an empty database
named `sanad_hospital` (or run `sanad_hospital_data_fix.sql` once on an existing copy of the database).
It contains every patient with a complete profile (age, sex, blood type, phone, allergies, conditions, medications)
and appointments, prescriptions and nurse requests for every doctor in the last three months.

## Statistics (Doctor and Nurse dashboards)
The "Statistical Analysis" cards and charts are calculated from the database, not typed in:
- Doctor: `DoctorDashboardRepository::monthlyStats()` -> `doctor_dashboard_api.php?action=stats` -> `views/doctor-bridge.js` -> `controllers/analytics.js`.
- Nurse: `NurseDashboardRepository::stats()` (assigned doctors only) -> nurse snapshot -> `controllers/analytics.js`.
- The month selector always shows the current month and the two before it. Completing or cancelling a visit changes the numbers.
- The Admin dashboards still use demo figures in `analytics.js`.

## Patient dashboard (database-backed)
- `views/patient-dashboard.html` + `views/patient-bridge.js`: the bridge fills the existing page from MySQL, then loads `controllers/patient-dashboard.js`.
- `controllers/patient_dashboard_api.php` -> `PatientDashboardController` (session + role + CSRF) -> `PatientDashboardRepository` (PDO) and `PatientBookingValidator` (server-side validation, `BookingSlots` holds the time slots).
- Menu: `dashboard_menus` where role = PATIENT (set `is_active = 0` to hide a section, change `sort_order` to reorder).
- Tests: `tests/PatientDashboardTest.php` (validation, repository, controller, and a check that the demo patient still has everything the old page showed).
