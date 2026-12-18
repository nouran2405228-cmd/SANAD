<?php

declare(strict_types=1);

namespace Sanad\Models;

use PDO;
use PDOStatement;
use Throwable;

/**
 * DESIGN PATTERN - REPOSITORY
 *
 * The only class that talks to the database for the HR Manager dashboard.
 * Plain SQL (SELECT / INSERT / UPDATE / DELETE) with PDO prepared statements:
 * every value is bound, never concatenated into the query.
 *
 * A refused request throws a DashboardException whose code is the HTTP status
 * (404 not found, 403 not allowed, 422 invalid value).
 */
final class HrManagerRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array{user_id:int, full_name:string, admin_role:string}|null */
    public function adminProfile(int $userId): ?array
    {
        $row = $this->row(
            "SELECT u.user_id, u.full_name, a.admin_role
               FROM users u
               JOIN admins a ON a.user_id = u.user_id
              WHERE u.user_id = ? AND u.role = 'ADMIN'
                AND u.account_status = 'ACTIVE' AND u.approval_status = 'approved'
              LIMIT 1",
            [$userId]
        );

        return $row === null ? null : [
            'user_id' => (int) $row['user_id'],
            'full_name' => (string) $row['full_name'],
            'admin_role' => (string) $row['admin_role'],
        ];
    }

    /** @return list<array{section_key:string,label_en:string,label_ar:string,icon:?string}> */
    public function menu(): array
    {
        $rows = $this->rows(
            "SELECT section_key, label_en, label_ar, icon
               FROM dashboard_menus
              WHERE role = 'ADMIN' AND is_active = 1
              ORDER BY sort_order, menu_id"
        );

        return array_map(static fn (array $row): array => [
            'section_key' => (string) $row['section_key'],
            'label_en' => (string) $row['label_en'],
            'label_ar' => (string) $row['label_ar'],
            'icon' => $row['icon'] === null ? null : (string) $row['icon'],
        ], $rows);
    }

    /** @return array<string,int> */
    public function overview(): array
    {
        $row = $this->row(
            "SELECT
                (SELECT COUNT(*) FROM admin_staff WHERE is_active = 1) AS active_staff,
                (SELECT COUNT(*) FROM users WHERE approval_status = 'pending') AS pending_applicants,
                (SELECT COUNT(*) FROM doctors d JOIN users u ON u.user_id = d.user_id
                  WHERE d.status = 'ACTIVE' AND u.account_status = 'ACTIVE'
                    AND u.approval_status = 'approved') AS active_doctors,
                (SELECT COUNT(*) FROM nurses n JOIN users u ON u.user_id = n.user_id
                  WHERE n.status = 'ACTIVE' AND u.account_status = 'ACTIVE'
                    AND u.approval_status = 'approved') AS active_nurses,
                (SELECT COUNT(*) FROM departments WHERE status = 'ACTIVE') AS active_departments"
        ) ?? [];

        return array_map('intval', $row);
    }

    /** @return list<array<string,mixed>> */
    public function staffRequests(): array
    {
        $rows = $this->rows(
            "SELECT u.user_id AS id, u.full_name AS name, u.email, u.phone_number AS phone,
                    u.license_number AS license_id,
                    IF(u.role = 'ADMIN', COALESCE(a.admin_role, 'admin'), LOWER(u.role)) AS role,
                    dep.name AS department, DATE(u.created_at) AS submitted
               FROM users u
               LEFT JOIN admins a ON a.user_id = u.user_id
               LEFT JOIN doctors d ON d.user_id = u.user_id
               LEFT JOIN nurses n ON n.user_id = u.user_id
               LEFT JOIN departments dep ON dep.department_id = COALESCE(d.department_id, n.department_id)
              WHERE u.approval_status = 'pending'
              ORDER BY u.created_at, u.user_id"
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'email' => (string) $row['email'],
            'phone' => $row['phone'] === null ? null : (string) $row['phone'],
            'role' => (string) $row['role'],
            'specialty' => (string) ($row['department'] ?? 'Administration'),
            'licenseId' => (string) ($row['license_id'] ?? ''),
            'submitted' => (string) $row['submitted'],
            'status' => 'pending',
        ], $rows);
    }

    /**
     * Approves or rejects a pending registration in one transaction.
     *
     * @param string $decision 'approve' or 'reject'
     * @return array{id:int, approval_status:string, account_status:string}
     */
    public function decideStaffRequest(int $userId, string $decision, int $actorId): array
    {
        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw new DashboardException('Decision must be approve or reject.', 422);
        }
        if ($userId === $actorId) {
            throw new DashboardException('You cannot decide your own application.', 403);
        }

        $this->db->beginTransaction();
        try {
            $applicant = $this->row(
                "SELECT role FROM users WHERE user_id = ? AND approval_status = 'pending' FOR UPDATE",
                [$userId]
            );
            if ($applicant === null) {
                throw new DashboardException('Pending applicant not found.', 404);
            }
            $role = (string) $applicant['role'];

            // Privilege safety: only a hospital_admin may decide a hospital_admin applicant.
            if ($role === 'ADMIN' && !$this->mayDecideAdminApplicant($userId, $actorId)) {
                throw new DashboardException('Only a hospital administrator can decide this application.', 403);
            }

            $approve = $decision === 'approve';
            $this->run(
                'UPDATE users SET account_status = ?, approval_status = ? WHERE user_id = ?',
                $approve ? ['ACTIVE', 'approved', $userId] : ['INACTIVE', 'rejected', $userId]
            );

            if ($role === 'DOCTOR' || $role === 'NURSE') {
                $table = $role === 'DOCTOR' ? 'doctors' : 'nurses';
                $this->run("UPDATE {$table} SET status = ? WHERE user_id = ?", [$approve ? 'ACTIVE' : 'INACTIVE', $userId]);
            }
            if ($approve && $role === 'DOCTOR') {
                $this->run(
                    'INSERT INTO doctor_profiles (user_id)
                     SELECT ? FROM DUAL
                      WHERE EXISTS (SELECT 1 FROM doctors WHERE user_id = ?)
                        AND NOT EXISTS (SELECT 1 FROM doctor_profiles WHERE user_id = ?)',
                    [$userId, $userId, $userId]
                );
            }

            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        $row = $this->row('SELECT approval_status, account_status FROM users WHERE user_id = ?', [$userId]) ?? [];

        return [
            'id' => $userId,
            'approval_status' => (string) ($row['approval_status'] ?? ''),
            'account_status' => (string) ($row['account_status'] ?? ''),
        ];
    }

    /**
     * @param array{search:?string, shift:?string, active:?int, limit:int, offset:int} $filters
     * @return list<array<string,mixed>>
     */
    public function staffList(array $filters): array
    {
        $where = [];
        $params = [];

        if ($filters['search'] !== null) {
            $like = '%' . $filters['search'] . '%';
            $where[] = '(full_name LIKE ? OR position LIKE ? OR clinic LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($filters['shift'] !== null) {
            $where[] = 'shift = ?';
            $params[] = $filters['shift'];
        }
        if ($filters['active'] !== null) {
            $where[] = 'is_active = ?';
            $params[] = $filters['active'];
        }

        $sql = 'SELECT staff_id AS id, full_name AS name, position, clinic, shift,
                       is_active AS active, created_at, updated_at
                  FROM admin_staff'
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY full_name, staff_id LIMIT ? OFFSET ?';
        array_push($params, $filters['limit'], $filters['offset']);

        return array_map([$this, 'staffRow'], $this->rows($sql, $params));
    }

    /** @return array<string,mixed> */
    public function staffMember(int $staffId): array
    {
        $row = $this->row(
            'SELECT staff_id AS id, full_name AS name, position, clinic, shift,
                    is_active AS active, created_at, updated_at
               FROM admin_staff WHERE staff_id = ?',
            [$staffId]
        );

        return $this->staffRow($row ?? throw new DashboardException('Staff member not found.', 404));
    }

    /**
     * @param array{name:string, position:string, clinic:string, shift:string, active:bool} $staff
     * @return array<string,mixed>
     */
    public function createStaff(array $staff): array
    {
        $this->run(
            'INSERT INTO admin_staff (full_name, position, clinic, shift, is_active) VALUES (?, ?, ?, ?, ?)',
            [$staff['name'], $staff['position'], $staff['clinic'], $staff['shift'], (int) $staff['active']]
        );

        return $this->staffMember((int) $this->db->lastInsertId());
    }

    /**
     * @param array{name:string, position:string, clinic:string, shift:string, active:bool} $staff
     * @return array<string,mixed>
     */
    public function updateStaff(int $staffId, array $staff): array
    {
        $this->staffMember($staffId); // 404 when it does not exist
        $this->run(
            'UPDATE admin_staff
                SET full_name = ?, position = ?, clinic = ?, shift = ?, is_active = ?
              WHERE staff_id = ?',
            [$staff['name'], $staff['position'], $staff['clinic'], $staff['shift'], (int) $staff['active'], $staffId]
        );

        return $this->staffMember($staffId);
    }

    /** @return array<string,mixed> */
    public function toggleStaffActive(int $staffId): array
    {
        $this->staffMember($staffId); // 404 when it does not exist
        $this->run('UPDATE admin_staff SET is_active = 1 - is_active WHERE staff_id = ?', [$staffId]);

        return $this->staffMember($staffId);
    }

    public function deleteStaff(int $staffId): void
    {
        if ($this->run('DELETE FROM admin_staff WHERE staff_id = ?', [$staffId]) === 0) {
            throw new DashboardException('Staff member not found.', 404);
        }
    }

    /** @return list<array<string,mixed>> */
    public function doctors(): array
    {
        return array_map([$this, 'doctorRow'], $this->rows($this->doctorSelect() . ' ORDER BY u.full_name, d.user_id'));
    }

    /**
     * Creates the doctor profile (and its users row) in one transaction.
     *
     * @param array<string,mixed> $doctor
     * @return array<string,mixed>
     */
    public function createDoctor(array $doctor): array
    {
        $this->assertDepartmentExists($doctor['departmentId']);

        $doctorId = $this->inTransaction(function () use ($doctor): int {
            $userId = $this->insertProfileAccount($doctor['name'], 'DOCTOR');
            $this->run(
                'INSERT INTO doctors (user_id, department_id, title, consultation_price, status) VALUES (?, ?, ?, ?, ?)',
                [$userId, $doctor['departmentId'], $doctor['title'], $doctor['fee'], $doctor['active'] ? 'ACTIVE' : 'INACTIVE']
            );
            $this->saveDoctorDetails($userId, $doctor);

            return $userId;
        });

        return $this->doctor($doctorId);
    }

    /**
     * @param array<string,mixed> $doctor
     * @return array<string,mixed>
     */
    public function updateDoctor(int $doctorId, array $doctor): array
    {
        $this->doctor($doctorId); // 404 when it does not exist
        $this->assertDepartmentExists($doctor['departmentId']);

        $this->inTransaction(function () use ($doctorId, $doctor): void {
            $this->run('UPDATE users SET full_name = ? WHERE user_id = ?', [$doctor['name'], $doctorId]);
            $this->run(
                'UPDATE doctors SET department_id = ?, title = ?, consultation_price = ?, status = ? WHERE user_id = ?',
                [$doctor['departmentId'], $doctor['title'], $doctor['fee'], $doctor['active'] ? 'ACTIVE' : 'INACTIVE', $doctorId]
            );
            $this->saveDoctorDetails($doctorId, $doctor);
        });

        return $this->doctor($doctorId);
    }

    public function deleteDoctor(int $doctorId): void
    {
        $imageUrl = $this->hardDeleteProvider($doctorId, 'DOCTOR');
        $this->removeUploadedDoctorImage($imageUrl);
    }

    /** @return list<array<string,mixed>> */
    public function nurses(): array
    {
        return array_map(
            [$this, 'nurseRow'],
            $this->rows($this->nurseSelect() . ' ORDER BY u.full_name, n.user_id')
        );
    }

    /**
     * Creates the nurse profile (and its users row) in one transaction.
     *
     * @param array<string,mixed> $nurse
     * @return array<string,mixed>
     */
    public function createNurse(array $nurse): array
    {
        $this->assertActiveDepartment($nurse['departmentId']);

        $nurseId = $this->inTransaction(function () use ($nurse): int {
            $userId = $this->insertProfileAccount($nurse['name'], 'NURSE');
            $this->run(
                'INSERT INTO nurses (user_id, department_id, staff_id, shift, position, status) VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $userId, $nurse['departmentId'], $this->newStaffCode($userId),
                    $nurse['shift'] === 'Unassigned' ? null : $nurse['shift'],
                    $nurse['position'], $nurse['active'] ? 'ACTIVE' : 'INACTIVE',
                ]
            );

            return $userId;
        });

        return $this->nurse($nurseId);
    }

    /**
     * @param array<string,mixed> $nurse
     * @return array<string,mixed>
     */
    public function updateNurse(int $nurseId, array $nurse): array
    {
        $this->nurse($nurseId); // 404 when it does not exist
        $this->assertActiveDepartment($nurse['departmentId']);

        $this->inTransaction(function () use ($nurseId, $nurse): void {
            $this->run('UPDATE users SET full_name = ? WHERE user_id = ?', [$nurse['name'], $nurseId]);
            $this->run(
                'UPDATE nurses SET shift = ?, position = ?, department_id = ?, status = ? WHERE user_id = ?',
                [
                    $nurse['shift'] === 'Unassigned' ? null : $nurse['shift'],
                    $nurse['position'], $nurse['departmentId'], $nurse['active'] ? 'ACTIVE' : 'INACTIVE', $nurseId,
                ]
            );
        });

        return $this->nurse($nurseId);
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

                $this->run(
                    'DELETE pi FROM prescription_items pi
                      JOIN prescriptions p ON p.prescription_id = pi.prescription_id
                     WHERE p.doctor_id = ?
                        OR p.appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)',
                    [$userId, $userId]
                );
                $this->run(
                    'DELETE FROM patient_reviews
                      WHERE appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)',
                    [$userId]
                );
                $this->run(
                    'DELETE FROM appointment_requests
                      WHERE doctor_id = ?
                         OR appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)',
                    [$userId, $userId]
                );
                $this->run(
                    'DELETE FROM prescriptions
                      WHERE doctor_id = ?
                         OR appointment_id IN (SELECT appointment_id FROM appointments WHERE doctor_id = ?)',
                    [$userId, $userId]
                );
                $this->run('DELETE FROM nurse_tasks WHERE doctor_id = ?', [$userId]);
                $this->run('DELETE FROM nurse_doctor_assignments WHERE doctor_id = ?', [$userId]);
                $this->run('DELETE FROM appointments WHERE doctor_id = ?', [$userId]);
                $this->run('DELETE FROM admin_doctor_details WHERE user_id = ?', [$userId]);
                $this->run('DELETE FROM doctor_profiles WHERE user_id = ?', [$userId]);
                $this->run('DELETE FROM doctors WHERE user_id = ?', [$userId]);
            } else {
                $this->run('UPDATE appointment_requests SET handled_by = NULL WHERE handled_by = ?', [$userId]);
                $this->run('DELETE FROM nurse_tasks WHERE nurse_id = ?', [$userId]);
                $this->run('DELETE FROM nurse_doctor_assignments WHERE nurse_id = ?', [$userId]);
                $this->run('DELETE FROM nurses WHERE user_id = ?', [$userId]);
            }

            $this->run('DELETE FROM chat_messages WHERE user_id = ?', [$userId]);
            $this->run('UPDATE patient_vitals SET recorded_by = NULL WHERE recorded_by = ?', [$userId]);
            $this->run('DELETE FROM patient_vitals_old WHERE recorded_by = ?', [$userId]);
            if ($this->run('DELETE FROM users WHERE user_id = ? AND role = ?', [$userId, $expectedRole]) !== 1) {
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

    /** @return list<array<string,mixed>> */
    public function departments(): array
    {
        $rows = $this->rows(
            "SELECT d.department_id AS id, d.name, COALESCE(x.name_ar, '') AS ar_name,
                    COALESCE(x.lead_name, '') AS lead, COALESCE(x.clinic_name, '') AS clinic,
                    IF(d.status = 'ACTIVE', 'active', 'archived') AS status,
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
            'arName' => (string) $row['ar_name'],
            'lead' => (string) $row['lead'],
            'clinic' => (string) $row['clinic'],
            'status' => (string) $row['status'],
            'doctor_count' => (int) $row['doctor_count'],
        ], $rows);
    }

    /**
     * Quick-add used by the doctor form ("+ Add new department").
     *
     * @param array{name:string, arName:string, lead:string, clinic:string, status:string} $department
     */
    public function createDepartment(array $department): int
    {
        if ($this->row('SELECT 1 FROM departments WHERE LOWER(name) = LOWER(?) LIMIT 1', [$department['name']]) !== null) {
            throw new DashboardException('A department with this name already exists.', 409);
        }

        return $this->inTransaction(function () use ($department): int {
            $this->run(
                'INSERT INTO departments (name, status) VALUES (?, ?)',
                [$department['name'], $department['status'] === 'active' ? 'ACTIVE' : 'INACTIVE']
            );
            $departmentId = (int) $this->db->lastInsertId();
            $this->run(
                'INSERT INTO admin_department_details (department_id, name_ar, lead_name, clinic_name) VALUES (?, ?, ?, ?)',
                [$departmentId, $department['arName'] === '' ? null : $department['arName'], $department['lead'], $department['clinic']]
            );

            return $departmentId;
        });
    }

    /**
     * Figures for the "Statistical Analysis" cards and charts. Each list has three
     * values: the current month, then the two months before it. A month shows the
     * staff who had joined by the end of that month, with their current status.
     *
     * @return array<string,mixed>
     */
    public function analytics(): array
    {
        $firstOfMonth = new \DateTimeImmutable('first day of this month 00:00:00');
        $kpis = ['activeMedicalStaff' => [], 'doctorToNurseRatio' => [], 'pendingOnboardingRequests' => [], 'inactiveOrOnLeaveStaff' => []];
        $shifts = ['morning' => [], 'evening' => [], 'night' => [], 'unassigned' => []];
        $departmentNames = [];
        $departmentValues = [];

        for ($back = 0; $back < 3; $back++) {
            $cutoff = $firstOfMonth->modify("-{$back} month")->modify('last day of this month')->setTime(23, 59, 59)->format('Y-m-d H:i:s');

            $counts = $this->row(
                "SELECT
                    (SELECT COUNT(*) FROM doctors d JOIN users u ON u.user_id = d.user_id
                      WHERE d.status = 'ACTIVE' AND u.account_status = 'ACTIVE'
                        AND u.approval_status = 'approved' AND u.created_at <= ?) AS active_doctors,
                    (SELECT COUNT(*) FROM nurses n JOIN users u ON u.user_id = n.user_id
                      WHERE n.status = 'ACTIVE' AND u.account_status = 'ACTIVE'
                        AND u.approval_status = 'approved' AND u.created_at <= ?) AS active_nurses,
                    (SELECT COUNT(*) FROM doctors d JOIN users u ON u.user_id = d.user_id
                      WHERE u.approval_status = 'approved' AND (d.status <> 'ACTIVE' OR u.account_status <> 'ACTIVE')
                        AND u.created_at <= ?)
                    + (SELECT COUNT(*) FROM nurses n JOIN users u ON u.user_id = n.user_id
                      WHERE u.approval_status = 'approved' AND (n.status <> 'ACTIVE' OR u.account_status <> 'ACTIVE')
                        AND u.created_at <= ?) AS inactive_staff,
                    (SELECT COUNT(*) FROM users WHERE approval_status = 'pending' AND created_at <= ?) AS pending",
                array_fill(0, 5, $cutoff)
            ) ?? [];
            $doctors = (int) ($counts['active_doctors'] ?? 0);
            $nurses = (int) ($counts['active_nurses'] ?? 0);
            $kpis['activeMedicalStaff'][] = $doctors + $nurses;
            $kpis['doctorToNurseRatio'][] = $doctors > 0 ? '1:' . number_format($nurses / $doctors, 1, '.', '') : '—';
            $kpis['pendingOnboardingRequests'][] = (int) ($counts['pending'] ?? 0);
            $kpis['inactiveOrOnLeaveStaff'][] = (int) ($counts['inactive_staff'] ?? 0);

            $departments = $this->rows(
                "SELECT dep.name,
                        (SELECT COUNT(*) FROM doctors d JOIN users u ON u.user_id = d.user_id
                          WHERE d.department_id = dep.department_id AND d.status = 'ACTIVE'
                            AND u.account_status = 'ACTIVE' AND u.approval_status = 'approved' AND u.created_at <= ?)
                        + (SELECT COUNT(*) FROM nurses n JOIN users u ON u.user_id = n.user_id
                          WHERE n.department_id = dep.department_id AND n.status = 'ACTIVE'
                            AND u.account_status = 'ACTIVE' AND u.approval_status = 'approved' AND u.created_at <= ?) AS total
                   FROM departments dep
                  WHERE dep.status = 'ACTIVE'
                  ORDER BY dep.name",
                [$cutoff, $cutoff]
            );
            foreach ($departments as $department) {
                $departmentNames[(string) $department['name']] = true;
                $departmentValues[$back][(string) $department['name']] = (int) $department['total'];
            }

            $byShift = array_fill_keys(['Morning', 'Evening', 'Night', 'Unassigned'], 0);
            $shiftRows = $this->rows(
                "SELECT shift_label, COUNT(*) AS total FROM (
                    SELECT COALESCE(NULLIF(n.shift, ''), 'Unassigned') AS shift_label
                      FROM nurses n JOIN users u ON u.user_id = n.user_id
                     WHERE n.status = 'ACTIVE' AND u.account_status = 'ACTIVE'
                       AND u.approval_status = 'approved' AND u.created_at <= ?
                    UNION ALL
                    SELECT COALESCE(NULLIF(shift, ''), 'Unassigned') FROM admin_staff
                     WHERE is_active = 1 AND created_at <= ?
                 ) staff GROUP BY shift_label",
                [$cutoff, $cutoff]
            );
            foreach ($shiftRows as $row) {
                $byShift[array_key_exists((string) $row['shift_label'], $byShift) ? (string) $row['shift_label'] : 'Unassigned'] += (int) $row['total'];
            }
            foreach (['morning' => 'Morning', 'evening' => 'Evening', 'night' => 'Night', 'unassigned' => 'Unassigned'] as $key => $label) {
                $shifts[$key][] = $byShift[$label];
            }
        }

        // Only departments that have staff in at least one of the three months are charted.
        $labels = array_values(array_filter(
            array_keys($departmentNames),
            static fn (string $name): bool => array_sum(array_column($departmentValues, $name)) > 0
        ));
        $values = [];
        for ($back = 0; $back < 3; $back++) {
            $values[] = array_map(static fn (string $name): int => $departmentValues[$back][$name] ?? 0, $labels);
        }

        return ['kpis' => $kpis, 'departments' => ['labels' => $labels, 'values' => $values], 'shifts' => $shifts];
    }

    /** Only a hospital_admin may decide a hospital_admin (or role-less admin) applicant. */
    private function mayDecideAdminApplicant(int $applicantId, int $actorId): bool
    {
        $target = $this->row('SELECT admin_role FROM admins WHERE user_id = ?', [$applicantId]);
        $actor = $this->row('SELECT admin_role FROM admins WHERE user_id = ?', [$actorId]);

        return ($target['admin_role'] ?? 'hospital_admin') !== 'hospital_admin'
            || ($actor['admin_role'] ?? '') === 'hospital_admin';
    }

    /** @return array<string,mixed> */
    private function doctor(int $doctorId): array
    {
        $row = $this->row($this->doctorSelect() . ' AND d.user_id = ?', [$doctorId]);

        return $this->doctorRow($row ?? throw new DashboardException('Doctor not found.', 404));
    }

    /** @return array<string,mixed> */
    private function nurse(int $nurseId): array
    {
        $row = $this->row($this->nurseSelect() . ' AND n.user_id = ?', [$nurseId]);

        return $this->nurseRow($row ?? throw new DashboardException('Nurse not found.', 404));
    }

    /** Shared SELECT for the doctor directory (ends with a WHERE, so callers append AND ... / ORDER BY). */
    private function doctorSelect(): string
    {
        return "SELECT d.user_id AS id, u.full_name AS name, COALESCE(dp.full_name_ar, '') AS ar_name,
                       d.department_id, dep.name AS department,
                       COALESCE(NULLIF(x.specialty, ''), dep.name) AS specialty,
                       COALESCE(d.title, '') AS title, COALESCE(dp.clinic_en, '') AS clinic,
                       d.consultation_price AS fee,
                       (d.status = 'ACTIVE' AND u.account_status = 'ACTIVE') AS active
                  FROM doctors d
                  JOIN users u ON u.user_id = d.user_id
                  JOIN departments dep ON dep.department_id = d.department_id
                  LEFT JOIN doctor_profiles dp ON dp.user_id = d.user_id
                  LEFT JOIN admin_doctor_details x ON x.user_id = d.user_id
                 WHERE u.role = 'DOCTOR' AND u.approval_status = 'approved'";
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function doctorRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'arName' => (string) $row['ar_name'],
            'departmentId' => (int) $row['department_id'],
            'departmentName' => (string) $row['department'],
            'specialty' => (string) $row['specialty'],
            'title' => (string) $row['title'],
            'clinic' => (string) $row['clinic'],
            'fee' => (float) $row['fee'],
            'active' => (bool) $row['active'],
        ];
    }

    /** @param array<string,mixed> $doctor */
    private function saveDoctorDetails(int $doctorId, array $doctor): void
    {
        $this->run(
            'INSERT INTO doctor_profiles (user_id, full_name_ar, clinic_en) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE full_name_ar = VALUES(full_name_ar), clinic_en = VALUES(clinic_en)',
            [$doctorId, $doctor['arName'] === '' ? null : $doctor['arName'], $doctor['clinic']]
        );
        $this->run(
            'INSERT INTO admin_doctor_details (user_id, specialty) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE specialty = VALUES(specialty)',
            [$doctorId, $doctor['specialty']]
        );
    }

    /**
     * Creates the users row behind a new doctor / nurse profile. The profile has no login:
     * it gets a placeholder address on the reserved ".invalid" domain and a random password
     * nobody knows, so it appears in the directory and in bookings but cannot sign in.
     */
    private function insertProfileAccount(string $name, string $role): int
    {
        $this->run(
            "INSERT INTO users (full_name, email, password_hash, role, account_status, approval_status)
             VALUES (?, ?, ?, ?, 'ACTIVE', 'approved')",
            [
                $name,
                'profile-' . bin2hex(random_bytes(8)) . '@profile.sanad.invalid',
                password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                $role,
            ]
        );

        return (int) $this->db->lastInsertId();
    }

    /** NUR-0042 style code; staff_id must be unique, so a clash gets a random suffix. */
    private function newStaffCode(int $userId): string
    {
        $code = 'NUR-' . str_pad((string) $userId, 4, '0', STR_PAD_LEFT);

        return $this->row('SELECT 1 FROM nurses WHERE staff_id = ? LIMIT 1', [$code]) === null
            ? $code
            : $code . '-' . bin2hex(random_bytes(2));
    }

    private function assertDepartmentExists(int $departmentId): void
    {
        if ($this->row('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId]) === null) {
            throw new DashboardException('Department not found.', 404);
        }
    }

    private function assertActiveDepartment(int $departmentId): void
    {
        if ($this->row("SELECT 1 FROM departments WHERE department_id = ? AND status = 'ACTIVE'", [$departmentId]) === null) {
            throw new DashboardException('Department not found.', 404);
        }
    }

    /**
     * Runs $work inside a transaction and returns its result; rolls back on any failure.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function inTransaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($exception instanceof \PDOException && $exception->getCode() === '23000') {
                throw new DashboardException('This record already exists.', 409);
            }
            throw $exception;
        }
    }

    /** Shared SELECT for the nurse directory (ends with a WHERE, so callers append AND ... / ORDER BY). */
    private function nurseSelect(): string
    {
        return "SELECT n.user_id AS id, u.full_name AS name, n.staff_id AS staff_code,
                       n.department_id, dep.name AS department,
                       COALESCE(n.shift, 'Unassigned') AS shift,
                       COALESCE(n.position, 'Nurse') AS position, n.status,
                       (n.status = 'ACTIVE' AND u.account_status = 'ACTIVE') AS active
                  FROM nurses n
                  JOIN users u ON u.user_id = n.user_id
                  JOIN departments dep ON dep.department_id = n.department_id
                 WHERE u.role = 'NURSE' AND u.approval_status = 'approved'";
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function staffRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'position' => (string) $row['position'],
            'clinic' => (string) $row['clinic'],
            'shift' => (string) $row['shift'],
            'active' => (bool) $row['active'],
            'createdAt' => (string) $row['created_at'],
            'updatedAt' => (string) $row['updated_at'],
        ];
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function nurseRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'staffCode' => (string) $row['staff_code'],
            'departmentId' => (int) $row['department_id'],
            'clinic' => (string) $row['department'],
            'shift' => (string) $row['shift'],
            'position' => (string) $row['position'],
            'status' => (string) $row['status'],
            'active' => (bool) $row['active'],
        ];
    }

    /**
     * @param list<int|string|null> $params
     * @return list<array<string,mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        return $this->execute($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param list<int|string|null> $params
     * @return array<string,mixed>|null
     */
    private function row(string $sql, array $params = []): ?array
    {
        $row = $this->execute($sql, $params)->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Runs INSERT / UPDATE / DELETE and returns the number of affected rows.
     *
     * @param list<int|string|null> $params
     */
    private function run(string $sql, array $params = []): int
    {
        return $this->execute($sql, $params)->rowCount();
    }

    /** @param list<int|string|null> $params */
    private function execute(string $sql, array $params): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        foreach (array_values($params) as $index => $value) {
            $statement->bindValue($index + 1, $value, match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            });
        }
        $statement->execute();

        return $statement;
    }
}
