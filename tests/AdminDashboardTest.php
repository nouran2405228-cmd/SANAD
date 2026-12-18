<?php

declare(strict_types=1);

namespace Sanad\Tests;

use PHPUnit\Framework\TestCase;
use Sanad\Controllers\AdminDashboardController;
use Sanad\Controllers\CsrfGuard;
use Sanad\Controllers\SessionManager;
use Sanad\Models\AdminDashboardRepository;
use Sanad\Models\AdminDashboardValidator;
use Sanad\Models\DashboardException;
use Sanad\Models\SignUpRequest;

final class AdminDashboardTest extends TestCase
{
    private bool $hadSession = false;
    private array $originalSession = [];

    protected function setUp(): void
    {
        $this->hadSession = isset($_SESSION);
        $this->originalSession = $_SESSION ?? [];
    }

    protected function tearDown(): void
    {
        if ($this->hadSession) {
            $_SESSION = $this->originalSession;
        } else {
            unset($_SESSION);
        }
    }

    public function testValidatorNormalizesAndAcceptsInventoryPayload(): void
    {
        $item = (new AdminDashboardValidator())->validate('inventory', [
            'name' => '  Surgical gloves  ',
            'category' => 'PPE',
            'quantity' => '0',
            'threshold' => '12',
        ]);

        $this->assertSame([
            'name' => 'Surgical gloves',
            'category' => 'PPE',
            'quantity' => 0,
            'threshold' => 12,
        ], $item);
    }

    public function testValidatorRejectsNegativeStockAndUnknownCategories(): void
    {
        $validator = new AdminDashboardValidator();
        foreach ([
            ['name' => 'Gloves', 'category' => 'PPE', 'quantity' => '-1', 'threshold' => '2'],
            ['name' => 'Gloves', 'category' => 'Other', 'quantity' => '1', 'threshold' => '2'],
        ] as $input) {
            try {
                $validator->validate('inventory', $input);
                $this->fail('Invalid inventory data must be rejected.');
            } catch (DashboardException $exception) {
                $this->assertSame(422, $exception->getCode());
            }
        }
    }

    public function testInventoryUpdateAcceptsExistingZeroId(): void
    {
        $_SESSION = ['user_id' => 10, 'role' => 'ADMIN'];
        $repository = $this->createMock(AdminDashboardRepository::class);
        $repository->method('adminProfile')->willReturn([
            'user_id' => 10,
            'admin_role' => 'hospital_admin',
        ]);
        $repository->expects($this->once())
            ->method('updateInventory')
            ->with(0, [
                'name' => 'Gloves',
                'category' => 'PPE',
                'quantity' => 4,
                'threshold' => 2,
            ]);

        $controller = $this->controller($repository, true);
        $result = $controller->handle('POST', [], [
            'csrf_token' => 'csrf-token',
            'action' => 'update_inventory',
            'id' => '0',
            'name' => 'Gloves',
            'category' => 'PPE',
            'quantity' => '4',
            'threshold' => '2',
        ]);

        $this->assertSame([], $result);
    }

    public function testHospitalAdminSubtypeIsRequiredFromDatabaseProfile(): void
    {
        $_SESSION = ['user_id' => 10, 'role' => 'ADMIN'];
        $repository = $this->createMock(AdminDashboardRepository::class);
        $repository->expects($this->once())
            ->method('adminProfile')
            ->with(10)
            ->willReturn(['user_id' => 10, 'admin_role' => 'hr_manager']);

        $controller = $this->controller($repository, true);
        $this->expectException(DashboardException::class);
        $this->expectExceptionCode(403);
        $controller->handle('GET', ['action' => 'init'], []);
    }

    public function testMissingSessionIsRejected(): void
    {
        unset($_SESSION);
        $repository = $this->createMock(AdminDashboardRepository::class);
        $repository->expects($this->never())->method('adminProfile');

        $controller = $this->controller($repository, true);
        $this->expectException(DashboardException::class);
        $this->expectExceptionCode(401);
        $controller->handle('GET', ['action' => 'init'], []);
    }

    public function testPostRequiresValidCsrfToken(): void
    {
        $_SESSION = ['user_id' => 10, 'role' => 'ADMIN'];
        $repository = $this->createMock(AdminDashboardRepository::class);
        $repository->method('adminProfile')->willReturn([
            'user_id' => 10,
            'admin_role' => 'hospital_admin',
        ]);

        $controller = $this->controller($repository, false);
        $this->expectException(DashboardException::class);
        $this->expectExceptionCode(403);
        $controller->handle('POST', [], ['action' => 'delete_staff', 'id' => '1']);
    }

    public function testHospitalAdminCannotSelfRegister(): void
    {
        $request = SignUpRequest::fromInput(['role' => 'hospital_admin']);
        $this->assertNull($request->role);
        $this->assertNull($request->adminRole);
    }

    private function controller(AdminDashboardRepository $repository, bool $csrfValid): AdminDashboardController
    {
        $session = $this->createMock(SessionManager::class);
        $csrf = $this->createMock(CsrfGuard::class);
        $csrf->method('isValid')->willReturn($csrfValid);
        $csrf->method('token')->willReturn('csrf-token');

        return new AdminDashboardController(
            $repository,
            $session,
            $csrf,
            new AdminDashboardValidator()
        );
    }
}
