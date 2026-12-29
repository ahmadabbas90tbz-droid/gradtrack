<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class DepartmentService
{
    /**
     * Fetch all active departments for dropdowns throughout GradTrack.
     */
    public static function getActive(): array
    {
        return Database::fetchAll(
            "SELECT `id`, `name`, `code`, `description` 
             FROM `departments` 
             WHERE `status` = 'active' 
             ORDER BY `name` ASC"
        );
    }

    /**
     * Fetch all departments with dependency counts and optional search for Admin Settings.
     */
    public static function getAll(string $search = ''): array
    {
        $search = trim($search);
        $params = [];
        $sql = "
            SELECT 
                d.`id`, d.`name`, d.`code`, d.`description`, d.`status`, d.`created_at`, d.`updated_at`,
                (SELECT COUNT(*) FROM `supervisor_profiles` sp WHERE sp.`department_id` = d.`id`) AS `supervisors_count`,
                (SELECT COUNT(*) FROM `student_profiles` stp WHERE stp.`department_id` = d.`id`) AS `students_count`,
                (SELECT COUNT(*) FROM `fyp_classes` fc WHERE fc.`department_id` = d.`id`) AS `classes_count`,
                (SELECT COUNT(*) FROM `cohorts` c WHERE c.`department_id` = d.`id`) AS `cohorts_count`
            FROM `departments` d
        ";

        if (!empty($search)) {
            $sql .= " WHERE (d.`name` LIKE ? OR d.`code` LIKE ? OR d.`description` LIKE ?)";
            $term = '%' . $search . '%';
            $params = [$term, $term, $term];
        }

        $sql .= " ORDER BY d.`name` ASC";

        $departments = Database::fetchAll($sql, $params);

        foreach ($departments as &$dept) {
            $supCount = (int)$dept['supervisors_count'];
            $stuCount = (int)$dept['students_count'];
            $clsCount = (int)$dept['classes_count'];
            $cohCount = (int)$dept['cohorts_count'];
            $totalAssociations = $supCount + $stuCount + $clsCount + $cohCount;

            $dept['total_associations'] = $totalAssociations;
            $dept['can_delete'] = ($totalAssociations === 0);
            
            if (!$dept['can_delete']) {
                $parts = [];
                if ($supCount > 0) $parts[] = "{$supCount} Supervisor(s)";
                if ($stuCount > 0) $parts[] = "{$stuCount} Student(s)";
                if ($clsCount > 0) $parts[] = "{$clsCount} Class(es)";
                if ($cohCount > 0) $parts[] = "{$cohCount} Cohort(s)";
                $dept['dependency_summary'] = implode(', ', $parts);
            } else {
                $dept['dependency_summary'] = 'No associated records. Safe to delete.';
            }
        }
        unset($dept);

        return $departments;
    }

    /**
     * Find single department by ID.
     */
    public static function getById(int $id): ?array
    {
        return Database::fetchOne(
            "SELECT `id`, `name`, `code`, `description`, `status`, `created_at`, `updated_at` 
             FROM `departments` 
             WHERE `id` = ?",
            [$id]
        );
    }

    /**
     * Create a new department.
     */
    public static function create(array $data, int $adminId): array
    {
        $name = trim($data['name'] ?? '');
        $code = trim($data['code'] ?? '');
        $code = ($code !== '') ? strtoupper($code) : null;
        $description = trim($data['description'] ?? '');
        $rawStatus = $data['status'] ?? 'active';
        $status = in_array($rawStatus, ['active', 'inactive'], true) ? $rawStatus : 'active';

        $errors = [];

        if (empty($name)) {
            $errors['name'] = 'Department Name is required.';
        } elseif (strlen($name) > 150) {
            $errors['name'] = 'Department Name must not exceed 150 characters.';
        }

        if ($code !== null && strlen($code) > 50) {
            $errors['code'] = 'Department Code must not exceed 50 characters.';
        }

        // Check duplicate name
        $existingName = Database::fetchOne(
            "SELECT `id` FROM `departments` WHERE LOWER(`name`) = LOWER(?)",
            [$name]
        );
        if ($existingName) {
            $errors['name'] = "A department with the name '{$name}' already exists.";
        }

        // Check duplicate code if provided
        if ($code !== null) {
            $existingCode = Database::fetchOne(
                "SELECT `id` FROM `departments` WHERE UPPER(`code`) = UPPER(?)",
                [$code]
            );
            if ($existingCode) {
                $errors['code'] = "A department with the code '{$code}' already exists.";
            }
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors, 'message' => implode(' ', $errors)];
        }

        try {
            Database::execute(
                "INSERT INTO `departments` (`name`, `code`, `description`, `status`, `created_at`) 
                 VALUES (?, ?, ?, ?, UTC_TIMESTAMP())",
                [$name, $code, $description, $status]
            );
            $departmentId = (int)Database::lastInsertId();

            // Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'DEPARTMENT_CREATED', 'departments', ?, ?, ?)",
                [
                    $adminId,
                    $departmentId,
                    json_encode([
                        'name' => $name,
                        'code' => $code,
                        'status' => $status
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            return [
                'success' => true,
                'message' => "Department '{$name}' created successfully.",
                'department_id' => $departmentId
            ];
        } catch (\Throwable $e) {
            error_log("[DepartmentService Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to create department: ' . $e->getMessage()];
        }
    }

    /**
     * Update an existing department.
     */
    public static function update(int $id, array $data, int $adminId): array
    {
        $dept = self::getById($id);
        if (!$dept) {
            return ['success' => false, 'message' => 'Department not found.'];
        }

        $name = trim($data['name'] ?? '');
        $code = trim($data['code'] ?? '');
        $code = ($code !== '') ? strtoupper($code) : null;
        $description = trim($data['description'] ?? '');
        $description = ($description !== '') ? $description : null;
        $rawStatus = $data['status'] ?? ($dept['status'] ?? 'active');
        $status = in_array($rawStatus, ['active', 'inactive'], true) ? $rawStatus : 'active';

        $errors = [];

        if (empty($name)) {
            $errors['name'] = 'Department Name is required.';
        } elseif (strlen($name) > 150) {
            $errors['name'] = 'Department Name must not exceed 150 characters.';
        }

        if ($code !== null && strlen($code) > 50) {
            $errors['code'] = 'Department Code must not exceed 50 characters.';
        }

        // Check duplicate name excluding self
        $existingName = Database::fetchOne(
            "SELECT `id` FROM `departments` WHERE LOWER(`name`) = LOWER(?) AND `id` != ?",
            [$name, $id]
        );
        if ($existingName) {
            $errors['name'] = "Another department with the name '{$name}' already exists.";
        }

        // Check duplicate code excluding self
        if ($code !== null) {
            $existingCode = Database::fetchOne(
                "SELECT `id` FROM `departments` WHERE UPPER(`code`) = UPPER(?) AND `id` != ?",
                [$code, $id]
            );
            if ($existingCode) {
                $errors['code'] = "Another department with the code '{$code}' already exists.";
            }
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors, 'message' => implode(' ', $errors)];
        }

        try {
            Database::execute(
                "UPDATE `departments` 
                 SET `name` = ?, `code` = ?, `description` = ?, `status` = ?, `updated_at` = UTC_TIMESTAMP() 
                 WHERE `id` = ?",
                [$name, $code, $description, $status, $id]
            );

            // Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'DEPARTMENT_UPDATED', 'departments', ?, ?, ?)",
                [
                    $adminId,
                    $id,
                    json_encode([
                        'previous' => [
                            'name' => $dept['name'],
                            'code' => $dept['code'],
                            'status' => $dept['status']
                        ],
                        'updated' => [
                            'name' => $name,
                            'code' => $code,
                            'status' => $status
                        ]
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            return [
                'success' => true,
                'message' => "Department '{$name}' updated successfully."
            ];
        } catch (\Throwable $e) {
            error_log("[DepartmentService Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update department: ' . $e->getMessage()];
        }
    }

    /**
     * Activate or deactivate a department.
     */
    public static function toggleStatus(int $id, int $adminId): array
    {
        $dept = self::getById($id);
        if (!$dept) {
            return ['success' => false, 'message' => 'Department not found.'];
        }

        $newStatus = ($dept['status'] === 'active') ? 'inactive' : 'active';

        try {
            Database::execute(
                "UPDATE `departments` SET `status` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [$newStatus, $id]
            );

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'DEPARTMENT_STATUS_TOGGLED', 'departments', ?, ?, ?)",
                [
                    $adminId,
                    $id,
                    json_encode([
                        'department_name' => $dept['name'],
                        'previous_status' => $dept['status'],
                        'new_status' => $newStatus
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            $statusLabel = ($newStatus === 'active') ? 'activated' : 'deactivated';
            return [
                'success' => true,
                'new_status' => $newStatus,
                'message' => "Department '{$dept['name']}' has been {$statusLabel}."
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Failed to toggle department status: ' . $e->getMessage()];
        }
    }

    /**
     * Delete department if no associated records exist.
     */
    public static function delete(int $id, int $adminId): array
    {
        $dept = self::getById($id);
        if (!$dept) {
            return ['success' => false, 'message' => 'Department not found.'];
        }

        // Dependency counts
        $supCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `supervisor_profiles` WHERE `department_id` = ?", [$id]);
        $stuCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `student_profiles` WHERE `department_id` = ?", [$id]);
        $clsCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_classes` WHERE `department_id` = ?", [$id]);
        $cohCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `cohorts` WHERE `department_id` = ?", [$id]);

        $totalAssociations = $supCount + $stuCount + $clsCount + $cohCount;

        if ($totalAssociations > 0) {
            $reasons = [];
            if ($supCount > 0) $reasons[] = "{$supCount} supervisor(s)";
            if ($stuCount > 0) $reasons[] = "{$stuCount} student(s)";
            if ($clsCount > 0) $reasons[] = "{$clsCount} class(es)";
            if ($cohCount > 0) $reasons[] = "{$cohCount} cohort(s)";
            $reasonStr = implode(', ', $reasons);

            return [
                'success' => false,
                'can_deactivate' => true,
                'message' => "Cannot permanently delete department '{$dept['name']}': It is currently associated with {$reasonStr}. You can deactivate this department instead to prevent new registrations."
            ];
        }

        try {
            Database::execute("DELETE FROM `departments` WHERE `id` = ?", [$id]);

            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'DEPARTMENT_DELETED', 'departments', ?, ?, ?)",
                [
                    $adminId,
                    $id,
                    json_encode([
                        'deleted_department_name' => $dept['name'],
                        'code' => $dept['code']
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            return [
                'success' => true,
                'message' => "Department '{$dept['name']}' was permanently deleted."
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Failed to delete department: ' . $e->getMessage()];
        }
    }
}
