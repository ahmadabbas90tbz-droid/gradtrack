<?php

namespace App\Services;

use App\Core\Database;
use RuntimeException;

/**
 * CoSupervisorPermissionService
 *
 * Provides granular, role-based, independently configurable permissions
 * for Co-Supervisors on academic classes under a Primary Supervisor.
 * Enforces self-healing schema creation and backend permission verification.
 */
class CoSupervisorPermissionService
{
    private static bool $tableChecked = false;

    /**
     * Standard permission keys and their default state for newly assigned Co-Supervisors.
     */
    public const PERMISSION_DEFINITIONS = [
        'can_publish_announcements' => [
            'label' => 'Publish Announcements',
            'category' => 'Communication',
            'description' => 'Allow sending class-wide broadcasts and announcements to students.',
            'default' => false,
        ],
        'can_schedule_meetings' => [
            'label' => 'Schedule & Manage Meetings',
            'category' => 'Communication',
            'description' => 'Allow scheduling, rescheduling, cancelling, and managing FYP meetings and meeting announcements.',
            'default' => false,
        ],
        'can_student_private_chat' => [
            'label' => 'Allow Student Private Chat',
            'category' => 'Communication',
            'description' => 'Allow this Co-Supervisor to exchange private messages with authorized Group Leaders and Solo Students within the selected academic class.',
            'default' => false,
        ],
        'can_add_students' => [
            'label' => 'Accept / Enroll Students',
            'category' => 'Student Management',
            'description' => 'Allow approving student enrollment requests into the class.',
            'default' => true,
        ],
        'can_remove_students' => [
            'label' => 'Remove Students',
            'category' => 'Student Management',
            'description' => 'Allow removing or rejecting student enrollments from the class.',
            'default' => false,
        ],
        'can_view_student_profiles' => [
            'label' => 'View Student Profiles',
            'category' => 'Student Management',
            'description' => 'Allow viewing detailed student academic records and profiles.',
            'default' => true,
        ],
        'can_view_student_skills' => [
            'label' => 'View Student Skills',
            'category' => 'Student Management',
            'description' => 'Allow viewing student technical skills and proficiencies.',
            'default' => true,
        ],
        'can_manage_classes' => [
            'label' => 'Class Management',
            'category' => 'Class Management',
            'description' => 'Allow viewing class settings and cohort associations.',
            'default' => true,
        ],
        'can_manage_groups' => [
            'label' => 'Group Management',
            'category' => 'Group Management',
            'description' => 'Allow reviewing group membership changes and group configurations.',
            'default' => true,
        ],
        'can_review_proposals' => [
            'label' => 'Proposal Management',
            'category' => 'Proposal Management',
            'description' => 'Allow reviewing student project proposals and providing feedback.',
            'default' => true,
        ],
        'can_monitor_projects' => [
            'label' => 'Project Monitoring',
            'category' => 'Project Monitoring',
            'description' => 'Allow monitoring weekly tasks, submissions, and project milestone progress.',
            'default' => true,
        ],
    ];

    /**
     * Self-healing table check.
     */
    public static function ensureTableExists(): void
    {
        if (self::$tableChecked) {
            return;
        }

        try {
            Database::execute("
                CREATE TABLE IF NOT EXISTS `co_supervisor_permissions` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `primary_supervisor_id` INT NOT NULL,
                    `co_supervisor_id` INT NOT NULL,
                    `class_id` INT NOT NULL,
                    `permission_key` VARCHAR(64) NOT NULL,
                    `is_granted` TINYINT(1) NOT NULL DEFAULT 1,
                    `created_at` DATETIME NOT NULL,
                    `updated_at` DATETIME NOT NULL,
                    UNIQUE KEY `uk_co_sup_perm` (`primary_supervisor_id`, `co_supervisor_id`, `class_id`, `permission_key`),
                    INDEX `idx_co_sup_lookup` (`co_supervisor_id`, `class_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (\Throwable $e) {}

        self::$tableChecked = true;
    }

    /**
     * Get default permissions map.
     */
    public static function getDefaultPermissions(): array
    {
        $defaults = [];
        foreach (self::PERMISSION_DEFINITIONS as $key => $meta) {
            $defaults[$key] = $meta['default'];
        }
        return $defaults;
    }

    /**
     * Retrieve all permissions for a specific co-supervisor on a class.
     */
    public static function getPermissions(int $primarySupervisorId, int $coSupervisorId, int $classId): array
    {
        self::ensureTableExists();

        $rows = Database::fetchAll(
            "SELECT `permission_key`, `is_granted`
             FROM `co_supervisor_permissions`
             WHERE `primary_supervisor_id` = ? AND `co_supervisor_id` = ? AND `class_id` = ?",
            [$primarySupervisorId, $coSupervisorId, $classId]
        );

        $permMap = self::getDefaultPermissions();
        $savedKeys = [];
        foreach ($rows as $r) {
            if (array_key_exists($r['permission_key'], $permMap)) {
                $permMap[$r['permission_key']] = ((int)$r['is_granted'] === 1);
                $savedKeys[$r['permission_key']] = true;
            }
        }

        if (!isset($savedKeys['can_schedule_meetings']) && !empty($savedKeys['can_publish_announcements'])) {
            $permMap['can_schedule_meetings'] = $permMap['can_publish_announcements'];
        }

        return $permMap;
    }

    /**
     * Verify whether a specific co-supervisor has a particular permission granted on a class.
     * Primary Supervisors always return TRUE for their own classes.
     * Delegated Co-Supervisor permissions NEVER confer Primary Supervisor ownership or Co-Supervisor management rights.
     */
    public static function isPermissionGranted(int $supervisorId, int $classId, string $permissionKey): bool
    {
        if ($supervisorId <= 0 || $classId <= 0 || !array_key_exists($permissionKey, self::PERMISSION_DEFINITIONS)) {
            return false;
        }

        self::ensureTableExists();

        // 1. Authoritative active Primary Supervisor of this class has full class authority
        if (ClassService::isPrimarySupervisorOfClass($supervisorId, $classId)) {
            return true;
        }

        // 2. Verify active Co-Supervisor assignment on this class and active supervisor account
        $activeCoSup = Database::fetchOne(
            "SELECT cs.`id`, fc.`primary_supervisor_id`
             FROM `class_supervisors` cs
             JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             WHERE cs.`class_id` = ? AND cs.`supervisor_id` = ? AND cs.`role` = 'co_supervisor'
               AND cs.`status` = 'active' AND u.`role` = 'supervisor' AND u.`status` = 'active'",
            [$classId, $supervisorId]
        );
        if (!$activeCoSup) {
            return false;
        }

        // 3. Check co-supervisor permission in database scoped to the current Primary Supervisor
        $row = Database::fetchOne(
            "SELECT `is_granted`
             FROM `co_supervisor_permissions`
             WHERE `primary_supervisor_id` = ? AND `co_supervisor_id` = ? AND `class_id` = ? AND `permission_key` = ?
             LIMIT 1",
            [(int)$activeCoSup['primary_supervisor_id'], $supervisorId, $classId, $permissionKey]
        );

        if ($row !== null) {
            return ((int)$row['is_granted'] === 1);
        }

        // Preserve delegated communication permission when Primary Supervisor previously granted announcements
        if ($permissionKey === 'can_schedule_meetings') {
            $announceRow = Database::fetchOne(
                "SELECT `is_granted`
                 FROM `co_supervisor_permissions`
                 WHERE `primary_supervisor_id` = ? AND `co_supervisor_id` = ? AND `class_id` = ? AND `permission_key` = 'can_publish_announcements'
                 LIMIT 1",
                [(int)$activeCoSup['primary_supervisor_id'], $supervisorId, $classId]
            );
            if ($announceRow !== null) {
                return ((int)$announceRow['is_granted'] === 1);
            }
        }

        // Return default definition if not explicitly saved
        return self::PERMISSION_DEFINITIONS[$permissionKey]['default'] ?? false;
    }

    /**
     * Save/update permissions set by Primary Supervisor for a Co-Supervisor on a class.
     */
    public static function setPermissions(int $primarySupervisorId, int $coSupervisorId, int $classId, array $submittedPermissions): bool
    {
        self::ensureTableExists();

        // Validate active Primary Supervisor ownership of the target class
        if (!ClassService::isPrimarySupervisorOfClass($primarySupervisorId, $classId)) {
            throw new RuntimeException("Unauthorized: Only the Primary Supervisor of this class can configure Co-Supervisor permissions.");
        }

        if ($coSupervisorId <= 0 || $coSupervisorId === $primarySupervisorId) {
            throw new RuntimeException("Invalid target Co-Supervisor specified for permission configuration.");
        }

        $coSupAssignment = Database::fetchOne(
            "SELECT `id` FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `role` = 'co_supervisor'",
            [$classId, $coSupervisorId]
        );
        if (!$coSupAssignment) {
            throw new RuntimeException("Co-Supervisor assignment not found for this class.");
        }

        $permissions = is_array($submittedPermissions['permissions'] ?? null) 
            ? $submittedPermissions['permissions'] 
            : $submittedPermissions;

        $previousPerms = self::getPermissions($primarySupervisorId, $coSupervisorId, $classId);

        Database::beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');
            $changedLog = [];
            foreach (self::PERMISSION_DEFINITIONS as $key => $meta) {
                $isGranted = !empty($permissions[$key]) ? 1 : 0;
                $wasGranted = !empty($previousPerms[$key]) ? 1 : 0;
                if ($isGranted !== $wasGranted) {
                    $changedLog[$key] = ['from' => (bool)$wasGranted, 'to' => (bool)$isGranted];
                }

                Database::execute(
                    "INSERT INTO `co_supervisor_permissions`
                        (`primary_supervisor_id`, `co_supervisor_id`, `class_id`, `permission_key`, `is_granted`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE `is_granted` = VALUES(`is_granted`), `updated_at` = VALUES(`updated_at`)",
                    [$primarySupervisorId, $coSupervisorId, $classId, $key, $isGranted, $now, $now]
                );
            }

            Database::commit();

            if (!empty($changedLog) && class_exists(\App\Services\AuditService::class)) {
                try {
                    \App\Services\AuditService::log(
                        $primarySupervisorId,
                        'co_supervisor_permissions_updated',
                        'co_supervisor_permissions',
                        (int)($coSupAssignment['id'] ?? 0),
                        [
                            'class_id' => $classId,
                            'co_supervisor_id' => $coSupervisorId,
                            'assignment_id' => (int)($coSupAssignment['id'] ?? 0),
                            'changes' => $changedLog,
                            'updated_at' => $now,
                        ]
                    );
                } catch (\Throwable $auditErr) {}
            }

            return true;
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }
}
