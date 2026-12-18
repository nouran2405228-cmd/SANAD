<?php

declare(strict_types=1);

namespace Sanad\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use Sanad\Config\Database;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Controllers\SignUpController;
use Sanad\Models\RegistrationException;
use Sanad\Models\SignUpRequest;
use Sanad\Models\SignUpValidator;
use Sanad\Models\UserFactory;
use Sanad\Models\UserRepository;
use Sanad\Models\UserRole;

/**
 * Integration-style unit tests. They run against the existing `sanad_hospital`
 * database and delete every row they create (emails phpunit_*@example.test and
 * the temporary "PHPUnit Cardiology" department) in tearDown().
 */
final class SignUpTest extends TestCase
{
    private const DEPARTMENT = 'PHPUnit Cardiology';

    private PDO $pdo;
    private UserRepository $repository;
    private UserFactory $factory;
    private SignUpValidator $validator;

    protected function setUp(): void
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->repository = new UserRepository($this->pdo);
        $this->factory = new UserFactory($this->pdo, $this->repository);
        $this->validator = new SignUpValidator($this->repository);

        $this->pdo->prepare('INSERT IGNORE INTO departments (name) VALUES (:name)')
            ->execute(['name' => self::DEPARTMENT]);
    }

    protected function tearDown(): void
    {
        // Child rows are removed by ON DELETE CASCADE.
        $this->pdo->exec("DELETE FROM users WHERE email LIKE 'phpunit\\_%@example.test'");
        $this->pdo->prepare('DELETE FROM departments WHERE name = :name')->execute(['name' => self::DEPARTMENT]);
    }

    /** @param array<string, string> $overrides */
    private function input(array $overrides = []): array
    {
        return array_merge([
            'patientName' => 'Sara Ahmed',
            'email' => 'phpunit_' . bin2hex(random_bytes(4)) . '@example.test',
            'countryCode' => '+20',
            'mobile' => '010' . random_int(10000000, 99999999),
            'role' => 'patient',
            'gender' => 'female',
            'birthDate' => '1995-04-12',
            'signupPassword' => 'Str0ng!Pass',
            'csrf_token' => 'valid-token',
            'lang' => 'en',
        ], $overrides);
    }

    private function controller(SessionManager $session): SignUpController
    {
        $csrf = $this->createMock(CsrfGuard::class);
        $csrf->method('isValid')->willReturn(true);

        return new SignUpController($this->validator, $this->factory, $session, $csrf);
    }

    public function testValidPatientRegistrationCreatesUserAndStartsSession(): void
    {
        $session = $this->createMock(SessionManager::class);
        $session->expects($this->once())->method('loginUser');

        $input = $this->input();
        $result = $this->controller($session)->handle('POST', $input);

        $this->assertSame(201, $result['status']);
        $this->assertTrue($result['body']['success']);
        $this->assertSame('patient-dashboard.html', $result['body']['redirect']);

        $user = $this->pdo->query("SELECT * FROM users WHERE email = " . $this->pdo->quote($input['email']))
            ->fetch();
        $this->assertSame('PATIENT', $user['role']);
        $this->assertSame('ACTIVE', $user['account_status']);
        $this->assertNotSame($input['signupPassword'], $user['password_hash']);
        $this->assertTrue(password_verify($input['signupPassword'], $user['password_hash']));

        $patient = $this->pdo->query('SELECT * FROM patients WHERE user_id = ' . (int) $user['user_id'])->fetch();
        $this->assertMatchesRegularExpression('/^MRN-\d{8}-[0-9A-F]{4}$/', $patient['medical_record_number']);
        $this->assertSame('Female', $patient['sex']);
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $session = $this->createMock(SessionManager::class);
        $controller = $this->controller($session);
        $input = $this->input();

        $this->assertSame(201, $controller->handle('POST', $input)['status']);

        $second = $this->input(['email' => strtoupper($input['email'])]); // case-insensitive match
        $result = $controller->handle('POST', $second);

        $this->assertSame(422, $result['status']);
        $this->assertFalse($result['body']['success']);
        $this->assertArrayHasKey('email', $result['body']['errors']);
    }

    public function testWeakPasswordAndInvalidEmailAreRejected(): void
    {
        $request = SignUpRequest::fromInput($this->input([
            'email' => 'not-an-email',
            'signupPassword' => 'password',
        ]));

        $errors = $this->validator->validate($request);

        $this->assertSame('email_invalid', $errors['email']);
        $this->assertSame('password_weak', $errors['signupPassword']);
    }

    public function testInvalidCsrfTokenIsRejected(): void
    {
        $csrf = $this->createMock(CsrfGuard::class);
        $csrf->method('isValid')->willReturn(false);
        $controller = new SignUpController(
            $this->validator,
            $this->factory,
            $this->createMock(SessionManager::class),
            $csrf
        );

        $this->assertSame(403, $controller->handle('POST', $this->input())['status']);
    }

    public function testStaffSignUpIsPendingAndDoesNotStartSession(): void
    {
        $session = $this->createMock(SessionManager::class);
        $session->expects($this->never())->method('loginUser');

        $input = $this->input(['role' => 'doctor', 'staffDepartment' => self::DEPARTMENT, 'licenseId' => 'MED-1']);
        $result = $this->controller($session)->handle('POST', $input);

        $this->assertSame(202, $result['status']);
        $status = $this->pdo->query('SELECT account_status FROM users WHERE email = ' . $this->pdo->quote($input['email']))
            ->fetchColumn();
        $this->assertSame('INACTIVE', $status);

        $row = $this->pdo->query(
            'SELECT approval_status, license_number FROM users WHERE email = ' . $this->pdo->quote($input['email'])
        )->fetch();
        $this->assertSame('pending', $row['approval_status']);
        $this->assertSame('MED-1', $row['license_number']);
    }

    public function testFactoryCreatesRoleSpecificChildRecords(): void
    {
        $cases = [
            'patient' => ['patients', UserRole::Patient, []],
            'doctor' => ['doctors', UserRole::Doctor, ['staffDepartment' => self::DEPARTMENT]],
            'nurse' => ['nurses', UserRole::Nurse, [
                'staffDepartment' => self::DEPARTMENT,
                'licenseId' => 'NUR-' . bin2hex(random_bytes(3)),
            ]],
            'hr_manager' => ['admins', UserRole::Admin, ['licenseId' => 'HR-1']],
        ];

        foreach ($cases as $formRole => [$table, $expectedRole, $extra]) {
            $request = SignUpRequest::fromInput($this->input(['role' => $formRole] + $extra));
            $user = $this->factory->create($request);

            $this->assertSame($expectedRole, $user->role, "Role mismatch for {$formRole}");

            $count = $this->pdo->query("SELECT COUNT(*) FROM {$table} WHERE user_id = " . $user->userId)->fetchColumn();
            $this->assertSame(1, (int) $count, "No row in {$table} for {$formRole}");
        }
    }

    public function testDoctorSignUpSavesSelectedDepartmentId(): void
    {
        $departmentId = (int) $this->pdo
            ->query('SELECT department_id FROM departments WHERE name = ' . $this->pdo->quote(self::DEPARTMENT))
            ->fetchColumn();

        $session = $this->createMock(SessionManager::class);
        $input = $this->input([
            'role' => 'doctor',
            'departmentId' => (string) $departmentId,
            'licenseId' => 'MED-3',
        ]);
        $result = $this->controller($session)->handle('POST', $input);

        $this->assertSame(202, $result['status']);
        $saved = $this->pdo->query(
            'SELECT d.department_id FROM doctors d JOIN users u ON u.user_id = d.user_id WHERE u.email = '
            . $this->pdo->quote($input['email'])
        )->fetchColumn();
        $this->assertSame($departmentId, (int) $saved);
    }

    public function testFactoryRollsBackParentRecordWhenChildInsertFails(): void
    {
        $input = $this->input(['role' => 'doctor', 'staffDepartment' => 'Department That Does Not Exist', 'licenseId' => 'MED-2']);

        try {
            $this->factory->create(SignUpRequest::fromInput($input));
            $this->fail('A RegistrationException was expected.');
        } catch (RegistrationException $exception) {
            $this->assertSame('department_unknown', $exception->errorCode);
        }

        $count = $this->pdo->query('SELECT COUNT(*) FROM users WHERE email = ' . $this->pdo->quote($input['email']))
            ->fetchColumn();
        $this->assertSame(0, (int) $count, 'The users row must be rolled back.');
    }
}
