# SANAD Hospital - Sign-Up backend (PHP / MySQL / XAMPP)

The database lives in XAMPP (MySQL / phpMyAdmin, database `sanad_hospital`). No SQL files are kept in this project.
The `users` table needs the `license_number` and `approval_status` columns (added once in phpMyAdmin).

## Setup 
1. Copy this folder to `C:\xampp\htdocs\SANAD_MVC_frontend`; start **Apache** and **MySQL** in XAMPP.
2. Open `http://localhost/SANAD_MVC_frontend/views/signup.php`
   (`signup.html` links are rewritten to it by `views/.htaccess`).
3. DB credentials: `config/config.php` (localhost / root / empty password).
4. Doctor sign-up shows a dropdown filled from the `departments` table; nurses still type the department name.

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
