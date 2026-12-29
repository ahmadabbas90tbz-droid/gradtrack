<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use DateTime;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

class BroadcastService
{
    private const TIMEZONE = 'Asia/Karachi';

    private static ?bool $hasBroadcastExtCols = null;
    private static ?bool $hasRecipSoloCol = null;
    private static ?bool $hasMeetingTbls = null;

    /**
     * Check safely without running DDL whether migration 040 broadcast columns exist.
     */
    public static function hasBroadcastExtensionColumns(): bool
    {
        if (self::$hasBroadcastExtCols !== null) {
            return self::$hasBroadcastExtCols;
        }
        try {
            $cnt = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = 'supervisor_broadcasts'
                   AND column_name IN ('announcement_type', 'meeting_id')"
            );
            self::$hasBroadcastExtCols = ($cnt >= 2);
        } catch (\Throwable $e) {
            self::$hasBroadcastExtCols = false;
        }
        return self::$hasBroadcastExtCols;
    }

    /**
     * Check safely whether `supervisor_broadcast_recipients.solo_project_id` exists.
     */
    public static function hasRecipientSoloColumn(): bool
    {
        if (self::$hasRecipSoloCol !== null) {
            return self::$hasRecipSoloCol;
        }
        try {
            $cnt = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = 'supervisor_broadcast_recipients'
                   AND column_name = 'solo_project_id'"
            );
            self::$hasRecipSoloCol = ($cnt >= 1);
        } catch (\Throwable $e) {
            self::$hasRecipSoloCol = false;
        }
        return self::$hasRecipSoloCol;
    }

    /**
     * Check safely whether `supervisor_meetings` exists.
     */
    public static function hasMeetingTables(): bool
    {
        if (self::$hasMeetingTbls !== null) {
            return self::$hasMeetingTbls;
        }
        try {
            $cnt = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = 'supervisor_meetings'"
            );
            self::$hasMeetingTbls = ($cnt >= 1);
        } catch (\Throwable $e) {
            self::$hasMeetingTbls = false;
        }
        return self::$hasMeetingTbls;
    }

    /**
     * Reset cached schema checks (useful across long-lived workers or tests).
     */
    public static function resetSchemaCache(): void
    {
        self::$hasBroadcastExtCols = null;
        self::$hasRecipSoloCol = null;
        self::$hasMeetingTbls = null;
    }

    /**
     * Check if a supervisor user is authorized to create/send announcements.
     * Authorized if active Primary Supervisor of at least one active class,
     * OR active Co-Supervisor with 'can_publish_announcements' granted on at least one active class.
     */
    public static function isPrimarySupervisor(int $supervisorId): bool
    {
        if ($supervisorId <= 0) {
            return false;
        }

        $count = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ? AND `status` = 'active'",
            [$supervisorId]
        );

        if ($count > 0) {
            return true;
        }

        try {
            $classes = Database::fetchAll(
                "SELECT cs.`class_id`
                 FROM `class_supervisors` cs
                 JOIN `fyp_classes` fc ON fc.`id` = cs.`class_id`
                 WHERE cs.`supervisor_id` = ? AND cs.`role` = 'co_supervisor'
                   AND cs.`status` = 'active' AND fc.`status` = 'active'",
                [$supervisorId]
            );
            foreach ($classes as $c) {
                if (CoSupervisorPermissionService::isPermissionGranted($supervisorId, (int)$c['class_id'], 'can_publish_announcements')) {
                    return true;
                }
            }
        } catch (\Throwable $e) {}

        return false;
    }

    /**
     * Check whether supervisor is authorized to publish broadcasts in a specific active class.
     */
    public static function canPublishInClass(int $supervisorId, int $classId): bool
    {
        if ($supervisorId <= 0 || $classId <= 0) {
            return false;
        }

        $class = Database::fetchOne(
            "SELECT `id`, `primary_supervisor_id`, `status`
             FROM `fyp_classes`
             WHERE `id` = ? AND `status` = 'active'",
            [$classId]
        );
        if (!$class) {
            return false;
        }

        if ((int)$class['primary_supervisor_id'] === $supervisorId) {
            return true;
        }

        $coSup = Database::fetchOne(
            "SELECT `id` FROM `class_supervisors`
             WHERE `class_id` = ? AND `supervisor_id` = ? AND `role` = 'co_supervisor' AND `status` = 'active'",
            [$classId, $supervisorId]
        );
        if (!$coSup) {
            return false;
        }

        return CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classId, 'can_publish_announcements');
    }

    /**
     * Get active academic classes where the supervisor is currently authorized to broadcast.
     * Evaluates Primary vs Co-Supervisor permissions strictly per class context.
     */
    public static function getEligibleClassesForSupervisor(int $supervisorId, string $permissionKey = 'can_publish_announcements'): array
    {
        if ($supervisorId <= 0) {
            return [];
        }

        $sql = "
            SELECT
                fc.`id`, fc.`name`, fc.`class_code`, fc.`academic_session`, fc.`section`, fc.`academic_program`, fc.`semester`,
                fc.`department_id`, fc.`primary_supervisor_id`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                CASE WHEN fc.`primary_supervisor_id` = ? THEN 'primary' ELSE 'co_supervisor' END AS `supervisor_class_role`,
                (
                    SELECT COUNT(DISTINCT s.`student_id`)
                    FROM (
                        SELECT gm.`student_id`
                        FROM `fyp_groups` fg
                        JOIN `group_members` gm ON gm.`group_id` = fg.`id` AND gm.`is_active` = 1
                        JOIN `users` u ON u.`id` = gm.`student_id` AND u.`status` = 'active' AND u.`role` = 'student'
                        LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                        WHERE fg.`class_id` = fc.`id` AND fg.`status` != 'archived' AND us.`id` IS NULL
                        UNION
                        SELECT sp.`student_id`
                        FROM `solo_projects` sp
                        JOIN `users` u ON u.`id` = sp.`student_id` AND u.`status` = 'active' AND u.`role` = 'student'
                        LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                        WHERE sp.`class_id` = fc.`id` AND sp.`status` != 'archived' AND us.`id` IS NULL
                    ) s
                ) AS `eligible_students_count`
            FROM `fyp_classes` fc
            JOIN `departments` d ON d.`id` = fc.`department_id`
            LEFT JOIN `class_supervisors` cs
              ON cs.`class_id` = fc.`id`
             AND cs.`supervisor_id` = ?
             AND cs.`role` = 'co_supervisor'
             AND cs.`status` = 'active'
            WHERE (fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
              AND fc.`status` = 'active'
            ORDER BY fc.`name` ASC
        ";

        $classes = Database::fetchAll($sql, [$supervisorId, $supervisorId, $supervisorId]);

        $filtered = [];
        foreach ($classes as $c) {
            $classId = (int)$c['id'];
            $isPrimary = ((int)$c['primary_supervisor_id'] === $supervisorId);
            $allowed = $isPrimary || CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classId, $permissionKey);
            if ($allowed) {
                $c['eligible_students_count'] = (int)($c['eligible_students_count'] ?? 0);
                // Preserve backward-compatible key
                $c['eligible_leaders_count'] = $c['eligible_students_count'];
                $filtered[] = $c;
            }
        }

        return $filtered;
    }

    /**
     * Fetch structured groups and solo student targets available within the supervisor's authorized class scope.
     */
    public static function getEligibleTargetsForScope(
        int $supervisorId,
        ?int $classId = null,
        string $permissionKey = 'can_publish_announcements'
    ): array {
        if ($supervisorId <= 0) {
            return ['groups' => [], 'solo_projects' => []];
        }

        $eligibleClasses = self::getEligibleClassesForSupervisor($supervisorId, $permissionKey);
        if (empty($eligibleClasses)) {
            return ['groups' => [], 'solo_projects' => []];
        }

        $eligibleClassIds = array_map(fn($c) => (int)$c['id'], $eligibleClasses);
        if ($classId !== null && $classId > 0) {
            if (!in_array($classId, $eligibleClassIds, true)) {
                return ['groups' => [], 'solo_projects' => []];
            }
            $targetClassIds = [$classId];
        } else {
            $targetClassIds = $eligibleClassIds;
        }

        $inPlaceholders = implode(',', array_fill(0, count($targetClassIds), '?'));

        // Fetch FYP groups (both multi-member groups and 1-member solo groups)
        $groupSql = "
            SELECT
                fg.`id` AS `group_id`,
                fg.`group_code`,
                fg.`title` AS `group_title`,
                fg.`class_id`,
                fc.`name` AS `class_name`,
                fc.`class_code`,
                fg.`leader_student_id`,
                leader.`name` AS `leader_name`,
                leader.`email` AS `leader_email`,
                fg.`is_solo` AS `raw_is_solo`,
                (
                    SELECT COUNT(*)
                    FROM `group_members` gm_c
                    JOIN `users` u_c ON u_c.`id` = gm_c.`student_id` AND u_c.`status` = 'active' AND u_c.`role` = 'student'
                    LEFT JOIN `user_suspensions` us_c ON us_c.`user_id` = u_c.`id` AND us_c.`status` = 'active'
                    WHERE gm_c.`group_id` = fg.`id` AND gm_c.`is_active` = 1 AND us_c.`id` IS NULL
                ) AS `active_members_count`
            FROM `fyp_groups` fg
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
            WHERE fg.`class_id` IN ({$inPlaceholders})
              AND fc.`status` = 'active'
              AND fg.`status` != 'archived'
            ORDER BY fc.`name` ASC, fg.`group_code` ASC
        ";
        $rawGroups = Database::fetchAll($groupSql, $targetClassIds);

        $groups = [];
        $soloStudents = [];
        $soloStudentIdsSeen = [];

        foreach ($rawGroups as $g) {
            $activeCnt = (int)($g['active_members_count'] ?? 0);
            if ($activeCnt <= 0) {
                continue;
            }
            $isSoloGroup = !empty($g['raw_is_solo']) || ($activeCnt === 1);
            if ($isSoloGroup) {
                $soloMember = Database::fetchOne(
                    "SELECT u.`id` AS `student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                            sp.`roll_no`
                     FROM `group_members` gm
                     JOIN `users` u ON gm.`student_id` = u.`id` AND u.`status` = 'active' AND u.`role` = 'student'
                     LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                     LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                     WHERE gm.`group_id` = ? AND gm.`is_active` = 1 AND us.`id` IS NULL
                     LIMIT 1",
                    [(int)$g['group_id']]
                );
                if ($soloMember) {
                    $sid = (int)$soloMember['student_id'];
                    $soloStudentIdsSeen[$sid] = true;
                    $soloStudents[] = [
                        'target_key' => 'group:' . (int)$g['group_id'],
                        'target_type' => 'group',
                        'group_id' => (int)$g['group_id'],
                        'solo_project_id' => null,
                        'student_id' => $sid,
                        'student_name' => $soloMember['student_name'],
                        'student_email' => $soloMember['student_email'],
                        'roll_no' => $soloMember['roll_no'] ?? '',
                        'group_code' => $g['group_code'],
                        'project_title' => $g['group_title'] ?: 'Solo Project',
                        'class_id' => (int)$g['class_id'],
                        'class_name' => $g['class_name'],
                        'class_code' => $g['class_code'],
                    ];
                }
            } else {
                $groups[] = [
                    'target_key' => 'group:' . (int)$g['group_id'],
                    'group_id' => (int)$g['group_id'],
                    'group_code' => $g['group_code'],
                    'group_title' => $g['group_title'] ?: $g['group_code'],
                    'class_id' => (int)$g['class_id'],
                    'class_name' => $g['class_name'],
                    'class_code' => $g['class_code'],
                    'leader_name' => $g['leader_name'] ?? '',
                    'active_members_count' => $activeCnt,
                ];
            }
        }

        // Also include standalone manual Solo Projects (students in `solo_projects` without a 1-member fyp_group)
        try {
            $soloSql = "
                SELECT
                    spj.`id` AS `solo_project_id`,
                    spj.`student_id`,
                    spj.`title` AS `project_title`,
                    spj.`class_id`,
                    fc.`name` AS `class_name`,
                    fc.`class_code`,
                    u.`name` AS `student_name`,
                    u.`email` AS `student_email`,
                    sp.`roll_no`
                FROM `solo_projects` spj
                JOIN `fyp_classes` fc ON spj.`class_id` = fc.`id`
                JOIN `users` u ON spj.`student_id` = u.`id`
                LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                WHERE spj.`class_id` IN ({$inPlaceholders})
                  AND fc.`status` = 'active'
                  AND spj.`status` != 'archived'
                  AND u.`status` = 'active'
                  AND u.`role` = 'student'
                  AND us.`id` IS NULL
                ORDER BY fc.`name` ASC, u.`name` ASC
            ";
            $manualSolos = Database::fetchAll($soloSql, $targetClassIds);
            foreach ($manualSolos as $ms) {
                $sid = (int)$ms['student_id'];
                if (isset($soloStudentIdsSeen[$sid])) {
                    // Attach solo_project_id reference if the student already has a 1-member fyp_group entry
                    foreach ($soloStudents as &$existing) {
                        if ((int)$existing['student_id'] === $sid && empty($existing['solo_project_id'])) {
                            $existing['solo_project_id'] = (int)$ms['solo_project_id'];
                            break;
                        }
                    }
                    unset($existing);
                    continue;
                }
                $soloStudentIdsSeen[$sid] = true;
                $soloStudents[] = [
                    'target_key' => 'solo:' . (int)$ms['solo_project_id'],
                    'target_type' => 'solo_project',
                    'group_id' => null,
                    'solo_project_id' => (int)$ms['solo_project_id'],
                    'student_id' => $sid,
                    'student_name' => $ms['student_name'],
                    'student_email' => $ms['student_email'],
                    'roll_no' => $ms['roll_no'] ?? '',
                    'group_code' => 'SOLO-' . (int)$ms['solo_project_id'],
                    'project_title' => $ms['project_title'] ?: 'Solo Project',
                    'class_id' => (int)$ms['class_id'],
                    'class_name' => $ms['class_name'],
                    'class_code' => $ms['class_code'],
                ];
            }
        } catch (\Throwable $e) {}

        return [
            'groups' => $groups,
            'solo_projects' => $soloStudents,
        ];
    }

    /**
     * Resolve ALL deduplicated active student recipients across an explicit array of authorized classes.
     */
    public static function getEligibleRecipientsForClasses(
        int $supervisorId,
        array $classIds,
        string $permissionKey = 'can_schedule_meetings'
    ): array {
        if ($supervisorId <= 0 || empty($classIds)) {
            return [];
        }

        $eligibleClasses = self::getEligibleClassesForSupervisor($supervisorId, $permissionKey);
        $eligibleClassIds = array_map(fn($c) => (int)$c['id'], $eligibleClasses);
        $requestedIds = array_values(array_unique(array_filter(array_map('intval', $classIds), fn($v) => $v > 0)));
        $targetClassIds = array_values(array_intersect($requestedIds, $eligibleClassIds));

        if (empty($targetClassIds)) {
            return [];
        }

        $inPlaceholders = implode(',', array_fill(0, count($targetClassIds), '?'));
        $deduped = [];

        $addRecipient = static function (array $row) use (&$deduped): void {
            $sId = (int)$row['student_id'];
            $row['is_leader'] = !empty($row['is_leader']);
            $row['is_solo'] = !empty($row['is_solo']);
            if ($row['is_solo']) {
                $row['role_label'] = 'Solo Student';
            } elseif ($row['is_leader']) {
                $row['role_label'] = 'Group Leader';
            } else {
                $row['role_label'] = 'Group Member';
            }

            if (!isset($deduped[$sId])) {
                $deduped[$sId] = $row;
                return;
            }

            $existingPriority = ($deduped[$sId]['is_leader'] ? 3 : ($deduped[$sId]['is_solo'] ? 2 : 1));
            $newPriority = ($row['is_leader'] ? 3 : ($row['is_solo'] ? 2 : 1));
            if ($newPriority > $existingPriority) {
                $deduped[$sId] = $row;
            } elseif (empty($deduped[$sId]['solo_project_id']) && !empty($row['solo_project_id'])) {
                $deduped[$sId]['solo_project_id'] = $row['solo_project_id'];
            }
        };

        $groupMembersSql = "
            SELECT
                u.`id` AS `student_id`,
                u.`name` AS `student_name`,
                u.`email` AS `student_email`,
                u.`username` AS `student_username`,
                sp.`roll_no`,
                fg.`id` AS `group_id`,
                NULL AS `solo_project_id`,
                fg.`group_code`,
                fg.`title` AS `group_title`,
                fc.`id` AS `class_id`,
                fc.`name` AS `class_name`,
                fc.`class_code`,
                (fg.`leader_student_id` = u.`id`) AS `is_leader`,
                (
                    (fg.`is_solo` = 1)
                    OR ((SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.`group_id` = fg.`id` AND gm2.`is_active` = 1) = 1)
                ) AS `is_solo`
            FROM `fyp_groups` fg
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            JOIN `group_members` gm ON gm.`group_id` = fg.`id` AND gm.`is_active` = 1
            JOIN `users` u ON gm.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
            WHERE fc.`id` IN ({$inPlaceholders})
              AND fc.`status` = 'active'
              AND fg.`status` != 'archived'
              AND u.`status` = 'active'
              AND u.`role` = 'student'
              AND us.`id` IS NULL
            ORDER BY fc.`name` ASC, fg.`group_code` ASC, (fg.`leader_student_id` = u.`id`) DESC, u.`name` ASC
        ";

        foreach (Database::fetchAll($groupMembersSql, $targetClassIds) as $row) {
            if (!empty($row['is_solo'])) {
                $row['is_leader'] = 0;
            }
            $addRecipient($row);
        }

        try {
            $soloSql = "
                SELECT
                    u.`id` AS `student_id`,
                    u.`name` AS `student_name`,
                    u.`email` AS `student_email`,
                    u.`username` AS `student_username`,
                    sp.`roll_no`,
                    NULL AS `group_id`,
                    spj.`id` AS `solo_project_id`,
                    CONCAT('SOLO-', spj.`id`) AS `group_code`,
                    spj.`title` AS `group_title`,
                    fc.`id` AS `class_id`,
                    fc.`name` AS `class_name`,
                    fc.`class_code`,
                    0 AS `is_leader`,
                    1 AS `is_solo`
                FROM `solo_projects` spj
                JOIN `fyp_classes` fc ON spj.`class_id` = fc.`id`
                JOIN `users` u ON spj.`student_id` = u.`id`
                LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                WHERE fc.`id` IN ({$inPlaceholders})
                  AND fc.`status` = 'active'
                  AND spj.`status` != 'archived'
                  AND u.`status` = 'active'
                  AND u.`role` = 'student'
                  AND us.`id` IS NULL
                ORDER BY fc.`name` ASC, u.`name` ASC
            ";
            foreach (Database::fetchAll($soloSql, $targetClassIds) as $row) {
                $addRecipient($row);
            }
        } catch (\Throwable $e) {}

        return array_values($deduped);
    }

    /**
     * Resolve ALL eligible student recipients (Group Leaders, ordinary Group Members, AND Solo Students)
     * belonging to the authorized scope and optional group/solo filters.
     *
     * Supported scopes:
     * - 'all_classes' / 'all_authorized': All active groups & solo students in $classId (if given) or all authorized classes
     * - 'specific_class': All active groups & solo students in $classId
     * - 'selected_groups': All active members (leaders + ordinary members) of $selectedGroupIds within authorized scope
     * - 'selected_solo': Chosen solo students ($selectedSoloKeys as 'group:<id>', 'solo:<id>', or numeric IDs) within authorized scope
     */
    public static function getEligibleRecipients(
        int $supervisorId,
        string $scopeType = 'all_classes',
        ?int $classId = null,
        array $selectedGroupIds = [],
        array $selectedSoloKeys = [],
        string $permissionKey = 'can_publish_announcements'
    ): array {
        if ($supervisorId <= 0) {
            return [];
        }

        $eligibleClasses = self::getEligibleClassesForSupervisor($supervisorId, $permissionKey);
        if (empty($eligibleClasses)) {
            return [];
        }
        $eligibleClassIds = array_map(fn($c) => (int)$c['id'], $eligibleClasses);

        if ($scopeType === 'specific_class') {
            if (!$classId || !in_array($classId, $eligibleClassIds, true)) {
                return [];
            }
            $targetClassIds = [$classId];
        } elseif ($classId !== null && $classId > 0) {
            if (!in_array($classId, $eligibleClassIds, true)) {
                return [];
            }
            $targetClassIds = [$classId];
        } else {
            $targetClassIds = $eligibleClassIds;
        }

        $inPlaceholders = implode(',', array_fill(0, count($targetClassIds), '?'));
        $groupIdFilter = array_values(array_unique(array_filter(array_map('intval', $selectedGroupIds), fn($v) => $v > 0)));

        $soloGroupFilter = [];
        $soloProjectFilter = [];
        foreach ($selectedSoloKeys as $rawKey) {
            $k = trim((string)$rawKey);
            if ($k === '') {
                continue;
            }
            if (str_starts_with($k, 'group:')) {
                $gid = (int)substr($k, 6);
                if ($gid > 0) {
                    $soloGroupFilter[] = $gid;
                }
            } elseif (str_starts_with($k, 'solo:')) {
                $spid = (int)substr($k, 5);
                if ($spid > 0) {
                    $soloProjectFilter[] = $spid;
                }
            } elseif (ctype_digit($k)) {
                $idVal = (int)$k;
                if ($idVal > 0) {
                    $soloGroupFilter[] = $idVal;
                    $soloProjectFilter[] = $idVal;
                }
            }
        }
        $soloGroupFilter = array_values(array_unique($soloGroupFilter));
        $soloProjectFilter = array_values(array_unique($soloProjectFilter));

        $deduped = [];

        // Helper for prioritization when deduplicating a student appearing in multiple records
        $addRecipient = static function (array $row) use (&$deduped): void {
            $sId = (int)$row['student_id'];
            $row['is_leader'] = !empty($row['is_leader']);
            $row['is_solo'] = !empty($row['is_solo']);
            if ($row['is_solo']) {
                $row['role_label'] = 'Solo Student';
            } elseif ($row['is_leader']) {
                $row['role_label'] = 'Group Leader';
            } else {
                $row['role_label'] = 'Group Member';
            }

            if (!isset($deduped[$sId])) {
                $deduped[$sId] = $row;
                return;
            }

            // Prefer Group Leader / explicit group assignment over fallback metadata
            $existingPriority = ($deduped[$sId]['is_leader'] ? 3 : ($deduped[$sId]['is_solo'] ? 2 : 1));
            $newPriority = ($row['is_leader'] ? 3 : ($row['is_solo'] ? 2 : 1));
            if ($newPriority > $existingPriority) {
                $deduped[$sId] = $row;
            } elseif (empty($deduped[$sId]['solo_project_id']) && !empty($row['solo_project_id'])) {
                $deduped[$sId]['solo_project_id'] = $row['solo_project_id'];
            }
        };

        // 1. Resolve all active students from FYP Groups (Leaders + Ordinary Group Members + 1-member Solo Groups)
        $includeGroupStudents = ($scopeType !== 'selected_solo') || !empty($soloGroupFilter);
        if ($includeGroupStudents) {
            $groupParams = $targetClassIds;
            $extraGroupWhere = '';

            if ($scopeType === 'selected_groups') {
                if (!empty($groupIdFilter)) {
                    $gPh = implode(',', array_fill(0, count($groupIdFilter), '?'));
                    $extraGroupWhere = " AND fg.`id` IN ({$gPh})";
                    $groupParams = array_merge($groupParams, $groupIdFilter);
                } else {
                    $extraGroupWhere = ' AND 1 = 0';
                }
            } elseif ($scopeType === 'selected_solo') {
                if (!empty($soloGroupFilter)) {
                    $gPh = implode(',', array_fill(0, count($soloGroupFilter), '?'));
                    $extraGroupWhere = " AND fg.`id` IN ({$gPh})";
                    $groupParams = array_merge($groupParams, $soloGroupFilter);
                } else {
                    $extraGroupWhere = ' AND 1 = 0';
                }
            }

            $groupMembersSql = "
                SELECT
                    u.`id` AS `student_id`,
                    u.`name` AS `student_name`,
                    u.`email` AS `student_email`,
                    u.`username` AS `student_username`,
                    sp.`roll_no`,
                    fg.`id` AS `group_id`,
                    NULL AS `solo_project_id`,
                    fg.`group_code`,
                    fg.`title` AS `group_title`,
                    fc.`id` AS `class_id`,
                    fc.`name` AS `class_name`,
                    fc.`class_code`,
                    (fg.`leader_student_id` = u.`id`) AS `is_leader`,
                    (
                        (fg.`is_solo` = 1)
                        OR ((SELECT COUNT(*) FROM `group_members` gm2 WHERE gm2.`group_id` = fg.`id` AND gm2.`is_active` = 1) = 1)
                    ) AS `is_solo`
                FROM `fyp_groups` fg
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `group_members` gm ON gm.`group_id` = fg.`id` AND gm.`is_active` = 1
                JOIN `users` u ON gm.`student_id` = u.`id`
                LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                WHERE fc.`id` IN ({$inPlaceholders})
                  AND fc.`status` = 'active'
                  AND fg.`status` != 'archived'
                  AND u.`status` = 'active'
                  AND u.`role` = 'student'
                  AND us.`id` IS NULL
                  {$extraGroupWhere}
                ORDER BY fc.`name` ASC, fg.`group_code` ASC, (fg.`leader_student_id` = u.`id`) DESC, u.`name` ASC
            ";

            $groupRows = Database::fetchAll($groupMembersSql, $groupParams);
            foreach ($groupRows as $row) {
                if ($scopeType === 'selected_solo' && empty($row['is_solo'])) {
                    continue;
                }
                if (!empty($row['is_solo'])) {
                    $row['is_leader'] = 0;
                }
                $addRecipient($row);
            }
        }

        // 2. Resolve Solo Students registered in `solo_projects`
        $includeSoloProjects = ($scopeType !== 'selected_groups') && (
            $scopeType !== 'selected_solo' || !empty($soloProjectFilter)
        );
        if ($includeSoloProjects) {
            try {
                $soloParams = $targetClassIds;
                $extraSoloWhere = '';
                if ($scopeType === 'selected_solo') {
                    if (!empty($soloProjectFilter)) {
                        $sPh = implode(',', array_fill(0, count($soloProjectFilter), '?'));
                        $extraSoloWhere = " AND spj.`id` IN ({$sPh})";
                        $soloParams = array_merge($soloParams, $soloProjectFilter);
                    } else {
                        $extraSoloWhere = ' AND 1 = 0';
                    }
                }

                $soloSql = "
                    SELECT
                        u.`id` AS `student_id`,
                        u.`name` AS `student_name`,
                        u.`email` AS `student_email`,
                        u.`username` AS `student_username`,
                        sp.`roll_no`,
                        NULL AS `group_id`,
                        spj.`id` AS `solo_project_id`,
                        CONCAT('SOLO-', spj.`id`) AS `group_code`,
                        spj.`title` AS `group_title`,
                        fc.`id` AS `class_id`,
                        fc.`name` AS `class_name`,
                        fc.`class_code`,
                        0 AS `is_leader`,
                        1 AS `is_solo`
                    FROM `solo_projects` spj
                    JOIN `fyp_classes` fc ON spj.`class_id` = fc.`id`
                    JOIN `users` u ON spj.`student_id` = u.`id`
                    LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                    LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
                    WHERE fc.`id` IN ({$inPlaceholders})
                      AND fc.`status` = 'active'
                      AND spj.`status` != 'archived'
                      AND u.`status` = 'active'
                      AND u.`role` = 'student'
                      AND us.`id` IS NULL
                      {$extraSoloWhere}
                    ORDER BY fc.`name` ASC, u.`name` ASC
                ";
                $soloRows = Database::fetchAll($soloSql, $soloParams);
                foreach ($soloRows as $row) {
                    $addRecipient($row);
                }
            } catch (\Throwable $e) {}
        }

        return array_values($deduped);
    }

    /**
     * Legacy method alias preserved for backwards compatibility.
     * Now resolves ALL eligible student recipients (Group Leaders, ordinary Group Members, Solo Students).
     */
    public static function getEligibleLeaders(
        int $supervisorId,
        string $scopeType,
        ?int $classId = null,
        array $selectedGroupIds = [],
        array $selectedSoloKeys = []
    ): array {
        return self::getEligibleRecipients(
            $supervisorId,
            $scopeType,
            $classId,
            $selectedGroupIds,
            $selectedSoloKeys,
            'can_publish_announcements'
        );
    }

    /**
     * Compose and dispatch a supervisor announcement (normal or meeting-linked).
     * Enforces strict class-scoped validation, transactional persistence, in-app notifications, and queued emails.
     */
    public static function sendBroadcast(int $supervisorId, array $data): array
    {
        if ($supervisorId <= 0) {
            throw new InvalidArgumentException('Invalid supervisor identity.');
        }

        $supervisor = Database::fetchOne(
            "SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `id` = ?",
            [$supervisorId]
        );
        if (!$supervisor || $supervisor['role'] !== 'supervisor' || $supervisor['status'] !== 'active') {
            throw new RuntimeException('Only active faculty supervisors are authorized to publish announcements.');
        }

        $isMeetingLinked = (($data['announcement_type'] ?? 'normal') === 'meeting') && !empty($data['authorized_for_meeting']);
        $permKey = $isMeetingLinked ? 'can_schedule_meetings' : 'can_publish_announcements';

        if (!self::isPrimarySupervisor($supervisorId) && !$isMeetingLinked) {
            throw new RuntimeException('You are not currently authorized to publish announcements for any active classes.');
        }

        $subject = trim((string)($data['subject'] ?? ''));
        if ($subject === '') {
            throw new InvalidArgumentException('Announcement subject is required and cannot be empty.');
        }
        if (mb_strlen($subject) > 255) {
            throw new InvalidArgumentException('Announcement subject cannot exceed 255 characters.');
        }

        $message = trim((string)($data['message'] ?? ''));
        if ($message === '') {
            throw new InvalidArgumentException('Announcement message body cannot be empty.');
        }

        $scopeType = (string)($data['scope_type'] ?? 'specific_class');
        if (!in_array($scopeType, ['all_classes', 'specific_class', 'selected_groups', 'selected_solo'], true)) {
            $scopeType = 'specific_class';
        }

        $classId = isset($data['class_id']) && (int)$data['class_id'] > 0 ? (int)$data['class_id'] : null;
        if ($scopeType === 'specific_class' && !$classId) {
            throw new InvalidArgumentException('Please select an authorized academic class.');
        }

        if ($classId !== null) {
            $classRecord = Database::fetchOne(
                "SELECT `id`, `name`, `class_code`, `primary_supervisor_id` FROM `fyp_classes` WHERE `id` = ? AND `status` = 'active'",
                [$classId]
            );
            if (!$classRecord) {
                throw new RuntimeException('Selected class was not found or is inactive.');
            }
            $isAuthorizedForClass = ((int)$classRecord['primary_supervisor_id'] === $supervisorId)
                || CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classId, $permKey);
            if (!$isAuthorizedForClass) {
                throw new RuntimeException('You are not authorized to publish announcements to the selected class.');
            }
        }

        $targetGroupIds = isset($data['target_group_ids']) && is_array($data['target_group_ids']) ? $data['target_group_ids'] : [];
        $targetSoloKeys = isset($data['target_solo_keys']) && is_array($data['target_solo_keys']) ? $data['target_solo_keys'] : [];

        if (!empty($data['pre_resolved_recipients']) && is_array($data['pre_resolved_recipients'])) {
            $selectedRecipients = $data['pre_resolved_recipients'];
        } else {
            $allEligible = self::getEligibleRecipients(
                $supervisorId,
                $scopeType,
                $classId,
                $targetGroupIds,
                $targetSoloKeys,
                $permKey
            );

            if (empty($allEligible)) {
                throw new RuntimeException('No eligible active students found within the selected academic scope.');
            }

            $selectedRecipients = $allEligible;
            $rawSelectedIds = $data['selected_recipients'] ?? ($data['selected_leaders'] ?? null);
            if (is_array($rawSelectedIds) && count($rawSelectedIds) > 0) {
                $requestedStudentIds = array_filter(array_map('intval', $rawSelectedIds), fn($v) => $v > 0);
                $filtered = [];
                foreach ($allEligible as $recip) {
                    if (in_array((int)$recip['student_id'], $requestedStudentIds, true)) {
                        $filtered[] = $recip;
                    }
                }
                if (empty($filtered)) {
                    throw new RuntimeException('At least one valid student recipient must be selected.');
                }
                $selectedRecipients = $filtered;
            }
        }

        $totalRecipients = count($selectedRecipients);
        if ($totalRecipients <= 0) {
            throw new RuntimeException('At least one valid student recipient is required.');
        }

        $supervisorName = trim((string)$supervisor['name']);
        $announcementType = (($data['announcement_type'] ?? 'normal') === 'meeting') ? 'meeting' : 'normal';
        $meetingId = !empty($data['meeting_id']) ? (int)$data['meeting_id'] : null;
        $skipNotification = !empty($data['skip_notification']);
        $skipEmail = !empty($data['skip_email']);
        $useExistingTx = !empty($data['inside_transaction']) && Database::getConnection()->inTransaction();

        $hasExtCols = self::hasBroadcastExtensionColumns();
        $hasSoloCol = self::hasRecipientSoloColumn();
        $dbScopeType = $hasExtCols ? $scopeType : (in_array($scopeType, ['all_classes', 'specific_class'], true) ? $scopeType : 'specific_class');

        $broadcastId = 0;

        if (!$useExistingTx) {
            Database::beginTransaction();
        }
        try {
            if ($hasExtCols) {
                Database::execute(
                    "INSERT INTO `supervisor_broadcasts`
                        (`supervisor_id`, `supervisor_name`, `class_id`, `scope_type`, `subject`, `message`, `announcement_type`, `meeting_id`, `total_recipients`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [
                        $supervisorId,
                        $supervisorName,
                        $classId,
                        $dbScopeType,
                        $subject,
                        $message,
                        $announcementType,
                        $meetingId,
                        $totalRecipients,
                    ]
                );
            } else {
                Database::execute(
                    "INSERT INTO `supervisor_broadcasts`
                        (`supervisor_id`, `supervisor_name`, `class_id`, `scope_type`, `subject`, `message`, `total_recipients`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [
                        $supervisorId,
                        $supervisorName,
                        $classId,
                        $dbScopeType,
                        $subject,
                        $message,
                        $totalRecipients,
                    ]
                );
            }

            $broadcastId = (int)Database::lastInsertId();
            if ($broadcastId <= 0) {
                throw new RuntimeException('Failed to generate broadcast database record.');
            }

            foreach ($selectedRecipients as $recip) {
                $studentId = (int)$recip['student_id'];
                $groupId = !empty($recip['group_id']) ? (int)$recip['group_id'] : null;
                $soloProjectId = !empty($recip['solo_project_id']) ? (int)$recip['solo_project_id'] : null;
                $recipClassId = (int)$recip['class_id'];

                if ($hasSoloCol) {
                    Database::execute(
                        "INSERT INTO `supervisor_broadcast_recipients`
                            (`broadcast_id`, `student_id`, `group_id`, `solo_project_id`, `class_id`, `status`, `sent_at`, `created_at`, `updated_at`)
                         VALUES (?, ?, ?, ?, ?, 'sent', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                        [$broadcastId, $studentId, $groupId, $soloProjectId, $recipClassId]
                    );
                } elseif ($groupId !== null && $groupId > 0) {
                    Database::execute(
                        "INSERT INTO `supervisor_broadcast_recipients`
                            (`broadcast_id`, `student_id`, `group_id`, `class_id`, `status`, `sent_at`, `created_at`, `updated_at`)
                         VALUES (?, ?, ?, ?, 'sent', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                        [$broadcastId, $studentId, $groupId, $recipClassId]
                    );
                }

                if (!$skipNotification) {
                    $notifTitle = "New Announcement: {$subject}";
                    $notifBody = "Supervisor {$supervisorName} published an announcement for your class/project: \"{$subject}\".";
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                         VALUES (?, 'supervisor_broadcast', ?, ?, ?, UTC_TIMESTAMP())",
                        [$studentId, $notifTitle, $notifBody, $broadcastId]
                    );
                }
            }

            if (!$useExistingTx) {
                Database::commit();
            }
        } catch (\Throwable $e) {
            if (!$useExistingTx && Database::inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[BroadcastService::sendBroadcast] Transaction failed: " . $e->getMessage());
            throw new RuntimeException("Database error saving announcement: " . $e->getMessage());
        }

        // Post-Transaction Email Notifications (normal announcements)
        $queuedEmailsCount = 0;
        if (!$skipEmail) {
            $queuedEmailsCount = self::enqueueBroadcastEmails(
                $broadcastId,
                $supervisorName,
                $subject,
                $message,
                $selectedRecipients
            );
        }

        return [
            'success' => true,
            'broadcast_id' => $broadcastId,
            'total_recipients' => $totalRecipients,
            'queued_emails' => $queuedEmailsCount,
        ];
    }

    /**
     * Keep a linked meeting announcement synchronized when a meeting is updated, rescheduled, or cancelled.
     * Must be called inside or outside a transaction.
     */
    public static function syncMeetingBroadcast(
        int $broadcastId,
        string $subject,
        string $message,
        array $recipients,
        int $meetingId
    ): void {
        if ($broadcastId <= 0) {
            return;
        }

        $totalRecipients = count($recipients);
        Database::execute(
            "UPDATE `supervisor_broadcasts`
             SET `subject` = ?, `message` = ?, `total_recipients` = ?, `updated_at` = UTC_TIMESTAMP()
             WHERE `id` = ?",
            [$subject, $message, $totalRecipients, $broadcastId]
        );

        $existingRows = Database::fetchAll(
            "SELECT `student_id` FROM `supervisor_broadcast_recipients` WHERE `broadcast_id` = ?",
            [$broadcastId]
        );
        $existingIds = array_map(fn($r) => (int)$r['student_id'], $existingRows);
        $targetIds = array_map(fn($r) => (int)$r['student_id'], $recipients);

        // Remove students no longer targeted
        $toRemove = array_diff($existingIds, $targetIds);
        if (!empty($toRemove)) {
            $ph = implode(',', array_fill(0, count($toRemove), '?'));
            Database::execute(
                "DELETE FROM `supervisor_broadcast_recipients` WHERE `broadcast_id` = ? AND `student_id` IN ({$ph})",
                array_merge([$broadcastId], array_values($toRemove))
            );
        }

        // Add newly added participants or reset updated status to 'sent' so they notice the update
        $hasSoloCol = self::hasRecipientSoloColumn();
        foreach ($recipients as $r) {
            $sId = (int)$r['student_id'];
            $groupId = !empty($r['group_id']) ? (int)$r['group_id'] : null;
            $soloProjectId = !empty($r['solo_project_id']) ? (int)$r['solo_project_id'] : null;
            $classId = (int)$r['class_id'];

            if (in_array($sId, $existingIds, true)) {
                Database::execute(
                    "UPDATE `supervisor_broadcast_recipients`
                     SET `status` = 'sent', `delivered_at` = NULL, `read_at` = NULL, `updated_at` = UTC_TIMESTAMP()
                     WHERE `broadcast_id` = ? AND `student_id` = ?",
                    [$broadcastId, $sId]
                );
            } elseif ($hasSoloCol) {
                Database::execute(
                    "INSERT INTO `supervisor_broadcast_recipients`
                        (`broadcast_id`, `student_id`, `group_id`, `solo_project_id`, `class_id`, `status`, `sent_at`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, ?, 'sent', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [$broadcastId, $sId, $groupId, $soloProjectId, $classId]
                );
            } elseif ($groupId !== null && $groupId > 0) {
                Database::execute(
                    "INSERT INTO `supervisor_broadcast_recipients`
                        (`broadcast_id`, `student_id`, `group_id`, `class_id`, `status`, `sent_at`, `created_at`, `updated_at`)
                     VALUES (?, ?, ?, ?, 'sent', UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                    [$broadcastId, $sId, $groupId, $classId]
                );
            }
        }

        if (self::hasBroadcastExtensionColumns()) {
            Database::execute(
                "UPDATE `supervisor_broadcasts`
                 SET `announcement_type` = 'meeting', `meeting_id` = ?
                 WHERE `id` = ?",
                [$meetingId, $broadcastId]
            );
        }
    }

    /**
     * Enqueue normalized emails for all announcement recipients (post-transaction).
     */
    private static function enqueueBroadcastEmails(
        int $broadcastId,
        string $supervisorName,
        string $subject,
        string $message,
        array $selectedRecipients
    ): int {
        $queuedEmailsCount = 0;
        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $announcementUrl = "{$baseUrl}/student/broadcasts";

        $tz = new DateTimeZone(self::TIMEZONE);
        $now = new DateTime('now', $tz);
        $dateFormatted = $now->format('M d, Y · h:i A') . ' (PKT)';

        foreach ($selectedRecipients as $recip) {
            $studentId = (int)$recip['student_id'];
            $studentEmail = trim((string)($recip['student_email'] ?? ''));
            $studentName = trim((string)($recip['student_name'] ?? 'Student'));
            $className = trim((string)($recip['class_name'] ?? 'Class'));
            $groupCode = trim((string)($recip['group_code'] ?? 'FYP'));
            $canContactSup = !empty($recip['is_leader']) || !empty($recip['is_solo']);

            if ($studentEmail === '') {
                continue;
            }

            $emailSubject = "GradTrack — New Supervisor Announcement: {$subject}";
            $idempotencyKey = "broadcast_{$broadcastId}_recip_{$studentId}";

            $payload = [
                'student_name' => $studentName,
                'supervisor_name' => $supervisorName,
                'subject' => $subject,
                'message' => $message,
                'class_name' => $className,
                'group_code' => $groupCode,
                'date_formatted' => $dateFormatted,
                'view_url' => $announcementUrl,
                'can_contact_supervisor' => $canContactSup,
            ];

            $bodyHtml = self::buildBroadcastEmailHtml($payload);
            $bodyPlain = self::buildBroadcastEmailPlain($payload);

            try {
                $jobId = EmailQueueService::enqueue(
                    'supervisor_broadcast',
                    $studentId,
                    $studentEmail,
                    $emailSubject,
                    $bodyHtml,
                    $bodyPlain,
                    $idempotencyKey
                );
                if ($jobId) {
                    $queuedEmailsCount++;
                }
            } catch (\Throwable $mailErr) {
                Logger::error("[BroadcastService] Failed to queue email for student {$studentId} on broadcast {$broadcastId}: " . $mailErr->getMessage());
            }
        }

        return $queuedEmailsCount;
    }

    /**
     * Get all announcements created by a supervisor, including delivery and read statistics.
     */
    public static function getSupervisorBroadcasts(int $supervisorId): array
    {
        if ($supervisorId <= 0) {
            return [];
        }

        $extSelect = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : ", 'normal' AS `announcement_type`, NULL AS `meeting_id`";
        $extGroup = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : "";

        $sql = "
            SELECT
                sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                {$extSelect},
                fc.`name` AS `class_name`, fc.`class_code`,
                COUNT(sbr.`id`) AS `actual_recipients_count`,
                SUM(CASE WHEN sbr.`status` = 'sent' THEN 1 ELSE 0 END) AS `pending_count`,
                SUM(CASE WHEN sbr.`status` IN ('delivered', 'read') THEN 1 ELSE 0 END) AS `delivered_count`,
                SUM(CASE WHEN sbr.`status` = 'read' THEN 1 ELSE 0 END) AS `read_count`
            FROM `supervisor_broadcasts` sb
            LEFT JOIN `fyp_classes` fc ON sb.`class_id` = fc.`id`
            LEFT JOIN `supervisor_broadcast_recipients` sbr ON sb.`id` = sbr.`broadcast_id`
            WHERE sb.`supervisor_id` = ?
            GROUP BY sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                     sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                     {$extGroup}, fc.`name`, fc.`class_code`
            ORDER BY sb.`created_at` DESC
        ";

        return Database::fetchAll($sql, [$supervisorId]);
    }

    /**
     * Get announcement details and per-recipient tracking for the sender supervisor.
     */
    public static function getBroadcastDetailForSupervisor(int $broadcastId, int $supervisorId): ?array
    {
        if ($broadcastId <= 0 || $supervisorId <= 0) {
            return null;
        }

        $extSelect = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : ", 'normal' AS `announcement_type`, NULL AS `meeting_id`";
        $extGroup = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : "";

        $sql = "
            SELECT
                sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                {$extSelect},
                fc.`name` AS `class_name`, fc.`class_code`,
                COUNT(sbr.`id`) AS `actual_recipients_count`,
                SUM(CASE WHEN sbr.`status` = 'sent' THEN 1 ELSE 0 END) AS `pending_count`,
                SUM(CASE WHEN sbr.`status` IN ('delivered', 'read') THEN 1 ELSE 0 END) AS `delivered_count`,
                SUM(CASE WHEN sbr.`status` = 'read' THEN 1 ELSE 0 END) AS `read_count`
            FROM `supervisor_broadcasts` sb
            LEFT JOIN `fyp_classes` fc ON sb.`class_id` = fc.`id`
            LEFT JOIN `supervisor_broadcast_recipients` sbr ON sb.`id` = sbr.`broadcast_id`
            WHERE sb.`id` = ? AND sb.`supervisor_id` = ?
            GROUP BY sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                     sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                     {$extGroup}, fc.`name`, fc.`class_code`
            LIMIT 1
        ";

        $broadcast = Database::fetchOne($sql, [$broadcastId, $supervisorId]);
        if (!$broadcast) {
            return null;
        }

        $broadcast['recipients'] = self::fetchBroadcastRecipients($broadcastId);
        return $broadcast;
    }

    /**
     * Shared recipient list query supporting groups (leaders + ordinary members) and solo projects.
     */
    private static function fetchBroadcastRecipients(int $broadcastId): array
    {
        $hasSoloCol = self::hasRecipientSoloColumn();
        $soloJoin = $hasSoloCol ? "LEFT JOIN `solo_projects` spj ON sbr.`solo_project_id` = spj.`id`" : "";
        $soloCols = $hasSoloCol
            ? "COALESCE(fg.`group_code`, CONCAT('SOLO-', spj.`id`), 'SOLO') AS `group_code`,
               COALESCE(fg.`title`, spj.`title`, 'Solo Project') AS `group_title`,
               CASE WHEN sbr.`solo_project_id` IS NOT NULL OR fg.`is_solo` = 1 THEN 1 ELSE 0 END AS `is_solo_row`,"
            : "COALESCE(fg.`group_code`, 'SOLO') AS `group_code`,
               COALESCE(fg.`title`, 'Solo Project') AS `group_title`,
               CASE WHEN fg.`is_solo` = 1 THEN 1 ELSE 0 END AS `is_solo_row`,";

        $recipientsSql = "
            SELECT
                sbr.`id` AS `recipient_record_id`, sbr.`status`, sbr.`sent_at`, sbr.`delivered_at`, sbr.`read_at`,
                u.`id` AS `student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                sp.`roll_no`,
                fg.`leader_student_id`,
                {$soloCols}
                fc.`name` AS `class_name`
            FROM `supervisor_broadcast_recipients` sbr
            JOIN `users` u ON sbr.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `fyp_groups` fg ON sbr.`group_id` = fg.`id`
            {$soloJoin}
            JOIN `fyp_classes` fc ON sbr.`class_id` = fc.`id`
            WHERE sbr.`broadcast_id` = ?
            ORDER BY u.`name` ASC
        ";

        $rows = Database::fetchAll($recipientsSql, [$broadcastId]);
        foreach ($rows as &$r) {
            if (!empty($r['is_solo_row'])) {
                $r['role_label'] = 'Solo Student';
            } elseif ((int)($r['leader_student_id'] ?? 0) === (int)$r['student_id']) {
                $r['role_label'] = 'Group Leader';
            } else {
                $r['role_label'] = 'Group Member';
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Get all announcements received by a student (Group Leader, Group Member, or Solo Student).
     * Automatically acknowledges delivery of any unacknowledged 'sent' announcements.
     */
    public static function getStudentBroadcasts(int $studentId): array
    {
        if ($studentId <= 0) {
            return [];
        }

        // Automatically mark 'sent' announcements as 'delivered' upon inbox visit
        self::markAllBroadcastsDeliveredForStudent($studentId);

        $hasExtCols = self::hasBroadcastExtensionColumns();
        $hasSoloCol = self::hasRecipientSoloColumn();
        $hasMeetings = $hasExtCols && self::hasMeetingTables();

        $extSelect = $hasExtCols
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : ", 'normal' AS `announcement_type`, NULL AS `meeting_id`";

        $soloJoin = $hasSoloCol ? "LEFT JOIN `solo_projects` spj ON sbr.`solo_project_id` = spj.`id`" : "";
        $groupCodeExpr = $hasSoloCol
            ? "COALESCE(fg.`group_code`, CONCAT('SOLO-', spj.`id`), 'SOLO') AS `group_code`, COALESCE(fg.`title`, spj.`title`, 'Solo Project') AS `group_title`"
            : "COALESCE(fg.`group_code`, 'SOLO') AS `group_code`, COALESCE(fg.`title`, 'Solo Project') AS `group_title`";

        $meetingSelect = $hasMeetings
            ? ", sm.`status` AS `meeting_status`, sm.`meeting_type`, sm.`meeting_date`, sm.`start_time`, sm.`end_time`, sm.`timezone` AS `meeting_timezone`, sm.`meeting_url`, sm.`physical_venue`"
            : ", NULL AS `meeting_status`, NULL AS `meeting_type`, NULL AS `meeting_date`, NULL AS `start_time`, NULL AS `end_time`, NULL AS `meeting_timezone`, NULL AS `meeting_url`, NULL AS `physical_venue`";
        $meetingJoin = $hasMeetings
            ? "LEFT JOIN `supervisor_meetings` sm ON sb.`meeting_id` = sm.`id`"
            : "";

        $sql = "
            SELECT
                sb.`id` AS `broadcast_id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                sb.`scope_type`, sb.`created_at`
                {$extSelect},
                sbr.`id` AS `recipient_record_id`, sbr.`status`, sbr.`sent_at`, sbr.`delivered_at`, sbr.`read_at`,
                fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`,
                fg.`id` AS `group_id`, {$groupCodeExpr},
                sup.`email` AS `supervisor_email`
                {$meetingSelect}
            FROM `supervisor_broadcast_recipients` sbr
            JOIN `supervisor_broadcasts` sb ON sbr.`broadcast_id` = sb.`id`
            JOIN `fyp_classes` fc ON sbr.`class_id` = fc.`id`
            LEFT JOIN `fyp_groups` fg ON sbr.`group_id` = fg.`id`
            {$soloJoin}
            {$meetingJoin}
            LEFT JOIN `users` sup ON sb.`supervisor_id` = sup.`id`
            WHERE sbr.`student_id` = ?
            ORDER BY sb.`created_at` DESC
        ";

        return Database::fetchAll($sql, [$studentId]);
    }

    /**
     * Mark an announcement as read/seen by its student recipient.
     */
    public static function markBroadcastAsRead(int $broadcastId, int $studentId): bool
    {
        if ($broadcastId <= 0 || $studentId <= 0) {
            return false;
        }

        $row = Database::fetchOne(
            "SELECT `id`, `status` FROM `supervisor_broadcast_recipients` WHERE `broadcast_id` = ? AND `student_id` = ?",
            [$broadcastId, $studentId]
        );
        if (!$row) {
            return false;
        }

        Database::execute(
            "UPDATE `supervisor_broadcast_recipients`
             SET `status` = 'read',
                 `delivered_at` = COALESCE(`delivered_at`, UTC_TIMESTAMP()),
                 `read_at` = COALESCE(`read_at`, UTC_TIMESTAMP()),
                 `updated_at` = UTC_TIMESTAMP()
             WHERE `broadcast_id` = ? AND `student_id` = ?",
            [$broadcastId, $studentId]
        );

        Database::execute(
            "UPDATE `notifications`
             SET `read_at` = UTC_TIMESTAMP()
             WHERE `user_id` = ? AND `type` = 'supervisor_broadcast' AND `source_id` = ? AND `read_at` IS NULL",
            [$studentId, $broadcastId]
        );

        return true;
    }

    /**
     * Mark all pending 'sent' announcements as 'delivered' for a student.
     */
    public static function markAllBroadcastsDeliveredForStudent(int $studentId): int
    {
        if ($studentId <= 0) {
            return 0;
        }

        return Database::executeUpdate(
            "UPDATE `supervisor_broadcast_recipients`
             SET `status` = 'delivered',
                 `delivered_at` = UTC_TIMESTAMP(),
                 `updated_at` = UTC_TIMESTAMP()
             WHERE `student_id` = ? AND `status` = 'sent'",
            [$studentId]
        );
    }

    /**
     * Get unread announcement count for ANY student (Group Leader, Group Member, or Solo Student).
     */
    public static function getStudentUnreadBroadcastsCount(int $studentId): int
    {
        if ($studentId <= 0) {
            return 0;
        }

        return (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `supervisor_broadcast_recipients` WHERE `student_id` = ? AND `status` != 'read'",
            [$studentId]
        );
    }

    /**
     * Admin institution-wide broadcast oversight listing.
     */
    public static function getAdminBroadcasts(): array
    {
        $extSelect = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : ", 'normal' AS `announcement_type`, NULL AS `meeting_id`";
        $extGroup = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : "";

        $sql = "
            SELECT
                sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                {$extSelect},
                fc.`name` AS `class_name`, fc.`class_code`,
                sup.`email` AS `supervisor_email`,
                COUNT(sbr.`id`) AS `actual_recipients_count`,
                SUM(CASE WHEN sbr.`status` = 'sent' THEN 1 ELSE 0 END) AS `pending_count`,
                SUM(CASE WHEN sbr.`status` IN ('delivered', 'read') THEN 1 ELSE 0 END) AS `delivered_count`,
                SUM(CASE WHEN sbr.`status` = 'read' THEN 1 ELSE 0 END) AS `read_count`
            FROM `supervisor_broadcasts` sb
            LEFT JOIN `users` sup ON sb.`supervisor_id` = sup.`id`
            LEFT JOIN `fyp_classes` fc ON sb.`class_id` = fc.`id`
            LEFT JOIN `supervisor_broadcast_recipients` sbr ON sb.`id` = sbr.`broadcast_id`
            GROUP BY sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                     sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                     {$extGroup}, fc.`name`, fc.`class_code`, sup.`email`
            ORDER BY sb.`created_at` DESC
        ";

        return Database::fetchAll($sql);
    }

    /**
     * Admin detail view of any broadcast across the university.
     */
    public static function getBroadcastDetailForAdmin(int $broadcastId): ?array
    {
        if ($broadcastId <= 0) {
            return null;
        }

        $extSelect = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : ", 'normal' AS `announcement_type`, NULL AS `meeting_id`";
        $extGroup = self::hasBroadcastExtensionColumns()
            ? ", sb.`announcement_type`, sb.`meeting_id`"
            : "";

        $sql = "
            SELECT
                sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                {$extSelect},
                fc.`name` AS `class_name`, fc.`class_code`,
                sup.`email` AS `supervisor_email`,
                COUNT(sbr.`id`) AS `actual_recipients_count`,
                SUM(CASE WHEN sbr.`status` = 'sent' THEN 1 ELSE 0 END) AS `pending_count`,
                SUM(CASE WHEN sbr.`status` IN ('delivered', 'read') THEN 1 ELSE 0 END) AS `delivered_count`,
                SUM(CASE WHEN sbr.`status` = 'read' THEN 1 ELSE 0 END) AS `read_count`
            FROM `supervisor_broadcasts` sb
            LEFT JOIN `users` sup ON sb.`supervisor_id` = sup.`id`
            LEFT JOIN `fyp_classes` fc ON sb.`class_id` = fc.`id`
            LEFT JOIN `supervisor_broadcast_recipients` sbr ON sb.`id` = sbr.`broadcast_id`
            WHERE sb.`id` = ?
            GROUP BY sb.`id`, sb.`supervisor_id`, sb.`supervisor_name`, sb.`subject`, sb.`message`,
                     sb.`scope_type`, sb.`class_id`, sb.`total_recipients`, sb.`created_at`
                     {$extGroup}, fc.`name`, fc.`class_code`, sup.`email`
            LIMIT 1
        ";

        $broadcast = Database::fetchOne($sql, [$broadcastId]);
        if (!$broadcast) {
            return null;
        }

        $broadcast['recipients'] = self::fetchBroadcastRecipients($broadcastId);
        return $broadcast;
    }

    /**
     * Build rich HTML email for broadcast announcements.
     */
    private static function buildBroadcastEmailHtml(array $p): string
    {
        $escStudent = htmlspecialchars($p['student_name'], ENT_QUOTES, 'UTF-8');
        $escSup = htmlspecialchars($p['supervisor_name'], ENT_QUOTES, 'UTF-8');
        $escSubject = htmlspecialchars($p['subject'], ENT_QUOTES, 'UTF-8');
        $escClass = htmlspecialchars($p['class_name'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($p['group_code'], ENT_QUOTES, 'UTF-8');
        $escDate = htmlspecialchars($p['date_formatted'], ENT_QUOTES, 'UTF-8');
        $escUrl = htmlspecialchars($p['view_url'], ENT_QUOTES, 'UTF-8');
        $bodyHtmlFormatted = nl2br(htmlspecialchars($p['message'], ENT_QUOTES, 'UTF-8'));

        $footerHelp = !empty($p['can_contact_supervisor'])
            ? 'If you need to contact your supervisor regarding this announcement, please log in to GradTrack and use your designated Contact Supervisor channel.'
            : 'If you have questions regarding this announcement, please discuss them with your Group Leader via Group Chat.';

        return "
            <div style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management Portal</span>
                </div>

                <div style='background-color: #fefce8; border-left: 4px solid #eab308; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <h3 style='margin: 0 0 4px 0; color: #854d0e; font-size: 1.1rem;'>Official Supervisor Announcement</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #713f12;'>One-way class/project announcement from your FYP Supervisor.</p>
                </div>

                <p style='margin-bottom: 16px;'>Hello <strong>{$escStudent}</strong>,</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    Your FYP Supervisor, <strong>{$escSup}</strong>, has published a new announcement:
                </p>

                <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; margin-bottom: 24px;'>
                    <h4 style='margin: 0 0 10px 0; color: #0f172a; font-size: 1.15rem; font-weight: bold;'>{$escSubject}</h4>
                    <div style='font-size: 0.95rem; color: #334155; line-height: 1.6;'>
                        {$bodyHtmlFormatted}
                    </div>
                </div>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Supervisor:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #0f172a;'>{$escSup}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Academic Class:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escClass}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>FYP Group / Project:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escGroup}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Date &amp; Time:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; color: #64748b;'>{$escDate}</td>
                    </tr>
                </table>

                <div style='text-align: center; margin: 30px 0 20px 0;'>
                    <a href='{$escUrl}' style='background-color: #1a56db; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block; font-size: 0.95rem;'>
                        View Announcement in Portal &rarr;
                    </a>
                </div>

                <div style='background-color: #f1f5f9; border-radius: 6px; padding: 12px 16px; margin-top: 24px; font-size: 0.85rem; color: #64748b; text-align: center;'>
                    <strong>One-Way Announcement Notice:</strong> Replies to broadcasts are disabled. {$footerHelp}
                </div>
            </div>
        ";
    }

    /**
     * Build plain-text fallback email for broadcast announcements.
     */
    private static function buildBroadcastEmailPlain(array $p): string
    {
        $footerHelp = !empty($p['can_contact_supervisor'])
            ? 'Please use the Contact Supervisor channel in GradTrack if you have any questions.'
            : 'Please coordinate with your Group Leader via Group Chat if you have any questions.';

        return "GradTrack FYP System — Supervisor Announcement\n\n"
            . "Hello {$p['student_name']},\n\n"
            . "Your FYP Supervisor, {$p['supervisor_name']}, has published a new announcement:\n\n"
            . "Subject: {$p['subject']}\n"
            . "Class: {$p['class_name']}\n"
            . "Group / Project: {$p['group_code']}\n"
            . "Date: {$p['date_formatted']}\n\n"
            . "----------------------------------------\n"
            . "{$p['message']}\n"
            . "----------------------------------------\n\n"
            . "View announcement in GradTrack: {$p['view_url']}\n\n"
            . "Note: Replies to broadcasts are disabled. {$footerHelp}\n";
    }
}
