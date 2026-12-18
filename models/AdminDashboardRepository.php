<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;
use PDOException;
use Throwable;

class AdminDashboardRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    private function row(string $sql, array $params = []): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function adminProfile(int $userId): ?array
    {
        return $this->row(
            "SELECT u.user_id, u.full_name, u.email, a.admin_role
               FROM users u
               JOIN admins a ON a.user_id = u.user_id
              WHERE u.user_id = ? AND u.role = 'ADMIN'
                AND u.account_status = 'ACTIVE' AND u.approval_status = 'approved'
              LIMIT 1",
            [$userId]
        );
    }

    /** @return array<string, int> */
    public function overview(): array
    {
        $row = $this->row(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE role = 'PATIENT' AND account_status = 'ACTIVE') AS patients,
                (SELECT COUNT(*) FROM doctors d JOIN users u ON u.user_id = d.user_id
                  WHERE u.approval_status = 'approved' AND u.account_status = 'ACTIVE'
                    AND d.status = 'ACTIVE') AS doctors,
                (SELECT COUNT(*) FROM nurses n JOIN users u ON u.user_id = n.user_id
                  WHERE u.approval_status = 'approved' AND u.account_status = 'ACTIVE'
                    AND n.status = 'ACTIVE') AS nurses,
                (SELECT COUNT(*) FROM departments WHERE status = 'ACTIVE') AS departments,
                (SELECT COUNT(*) FROM services) AS resources,
                (SELECT COUNT(*) FROM inventory WHERE quantity <= low_stock_threshold) AS low_stock,
                (SELECT COUNT(*) FROM users
                  WHERE role IN ('DOCTOR', 'NURSE') AND account_status = 'INACTIVE'
                    AND approval_status = 'pending') AS pending_staff_requests"
        ) ?? [];

        return array_map('intval', $row);
    }

    /** @return list<array<string, mixed>> */
    public function staff(): array
    {
        $rows = $this->rows(
            'SELECT staff_id AS id, full_name AS name, position, clinic, shift, is_active AS active
               FROM admin_staff ORDER BY full_name, staff_id'
        );
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'position' => (string) $row['position'],
            'clinic' => (string) $row['clinic'],
            'shift' => (string) $row['shift'],
            'active' => (bool) $row['active'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function staffRequests(): array
    {
        return $this->rows(
            "SELECT u.user_id AS id, u.full_name AS name,
                    LOWER(u.role) AS role, dep.name AS specialty,
                    u.license_number AS licenseId, DATE(u.created_at) AS submitted,
                    'pending' AS status
               FROM users u
               LEFT JOIN doctors d ON d.user_id = u.user_id
               LEFT JOIN nurses n ON n.user_id = u.user_id
               LEFT JOIN departments dep
                 ON dep.department_id = COALESCE(d.department_id, n.department_id)
              WHERE u.role IN ('DOCTOR', 'NURSE')
                AND u.account_status = 'INACTIVE' AND u.approval_status = 'pending'
              ORDER BY u.created_at, u.user_id"
        );
    }

    public function approveStaffRequest(int $requestId): void
    {
        $this->decideStaffRequest($requestId, true);
    }

    public function rejectStaffRequest(int $requestId): void
    {
        $this->decideStaffRequest($requestId, false);
    }

    private function decideStaffRequest(int $requestId, bool $approve): void
    {
        $this->db->beginTransaction();
        try {
            $request = $this->row(
                "SELECT user_id, role FROM users
                  WHERE user_id = ? AND role IN ('DOCTOR', 'NURSE')
                    AND account_status = 'INACTIVE' AND approval_status = 'pending'
                  FOR UPDATE",
                [$requestId]
            );
            if ($request === null) {
                throw new DashboardException('Staff request not found.', 404);
            }

            if ($approve) {
                $this->db->prepare(
                    "UPDATE users SET account_status = 'ACTIVE', approval_status = 'approved' WHERE user_id = ?"
                )->execute([$requestId]);
                $table = $request['role'] === 'DOCTOR' ? 'doctors' : 'nurses';
                $this->db->prepare("UPDATE {$table} SET status = 'ACTIVE' WHERE user_id = ?")->execute([$requestId]);
                if ($request['role'] === 'DOCTOR') {
                    $this->db->prepare(
                        'INSERT INTO doctor_profiles (user_id) VALUES (?)
                         ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)'
                    )->execute([$requestId]);
                }
            } else {
                $this->db->prepare(
                    "UPDATE users SET account_status = 'SUSPENDED', approval_status = 'rejected' WHERE user_id = ?"
                )->execute([$requestId]);
                $table = $request['role'] === 'DOCTOR' ? 'doctors' : 'nurses';
                $this->db->prepare("UPDATE {$table} SET status = 'INACTIVE' WHERE user_id = ?")->execute([$requestId]);
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /** @return list<array<string, mixed>> */
    public function departments(): array
    {
        $rows = $this->rows(
            "SELECT d.department_id AS id, d.name, COALESCE(x.name_ar, '') AS arName,
                    COALESCE(x.lead_name, '') AS lead, COALESCE(x.clinic_name, '') AS clinic,
                    CASE WHEN d.status = 'ACTIVE' THEN 'active' ELSE 'archived' END AS status,
                    COUNT(DISTINCT doc.user_id) AS doctor_count
               FROM departments d
               LEFT JOIN admin_department_details x ON x.department_id = d.department_id
               LEFT JOIN doctors doc ON doc.department_id = d.department_id
              GROUP BY d.department_id, d.name, x.name_ar, x.lead_name, x.clinic_name, d.status
              ORDER BY d.name"
        );
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'arName' => (string) $row['arName'],
            'lead' => (string) $row['lead'],
            'clinic' => (string) $row['clinic'],
            'status' => (string) $row['status'],
            'doctor_count' => (int) $row['doctor_count'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function doctors(): array
    {
        $rows = $this->rows(
            "SELECT d.user_id AS id, u.full_name AS name,
                    COALESCE(dp.full_name_ar, '') AS arName,
                    d.department_id AS departmentId, dep.name AS departmentName,
                    COALESCE(NULLIF(x.specialty, ''), dep.name) AS specialty,
                    COALESCE(d.title, '') AS title, COALESCE(dp.clinic_en, '') AS clinic,
                    d.consultation_price AS fee,
                    (d.status = 'ACTIVE' AND u.account_status = 'ACTIVE') AS active
               FROM doctors d
               JOIN users u ON u.user_id = d.user_id
               JOIN departments dep ON dep.department_id = d.department_id
               LEFT JOIN doctor_profiles dp ON dp.user_id = d.user_id
               LEFT JOIN admin_doctor_details x ON x.user_id = d.user_id
              WHERE u.role = 'DOCTOR' AND u.approval_status = 'approved'
              ORDER BY u.full_name, d.user_id"
        );
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'arName' => (string) $row['arName'],
            'departmentId' => (int) $row['departmentId'],
            'departmentName' => (string) $row['departmentName'],
            'specialty' => (string) $row['specialty'],
            'title' => (string) $row['title'],
            'clinic' => (string) $row['clinic'],
            'fee' => (float) $row['fee'],
            'active' => (bool) $row['active'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function nurses(): array
    {
        $rows = $this->rows(
            "SELECT n.user_id AS id, u.full_name AS name,
                    COALESCE(n.position, 'Nurse') AS position, dep.name AS clinic,
                    COALESCE(n.shift, 'Unassigned') AS shift,
                    (n.status = 'ACTIVE' AND u.account_status = 'ACTIVE') AS active
               FROM nurses n
               JOIN users u ON u.user_id = n.user_id
               JOIN departments dep ON dep.department_id = n.department_id
              WHERE u.role = 'NURSE' AND u.approval_status = 'approved'
              ORDER BY u.full_name, n.user_id"
        );
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'position' => (string) $row['position'],
            'clinic' => (string) $row['clinic'],
            'shift' => (string) $row['shift'],
            'active' => (bool) $row['active'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function resources(): array
    {
        $rows = $this->rows(
            "SELECT service_code AS id, name_en AS name, COALESCE(name_ar, '') AS arName,
                    category, price, COALESCE(duration, '') AS duration,
                    COALESCE(clinic_en, '') AS clinic,
                    COALESCE(preparation_en, '') AS preparation
               FROM services ORDER BY category, name_en"
        );
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'name' => (string) $row['name'],
            'arName' => (string) $row['arName'],
            'category' => (string) $row['category'],
            'price' => (float) $row['price'],
            'duration' => (string) $row['duration'],
            'clinic' => (string) $row['clinic'],
            'preparation' => (string) $row['preparation'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function inventory(): array
    {
        $rows = $this->rows(
            'SELECT inventory_id AS id, item_name AS name, category, quantity,
                    low_stock_threshold AS threshold
               FROM inventory ORDER BY item_name, inventory_id'
        );
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'category' => (string) $row['category'],
            'quantity' => (int) $row['quantity'],
            'threshold' => (int) $row['threshold'],
        ], $rows);
    }

    /** @param array{name:string,position:string,clinic:string,shift:string,active:bool} $staff */
    public function createStaff(array $staff): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO admin_staff (full_name, position, clinic, shift, is_active)
             VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $staff['name'], $staff['position'], $staff['clinic'], $staff['shift'], (int) $staff['active'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array{name:string,position:string,clinic:string,shift:string,active:bool} $staff */
    public function updateStaff(int $staffId, array $staff): void
    {
        $this->assertExists('SELECT 1 FROM admin_staff WHERE staff_id = ?', [$staffId], 'Staff member not found.');
        $this->db->prepare(
            'UPDATE admin_staff SET full_name = ?, position = ?, clinic = ?, shift = ?, is_active = ?
              WHERE staff_id = ?'
        )->execute([
            $staff['name'], $staff['position'], $staff['clinic'], $staff['shift'],
            (int) $staff['active'], $staffId,
        ]);
    }

    public function deleteStaff(int $staffId): void
    {
        $this->deleteById('DELETE FROM admin_staff WHERE staff_id = ?', [$staffId], 'Staff member not found.');
    }

    /** @param array{name:string,arName:string,lead:string,clinic:string,status:string} $department */
    public function createDepartment(array $department): int
    {
        $this->assertDepartmentNameAvailable($department['name']);
        $this->db->beginTransaction();
        try {
            $status = $department['status'] === 'active' ? 'ACTIVE' : 'INACTIVE';
            $this->db->prepare('INSERT INTO departments (name, status) VALUES (?, ?)')->execute([
                $department['name'], $status,
            ]);
            $id = (int) $this->db->lastInsertId();
            $this->saveDepartmentDetails($id, $department);
            $this->db->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array{name:string,arName:string,lead:string,clinic:string,status:string} $department */
    public function updateDepartment(int $departmentId, array $department): void
    {
        $this->assertExists(
            'SELECT 1 FROM departments WHERE department_id = ?',
            [$departmentId],
            'Department not found.'
        );
        $this->assertDepartmentNameAvailable($department['name'], $departmentId);
        $this->db->beginTransaction();
        try {
            $status = $department['status'] === 'active' ? 'ACTIVE' : 'INACTIVE';
            $this->db->prepare('UPDATE departments SET name = ?, status = ? WHERE department_id = ?')
                ->execute([$department['name'], $status, $departmentId]);
            $this->saveDepartmentDetails($departmentId, $department);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function setDepartmentStatus(int $departmentId, string $status): void
    {
        $this->assertExists(
            'SELECT 1 FROM departments WHERE department_id = ?',
            [$departmentId],
            'Department not found.'
        );
        $databaseStatus = $status === 'active' ? 'ACTIVE' : 'INACTIVE';
        $this->db->prepare('UPDATE departments SET status = ? WHERE department_id = ?')
            ->execute([$databaseStatus, $departmentId]);
    }

    public function deleteDepartment(int $departmentId): void
    {
        $this->assertExists(
            'SELECT 1 FROM departments WHERE department_id = ?',
            [$departmentId],
            'Department not found.'
        );
        $references = (int) $this->row(
            'SELECT
                (SELECT COUNT(*) FROM doctors WHERE department_id = ?) +
                (SELECT COUNT(*) FROM nurses WHERE department_id = ?) +
                (SELECT COUNT(*) FROM admission_logs WHERE department_id = ?) AS total',
            [$departmentId, $departmentId, $departmentId]
        )['total'];
        if ($references > 0) {
            throw new DashboardException('Reassign linked records before deleting this department.', 409);
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM admin_department_details WHERE department_id = ?')->execute([$departmentId]);
            $this->db->prepare('DELETE FROM departments WHERE department_id = ?')->execute([$departmentId]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * New doctors must register through the existing signup flow so their
     * identity and credentials are established before staff approval.
     *
     * @param array<string, mixed> $doctor
     */
    public function createDoctor(array $doctor): never
    {
        throw new DashboardException(
            'New doctors must register through the staff signup flow and be approved.',
            409
        );
    }

    /** @param array{name:string,arName:string,departmentId:int,specialty:string,title:string,clinic:string,fee:float,active:bool} $doctor */
    public function updateDoctor(int $doctorId, array $doctor): void
    {
        $this->assertExists(
            "SELECT 1 FROM doctors d JOIN users u ON u.user_id = d.user_id
              WHERE d.user_id = ? AND u.approval_status = 'approved'",
            [$doctorId],
            'Doctor not found.'
        );
        $this->assertExists(
            'SELECT 1 FROM departments WHERE department_id = ?',
            [$doctor['departmentId']],
            'Department not found.'
        );

        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE users SET full_name = ? WHERE user_id = ?')
                ->execute([$doctor['name'], $doctorId]);
            $this->db->prepare(
                'UPDATE doctors SET department_id = ?, title = ?, consultation_price = ?, status = ?
                  WHERE user_id = ?'
            )->execute([
                $doctor['departmentId'], $doctor['title'], $doctor['fee'],
                $doctor['active'] ? 'ACTIVE' : 'INACTIVE', $doctorId,
            ]);
            $this->db->prepare(
                'INSERT INTO doctor_profiles (user_id, full_name_ar, clinic_en)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE full_name_ar = VALUES(full_name_ar), clinic_en = VALUES(clinic_en)'
            )->execute([$doctorId, $doctor['arName'] ?: null, $doctor['clinic']]);
            $this->db->prepare(
                'INSERT INTO admin_doctor_details (user_id, specialty)
                 VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE specialty = VALUES(specialty)'
            )->execute([$doctorId, $doctor['specialty']]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function deleteDoctor(int $doctorId): void
    {
        $imageUrl = $this->hardDeleteProvider($doctorId, 'DOCTOR');
        $this->removeUploadedDoctorImage($imageUrl);
    }

    public function deleteNurse(int $nurseId): void
    {
        $this->hardDeleteProvider($nurseId, 'NURSE');
    }

    private function hardDeleteProvider(int $userId, string $expectedRole): ?string
    {
        $this->db->beginTransaction();
        try {
            $user = $this->row('SELECT role FROM users WHERE user_id = ? FOR UPDATE', [$userId]);
            if ($user === null) {
                throw new DashboardException('User not found.', 404);
            }
            if (!in_array($user['role'], ['DOCTOR', 'NURSE'], true) || $user['role'] !== $expectedRole) {
                throw new DashboardException('Only the matching doctor or nurse account can be deleted.', 403);
            }

            $imageUrl = null;
            if ($expectedRole === 'DOCTOR') {
                $profile = $this->row('SELECT image_url FROM doctor_profiles WHERE user_id = ?', [$userId]);
                $imageUrl = is_string($profile['image_url'] ?? null) ? $profile['image_url'] : null;

                $this->db->prepare(
                    'DELETE pi FROM prescription_items pi
                      JOIN prescriptions p ON p.prescription_id = pi.prescription_id
                     WHERE p.doctor_id = ?
                        OR p.appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)'
                )->execute([$userId, $userId]);
                $this->db->prepare(
                    'DELETE FROM patient_reviews
                      WHERE appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)'
                )->execute([$userId]);
                $this->db->prepare(
                    'DELETE FROM appointment_requests
                      WHERE doctor_id = ?
                         OR appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)'
                )->execute([$userId, $userId]);
                $this->db->prepare(
                    'DELETE FROM prescriptions
                      WHERE doctor_id = ?
                         OR appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)'
                )->execute([$userId, $userId]);
                $this->db->prepare('DELETE FROM nurse_tasks WHERE doctor_id = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM nurse_doctor_assignments WHERE doctor_id = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM appointments WHERE doctor_id = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM admin_doctor_details WHERE user_id = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM doctor_profiles WHERE user_id = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM doctors WHERE user_id = ?')->execute([$userId]);
            } else {
                $this->db->prepare('UPDATE appointment_requests SET handled_by = NULL WHERE handled_by = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM nurse_tasks WHERE nurse_id = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM nurse_doctor_assignments WHERE nurse_id = ?')->execute([$userId]);
                $this->db->prepare('DELETE FROM nurses WHERE user_id = ?')->execute([$userId]);
            }

            $this->db->prepare('DELETE FROM chat_messages WHERE user_id = ?')->execute([$userId]);
            $this->db->prepare('UPDATE patient_vitals SET recorded_by = NULL WHERE recorded_by = ?')->execute([$userId]);
            $this->db->prepare('DELETE FROM patient_vitals_old WHERE recorded_by = ?')->execute([$userId]);
            $statement = $this->db->prepare('DELETE FROM users WHERE user_id = ? AND role = ?');
            $statement->execute([$userId, $expectedRole]);
            if ($statement->rowCount() !== 1) {
                throw new DashboardException('User not found.', 404);
            }

            $this->db->commit();

            return $imageUrl;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function removeUploadedDoctorImage(?string $imageUrl): void
    {
        if ($imageUrl === null || trim($imageUrl) === '') {
            return;
        }

        $urlPath = parse_url($imageUrl, PHP_URL_PATH);
        if (!is_string($urlPath)) {
            return;
        }
        $relativePath = ltrim(str_replace('\\', '/', $urlPath), '/');
        $uploadPrefix = 'views/assets/uploads/doctors/';
        if (strpos($relativePath, $uploadPrefix) !== 0) {
            return;
        }

        $projectRoot = dirname(__DIR__);
        $uploadRoot = realpath($projectRoot . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'doctors');
        $filePath = realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($uploadRoot === false || $filePath === false || !is_file($filePath)) {
            return;
        }

        $uploadRootPrefix = rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (strncasecmp($filePath, $uploadRootPrefix, strlen($uploadRootPrefix)) !== 0) {
            return;
        }
        if (!unlink($filePath)) {
            error_log('Could not remove uploaded doctor image after deleting the doctor account.');
        }
    }

    /** @param array{name:string,arName:string,category:string,price:float,duration:string,clinic:string,preparation:string} $resource */
    public function createResource(array $resource): string
    {
        $code = 'ADM-' . strtoupper(bin2hex(random_bytes(6)));
        $this->db->prepare(
            'INSERT INTO services
                (service_code, name_en, name_ar, price, category, duration, clinic_en, preparation_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $code, $resource['name'], $resource['arName'] ?: null, $resource['price'],
            $resource['category'], $resource['duration'], $resource['clinic'], $resource['preparation'],
        ]);
        return $code;
    }

    /** @param array{name:string,arName:string,category:string,price:float,duration:string,clinic:string,preparation:string} $resource */
    public function updateResource(string $code, array $resource): void
    {
        $statement = $this->db->prepare(
            'UPDATE services SET name_en = ?, name_ar = ?, price = ?, category = ?,
                    duration = ?, clinic_en = ?, preparation_en = ?
              WHERE service_code = ?'
        );
        $statement->execute([
            $resource['name'], $resource['arName'] ?: null, $resource['price'],
            $resource['category'], $resource['duration'], $resource['clinic'],
            $resource['preparation'], $code,
        ]);
        if ($statement->rowCount() === 0 && $this->row('SELECT 1 FROM services WHERE service_code = ?', [$code]) === null) {
            throw new DashboardException('Resource not found.', 404);
        }
    }

    public function deleteResource(string $code): void
    {
        try {
            $statement = $this->db->prepare('DELETE FROM services WHERE service_code = ?');
            $statement->execute([$code]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                throw new DashboardException('This resource is linked to existing records and cannot be deleted.', 409);
            }
            throw $exception;
        }
        if ($statement->rowCount() === 0) {
            throw new DashboardException('Resource not found.', 404);
        }
    }

    /** @param array{name:string,category:string,quantity:int,threshold:int} $item */
    public function createInventory(array $item): int
    {
        $this->db->prepare(
            'INSERT INTO inventory (item_name, category, quantity, low_stock_threshold)
             VALUES (?, ?, ?, ?)'
        )->execute([$item['name'], $item['category'], $item['quantity'], $item['threshold']]);
        return (int) $this->db->lastInsertId();
    }

    /** @param array{name:string,category:string,quantity:int,threshold:int} $item */
    public function updateInventory(int $inventoryId, array $item): void
    {
        $this->assertExists(
            'SELECT 1 FROM inventory WHERE inventory_id = ?',
            [$inventoryId],
            'Inventory item not found.'
        );
        $this->db->prepare(
            'UPDATE inventory SET item_name = ?, category = ?, quantity = ?, low_stock_threshold = ?
              WHERE inventory_id = ?'
        )->execute([$item['name'], $item['category'], $item['quantity'], $item['threshold'], $inventoryId]);
    }

    public function deleteInventory(int $inventoryId): void
    {
        $this->deleteById(
            'DELETE FROM inventory WHERE inventory_id = ?',
            [$inventoryId],
            'Inventory item not found.'
        );
    }

    public function decreaseInventory(int $inventoryId): void
    {
        $statement = $this->db->prepare(
            'UPDATE inventory
                SET quantity = CASE WHEN quantity > 0 THEN quantity - 1 ELSE 0 END
              WHERE inventory_id = ?'
        );
        $statement->execute([$inventoryId]);
        if ($this->row('SELECT 1 FROM inventory WHERE inventory_id = ?', [$inventoryId]) === null) {
            throw new DashboardException('Inventory item not found.', 404);
        }
    }

    /** @param array{name:string,arName:string,lead:string,clinic:string,status:string} $department */
    private function saveDepartmentDetails(int $departmentId, array $department): void
    {
        $this->db->prepare(
            'INSERT INTO admin_department_details (department_id, name_ar, lead_name, clinic_name)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE name_ar = VALUES(name_ar),
                lead_name = VALUES(lead_name), clinic_name = VALUES(clinic_name)'
        )->execute([
            $departmentId, $department['arName'] ?: null, $department['lead'], $department['clinic'],
        ]);
    }

    private function assertDepartmentNameAvailable(string $name, ?int $exceptId = null): void
    {
        $sql = 'SELECT 1 FROM departments WHERE LOWER(name) = LOWER(?)';
        $params = [$name];
        if ($exceptId !== null) {
            $sql .= ' AND department_id <> ?';
            $params[] = $exceptId;
        }
        if ($this->row($sql . ' LIMIT 1', $params) !== null) {
            throw new DashboardException('A department with this name already exists.', 409);
        }
    }

    /** @param list<mixed> $params */
    private function assertExists(string $sql, array $params, string $message): void
    {
        if ($this->row($sql, $params) === null) {
            throw new DashboardException($message, 404);
        }
    }

    /** @param list<mixed> $params */
    private function deleteById(string $sql, array $params, string $message): void
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        if ($statement->rowCount() === 0) {
            throw new DashboardException($message, 404);
        }
    }
}
