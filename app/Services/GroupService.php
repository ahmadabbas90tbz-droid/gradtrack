<?php

namespace App\Services;

use App\Core\Database;

class GroupService
{
    /**
     * Generate unique FYP group code (e.g., GRP-CS23-01).
     */
    public static function generateGroupCode(string $classCode): string
    {
        $cleanPrefix = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(substr($classCode, 0, 7)));
        $count = (int)Database::fetchColumn("SELECT COUNT(*) FROM `fyp_groups`") + 1;
        $numStr = str_pad((string)$count, 2, '0', STR_PAD_LEFT);
        $code = "GRP-{$cleanPrefix}-{$numStr}";

        for ($i = 0; $i < 10; $i++) {
            $existing = Database::fetchOne("SELECT `id` FROM `fyp_groups` WHERE `group_code` = ?", [$code]);
            if (!$existing) {
                return $code;
            }
            $rand = strtoupper(bin2hex(random_bytes(1)));
            $code = "GRP-{$cleanPrefix}-{$numStr}{$rand}";
        }

        return "GRP-{$cleanPrefix}-" . strtoupper(uniqid());
    }

    /**
     * Create an FYP group within a class.
     * Enforces supervisor authorization, minimum 1 member, automatic leader for single member,
     * leader selection for multiple members, and active group uniqueness per student per cohort.
     */
    public static function createGroup(int $classId, int $supervisorId, array $data): array
    {
        // 1. Authorize class
        $class = Database::fetchOne(
            "SELECT fc.*, d.`code` AS `dept_code` 
             FROM `fyp_classes` fc 
             JOIN `departments` d ON fc.`department_id` = d.`id` 
             WHERE fc.`id` = ?",
            [$classId]
        );

        if (!$class) {
            return ['success' => false, 'errors' => ['general' => 'Academic class not found.']];
        }

        if (!ClassService::isSupervisorOfClass($classId, $supervisorId)) {
            return ['success' => false, 'errors' => ['general' => 'Unauthorized: Only an assigned supervisor can form groups for this class.']];
        }

        if ($class['status'] !== 'active') {
            return ['success' => false, 'errors' => ['general' => 'Cannot create groups in an archived class.']];
        }

        $groupName = trim($data['name'] ?? $data['title'] ?? '');
        $selectedStudentIds = $data['student_ids'] ?? [];
        $selectedLeaderId = (int)($data['leader_student_id'] ?? 0);

        if (!is_array($selectedStudentIds)) {
            $selectedStudentIds = !empty($selectedStudentIds) ? [(int)$selectedStudentIds] : [];
        }
        $selectedStudentIds = array_unique(array_filter(array_map('intval', $selectedStudentIds)));

        $errors = [];

        if (empty($groupName) || strlen($groupName) > 255) {
            $errors['name'] = 'Group Name / Working Title is required and must not exceed 255 characters.';
        }

        // Rule: Minimum 1 Student. Maximum: No fixed limit.
        if (count($selectedStudentIds) < 1) {
            $errors['student_ids'] = 'At least one student must be selected to form an FYP group.';
        }

        // Rule: Leader selection
        if (count($selectedStudentIds) === 1) {
            // Automatically assign that single student as Group Leader
            $selectedLeaderId = reset($selectedStudentIds);
        } else {
            // For multiple students, supervisor must select a leader who is among the selected students
            if ($selectedLeaderId <= 0 || !in_array($selectedLeaderId, $selectedStudentIds, true)) {
                $errors['leader_student_id'] = 'Please designate one of the selected group members as the Group Leader.';
            }
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        // 2. Validate student eligibility:
        // Must be active in users, not suspended by Admin, enrolled and approved in this class, and NOT active in any other group in this cohort.
        foreach ($selectedStudentIds as $stuId) {
            $stuUser = Database::fetchOne(
                "SELECT u.`id`, u.`name`, u.`status`,
                        (SELECT COUNT(*) FROM `user_suspensions` us WHERE us.`user_id` = u.`id` AND us.`status` = 'active') AS `has_active_suspension`
                 FROM `users` u WHERE u.`id` = ?",
                [$stuId]
            );

            if (!$stuUser) {
                return ['success' => false, 'errors' => ['student_ids' => "Student record #{$stuId} not found."]];
            }

            // Mandatory requirement: Reject suspended student with explicit message
            $isSuspended = ($stuUser['status'] === 'suspended') || ((int)$stuUser['has_active_suspension'] > 0) || SuspensionService::isUserSuspended($stuId);
            if ($isSuspended) {
                return [
                    'success' => false,
                    'errors' => ['student_ids' => "This student is currently suspended by the Admin and cannot be assigned to an FYP group."]
                ];
            }

            if ($stuUser['status'] !== 'active') {
                return ['success' => false, 'errors' => ['student_ids' => "Student '{$stuUser['name']}' is not an active verified account."]];
            }

            // Verify active approved enrollment in this class
            $enrollment = Database::fetchOne(
                "SELECT `id`, `status` FROM `class_enrollments` WHERE `class_id` = ? AND `student_id` = ?",
                [$classId, $stuId]
            );

            if (!$enrollment || $enrollment['status'] !== 'approved') {
                return [
                    'success' => false,
                    'errors' => ['student_ids' => "Student '{$stuUser['name']}' is not an approved enrolled member of this class."]
                ];
            }

            // Check if student already belongs to an active group in this cohort
            $activeGroupMembership = Database::fetchOne(
                "SELECT gm.`id`, fg.`group_code`, fg.`title`
                 FROM `group_members` gm
                 JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
                 WHERE gm.`student_id` = ? AND gm.`cohort_id` = ? AND gm.`is_active` = 1",
                [$stuId, (int)$class['cohort_id']]
            );

            if ($activeGroupMembership) {
                return [
                    'success' => false,
                    'errors' => ['student_ids' => "Student '{$stuUser['name']}' is already an active member of group '{$activeGroupMembership['title']}' ({$activeGroupMembership['group_code']}) in this cohort."]
                ];
            }
        }

        // Validate Group Leader is active and not suspended
        if ($selectedLeaderId > 0 && SuspensionService::isUserSuspended($selectedLeaderId)) {
            return [
                'success' => false,
                'errors' => ['leader_student_id' => "This student is currently suspended by the Admin and cannot be assigned as Group Leader."]
            ];
        }

        $groupCode = self::generateGroupCode($class['class_code']);

        Database::beginTransaction();

        try {
            // Re-verify student active/suspension status inside transaction with row locks for concurrent safety
            foreach ($selectedStudentIds as $stuId) {
                $lockedUser = Database::fetchOne("SELECT `status` FROM `users` WHERE `id` = ? FOR UPDATE", [$stuId]);
                $hasSuspension = Database::fetchColumn("SELECT COUNT(*) FROM `user_suspensions` WHERE `user_id` = ? AND `status` = 'active'", [$stuId]);
                if (!$lockedUser || $lockedUser['status'] !== 'active' || (int)$hasSuspension > 0 || SuspensionService::isUserSuspended($stuId)) {
                    Database::rollBack();
                    return [
                        'success' => false,
                        'errors' => ['student_ids' => "This student is currently suspended by the Admin and cannot be assigned to an FYP group."]
                    ];
                }
            }

            $isSolo = (count($selectedStudentIds) === 1) ? 1 : 0;
            $hasSoloCol = self::hasIsSoloColumn();

            // 3. Create fyp_groups record
            if ($hasSoloCol) {
                Database::execute(
                    "INSERT INTO `fyp_groups` (`group_code`, `title`, `class_id`, `cohort_id`, `supervisor_id`, `leader_student_id`, `is_solo`, `status`)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'forming')",
                    [
                        $groupCode,
                        $groupName,
                        $classId,
                        $class['cohort_id'],
                        $supervisorId,
                        $selectedLeaderId,
                        $isSolo
                    ]
                );
            } else {
                Database::execute(
                    "INSERT INTO `fyp_groups` (`group_code`, `title`, `class_id`, `cohort_id`, `supervisor_id`, `leader_student_id`, `status`)
                     VALUES (?, ?, ?, ?, ?, ?, 'forming')",
                    [
                        $groupCode,
                        $groupName,
                        $classId,
                        $class['cohort_id'],
                        $supervisorId,
                        $selectedLeaderId
                    ]
                );
            }

            $groupId = (int)Database::lastInsertId();

            // 4. Create group_members records
            foreach ($selectedStudentIds as $stuId) {
                Database::execute(
                    "INSERT INTO `group_members` (`group_id`, `cohort_id`, `student_id`, `is_active`, `joined_at`)
                     VALUES (?, ?, ?, 1, UTC_TIMESTAMP())",
                    [$groupId, $class['cohort_id'], $stuId]
                );

                // Notify student: Solo students must NEVER receive a Group Leader tag
                if ($isSolo) {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_assigned', 'Assigned to Solo FYP Project', ?)",
                        [
                            $stuId,
                            "You have been assigned to Solo FYP project '{$groupName}' ({$groupCode}) in class {$class['name']}. You can independently manage your proposal, tasks, and deliverables."
                        ]
                    );
                } else {
                    $isLeader = ($stuId === $selectedLeaderId);
                    $leaderNote = $isLeader ? " You have been designated as the Group Leader." : "";
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_assigned', 'Added to FYP Group', ?)",
                        [
                            $stuId,
                            "You have been assigned to FYP group '{$groupName}' ({$groupCode}) in class {$class['name']}.{$leaderNote}"
                        ]
                    );
                }
            }

            // 5. Initialize proposal entry in 'not_submitted' state
            Database::execute(
                "INSERT INTO `proposals` (`group_id`, `status`) VALUES (?, 'not_submitted')",
                [$groupId]
            );

            // 6. Record audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'GROUP_CREATED', 'fyp_groups', ?, ?, ?)",
                [
                    $supervisorId,
                    $groupId,
                    json_encode([
                        'group_code' => $groupCode,
                        'name' => $groupName,
                        'class_id' => $classId,
                        'leader_student_id' => $selectedLeaderId,
                        'members_count' => count($selectedStudentIds)
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'group_id' => $groupId,
                'group_code' => $groupCode,
                'leader_student_id' => $selectedLeaderId,
                'message' => "FYP Group '{$groupName}' ({$groupCode}) created successfully."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Group Error] " . $e->getMessage());
            return ['success' => false, 'errors' => ['general' => 'Failed to create FYP group: ' . $e->getMessage()]];
        }
    }

    /**
     * Get supervisor's groups with filter options.
     */
    public static function getSupervisorGroups(int $supervisorId, ?int $classId = null): array
    {
        $sql = "
            SELECT 
                fg.*,
                fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`semester`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`,
                leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                (SELECT COUNT(*) FROM `group_members` gm WHERE gm.`group_id` = fg.`id` AND gm.`is_active` = 1) AS `members_count`,
                p.`status` AS `proposal_status`
            FROM `fyp_groups` fg
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `cohorts` c ON fg.`cohort_id` = c.`id`
            JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
            LEFT JOIN `proposals` p ON (
                fg.`id` = p.`group_id` 
                OR (p.`solo_project_id` IS NOT NULL AND p.`solo_project_id` = (
                    SELECT sp.`id` FROM `solo_projects` sp WHERE sp.`student_id` = fg.`leader_student_id` LIMIT 1
                ))
            )
            WHERE (fg.`supervisor_id` = ? OR EXISTS (SELECT 1 FROM `class_supervisors` cs WHERE cs.`class_id` = fg.`class_id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'))
        ";

        $params = [$supervisorId, $supervisorId];

        if ($classId !== null && $classId > 0) {
            $sql .= " AND fg.`class_id` = ?";
            $params[] = $classId;
        }

        $sql .= " ORDER BY fg.`created_at` DESC";

        $groups = Database::fetchAll($sql, $params);

        // Attach members to each group and compute dynamic solo/group classification
        foreach ($groups as &$grp) {
            $grp['name'] = $grp['title'];
            $grp['members'] = self::getGroupMembers((int)$grp['id']);
            $grp['is_solo'] = ((int)$grp['members_count'] === 1);
            $grp['group_type'] = $grp['is_solo'] ? 'solo' : 'group';
            $grp['group_type_label'] = $grp['is_solo'] ? 'Solo' : 'Group';
        }
        unset($grp);

        return $groups;
    }

    /**
     * Get detailed group profile with active and historical members and skill profiles.
     * Enforces object-level authorization:
     * - Admin can view any group.
     * - Supervisor can only view their own groups.
     * - Student can only view their own group.
     */
    public static function getGroupDetail(int $groupId, ?int $userId = null, ?string $role = null): ?array
    {
        $sql = "
            SELECT 
                fg.*,
                fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`,
                fc.`semester`, fc.`academic_session`, fc.`section`, fc.`status` AS `class_status`,
                fc.`primary_supervisor_id`,
                d.`name` AS `department_name`, d.`code` AS `department_code`,
                c.`label` AS `cohort_label`, c.`academic_year`,
                sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                p.`status` AS `proposal_status`
            FROM `fyp_groups` fg
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            JOIN `departments` d ON fc.`department_id` = d.`id`
            JOIN `cohorts` c ON fg.`cohort_id` = c.`id`
            JOIN `users` sup ON fg.`supervisor_id` = sup.`id`
            JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
            LEFT JOIN `proposals` p ON (
                fg.`id` = p.`group_id` 
                OR (p.`solo_project_id` IS NOT NULL AND p.`solo_project_id` = (
                    SELECT sp.`id` FROM `solo_projects` sp WHERE sp.`student_id` = fg.`leader_student_id` LIMIT 1
                ))
            )
            WHERE fg.`id` = ?
        ";

        $group = Database::fetchOne($sql, [$groupId]);
        if (!$group) {
            return null;
        }

        // Authorize access
        if ($role === 'supervisor') {
            $isAuthorizedSup = (
                (int)$group['supervisor_id'] === $userId ||
                (int)($group['primary_supervisor_id'] ?? 0) === $userId ||
                ClassService::isSupervisorOfClass((int)$group['class_id'], $userId)
            );
            if (!$isAuthorizedSup) {
                return null; // Access denied: Supervisor does not oversee this group or its class
            }
        }

        if ($role === 'student') {
            $isMember = Database::fetchOne(
                "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                [$groupId, $userId]
            );
            if (!$isMember) {
                return null; // Access denied: Student does not belong to this group
            }
        }

        // Fetch members with skills
        $group['members'] = self::getGroupMembers($groupId);
        $group['is_solo'] = (count($group['members']) === 1);
        $group['group_type'] = $group['is_solo'] ? 'solo' : 'group';
        $group['group_type_label'] = $group['is_solo'] ? 'Solo' : 'Group';
        $group['inactive_history'] = self::getGroupHistoricalMembers($groupId);
        $group['change_requests'] = self::getGroupChangeRequests($groupId);
        $group['rename_history'] = GroupNameService::getGroupRenameHistory($groupId);
        $group['pending_rename_request'] = GroupNameService::getPendingRenameRequest($groupId);
        $group['name'] = $group['title'];

        return $group;
    }

    /**
     * Get active members of a group with technical skills.
     * Enforces Solo/Group business rule:
     * - Exactly 1 active member: Solo Group (is_solo = 1, is_leader = 0, NEVER display Group Leader badge).
     * - 2 or more active members: Multi-Member Group (designated leader gets is_leader = 1, others get is_leader = 0).
     */
    public static function getGroupMembers(int $groupId): array
    {
        $sql = "
            SELECT 
                gm.`id` AS `membership_id`, gm.`is_active`, gm.`joined_at`,
                u.`id` AS `student_id`, u.`name` AS `student_name`, u.`username` AS `student_username`, u.`email` AS `student_email`,
                u.`status` AS `user_status`,
                (CASE WHEN u.`status` = 'suspended' OR us.`id` IS NOT NULL THEN 1 ELSE 0 END) AS `is_suspended`,
                (CASE WHEN fg.`leader_student_id` = u.`id` THEN 1 ELSE 0 END) AS `is_leader`,
                sp.`roll_no`
            FROM `group_members` gm
            JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
            JOIN `users` u ON gm.`student_id` = u.`id`
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `user_suspensions` us ON us.`user_id` = u.`id` AND us.`status` = 'active'
            WHERE gm.`group_id` = ? AND gm.`is_active` = 1
            ORDER BY u.`name` ASC
        ";

        $members = Database::fetchAll($sql, [$groupId]);
        $isSoloGroup = (count($members) === 1);

        foreach ($members as &$m) {
            if ($isSoloGroup) {
                // Solo group rule: Solo student must NEVER receive a Group Leader tag
                $m['is_leader'] = 0;
                $m['is_solo'] = 1;
            } else {
                $m['is_solo'] = 0;
            }

            $skillsSql = "
                SELECT s.`name`, s.`category`, ss.`proficiency`
                FROM `student_skills` ss
                JOIN `skills` s ON ss.`skill_id` = s.`id`
                WHERE ss.`student_id` = ?
                ORDER BY s.`category` ASC, s.`name` ASC
            ";
            $m['skills'] = Database::fetchAll($skillsSql, [(int)$m['student_id']]);
        }

        return $members;
    }

    /**
     * Get historical (inactive) members of a group.
     */
    public static function getGroupHistoricalMembers(int $groupId): array
    {
        $sql = "
            SELECT 
                gm.`id` AS `membership_id`, gm.`student_id`, gm.`is_active`, gm.`joined_at`, gm.`left_at`, gm.`change_reason`,
                u.`name` AS `student_name`, u.`email` AS `student_email`,
                sp.`roll_no`
            FROM `group_members` gm
            JOIN `users` u ON gm.`student_id` = u.`id`
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            WHERE gm.`group_id` = ? AND gm.`is_active` = 0
            ORDER BY gm.`left_at` DESC
        ";

        return Database::fetchAll($sql, [$groupId]);
    }

    /**
     * Check whether a Supervisor holds group-management authority for the given group.
     * Primary Supervisors and assigned group Supervisors are authorized; Co-Supervisors
     * require explicit `can_manage_groups` permission on the class.
     */
    public static function canSupervisorManageGroupMembers(array $group, int $supervisorId): bool
    {
        if ($supervisorId <= 0) {
            return false;
        }

        if ((int)($group['supervisor_id'] ?? 0) === $supervisorId || (int)($group['primary_supervisor_id'] ?? 0) === $supervisorId) {
            return true;
        }

        $classId = (int)($group['class_id'] ?? 0);
        if ($classId <= 0) {
            return false;
        }

        $isActiveCoSup = (bool)Database::fetchColumn(
            "SELECT 1 FROM `class_supervisors`
             WHERE `class_id` = ? AND `supervisor_id` = ? AND `role` = 'co_supervisor' AND `status` = 'active'",
            [$classId, $supervisorId]
        );
        if (!$isActiveCoSup) {
            return false;
        }

        return CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classId, 'can_manage_groups');
    }

    /**
     * Directly add one or more enrolled class students to an FYP group without requiring a Group Leader request.
     * Automatically converts a Solo group to a Multi-Member group via recalculateGroupClassification().
     */
    public static function supervisorDirectAddMembers(int $groupId, int $supervisorId, array $studentIds, ?string $reason = null): array
    {
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($v) => $v > 0)));
        if (empty($studentIds)) {
            return ['success' => false, 'message' => 'Please select at least one eligible student to add to the group.'];
        }

        $group = Database::fetchOne(
            "SELECT fg.*, fc.`primary_supervisor_id`, fc.`status` AS `class_status`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );
        if (!$group) {
            return ['success' => false, 'message' => 'FYP Group not found.'];
        }

        if (!self::canSupervisorManageGroupMembers($group, $supervisorId)) {
            return ['success' => false, 'message' => 'Unauthorized: Only an authorized Supervisor or Co-Supervisor with Group Management permission can add members directly.'];
        }

        if (in_array((string)($group['status'] ?? ''), ['completed', 'archived'], true)) {
            return ['success' => false, 'message' => 'Cannot modify membership of a completed or archived FYP group.'];
        }

        $cleanReason = trim((string)($reason ?? ''));
        $storedReason = mb_substr($cleanReason !== '' ? $cleanReason : 'Added directly by Supervisor', 0, 250);
        $classId = (int)$group['class_id'];
        $cohortId = (int)$group['cohort_id'];

        $addedUsers = [];
        foreach ($studentIds as $stuId) {
            $stuUser = Database::fetchOne("SELECT `id`, `name`, `status` FROM `users` WHERE `id` = ? AND `role` = 'student'", [$stuId]);
            if (!$stuUser) {
                return ['success' => false, 'message' => "Selected student record (#{$stuId}) was not found."];
            }
            if ($stuUser['status'] === 'suspended' || SuspensionService::isUserSuspended($stuId)) {
                return ['success' => false, 'message' => "Student '{$stuUser['name']}' is suspended by the Admin and cannot be assigned to an FYP group."];
            }
            if ($stuUser['status'] !== 'active') {
                return ['success' => false, 'message' => "Student '{$stuUser['name']}' does not have an active account."];
            }

            $enrollment = Database::fetchOne(
                "SELECT `status` FROM `class_enrollments` WHERE `class_id` = ? AND `student_id` = ?",
                [$classId, $stuId]
            );
            if (!$enrollment || $enrollment['status'] !== 'approved') {
                return ['success' => false, 'message' => "Student '{$stuUser['name']}' must be an approved enrolled student in this class."];
            }

            $inGroup = Database::fetchColumn(
                "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                [$groupId, $stuId]
            );
            if ($inGroup) {
                return ['success' => false, 'message' => "Student '{$stuUser['name']}' is already an active member of this group."];
            }

            $inOtherCohortGroup = Database::fetchColumn(
                "SELECT 1 FROM `group_members` WHERE `student_id` = ? AND `cohort_id` = ? AND `is_active` = 1",
                [$stuId, $cohortId]
            );
            if ($inOtherCohortGroup) {
                return ['success' => false, 'message' => "Student '{$stuUser['name']}' is already an active member of another group in this cohort."];
            }

            $addedUsers[] = $stuUser;
        }

        $previousMembersCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
            [$groupId]
        );

        Database::beginTransaction();
        try {
            foreach ($addedUsers as $stu) {
                $stuId = (int)$stu['id'];
                Database::execute(
                    "INSERT INTO `group_members` (`group_id`, `cohort_id`, `student_id`, `is_active`, `joined_at`, `change_reason`)
                     VALUES (?, ?, ?, 1, UTC_TIMESTAMP(), ?)",
                    [$groupId, $cohortId, $stuId, $storedReason]
                );

                // If staying multi-member (>= 2 prior members), notify newly added member directly
                // (1 -> 2+ conversion inside recalculateGroupClassification already notifies new members)
                if ($previousMembersCount >= 2) {
                    try {
                        Database::execute(
                            "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                             VALUES (?, 'group_assigned', 'Added to FYP Group', ?)",
                            [
                                $stuId,
                                "You have been directly added to FYP group '{$group['title']}' ({$group['group_code']}) by your Supervisor."
                            ]
                        );
                    } catch (\Throwable $notifErr) {}
                }
            }

            self::recalculateGroupClassification($groupId);

            if ($previousMembersCount >= 2 && !empty($group['leader_student_id'])) {
                $addedNames = implode(', ', array_map(fn($u) => $u['name'], $addedUsers));
                try {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_member_added', 'New Member Added to Your FYP Group', ?)",
                        [
                            (int)$group['leader_student_id'],
                            "Your Supervisor added {$addedNames} directly to FYP group '{$group['title']}' ({$group['group_code']})."
                        ]
                    );
                } catch (\Throwable $notifErr) {}
            }

            try {
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'SUPERVISOR_DIRECT_ADD_MEMBER', 'fyp_groups', ?, ?, ?)",
                    [
                        $supervisorId,
                        $groupId,
                        json_encode([
                            'group_id' => $groupId,
                            'added_student_ids' => array_map(fn($u) => (int)$u['id'], $addedUsers),
                            'reason' => $storedReason,
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );
            } catch (\Throwable $auditErr) {}

            Database::commit();

            $count = count($addedUsers);
            $msg = $previousMembersCount === 1
                ? "Added {$count} student" . ($count === 1 ? '' : 's') . " directly and converted Solo Project to Multi-Member FYP Group."
                : "Successfully added {$count} student" . ($count === 1 ? '' : 's') . " directly to the FYP group.";

            return ['success' => true, 'message' => $msg];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Direct Add Member Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to add member(s): ' . $e->getMessage()];
        }
    }

    /**
     * Directly remove an active member from an FYP group without requiring a Group Leader request.
     * Automatically reassigns leadership or converts group to Solo if 1 member remains.
     */
    public static function supervisorDirectRemoveMember(int $groupId, int $supervisorId, int $studentId, ?string $reason = null): array
    {
        if ($studentId <= 0) {
            return ['success' => false, 'message' => 'Invalid member selected for removal.'];
        }

        $group = Database::fetchOne(
            "SELECT fg.*, fc.`primary_supervisor_id`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );
        if (!$group) {
            return ['success' => false, 'message' => 'FYP Group not found.'];
        }

        if (!self::canSupervisorManageGroupMembers($group, $supervisorId)) {
            return ['success' => false, 'message' => 'Unauthorized: Only an authorized Supervisor or Co-Supervisor with Group Management permission can remove members directly.'];
        }

        if (in_array((string)($group['status'] ?? ''), ['completed', 'archived'], true)) {
            return ['success' => false, 'message' => 'Cannot modify membership of a completed or archived FYP group.'];
        }

        $activeMembers = self::getGroupMembers($groupId);
        $targetMember = null;
        foreach ($activeMembers as $m) {
            if ((int)$m['student_id'] === $studentId) {
                $targetMember = $m;
                break;
            }
        }
        if (!$targetMember) {
            return ['success' => false, 'message' => 'The selected student is not an active member of this group.'];
        }

        if (count($activeMembers) <= 1) {
            return ['success' => false, 'message' => "Cannot remove the sole remaining student from this group directly. Use 'Delete Group' to dissolve the project while preserving the student's account and freeing them for reassignment."];
        }

        $cleanReason = trim((string)($reason ?? ''));
        $storedReason = mb_substr($cleanReason !== '' ? $cleanReason : 'Removed directly by Supervisor', 0, 250);
        $wasLeader = ((int)$group['leader_student_id'] === $studentId);

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `group_members`
                 SET `is_active` = 0, `left_at` = UTC_TIMESTAMP(), `change_reason` = ?
                 WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                [$storedReason, $groupId, $studentId]
            );

            try {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_membership_removed', 'Removed From FYP Group', ?)",
                    [
                        $studentId,
                        "You have been removed from FYP group '{$group['title']}' ({$group['group_code']}) by your Supervisor."
                            . ($cleanReason !== '' ? " Note: {$cleanReason}" : '')
                    ]
                );
            } catch (\Throwable $notifErr) {}

            $recalc = self::recalculateGroupClassification($groupId);

            // If removed member was leader and group remains multi-member, notify newly promoted leader
            if ($wasLeader && !empty($recalc['leader_student_id']) && ($recalc['classification'] ?? '') === 'group') {
                $newLeaderId = (int)$recalc['leader_student_id'];
                try {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'leader_designated', 'Designated as FYP Group Leader', ?)",
                        [
                            $newLeaderId,
                            "You have been automatically designated as the new Group Leader for FYP group '{$group['title']}' ({$group['group_code']}) after a membership update by your Supervisor."
                        ]
                    );
                } catch (\Throwable $notifErr) {}
            }

            try {
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'SUPERVISOR_DIRECT_REMOVE_MEMBER', 'fyp_groups', ?, ?, ?)",
                    [
                        $supervisorId,
                        $groupId,
                        json_encode([
                            'group_id' => $groupId,
                            'removed_student_id' => $studentId,
                            'was_leader' => $wasLeader,
                            'new_classification' => $recalc['classification'] ?? 'group',
                            'reason' => $storedReason,
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );
            } catch (\Throwable $auditErr) {}

            Database::commit();

            $extraMsg = (($recalc['classification'] ?? '') === 'solo')
                ? ' Group automatically converted to a Solo Project with the remaining member.'
                : ($wasLeader ? ' Leadership was automatically reassigned to another active group member.' : '');

            return ['success' => true, 'message' => "Removed {$targetMember['student_name']} from the group.{$extraMsg}"];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Direct Remove Member Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to remove group member: ' . $e->getMessage()];
        }
    }

    /**
     * Directly change the designated Group Leader for a multi-member FYP group.
     */
    public static function supervisorDirectChangeLeader(int $groupId, int $supervisorId, int $newLeaderId, ?string $reason = null): array
    {
        if ($newLeaderId <= 0) {
            return ['success' => false, 'message' => 'Please select a valid active group member.'];
        }

        $group = Database::fetchOne(
            "SELECT fg.*, fc.`primary_supervisor_id`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );
        if (!$group) {
            return ['success' => false, 'message' => 'FYP Group not found.'];
        }

        if (!self::canSupervisorManageGroupMembers($group, $supervisorId)) {
            return ['success' => false, 'message' => 'Unauthorized: Only an authorized Supervisor or Co-Supervisor with Group Management permission can change the Group Leader.'];
        }

        if (in_array((string)($group['status'] ?? ''), ['completed', 'archived'], true)) {
            return ['success' => false, 'message' => 'Cannot modify leadership of a completed or archived FYP group.'];
        }

        $isMember = Database::fetchOne(
            "SELECT gm.`student_id`, u.`name` FROM `group_members` gm JOIN `users` u ON gm.`student_id` = u.`id`
             WHERE gm.`group_id` = ? AND gm.`student_id` = ? AND gm.`is_active` = 1",
            [$groupId, $newLeaderId]
        );
        if (!$isMember) {
            return ['success' => false, 'message' => 'Selected student is not an active member of this group.'];
        }

        if ((int)$group['leader_student_id'] === $newLeaderId) {
            return ['success' => false, 'message' => 'This student is already the current Group Leader.'];
        }

        if (SuspensionService::isUserSuspended($newLeaderId)) {
            return ['success' => false, 'message' => 'Suspended students cannot be designated as Group Leader.'];
        }

        $oldLeaderId = (int)$group['leader_student_id'];
        $cleanReason = trim((string)($reason ?? ''));

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE `fyp_groups` SET `leader_student_id` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [$newLeaderId, $groupId]
            );

            try {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'leader_designated', 'Designated as FYP Group Leader', ?)",
                    [
                        $newLeaderId,
                        "You have been designated as the Group Leader for FYP group '{$group['title']}' ({$group['group_code']}) by your Supervisor."
                    ]
                );
                if ($oldLeaderId > 0 && $oldLeaderId !== $newLeaderId) {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_leader_changed', 'Group Leadership Updated', ?)",
                        [
                            $oldLeaderId,
                            "Leadership for FYP group '{$group['title']}' ({$group['group_code']}) was transferred to {$isMember['name']} by your Supervisor."
                        ]
                    );
                }
            } catch (\Throwable $notifErr) {}

            try {
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'SUPERVISOR_DIRECT_CHANGE_LEADER', 'fyp_groups', ?, ?, ?)",
                    [
                        $supervisorId,
                        $groupId,
                        json_encode([
                            'group_id' => $groupId,
                            'old_leader_id' => $oldLeaderId,
                            'new_leader_id' => $newLeaderId,
                            'reason' => $cleanReason,
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );
            } catch (\Throwable $auditErr) {}

            Database::commit();
            return ['success' => true, 'message' => "{$isMember['name']} is now the designated Group Leader."];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            return ['success' => false, 'message' => 'Failed to change Group Leader: ' . $e->getMessage()];
        }
    }

    /**
     * Disabled: Membership change requests are initiated by Group Leaders, while Supervisors modify members directly.
     */
    public static function requestMemberChange(int $groupId, int $supervisorId, string|array $requestTypeOrData, ?int $studentId = null, ?string $reason = null): array
    {
        return [
            'success' => false,
            'message' => 'Group membership change requests must be initiated by the Group Leader. Supervisors can add, remove, or change group members directly from the Group Overview page.',
        ];
    }

    /**
     * Admin reviews, approves, or rejects group membership change request.
     */
    public static function reviewMemberChange(int $requestId, int $adminId, string $decision, ?string $adminNote = null): array
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            return ['success' => false, 'message' => 'Invalid review decision.'];
        }

        $request = Database::fetchOne(
            "SELECT gcr.*, fg.`title` AS `group_name`, fg.`group_code`, fg.`cohort_id`, fg.`leader_student_id`
             FROM `group_member_change_requests` gcr
             JOIN `fyp_groups` fg ON gcr.`group_id` = fg.`id`
             WHERE gcr.`id` = ?",
            [$requestId]
        );

        if (!$request) {
            return ['success' => false, 'message' => 'Change request not found.'];
        }

        if ($request['status'] !== 'pending') {
            return ['success' => false, 'message' => "This request has already been processed with status '{$request['status']}'."];
        }

        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE `group_member_change_requests` 
                 SET `status` = ?, `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `admin_note` = ? 
                 WHERE `id` = ?",
                [$decision, $adminId, $adminNote, $requestId]
            );

            if ($decision === 'approved') {
                $groupId = (int)$request['group_id'];
                $studentId = (int)$request['student_id'];
                $cohortId = (int)$request['cohort_id'];

                if ($request['request_type'] === 'remove_member') {
                    // Set member inactive, recording left_at and reason
                    Database::execute(
                        "UPDATE `group_members` 
                         SET `is_active` = 0, `left_at` = UTC_TIMESTAMP(), `change_reason` = ? 
                         WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                        [$request['reason'], $groupId, $studentId]
                    );

                    // Notify student
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_membership_removed', 'Removed From FYP Group', ?)",
                        [
                            $studentId,
                            "Your membership in FYP group '{$request['group_name']}' ({$request['group_code']}) has been officially removed by Admin."
                        ]
                    );
                } elseif ($request['request_type'] === 'add_member') {
                    if (SuspensionService::isUserSuspended($studentId)) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve: This student is currently suspended by the Admin and cannot be assigned to an FYP group.'];
                    }

                    Database::execute(
                        "INSERT INTO `group_members` (`group_id`, `cohort_id`, `student_id`, `is_active`, `joined_at`)
                         VALUES (?, ?, ?, 1, UTC_TIMESTAMP())",
                        [$groupId, $cohortId, $studentId]
                    );

                    // Notify student
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_assigned', 'Added to FYP Group', ?)",
                        [
                            $studentId,
                            "You have been officially added to FYP group '{$request['group_name']}' ({$request['group_code']})."
                        ]
                    );
                } elseif ($request['request_type'] === 'transfer_leader') {
                    if (SuspensionService::isUserSuspended($studentId)) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve: This student is currently suspended by the Admin and cannot be designated as Group Leader.'];
                    }

                    Database::execute(
                        "UPDATE `fyp_groups` SET `leader_student_id` = ? WHERE `id` = ?",
                        [$studentId, $groupId]
                    );

                    // Notify new leader
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'leader_designated', 'Designated as FYP Group Leader', ?)",
                        [
                            $studentId,
                            "You have been officially designated as the Group Leader for FYP group '{$request['group_name']}'."
                        ]
                    );
                }

                // Automatically recalculate group classification after approved membership change
                self::recalculateGroupClassification($groupId);
            }

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'GROUP_MEMBER_CHANGE_REVIEWED', 'group_member_change_requests', ?, ?, ?)",
                [
                    $adminId,
                    $requestId,
                    json_encode(['decision' => $decision, 'type' => $request['request_type'], 'admin_note' => $adminNote]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return ['success' => true, 'message' => "Group change request #{$requestId} has been {$decision}."];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Group Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to review change request: ' . $e->getMessage()];
        }
    }

    /**
     * Get change requests for a group.
     */
    public static function getGroupChangeRequests(int $groupId): array
    {
        $sql = "
            SELECT 
                gcr.*,
                u.`name` AS `student_name`, sp.`roll_no`,
                req.`name` AS `requester_name`,
                rev.`name` AS `reviewer_name`
            FROM `group_member_change_requests` gcr
            JOIN `users` u ON gcr.`student_id` = u.`id`
            JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            JOIN `users` req ON gcr.`requested_by` = req.`id`
            LEFT JOIN `users` rev ON gcr.`reviewed_by` = rev.`id`
            WHERE gcr.`group_id` = ?
            ORDER BY gcr.`created_at` DESC
        ";

        return Database::fetchAll($sql, [$groupId]);
    }

    /**
     * Helper to resolve candidate student user ID from request justification/reason text and class peers.
     */
    public static function resolveCandidateStudentId(string $reasonText, int $classId = 0): int
    {
        // 1. If class_id is known, check directly against students enrolled in this class
        if ($classId > 0) {
            try {
                $classStudents = Database::fetchAll(
                    "SELECT u.`id`, u.`name`, sp.`roll_no`, u.`email`
                     FROM `class_enrollments` ce
                     JOIN `users` u ON ce.`student_id` = u.`id`
                     LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                     WHERE ce.`class_id` = ? AND u.`role` = 'student'",
                    [$classId]
                );
                foreach ($classStudents as $cs) {
                    if (!empty($cs['roll_no']) && stripos($reasonText, trim((string)$cs['roll_no'])) !== false) {
                        return (int)$cs['id'];
                    }
                    if (!empty($cs['email']) && stripos($reasonText, trim((string)$cs['email'])) !== false) {
                        return (int)$cs['id'];
                    }
                    if (!empty($cs['name']) && stripos($reasonText, trim((string)$cs['name'])) !== false) {
                        return (int)$cs['id'];
                    }
                }
            } catch (\Throwable $e) {}
        }

        // 2. Extract potential candidate terms from reason
        $candidates = [];

        // Tagged candidate inside brackets e.g. [Add Member: Candidate Ahmad Abbas (23019)]
        if (preg_match('/\[Add Member:\s*(?:Candidate)?\s*([^\]]*)\]/i', $reasonText, $m)) {
            $c = trim($m[1]);
            if (!empty($c)) $candidates[] = $c;
        }
        if (preg_match('/Replace with:\s*([^\]]+)\]/i', $reasonText, $m)) {
            $c = trim($m[1]);
            if (!empty($c)) $candidates[] = $c;
        }

        // Parentheses e.g. Name (23019) or (ahmadlala90tbz@gmail.com)
        if (preg_match_all('/\(([^)]+)\)/', $reasonText, $pm)) {
            foreach ($pm[1] as $p) {
                $candidates[] = trim($p);
            }
        }

        // Email address patterns
        if (preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $reasonText, $em)) {
            foreach ($em[0] as $e) {
                $candidates[] = trim($e);
            }
        }

        // Roll numbers / numeric tokens (e.g. 23019, SRC-19-23)
        if (preg_match_all('/\b(?:[A-Za-z]+[-_])?\d+(?:[-_]\d+)*\b/', $reasonText, $nm)) {
            foreach ($nm[0] as $n) {
                $candidates[] = trim($n);
            }
        }

        // Plain name extracted without tags
        $clean = preg_replace('/\[[^\]]*\]/', '', $reasonText);
        $clean = preg_replace('/\b(?:Reason|Details|Please add|Add member|Candidate)\b[:\s]*/i', '', $clean);
        $clean = trim($clean);
        if (!empty($clean) && strlen($clean) < 80) {
            $candidates[] = $clean;
        }

        $candidates = array_values(array_unique(array_filter($candidates)));

        // 3. Query database against each candidate term (exact match)
        foreach ($candidates as $term) {
            $cleanTerm = trim((string)$term);
            if (empty($cleanTerm) || strlen($cleanTerm) < 2) continue;

            try {
                $user = Database::fetchOne(
                    "SELECT u.`id` FROM `users` u
                     LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                     WHERE u.`role` = 'student'
                       AND (
                           sp.`roll_no` = ? 
                           OR u.`email` = ? 
                           OR LOWER(TRIM(u.`name`)) = LOWER(?)
                       )
                     LIMIT 1",
                    [$cleanTerm, $cleanTerm, $cleanTerm]
                );
                if ($user) {
                    return (int)$user['id'];
                }
            } catch (\Throwable $e) {}
        }

        // 4. Fallback: Substring match on candidate name
        foreach ($candidates as $term) {
            $cleanTerm = trim((string)$term);
            if (empty($cleanTerm) || strlen($cleanTerm) < 4 || is_numeric($cleanTerm)) continue;

            try {
                $user = Database::fetchOne(
                    "SELECT u.`id` FROM `users` u
                     WHERE u.`role` = 'student'
                       AND LOWER(u.`name`) LIKE ?
                     LIMIT 1",
                    ['%' . strtolower($cleanTerm) . '%']
                );
                if ($user) {
                    return (int)$user['id'];
                }
            } catch (\Throwable $e) {}
        }

        return 0;
    }

    /**
     * Get group change requests scoped exclusively to a supervisor's authorized classes and FYP groups.
     */
    public static function getSupervisorGroupChanges(int $supervisorId, string $status = 'pending'): array
    {
        $sql = "
            SELECT 
                r.`id`, r.`group_id`, r.`requested_by`, r.`request_type`, r.`student_id` AS `target_student_id`, r.`student_id`,
                r.`reason`, r.`status`, r.`reviewed_by`, r.`reviewed_at`, r.`admin_note` AS `admin_notes`, r.`admin_note`, r.`created_at`,
                g.`title` AS `group_name`, g.`group_code` AS `group_code`,
                COALESCE(g.`class_id`, c.`id`) AS `class_id`, g.`cohort_id`,
                c.`name` AS `class_name`, c.`class_code` AS `class_code`,
                u_req.`name` AS `requester_name`,
                u_std.`name` AS `student_name`, u_std.`email` AS `student_email`, sp.`roll_no` AS `student_roll_no`,
                u_rev.`name` AS `reviewer_name`
            FROM `group_member_change_requests` r
            JOIN `fyp_groups` g ON r.`group_id` = g.`id`
            LEFT JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `users` u_req ON r.`requested_by` = u_req.`id`
            LEFT JOIN `users` u_std ON r.`student_id` = u_std.`id`
            LEFT JOIN `student_profiles` sp ON u_std.`id` = sp.`user_id`
            LEFT JOIN `users` u_rev ON r.`reviewed_by` = u_rev.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE (g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
        ";

        $params = [$supervisorId, $supervisorId, $supervisorId];

        if ($status !== 'all' && !empty($status)) {
            $sql .= " AND r.`status` = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY r.`created_at` DESC";

        return Database::fetchAll($sql, $params);
    }

    /**
     * Get total pending group change requests for a supervisor.
     */
    public static function getSupervisorPendingGroupChangesCount(int $supervisorId): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM `group_member_change_requests` r
            JOIN `fyp_groups` g ON r.`group_id` = g.`id`
            LEFT JOIN `fyp_classes` c ON g.`class_id` = c.`id`
            LEFT JOIN `class_supervisors` cs ON cs.`class_id` = c.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
            WHERE r.`status` = 'pending'
              AND (g.`supervisor_id` = ? OR c.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
        ";

        return (int)Database::fetchColumn($sql, [$supervisorId, $supervisorId, $supervisorId]);
    }

    /**
     * Supervisor reviews, approves, or rejects group membership change request.
     * Enforces strict authorization: supervisor must own the group or supervise the class.
     */
    public static function supervisorReviewMemberChange(int $requestId, int $supervisorId, string $decision, ?string $reviewerNote = null, int $explicitStudentId = 0): array
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            return ['success' => false, 'message' => 'Invalid review decision.'];
        }

        $request = Database::fetchOne(
            "SELECT gcr.*, 
                    fg.`title` AS `group_name`, fg.`group_code`, fg.`cohort_id`, fg.`leader_student_id`, fg.`supervisor_id` AS `group_supervisor_id`,
                    COALESCE(fg.`class_id`, fc.`id`) AS `class_id`, fc.`primary_supervisor_id`
             FROM `group_member_change_requests` gcr
             JOIN `fyp_groups` fg ON gcr.`group_id` = fg.`id`
             LEFT JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE gcr.`id` = ?",
            [$requestId]
        );

        if (!$request) {
            return ['success' => false, 'message' => 'Change request not found.'];
        }

        // Strict authorization check: group supervisor, primary class supervisor, or active co-supervisor with can_manage_groups
        $isAuthorized = self::canSupervisorManageGroupMembers([
            'supervisor_id' => $request['group_supervisor_id'],
            'primary_supervisor_id' => $request['primary_supervisor_id'],
            'class_id' => $request['class_id'],
        ], $supervisorId);

        if (!$isAuthorized) {
            return ['success' => false, 'message' => 'Unauthorized: You do not have Group Management permission to review change requests for this FYP group.'];
        }

        if ($request['status'] !== 'pending') {
            return ['success' => false, 'message' => "This change request has already been processed with status '{$request['status']}'."];
        }

        Database::beginTransaction();

        try {
            Database::execute(
                "UPDATE `group_member_change_requests` 
                 SET `status` = ?, `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `admin_note` = ? 
                 WHERE `id` = ?",
                [$decision, $supervisorId, $reviewerNote, $requestId]
            );

            if ($decision === 'approved') {
                $groupId = (int)$request['group_id'];
                $studentId = (int)$request['student_id'];
                $cohortId = (int)$request['cohort_id'];

                if ($request['request_type'] === 'remove_member') {
                    $activeMembersCount = (int)Database::fetchColumn(
                        "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                        [$groupId]
                    );
                    if ($activeMembersCount <= 1) {
                        Database::rollBack();
                        return [
                            'success' => false,
                            'message' => "Cannot approve removing the only remaining member of this group. Reject this request and use 'Delete Group' if the project should be dissolved."
                        ];
                    }

                    // Set member inactive, recording left_at and reason
                    Database::execute(
                        "UPDATE `group_members` 
                         SET `is_active` = 0, `left_at` = UTC_TIMESTAMP(), `change_reason` = ? 
                         WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                        [mb_substr((string)$request['reason'], 0, 250), $groupId, $studentId]
                    );

                    // Notify student
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_membership_removed', 'Removed From FYP Group', ?)",
                        [
                            $studentId,
                            "Your membership in FYP group '{$request['group_name']}' ({$request['group_code']}) has been officially removed by your Supervisor."
                        ]
                    );
                } elseif ($request['request_type'] === 'add_member') {
                    // 1. Explicit student ID passed in from supervisor confirmation modal
                    if ($explicitStudentId > 0) {
                        $studentId = $explicitStudentId;
                    }

                    // 2. If student_id is not set or was saved as requester (Group Leader), attempt to resolve genuine candidate from reason
                    if ($studentId <= 0 || $studentId === (int)$request['requested_by']) {
                        $classId = (int)($request['class_id'] ?? 0);
                        if ($classId <= 0 && !empty($request['group_id'])) {
                            $classId = (int)Database::fetchColumn("SELECT `class_id` FROM `fyp_groups` WHERE `id` = ?", [(int)$request['group_id']]);
                        }
                        $resolvedCandId = self::resolveCandidateStudentId((string)$request['reason'], $classId);
                        if ($resolvedCandId > 0 && $resolvedCandId !== (int)$request['requested_by']) {
                            $studentId = $resolvedCandId;
                        }
                    }

                    if ($studentId <= 0 || $studentId === (int)$request['requested_by']) {
                        Database::rollBack();
                        return [
                            'success' => false,
                            'message' => 'Cannot approve: Please explicitly choose the enrolled candidate student to add to this group.'
                        ];
                    }

                    // Auto-link class enrollment if missing so student is officially enrolled
                    $classId = (int)($request['class_id'] ?? 0);
                    if ($classId <= 0 && !empty($request['group_id'])) {
                        $classId = (int)Database::fetchColumn("SELECT `class_id` FROM `fyp_groups` WHERE `id` = ?", [(int)$request['group_id']]);
                    }
                    if ($classId > 0) {
                        try {
                            $existingEnrollment = Database::fetchOne(
                                "SELECT `id`, `status` FROM `class_enrollments` WHERE `class_id` = ? AND `student_id` = ?",
                                [$classId, $studentId]
                            );
                            if (!$existingEnrollment) {
                                Database::execute(
                                    "INSERT INTO `class_enrollments` (`class_id`, `student_id`, `status`, `enrolled_at`)
                                     VALUES (?, ?, 'approved', UTC_TIMESTAMP())",
                                    [$classId, $studentId]
                                );
                            } elseif ($existingEnrollment['status'] !== 'approved') {
                                Database::execute(
                                    "UPDATE `class_enrollments` SET `status` = 'approved' WHERE `id` = ?",
                                    [$existingEnrollment['id']]
                                );
                            }
                        } catch (\Throwable $enErr) {}
                    }

                    // Resolve cohort_id if missing or 0
                    if ($cohortId <= 0) {
                        $cohortId = (int)Database::fetchColumn("SELECT `cohort_id` FROM `student_profiles` WHERE `user_id` = ?", [$studentId]);
                        if ($cohortId <= 0) {
                            $cohortId = (int)Database::fetchColumn("SELECT `cohort_id` FROM `fyp_groups` WHERE `id` = ?", [$groupId]);
                        }
                        if ($cohortId <= 0) {
                            $cohortId = (int)Database::fetchColumn("SELECT `id` FROM `cohorts` ORDER BY `id` DESC LIMIT 1");
                        }
                    }

                    // Check if already an active member of this group
                    $alreadyMember = Database::fetchColumn(
                        "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                        [$groupId, $studentId]
                    );
                    if ($alreadyMember) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'This student is already an active member of this group.'];
                    }

                    if (SuspensionService::isUserSuspended($studentId)) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve: This student is currently suspended by the Admin and cannot be assigned to an FYP group.'];
                    }

                    // Check if student belongs to another active group in this cohort
                    $inOtherGroup = Database::fetchColumn(
                        "SELECT 1 FROM `group_members` WHERE `student_id` = ? AND `cohort_id` = ? AND `is_active` = 1",
                        [$studentId, $cohortId]
                    );
                    if ($inOtherGroup) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve: This student is already an active member of another FYP group in this cohort.'];
                    }

                    Database::execute(
                        "INSERT INTO `group_members` (`group_id`, `cohort_id`, `student_id`, `is_active`, `joined_at`)
                         VALUES (?, ?, ?, 1, UTC_TIMESTAMP())",
                        [$groupId, $cohortId, $studentId]
                    );

                    // Update request record with resolved student_id for tracking
                    Database::execute(
                        "UPDATE `group_member_change_requests` SET `student_id` = ? WHERE `id` = ?",
                        [$studentId, $requestId]
                    );

                    // Notify student
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_assigned', 'Added to FYP Group', ?)",
                        [
                            $studentId,
                            "You have been officially added to FYP group '{$request['group_name']}' ({$request['group_code']}) by your Supervisor."
                        ]
                    );
                } elseif ($request['request_type'] === 'exchange_member') {
                    // Add incoming replacement student if resolvable (validated first before releasing outgoing member)
                    $incomingCandId = $explicitStudentId > 0
                        ? $explicitStudentId
                        : self::resolveCandidateStudentId((string)$request['reason'], (int)$request['class_id']);

                    if ($incomingCandId <= 0 || $incomingCandId === $studentId) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve Exchange Member: Incoming replacement student could not be uniquely identified in this class.'];
                    }
                    if (SuspensionService::isUserSuspended($incomingCandId)) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve Exchange Member: Replacement student is currently suspended by Admin.'];
                    }
                    $inOtherGroup = Database::fetchColumn(
                        "SELECT 1 FROM `group_members` WHERE `student_id` = ? AND `cohort_id` = ? AND `is_active` = 1",
                        [$incomingCandId, $cohortId]
                    );
                    if ($inOtherGroup) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve Exchange Member: Replacement student already belongs to another active FYP group in this cohort.'];
                    }

                    // Release outgoing member
                    if ($studentId > 0) {
                        Database::execute(
                            "UPDATE `group_members` 
                             SET `is_active` = 0, `left_at` = UTC_TIMESTAMP(), `change_reason` = ? 
                             WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                            [mb_substr((string)$request['reason'], 0, 250), $groupId, $studentId]
                        );
                        Database::execute(
                            "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                             VALUES (?, 'group_membership_removed', 'Released From FYP Group', ?)",
                            [
                                $studentId,
                                "You have been officially released from FYP group '{$request['group_name']}' ({$request['group_code']}) in an approved member exchange by your Supervisor."
                            ]
                        );
                    }

                    Database::execute(
                        "INSERT INTO `group_members` (`group_id`, `cohort_id`, `student_id`, `is_active`, `joined_at`, `change_reason`)
                         VALUES (?, ?, ?, 1, UTC_TIMESTAMP(), ?)",
                        [$groupId, $cohortId, $incomingCandId, mb_substr((string)$request['reason'], 0, 250)]
                    );
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_assigned', 'Added to FYP Group', ?)",
                        [
                            $incomingCandId,
                            "You have been officially added to FYP group '{$request['group_name']}' ({$request['group_code']}) as a replacement member by your Supervisor."
                        ]
                    );
                } elseif ($request['request_type'] === 'transfer_leader' || $request['request_type'] === 'change_leader') {
                    if (SuspensionService::isUserSuspended($studentId)) {
                        Database::rollBack();
                        return ['success' => false, 'message' => 'Cannot approve: This student is currently suspended by the Admin and cannot be designated as Group Leader.'];
                    }

                    Database::execute(
                        "UPDATE `fyp_groups` SET `leader_student_id` = ? WHERE `id` = ?",
                        [$studentId, $groupId]
                    );

                    // Notify new leader
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'leader_designated', 'Designated as FYP Group Leader', ?)",
                        [
                            $studentId,
                            "You have been officially designated as the Group Leader for FYP group '{$request['group_name']}' by your Supervisor."
                        ]
                    );
                }

                // Automatically recalculate group classification after approved membership change
                self::recalculateGroupClassification($groupId);
            }

            // Notify the requester (Group Leader) of the review decision
            if (!empty($request['requested_by'])) {
                $statusWord = ($decision === 'approved') ? 'approved' : 'rejected';
                $noteMsg = !empty($reviewerNote) ? " Feedback: {$reviewerNote}" : "";
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_change_reviewed', 'Group Change Request " . ucfirst($statusWord) . "', ?)",
                    [
                        (int)$request['requested_by'],
                        "Your group change request ('" . htmlspecialchars($request['request_type']) . "') for '{$request['group_name']}' has been {$statusWord} by your Supervisor.{$noteMsg}"
                    ]
                );
            }

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'GROUP_MEMBER_CHANGE_REVIEWED', 'group_member_change_requests', ?, ?, ?)",
                [
                    $supervisorId,
                    $requestId,
                    json_encode(['decision' => $decision, 'type' => $request['request_type'], 'reviewer_note' => $reviewerNote]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'message' => "Group change request has been successfully " . ($decision === 'approved' ? 'approved' : 'rejected') . "."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GradTrack Group Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to process change request: ' . $e->getMessage()];
        }
    }

    /**
     * Check if is_solo column exists in fyp_groups table.
     */
    public static function hasIsSoloColumn(): bool
    {
        static $hasCol = null;
        if ($hasCol === null) {
            try {
                $count = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fyp_groups' AND COLUMN_NAME = 'is_solo'"
                );
                $hasCol = ($count > 0);
            } catch (\Throwable $e) {
                $hasCol = false;
            }
        }
        return $hasCol;
    }

    /**
     * Check if a group is currently classified as a Solo group (exactly 1 active member).
     */
    public static function isSoloGroup(int $groupId): bool
    {
        $count = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
            [$groupId]
        );
        return $count === 1;
    }

    /**
     * Automatically recalculate group classification based on active member count.
     * Business Rules:
     * - Exactly 1 active member: Solo Group (is_solo = 1, NO leader badge, solo project owner).
     * - 2 or more active members: Multi-Member Group (is_solo = 0, exactly one designated Group Leader).
     * - 0 active members: Empty/Inactive Group (is_solo = 0).
     *
     * Automatically handles conversions:
     * - Group-to-Solo: reassigns unfinished tasks to remaining student, preserves proposal & timeline.
     * - Solo-to-Group: designates original solo student as Group Leader, preserves all records.
     */
    public static function recalculateGroupClassification(int $groupId): array
    {
        $group = Database::fetchOne(
            "SELECT fg.*, 
                    (SELECT COUNT(*) FROM `group_members` gm WHERE gm.`group_id` = fg.`id` AND gm.`is_active` = 1) AS `active_members_count`
             FROM `fyp_groups` fg
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            return ['success' => false, 'message' => "Group #{$groupId} not found."];
        }

        $activeMembers = Database::fetchAll(
            "SELECT gm.`student_id`, gm.`joined_at`, u.`name`, u.`email`
             FROM `group_members` gm
             JOIN `users` u ON gm.`student_id` = u.`id`
             WHERE gm.`group_id` = ? AND gm.`is_active` = 1
             ORDER BY gm.`joined_at` ASC, gm.`id` ASC",
            [$groupId]
        );

        $memberCount = count($activeMembers);
        $hasSoloCol = self::hasIsSoloColumn();

        if ($memberCount === 1) {
            // ==========================================
            // SOLO GROUP (Exactly 1 active member)
            // ==========================================
            $soloStudentId = (int)$activeMembers[0]['student_id'];
            $soloStudentName = $activeMembers[0]['name'];

            if ($hasSoloCol) {
                Database::execute(
                    "UPDATE `fyp_groups` SET `is_solo` = 1, `leader_student_id` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                    [$soloStudentId, $groupId]
                );
            } else {
                Database::execute(
                    "UPDATE `fyp_groups` SET `leader_student_id` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                    [$soloStudentId, $groupId]
                );
            }

            // Check if group just converted from Multi-Member to Solo
            $isConversion = ((int)($group['is_solo'] ?? 0) === 0 && (int)$group['active_members_count'] > 1);

            if ($isConversion) {
                // 1. Reassign any unfinished tasks of removed members to the remaining solo student
                try {
                    $unfinishedTasks = Database::fetchAll(
                        "SELECT `id`, `title` FROM `group_tasks` 
                         WHERE `group_id` = ? AND `status` != 'completed' AND `is_archived` = 0",
                        [$groupId]
                    );

                    foreach ($unfinishedTasks as $task) {
                        $taskId = (int)$task['id'];
                        $isAssigned = Database::fetchColumn(
                            "SELECT 1 FROM `group_task_assignees` WHERE `task_id` = ? AND `student_id` = ?",
                            [$taskId, $soloStudentId]
                        );
                        if (!$isAssigned) {
                            Database::execute(
                                "INSERT INTO `group_task_assignees` (`task_id`, `student_id`) VALUES (?, ?)",
                                [$taskId, $soloStudentId]
                            );
                        }
                    }
                } catch (\Throwable $taskErr) {
                    error_log("[GroupService] Error reassigning tasks on solo conversion: " . $taskErr->getMessage());
                }

                // 2. Notify the remaining solo student
                try {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_converted_to_solo', 'FYP Project Converted to Solo', ?)",
                        [
                            $soloStudentId,
                            "Your FYP group '{$group['title']}' has been automatically converted to a Solo Project because only you remain in the project. You now independently manage your proposal, tasks, and project deliverables."
                        ]
                    );
                } catch (\Throwable $notifErr) {}

                // 3. Log audit event
                try {
                    Database::execute(
                        "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                         VALUES (?, 'GROUP_CONVERTED_TO_SOLO', 'fyp_groups', ?, ?, ?)",
                        [
                            $soloStudentId,
                            $groupId,
                            json_encode([
                                'previous_members_count' => (int)$group['active_members_count'],
                                'new_members_count' => 1,
                                'solo_student_id' => $soloStudentId,
                                'solo_student_name' => $soloStudentName,
                            ]),
                            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                        ]
                    );
                } catch (\Throwable $auditErr) {}
            }

            return [
                'success' => true,
                'group_id' => $groupId,
                'classification' => 'solo',
                'is_solo' => 1,
                'members_count' => 1,
                'solo_student_id' => $soloStudentId,
                'converted' => $isConversion,
            ];

        } elseif ($memberCount >= 2) {
            // ==========================================
            // MULTI-MEMBER GROUP (2 or more members)
            // ==========================================
            // Default leader: original leader if still an active member; otherwise earliest active member
            $currentLeaderId = (int)$group['leader_student_id'];
            $activeStudentIds = array_map(fn($m) => (int)$m['student_id'], $activeMembers);

            $designatedLeaderId = in_array($currentLeaderId, $activeStudentIds, true)
                ? $currentLeaderId
                : $activeStudentIds[0];

            if ($hasSoloCol) {
                Database::execute(
                    "UPDATE `fyp_groups` SET `is_solo` = 0, `leader_student_id` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                    [$designatedLeaderId, $groupId]
                );
            } else {
                Database::execute(
                    "UPDATE `fyp_groups` SET `leader_student_id` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                    [$designatedLeaderId, $groupId]
                );
            }

            // Check if group just converted from Solo to Multi-Member
            $isConversion = (!empty($group['is_solo']) || (int)$group['active_members_count'] === 1);

            if ($isConversion) {
                // Get leader details
                $leaderUser = Database::fetchOne("SELECT `name` FROM `users` WHERE `id` = ?", [$designatedLeaderId]);
                $leaderName = $leaderUser['name'] ?? 'Group Leader';

                // 1. Notify the designated Group Leader
                try {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'solo_converted_to_group', 'FYP Project Converted to Group', ?)",
                        [
                            $designatedLeaderId,
                            "Your Solo FYP project has been automatically converted to a Multi-Member FYP Group with {$memberCount} members. You are designated as the Group Leader."
                        ]
                    );
                } catch (\Throwable $notifErr) {}

                // 2. Notify other members
                foreach ($activeMembers as $m) {
                    $mId = (int)$m['student_id'];
                    if ($mId !== $designatedLeaderId) {
                        try {
                            Database::execute(
                                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                                 VALUES (?, 'group_assigned', 'Joined Multi-Member FYP Group', ?)",
                                [
                                    $mId,
                                    "You are now a member of FYP Group '{$group['title']}' ({$group['group_code']}). The designated Group Leader is {$leaderName}."
                                ]
                            );
                        } catch (\Throwable $notifErr) {}
                    }
                }

                // 3. Log audit event
                try {
                    Database::execute(
                        "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                         VALUES (?, 'SOLO_CONVERTED_TO_GROUP', 'fyp_groups', ?, ?, ?)",
                        [
                            $designatedLeaderId,
                            $groupId,
                            json_encode([
                                'previous_members_count' => (int)$group['active_members_count'],
                                'new_members_count' => $memberCount,
                                'designated_leader_id' => $designatedLeaderId,
                                'designated_leader_name' => $leaderName,
                            ]),
                            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                        ]
                    );
                } catch (\Throwable $auditErr) {}
            }

            return [
                'success' => true,
                'group_id' => $groupId,
                'classification' => 'group',
                'is_solo' => 0,
                'members_count' => $memberCount,
                'leader_student_id' => $designatedLeaderId,
                'converted' => $isConversion,
            ];

        } else {
            // ==========================================
            // EMPTY GROUP (0 members) - Not Solo
            // ==========================================
            if ($hasSoloCol) {
                Database::execute(
                    "UPDATE `fyp_groups` SET `is_solo` = 0, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                    [$groupId]
                );
            }

            return [
                'success' => true,
                'group_id' => $groupId,
                'classification' => 'empty',
                'is_solo' => 0,
                'members_count' => 0,
                'converted' => false,
            ];
        }
    }

    /**
     * Check whether a user (Admin, Primary Supervisor, or Co-Supervisor) is authorized to delete a group.
     */
    public static function canUserDeleteGroup(int $groupId, int $userId, string $role): bool
    {
        if ($role === 'admin') {
            return true;
        }

        if ($role !== 'supervisor') {
            return false;
        }

        $group = Database::fetchOne(
            "SELECT fg.`id`, fg.`class_id`, fg.`supervisor_id`, fc.`primary_supervisor_id`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            return false;
        }

        if ((int)$group['supervisor_id'] === $userId || (int)$group['primary_supervisor_id'] === $userId) {
            return true;
        }

        // Check assigned active co-supervisor status for this class
        $isCoSupervisor = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `class_supervisors` 
             WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'",
            [(int)$group['class_id'], $userId]
        );

        return ($isCoSupervisor > 0);
    }

    /**
     * Delete only the FYP student group and its project associations.
     * CRITICAL RULE: NEVER delete student accounts or student profiles.
     * All released students remain active and immediately available for new group or solo group creation.
     */
    public static function deleteGroup(int $groupId, int $userId, string $role, string $confirmation = ''): array
    {
        $confirmation = trim($confirmation);
        if ($confirmation !== 'DELETE' && $confirmation !== 'DELETE GROUP') {
            return ['success' => false, 'message' => "Please type DELETE to confirm group deletion."];
        }

        $group = Database::fetchOne(
            "SELECT fg.*, fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`primary_supervisor_id`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            return ['success' => false, 'message' => 'FYP Group not found.'];
        }

        if (!self::canUserDeleteGroup($groupId, $userId, $role)) {
            return ['success' => false, 'message' => 'Access denied: You do not have permission to delete this student group. Only the Admin, Primary Supervisor, or assigned Co-Supervisor of this class can delete this group.'];
        }

        // Gather member student IDs before deletion
        $members = Database::fetchAll("SELECT `student_id` FROM `group_members` WHERE `group_id` = ?", [$groupId]);
        $memberStudentIds = array_column($members, 'student_id');

        Database::beginTransaction();
        try {
            // 1. Cleanly unlink/purge group-specific communications and reports
            $chats = Database::fetchAll("SELECT `id` FROM `chat_conversations` WHERE `group_id` = ?", [$groupId]);
            if (!empty($chats)) {
                $chIds = array_column($chats, 'id');
                $chIn = implode(',', array_map('intval', $chIds));
                try { Database::execute("DELETE FROM `chat_attachments` WHERE `conversation_id` IN ({$chIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `chat_read_states` WHERE `conversation_id` IN ({$chIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `chat_messages` WHERE `conversation_id` IN ({$chIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `chat_conversations` WHERE `id` IN ({$chIn})"); } catch (\Throwable $e) {}
            }

            // Reports
            $reports = Database::fetchAll("SELECT `id` FROM `weekly_progress_reports` WHERE `group_id` = ?", [$groupId]);
            if (!empty($reports)) {
                $rIds = array_column($reports, 'id');
                $rIn = implode(',', array_map('intval', $rIds));
                try { Database::execute("DELETE FROM `weekly_report_attachments` WHERE `report_id` IN ({$rIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `weekly_report_task_links` WHERE `report_id` IN ({$rIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `weekly_progress_reports` WHERE `id` IN ({$rIn})"); } catch (\Throwable $e) {}
            }

            // Tasks & Submissions
            $tasks = Database::fetchAll("SELECT `id` FROM `weekly_tasks` WHERE `group_id` = ?", [$groupId]);
            $gTasks = Database::fetchAll("SELECT `id` FROM `group_tasks` WHERE `group_id` = ?", [$groupId]);
            $allT = array_unique(array_merge(array_column($tasks, 'id'), array_column($gTasks, 'id')));
            if (!empty($allT)) {
                $tIn = implode(',', array_map('intval', $allT));
                $subs = Database::fetchAll("SELECT `id` FROM `task_submissions` WHERE `task_id` IN ({$tIn})");
                if (!empty($subs)) {
                    $sIds = array_column($subs, 'id');
                    $sIn = implode(',', array_map('intval', $sIds));
                    try { Database::execute("DELETE FROM `task_reviews` WHERE `submission_id` IN ({$sIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE FROM `task_submissions` WHERE `id` IN ({$sIn})"); } catch (\Throwable $e) {}
                }
                try { Database::execute("DELETE FROM `task_activity_history` WHERE `task_id` IN ({$tIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `task_required_skills` WHERE `task_id` IN ({$tIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `group_task_assignees` WHERE `task_id` IN ({$tIn})"); } catch (\Throwable $e) {}
            }
            try { Database::execute("DELETE FROM `weekly_tasks` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `group_tasks` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}

            // Proposals
            $proposals = Database::fetchAll("SELECT `id` FROM `proposals` WHERE `group_id` = ?", [$groupId]);
            if (!empty($proposals)) {
                $prIds = array_column($proposals, 'id');
                $prIn = implode(',', array_map('intval', $prIds));
                try { Database::execute("DELETE FROM `proposal_reviews` WHERE `proposal_id` IN ({$prIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `proposal_change_requests` WHERE `proposal_id` IN ({$prIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `proposal_versions` WHERE `proposal_id` IN ({$prIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `proposals` WHERE `id` IN ({$prIn})"); } catch (\Throwable $e) {}
            }

            // Plans & Modules
            $plans = Database::fetchAll("SELECT `id` FROM `project_plans` WHERE `group_id` = ?", [$groupId]);
            if (!empty($plans)) {
                $pIds = array_column($plans, 'id');
                $pIn = implode(',', array_map('intval', $pIds));
                $mods = Database::fetchAll("SELECT `id` FROM `project_modules` WHERE `plan_id` IN ({$pIn})");
                if (!empty($mods)) {
                    $mIds = array_column($mods, 'id');
                    $mIn = implode(',', array_map('intval', $mIds));
                    try { Database::execute("DELETE FROM `project_planned_tasks` WHERE `module_id` IN ({$mIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE FROM `project_module_dependencies` WHERE `module_id` IN ({$mIn}) OR `depends_on_module_id` IN ({$mIn})"); } catch (\Throwable $e) {}
                    try { Database::execute("DELETE FROM `project_modules` WHERE `id` IN ({$mIn})"); } catch (\Throwable $e) {}
                }
                try { Database::execute("DELETE FROM `project_rescheduling_history` WHERE `plan_id` IN ({$pIn})"); } catch (\Throwable $e) {}
                try { Database::execute("DELETE FROM `project_plans` WHERE `id` IN ({$pIn})"); } catch (\Throwable $e) {}
            }

            // Rename & Change Requests
            try { Database::execute("DELETE FROM `group_member_change_requests` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `group_rename_requests` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}
            try { Database::execute("DELETE FROM `group_rename_history` WHERE `group_id` = ?", [$groupId]); } catch (\Throwable $e) {}

            // Solo projects cleanup if exists
            if (!empty($memberStudentIds)) {
                $mIn = implode(',', array_map('intval', $memberStudentIds));
                try { Database::execute("DELETE FROM `solo_projects` WHERE `student_id` IN ({$mIn})"); } catch (\Throwable $e) {}
            }

            // 2. Remove group memberships safely (STUDENT ACCOUNTS AND PROFILES ARE PRESERVED INTACT)
            Database::execute("DELETE FROM `group_members` WHERE `group_id` = ?", [$groupId]);

            // 3. Delete group record itself
            Database::execute("DELETE FROM `fyp_groups` WHERE `id` = ?", [$groupId]);

            // 4. Record action in audit log
            try {
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'STUDENT_GROUP_DELETED', 'fyp_groups', ?, ?, ?)",
                    [
                        $userId,
                        $groupId,
                        json_encode([
                            'group_code' => $group['group_code'],
                            'group_title' => $group['name'] ?? $group['title'] ?? '',
                            'class_id' => $group['class_id'],
                            'released_student_ids' => $memberStudentIds,
                            'deleted_by_role' => $role
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );
            } catch (\Throwable $ignoreAudit) {}

            Database::commit();

            return [
                'success' => true,
                'message' => "FYP Group '{$group['group_code']}' was deleted successfully. All student accounts and profiles remain registered and are now available for new group or solo group creation.",
                'class_id' => (int)$group['class_id']
            ];
        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            error_log("[GroupService::deleteGroup] Failed: " . $e->getMessage());
            return ['success' => false, 'message' => 'Group deletion failed: ' . $e->getMessage()];
        }
    }
}