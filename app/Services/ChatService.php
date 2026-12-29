<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use DateTime;
use DateTimeZone;
use RuntimeException;

class ChatService
{
    public const TIMEZONE = 'Asia/Karachi';
    public const DEFAULT_MAX_FILE_SIZE = 10 * 1024 * 1024; // 10 MB
    public const MAX_ATTACHMENTS_PER_MESSAGE = 5;

    public const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp',
        'pdf', 'docx', 'txt',
        'zip'
    ];

    public const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/msword',
        'text/plain',
        'application/zip',
        'application/x-zip-compressed',
        'multipart/x-zip'
    ];

    /**
     * Get private chat attachment storage directory.
     */
    public static function getAttachmentStorageDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/private/chat_attachments';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Parse php.ini size strings (e.g. "10M", "1G", "500K") to bytes.
     */
    public static function parseIniBytes(string $val): int
    {
        $val = trim($val);
        if ($val === '') {
            return 0;
        }
        $last = strtolower($val[strlen($val) - 1]);
        $num = (int)$val;
        switch ($last) {
            case 'g':
                $num *= 1024 * 1024 * 1024;
                break;
            case 'm':
                $num *= 1024 * 1024;
                break;
            case 'k':
                $num *= 1024;
                break;
        }
        return $num;
    }

    /**
     * Compute effective upload file size limit in bytes.
     * Takes the minimum of configured setting, upload_max_filesize, and post_max_size.
     */
    public static function getEffectiveMaxFileSize(): int
    {
        $configLimit = (int)(Config::get('settings.chat.max_file_size_bytes') ?: self::DEFAULT_MAX_FILE_SIZE);
        $uploadMax = self::parseIniBytes((string)ini_get('upload_max_filesize'));
        $postMax = self::parseIniBytes((string)ini_get('post_max_size'));

        $limits = array_filter([$configLimit, $uploadMax, $postMax], fn($v) => $v > 0);
        return !empty($limits) ? min($limits) : self::DEFAULT_MAX_FILE_SIZE;
    }

    /**
     * Format bytes to human readable string (e.g. "10 MB").
     */
    public static function formatBytes(int $bytes, int $precision = 1): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min((int)$pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Resolve active FYP group membership for a student.
     */
    public static function resolveStudentGroup(int $studentId): ?array
    {
        return Database::fetchOne(
            "SELECT fg.*, 
                    COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                    (fg.`leader_student_id` = ?) AS `is_leader`,
                    fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                    fc.`primary_supervisor_id`,
                    dept.`name` AS `department_name`,
                    COALESCE(sup.`id`, fg.`supervisor_id`, fc.`primary_supervisor_id`) AS `supervisor_id`,
                    sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                    lead.`name` AS `leader_name`, lead.`email` AS `leader_email`, lead.`username` AS `leader_username`,
                    (SELECT pr.`status` FROM `proposals` pr WHERE pr.`group_id` = fg.`id` ORDER BY pr.`id` DESC LIMIT 1) AS `proposal_status`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `departments` dept ON fc.`department_id` = dept.`id`
             LEFT JOIN `users` sup ON COALESCE(fg.`supervisor_id`, fc.`primary_supervisor_id`) = sup.`id`
             LEFT JOIN `users` lead ON fg.`leader_student_id` = lead.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1 AND fg.`status` != 'archived'
             ORDER BY fg.`created_at` DESC LIMIT 1",
            [$studentId, $studentId]
        );
    }

    private static bool $scopeColumnChecked = false;

    /**
     * Ensure chat_conversations.supervisor_scope_id exists (Migration 042) safely.
     * Existing rows keep supervisor_scope_id = 0 (group_chat or Primary Supervisor).
     */
    public static function ensureSupervisorScopeColumn(): void
    {
        if (self::$scopeColumnChecked) {
            return;
        }
        try {
            $cols = Database::fetchAll("DESCRIBE `chat_conversations`");
            $hasCol = false;
            foreach ($cols as $c) {
                if (($c['Field'] ?? '') === 'supervisor_scope_id') {
                    $hasCol = true;
                    break;
                }
            }
            if (!$hasCol) {
                Database::execute("ALTER TABLE `chat_conversations` ADD COLUMN `supervisor_scope_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER `type`");
            }
            $idxs = Database::fetchAll("SHOW INDEX FROM `chat_conversations`");
            $names = [];
            foreach ($idxs as $ix) {
                $names[$ix['Key_name'] ?? ''] = true;
            }
            if (isset($names['uk_conv_group_type'])) {
                Database::execute("ALTER TABLE `chat_conversations` DROP INDEX `uk_conv_group_type`");
            }
            if (!isset($names['uk_conv_group_type_sup'])) {
                Database::execute("ALTER TABLE `chat_conversations` ADD UNIQUE KEY `uk_conv_group_type_sup` (`group_id`, `type`, `supervisor_scope_id`)");
            }
        } catch (\Throwable $e) {}
        self::$scopeColumnChecked = true;
    }

    /**
     * Verify whether a supervisor user is actively assigned as a Co-Supervisor on a class.
     */
    public static function isActiveCoSupervisorForClass(int $supervisorId, int $classId, int $primarySupervisorId = 0): bool
    {
        if ($supervisorId <= 0 || $classId <= 0) {
            return false;
        }
        if ($primarySupervisorId > 0 && $supervisorId === $primarySupervisorId) {
            return false;
        }
        $row = Database::fetchOne(
            "SELECT cs.`id`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             WHERE cs.`class_id` = ?
               AND cs.`supervisor_id` = ?
               AND cs.`role` = 'co_supervisor'
               AND cs.`status` = 'active'
               AND u.`role` = 'supervisor'
               AND u.`status` = 'active'
             LIMIT 1",
            [$classId, $supervisorId]
        );
        return (bool)$row;
    }

    /**
     * Verify whether a Co-Supervisor is BOTH actively assigned to the class
     * AND explicitly granted 'can_student_private_chat' by the Primary Supervisor.
     * Defaults to FALSE when permission is missing or null.
     */
    public static function isCoSupervisorPrivateChatAllowed(int $supervisorId, int $classId, int $primarySupervisorId = 0): bool
    {
        if (!self::isActiveCoSupervisorForClass($supervisorId, $classId, $primarySupervisorId)) {
            return false;
        }
        return CoSupervisorPermissionService::isPermissionGranted($supervisorId, $classId, 'can_student_private_chat');
    }

    /**
     * Resolve the effective supervisor user ID for a leader_supervisor conversation row.
     */
    public static function resolveEffectiveSupervisorId(array $conv): int
    {
        $scopeId = (int)($conv['supervisor_scope_id'] ?? 0);
        if ($scopeId > 0) {
            return $scopeId;
        }
        return (int)(!empty($conv['supervisor_id']) ? $conv['supervisor_id'] : ($conv['primary_supervisor_id'] ?? 0));
    }

    /**
     * Get or create a chat conversation record for an FYP group.
     * For type 'leader_supervisor': $supervisorScopeId = 0 for Primary Supervisor (legacy compatible),
     * or the Co-Supervisor's user ID for an independent Co-Supervisor conversation.
     */
    public static function getOrCreateConversation(int $groupId, string $type, int $supervisorScopeId = 0): array
    {
        if (!in_array($type, ['group_chat', 'leader_supervisor'], true)) {
            throw new RuntimeException("Invalid conversation type: {$type}");
        }
        self::ensureSupervisorScopeColumn();
        $scopeId = ($type === 'leader_supervisor' && $supervisorScopeId > 0) ? $supervisorScopeId : 0;

        $conv = Database::fetchOne(
            "SELECT * FROM `chat_conversations` WHERE `group_id` = ? AND `type` = ? AND `supervisor_scope_id` = ?",
            [$groupId, $type, $scopeId]
        );

        if ($conv) {
            return $conv;
        }

        try {
            Database::execute(
                "INSERT INTO `chat_conversations` (`group_id`, `type`, `supervisor_scope_id`, `created_at`, `updated_at`)
                 VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                [$groupId, $type, $scopeId]
            );
            $id = (int)Database::lastInsertId();
            return Database::fetchOne("SELECT * FROM `chat_conversations` WHERE `id` = ?", [$id]);
        } catch (\Throwable $e) {
            $existing = Database::fetchOne(
                "SELECT * FROM `chat_conversations` WHERE `group_id` = ? AND `type` = ? AND `supervisor_scope_id` = ?",
                [$groupId, $type, $scopeId]
            );
            if ($existing) {
                return $existing;
            }
            throw $e;
        }
    }

    /**
     * Get full Group Chat context for a student.
     * All active group members participate in this one shared conversation.
     */
    public static function getGroupChatContext(int $studentUserId): array
    {
        // 1. Suspension & Access Check
        $access = SuspensionService::checkEffectiveAccess($studentUserId);
        if (!$access['allowed']) {
            throw new RuntimeException($access['message'] ?? 'Access denied: Your account is suspended.');
        }

        // 2. Resolve Active Group
        $group = self::resolveStudentGroup($studentUserId);
        if (!$group) {
            throw new RuntimeException('You are not currently enrolled in an active FYP group.');
        }

        $groupId = (int)$group['id'];

        // 3. Resolve or create Group Chat conversation
        $conversation = self::getOrCreateConversation($groupId, 'group_chat');

        // 4. Fetch all active group members with usernames and roll numbers
        $members = Database::fetchAll(
            "SELECT u.`id`, u.`name`, u.`email`, u.`username`, sp.`roll_no`,
                    (u.`id` = ?) AS `is_me`,
                    (u.`id` = ?) AS `is_leader`
             FROM `group_members` gm
             JOIN `users` u ON gm.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE gm.`group_id` = ? AND gm.`is_active` = 1
             ORDER BY `is_leader` DESC, u.`name` ASC",
            [$studentUserId, (int)$group['leader_student_id'], $groupId]
        );

        // 5. Check if Solo Project (1 member) — Group Chat is disabled for Solo Projects
        if (count($members) <= 1) {
            throw new RuntimeException('Group Chat is disabled for Solo Projects. Direct communication with your supervisor is available via Contact Supervisor.');
        }

        // 6. Unread count for current user
        $unreadCount = self::getUnreadCount((int)$conversation['id'], $studentUserId);

        return [
            'group' => $group,
            'conversation' => $conversation,
            'members' => $members,
            'is_leader' => !empty($group['is_leader']),
            'unread_count' => $unreadCount,
            'max_file_size_bytes' => self::getEffectiveMaxFileSize(),
            'max_file_size_formatted' => self::formatBytes(self::getEffectiveMaxFileSize()),
            'max_attachments' => self::MAX_ATTACHMENTS_PER_MESSAGE,
            'allowed_extensions' => self::ALLOWED_EXTENSIONS,
        ];
    }

    /**
     * Get dedicated Leader-Supervisor communication context for a Group Leader.
     * STRICT PERMISSION: Only the designated Group Leader can access this channel.
     */
    public static function getLeaderSupervisorContext(int $studentUserId): array
    {
        // 1. Suspension & Access Check
        $access = SuspensionService::checkEffectiveAccess($studentUserId);
        if (!$access['allowed']) {
            throw new RuntimeException($access['message'] ?? 'Access denied: Your account is suspended.');
        }

        // 2. Resolve Group
        $group = self::resolveStudentGroup($studentUserId);
        if (!$group) {
            throw new RuntimeException('You are not currently enrolled in an active FYP group.');
        }

        // 3. Strict Group Leader or Solo Student Check
        $memberCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
            [(int)$group['id']]
        );
        $isSolo = ($memberCount <= 1);

        if (!$isSolo && (empty($group['is_leader']) || (int)$group['leader_student_id'] !== $studentUserId)) {
            throw new RuntimeException('Forbidden: Only the appointed Group Leader is authorized to communicate directly with the Supervisor.');
        }

        $groupId = (int)$group['id'];

        // 4. Resolve or create Leader-Supervisor conversation
        $conversation = self::getOrCreateConversation($groupId, 'leader_supervisor');

        // 5. Supervisor details & suspension check
        $supervisorId = (int)($group['supervisor_id'] ?? 0);
        if ($supervisorId <= 0) {
            throw new RuntimeException('No supervisor has been assigned to your FYP group yet. Please contact your FYP coordinator.');
        }

        $supervisor = Database::fetchOne(
            "SELECT u.`id`, u.`name`, u.`email`, u.`username`, u.`status`,
                    COALESCE(d.`name`, ?) AS `department_name`
             FROM `users` u
             LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
             LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
             WHERE u.`id` = ?",
            [$group['department_name'] ?? 'Faculty', $supervisorId]
        );

        if (!$supervisor) {
            throw new RuntimeException('Assigned supervisor record could not be found. Please contact your FYP coordinator.');
        }

        $supAccess = SuspensionService::checkEffectiveAccess($supervisorId);
        $supervisor['is_suspended'] = !$supAccess['allowed'];

        $unreadCount = self::getUnreadCount((int)$conversation['id'], $studentUserId);

        return [
            'group' => $group,
            'conversation' => $conversation,
            'supervisor' => $supervisor,
            'is_solo' => $isSolo,
            'unread_count' => $unreadCount,
            'max_file_size_bytes' => self::getEffectiveMaxFileSize(),
            'max_file_size_formatted' => self::formatBytes(self::getEffectiveMaxFileSize()),
            'max_attachments' => self::MAX_ATTACHMENTS_PER_MESSAGE,
            'allowed_extensions' => self::ALLOWED_EXTENSIONS,
        ];
    }

    /**
     * Build the ordered list of Supervisor entries for the Student Contact Supervisor interface.
     * Primary Supervisor is listed first (active direct-messaging channel under existing policy),
     * followed by active class-assigned Co-Supervisors clearly labeled with their class-specific role.
     * Preserves existing authorization: never grants unapproved direct-chat privileges to Co-Supervisors.
     */
    public static function getStudentSupervisorDirectory(int $studentUserId, array $primaryContext): array
    {
        $group = $primaryContext['group'] ?? [];
        $primarySup = $primaryContext['supervisor'] ?? [];
        $conv = $primaryContext['conversation'] ?? [];
        $primarySupId = (int)($primarySup['id'] ?? 0);
        $convId = (int)($conv['id'] ?? 0);
        $classId = (int)($group['class_id'] ?? 0);
        $groupCode = (string)($group['group_code'] ?? '');
        $className = trim((string)($group['class_name'] ?? ''));
        $classSection = trim((string)($group['section'] ?? ''));
        $classLabel = $className !== ''
            ? ($classSection !== '' ? "{$className} ({$classSection})" : $className)
            : 'Class';

        $lastMsg = null;
        $lastAttachmentCount = 0;
        if ($convId > 0) {
            $lastMsg = Database::fetchOne(
                "SELECT cm.`id`, cm.`body`, cm.`created_at`, cm.`sender_user_id`, u.`name` AS `sender_name`
                 FROM `chat_messages` cm
                 JOIN `users` u ON cm.`sender_user_id` = u.`id`
                 WHERE cm.`conversation_id` = ?
                 ORDER BY cm.`id` DESC LIMIT 1",
                [$convId]
            );
            if ($lastMsg) {
                $lastAttachmentCount = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM `chat_attachments` WHERE `message_id` = ?",
                    [(int)$lastMsg['id']]
                );
            }
        }

        $tz = new DateTimeZone(self::TIMEZONE);
        $todayStr = (new DateTime('now', $tz))->format('Y-m-d');
        $yesterdayStr = (new DateTime('yesterday', $tz))->format('Y-m-d');
        $lastTimeLabel = '';
        if (!empty($lastMsg['created_at'])) {
            try {
                $dt = new DateTime((string)$lastMsg['created_at'], new DateTimeZone('UTC'));
                $dt->setTimezone($tz);
                $dStr = $dt->format('Y-m-d');
                if ($dStr === $todayStr) {
                    $lastTimeLabel = $dt->format('g:i A');
                } elseif ($dStr === $yesterdayStr) {
                    $lastTimeLabel = 'Yesterday';
                } else {
                    $lastTimeLabel = $dt->format('M j');
                }
            } catch (\Throwable $e) {
                $lastTimeLabel = '';
            }
        }

        $lastPreview = 'No messages yet';
        if ($lastMsg) {
            $bodyText = trim((string)($lastMsg['body'] ?? ''));
            if ($bodyText !== '') {
                $prefix = ((int)$lastMsg['sender_user_id'] === $studentUserId) ? 'You: ' : '';
                $lastPreview = $prefix . $bodyText;
            } elseif ($lastAttachmentCount > 0) {
                $prefix = ((int)$lastMsg['sender_user_id'] === $studentUserId) ? 'You sent ' : '';
                $lastPreview = $prefix . $lastAttachmentCount . ' attachment' . ($lastAttachmentCount > 1 ? 's' : '');
            }
        }

        $directory = [];
        if ($primarySupId > 0) {
            $directory[] = [
                'key' => 'primary_' . $primarySupId,
                'supervisor_id' => $primarySupId,
                'name' => (string)($primarySup['name'] ?? 'Supervisor'),
                'email' => (string)($primarySup['email'] ?? ''),
                'department_name' => (string)($primarySup['department_name'] ?? 'Faculty'),
                'is_primary' => true,
                'role_label' => 'Primary Supervisor',
                'class_label' => $classLabel,
                'group_code' => $groupCode,
                'conversation_id' => $convId,
                'can_message' => true,
                'is_suspended' => !empty($primarySup['is_suspended']),
                'unread_count' => (int)($primaryContext['unread_count'] ?? 0),
                'last_message' => $lastPreview,
                'last_message_time' => $lastTimeLabel,
                'restriction_reason' => '',
            ];
        }

        if ($classId > 0) {
            $coSups = Database::fetchAll(
                "SELECT u.`id`, u.`name`, u.`email`, u.`status`,
                        COALESCE(d.`name`, ?) AS `department_name`
                 FROM `class_supervisors` cs
                 JOIN `users` u ON cs.`supervisor_id` = u.`id`
                 LEFT JOIN `supervisor_profiles` sp ON u.`id` = sp.`user_id`
                 LEFT JOIN `departments` d ON sp.`department_id` = d.`id`
                 WHERE cs.`class_id` = ?
                   AND cs.`role` = 'co_supervisor'
                   AND cs.`status` = 'active'
                   AND u.`role` = 'supervisor'
                   AND u.`status` = 'active'
                   AND u.`id` != ?
                 ORDER BY u.`name` ASC",
                [$group['department_name'] ?? 'Faculty', $classId, $primarySupId]
            );

            $groupId = (int)($group['id'] ?? 0);
            foreach ($coSups as $co) {
                $coId = (int)$co['id'];
                // Hide Co-Supervisors completely unless Primary Supervisor explicitly enabled Student Private Chat
                if (!self::isCoSupervisorPrivateChatAllowed($coId, $classId, $primarySupId)) {
                    continue;
                }
                $coConvId = 0;
                $coUnread = 0;
                $coPreview = 'No messages yet';
                $coTimeLabel = '';

                if ($groupId > 0) {
                    $coConv = self::getOrCreateConversation($groupId, 'leader_supervisor', $coId);
                    $coConvId = (int)($coConv['id'] ?? 0);
                    if ($coConvId > 0) {
                        $coUnread = self::getUnreadCount($coConvId, $studentUserId);
                        $coLastMsg = Database::fetchOne(
                            "SELECT cm.`id`, cm.`body`, cm.`created_at`, cm.`sender_user_id`
                             FROM `chat_messages` cm
                             WHERE cm.`conversation_id` = ?
                             ORDER BY cm.`id` DESC LIMIT 1",
                            [$coConvId]
                        );
                        if ($coLastMsg) {
                            $coAttCount = (int)Database::fetchColumn(
                                "SELECT COUNT(*) FROM `chat_attachments` WHERE `message_id` = ?",
                                [(int)$coLastMsg['id']]
                            );
                            $bodyTxt = trim((string)($coLastMsg['body'] ?? ''));
                            if ($bodyTxt !== '') {
                                $coPreview = (((int)$coLastMsg['sender_user_id'] === $studentUserId) ? 'You: ' : '') . $bodyTxt;
                            } elseif ($coAttCount > 0) {
                                $coPreview = (((int)$coLastMsg['sender_user_id'] === $studentUserId) ? 'You sent ' : '') . $coAttCount . ' attachment' . ($coAttCount > 1 ? 's' : '');
                            }
                            if (!empty($coLastMsg['created_at'])) {
                                try {
                                    $cdt = new DateTime((string)$coLastMsg['created_at'], new DateTimeZone('UTC'));
                                    $cdt->setTimezone($tz);
                                    $cdStr = $cdt->format('Y-m-d');
                                    $coTimeLabel = ($cdStr === $todayStr) ? $cdt->format('g:i A') : (($cdStr === $yesterdayStr) ? 'Yesterday' : $cdt->format('M j'));
                                } catch (\Throwable $e) {}
                            }
                        }
                    }
                }

                $directory[] = [
                    'key' => 'cosup_' . $coId,
                    'supervisor_id' => $coId,
                    'name' => (string)($co['name'] ?? 'Co-Supervisor'),
                    'email' => (string)($co['email'] ?? ''),
                    'department_name' => (string)($co['department_name'] ?? 'Faculty'),
                    'is_primary' => false,
                    'role_label' => 'Co-Supervisor',
                    'class_label' => $classLabel,
                    'group_code' => $groupCode,
                    'conversation_id' => $coConvId,
                    'can_message' => ($coConvId > 0),
                    'is_suspended' => false,
                    'unread_count' => $coUnread,
                    'last_message' => $coPreview,
                    'last_message_time' => $coTimeLabel,
                    'restriction_reason' => '',
                ];
            }
        }

        return $directory;
    }

    /**
     * Get all authorized Group Leader conversations for a Supervisor.
     */
    public static function getSupervisorConversations(int $supervisorUserId): array
    {
        // 1. Suspension check
        $access = SuspensionService::checkEffectiveAccess($supervisorUserId);
        if (!$access['allowed']) {
            throw new RuntimeException($access['message'] ?? 'Access denied: Your supervisor account is suspended.');
        }

        // 2. Query authorized groups where this user is Primary Supervisor OR active assigned Co-Supervisor
        $groups = Database::fetchAll(
            "SELECT fg.`id` AS `group_id`, fg.`group_code`, COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                    fg.`leader_student_id`,
                    fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                    (COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) = ?) AS `is_primary_for_group`,
                    u_lead.`name` AS `leader_name`, u_lead.`email` AS `leader_email`, u_lead.`username` AS `leader_username`,
                    sp.`roll_no` AS `leader_roll_no`,
                    ((SELECT COUNT(*) FROM `group_members` gm WHERE gm.`group_id` = fg.`id` AND gm.`is_active` = 1) <= 1) AS `is_solo`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `users` u_lead ON fg.`leader_student_id` = u_lead.`id`
             LEFT JOIN `student_profiles` sp ON u_lead.`id` = sp.`user_id`
             WHERE fg.`status` != 'archived'
               AND (
                    COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) = ?
                    OR EXISTS (
                        SELECT 1 FROM `class_supervisors` cs
                        WHERE cs.`class_id` = fc.`id`
                          AND cs.`supervisor_id` = ?
                          AND cs.`role` = 'co_supervisor'
                          AND cs.`status` = 'active'
                    )
               )
             ORDER BY fc.`name` ASC, fg.`group_code` ASC",
            [$supervisorUserId, $supervisorUserId, $supervisorUserId]
        );

        $results = [];
        foreach ($groups as $g) {
            $gid = (int)$g['group_id'];
            $isPrimaryForGroup = !empty($g['is_primary_for_group']);
            if (!$isPrimaryForGroup && !self::isCoSupervisorPrivateChatAllowed($supervisorUserId, (int)$g['class_id'])) {
                continue;
            }
            $scopeId = $isPrimaryForGroup ? 0 : $supervisorUserId;
            $conv = self::getOrCreateConversation($gid, 'leader_supervisor', $scopeId);
            $convId = (int)$conv['id'];

            // Fetch last message preview
            $lastMsg = Database::fetchOne(
                "SELECT cm.*, u.`name` AS `sender_name`, u.`username` AS `sender_username`
                 FROM `chat_messages` cm
                 JOIN `users` u ON cm.`sender_user_id` = u.`id`
                 WHERE cm.`conversation_id` = ?
                 ORDER BY cm.`id` DESC LIMIT 1",
                [$convId]
            );

            // Fetch attachments for last message if text is empty
            $lastAttachmentCount = 0;
            if ($lastMsg) {
                $lastAttachmentCount = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM `chat_attachments` WHERE `message_id` = ?",
                    [(int)$lastMsg['id']]
                );
            }

            $unreadCount = self::getUnreadCount($convId, $supervisorUserId);

            $results[] = [
                'group_id' => $gid,
                'group_code' => $g['group_code'],
                'project_title' => $g['project_title'],
                'class_name' => $g['class_name'] . ' (' . $g['section'] . ')',
                'leader_name' => $g['leader_name'],
                'leader_username' => $g['leader_username'],
                'leader_email' => $g['leader_email'],
                'leader_roll_no' => $g['leader_roll_no'],
                'is_solo' => !empty($g['is_solo']),
                'conversation_id' => $convId,
                'last_message' => $lastMsg ? (!empty($lastMsg['body']) ? $lastMsg['body'] : ($lastAttachmentCount > 0 ? "📎 {$lastAttachmentCount} attachment(s)" : '')) : null,
                'last_message_at' => $lastMsg['created_at'] ?? null,
                'last_message_data' => $lastMsg,
                'last_attachment_count' => $lastAttachmentCount,
                'unread_count' => $unreadCount,
                'updated_at' => $conv['updated_at'],
            ];
        }

        // Sort conversations with recent activity or unread messages first
        usort($results, function ($a, $b) {
            if ($a['unread_count'] > 0 && $b['unread_count'] === 0) return -1;
            if ($b['unread_count'] > 0 && $a['unread_count'] === 0) return 1;
            return strcmp($b['updated_at'], $a['updated_at']);
        });

        return $results;
    }

    /**
     * Get Supervisor conversation context with a specific Group Leader.
     */
    public static function getSupervisorGroupConversationContext(int $supervisorUserId, int $groupId): array
    {
        // 1. Suspension check
        $access = SuspensionService::checkEffectiveAccess($supervisorUserId);
        if (!$access['allowed']) {
            throw new RuntimeException($access['message'] ?? 'Access denied: Your supervisor account is suspended.');
        }

        // 2. Validate supervisor authorization for this group (Primary Supervisor OR active class Co-Supervisor)
        $group = Database::fetchOne(
            "SELECT fg.*, 
                    COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                    fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                    (COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) = ?) AS `is_primary_for_group`,
                    dept.`name` AS `department_name`,
                    u_lead.`id` AS `leader_id`, u_lead.`name` AS `leader_name`, u_lead.`email` AS `leader_email`, u_lead.`username` AS `leader_username`,
                    sp.`roll_no` AS `leader_roll_no`,
                    ((SELECT COUNT(*) FROM `group_members` gm WHERE gm.`group_id` = fg.`id` AND gm.`is_active` = 1) <= 1) AS `is_solo`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `departments` dept ON fc.`department_id` = dept.`id`
             LEFT JOIN `users` u_lead ON fg.`leader_student_id` = u_lead.`id`
             LEFT JOIN `student_profiles` sp ON u_lead.`id` = sp.`user_id`
             WHERE fg.`id` = ?
               AND fg.`status` != 'archived'
               AND (
                    COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) = ?
                    OR EXISTS (
                        SELECT 1 FROM `class_supervisors` cs
                        WHERE cs.`class_id` = fc.`id`
                          AND cs.`supervisor_id` = ?
                          AND cs.`role` = 'co_supervisor'
                          AND cs.`status` = 'active'
                    )
               )",
            [$supervisorUserId, $groupId, $supervisorUserId, $supervisorUserId]
        );

        if (!$group) {
            throw new RuntimeException('Forbidden: You are not assigned as Primary Supervisor or active Co-Supervisor for this project.');
        }

        $isPrimaryForGroup = !empty($group['is_primary_for_group']);
        if (!$isPrimaryForGroup && !self::isCoSupervisorPrivateChatAllowed($supervisorUserId, (int)$group['class_id'])) {
            throw new RuntimeException('Forbidden: Student Private Chat permission is not enabled for your Co-Supervisor assignment in this class.');
        }
        $scopeId = $isPrimaryForGroup ? 0 : $supervisorUserId;
        $conversation = self::getOrCreateConversation($groupId, 'leader_supervisor', $scopeId);
        $unreadCount = self::getUnreadCount((int)$conversation['id'], $supervisorUserId);

        return [
            'group' => $group,
            'conversation' => $conversation,
            'is_solo' => !empty($group['is_solo']),
            'leader' => [
                'id' => (int)$group['leader_id'],
                'name' => $group['leader_name'],
                'email' => $group['leader_email'],
                'username' => $group['leader_username'],
                'roll_no' => $group['leader_roll_no'],
            ],
            'unread_count' => $unreadCount,
            'max_file_size_bytes' => self::getEffectiveMaxFileSize(),
            'max_file_size_formatted' => self::formatBytes(self::getEffectiveMaxFileSize()),
            'max_attachments' => self::MAX_ATTACHMENTS_PER_MESSAGE,
            'allowed_extensions' => self::ALLOWED_EXTENSIONS,
        ];
    }

    /**
     * Check if a user is authorized to participate in / view a conversation.
     * Enforces the communication permission matrix:
     * - Group Chat: only active, non-suspended members of that specific group. Supervisors NOT allowed.
     * - Leader-Supervisor: only current Group Leader or assigned Supervisor. Regular members STRICTLY forbidden.
     */
    public static function canAccessConversation(int $userId, int $conversationId): array
    {
        self::ensureSupervisorScopeColumn();
        $conv = Database::fetchOne(
            "SELECT cc.*, fg.`leader_student_id`, fg.`class_id`,
                    COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) AS `supervisor_id`,
                    fc.`primary_supervisor_id`, fg.`group_code`,
                    COALESCE(fg.`title`, fg.`group_code`) AS `project_title`
             FROM `chat_conversations` cc
             JOIN `fyp_groups` fg ON cc.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE cc.`id` = ?",
            [$conversationId]
        );

        if (!$conv) {
            return ['allowed' => false, 'message' => 'Conversation not found.'];
        }

        $user = Database::fetchOne("SELECT `id`, `name`, `username`, `email`, `role`, `status` FROM `users` WHERE `id` = ?", [$userId]);
        if (!$user) {
            return ['allowed' => false, 'message' => 'User not found.'];
        }

        // Suspension check
        $access = SuspensionService::checkEffectiveAccess($userId);
        if (!$access['allowed']) {
            return ['allowed' => false, 'message' => $access['message'] ?? 'Account suspended.'];
        }

        $groupId = (int)$conv['group_id'];

        if ($conv['type'] === 'group_chat') {
            // Group Chat: only active members of this FYP group
            if ($user['role'] !== 'student') {
                return ['allowed' => false, 'message' => 'Supervisors and staff cannot participate in student group chats.'];
            }

            $isMember = (bool)Database::fetchOne(
                "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                [$groupId, $userId]
            );

            if (!$isMember) {
                return ['allowed' => false, 'message' => 'Forbidden: You are not an active member of this FYP group.'];
            }

            $isLeader = ((int)$conv['leader_student_id'] === $userId);
            $activeCount = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            if ($activeCount <= 1) {
                return ['allowed' => false, 'message' => 'Group Chat is disabled for Solo Projects.'];
            }

            return [
                'allowed' => true,
                'conversation' => $conv,
                'user' => $user,
                'is_leader' => $isLeader,
                'channel_role' => $isLeader ? 'leader' : 'member'
            ];
        }

        if ($conv['type'] === 'leader_supervisor') {
            // Leader-Supervisor: only current Group Leader OR assigned Supervisor OR Solo Student
            if ($user['role'] === 'student') {
                $activeCount = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                    [$groupId]
                );
                $isSolo = ($activeCount <= 1);
                $isLeader = ((int)$conv['leader_student_id'] === $userId);

                if (!$isSolo && !$isLeader) {
                    return [
                        'allowed' => false,
                        'message' => 'Forbidden: Only the designated Group Leader can communicate directly with the Supervisor.'
                    ];
                }
                $scopeId = (int)($conv['supervisor_scope_id'] ?? 0);
                $primarySupervisorId = (int)(!empty($conv['supervisor_id']) ? $conv['supervisor_id'] : ($conv['primary_supervisor_id'] ?? 0));
                if ($scopeId > 0 && !self::isCoSupervisorPrivateChatAllowed($scopeId, (int)$conv['class_id'], $primarySupervisorId)) {
                    return [
                        'allowed' => false,
                        'message' => 'Private chat with this Co-Supervisor is currently disabled by your Primary Supervisor.'
                    ];
                }
                return [
                    'allowed' => true,
                    'conversation' => $conv,
                    'user' => $user,
                    'is_solo' => $isSolo,
                    'channel_role' => $isSolo ? 'solo' : 'leader'
                ];
            }

            if ($user['role'] === 'supervisor') {
                $scopeId = (int)($conv['supervisor_scope_id'] ?? 0);
                $primarySupervisorId = (int)(!empty($conv['supervisor_id']) ? $conv['supervisor_id'] : ($conv['primary_supervisor_id'] ?? 0));
                if ($scopeId === 0) {
                    if ($primarySupervisorId !== $userId) {
                        return [
                            'allowed' => false,
                            'message' => 'Forbidden: Only the assigned Primary Supervisor can access this conversation.'
                        ];
                    }
                    return [
                        'allowed' => true,
                        'conversation' => $conv,
                        'user' => $user,
                        'channel_role' => 'supervisor'
                    ];
                }
                // Scoped Co-Supervisor conversation: must match exact user, remain actively assigned, AND have chat permission ON
                if ($scopeId !== $userId || !self::isCoSupervisorPrivateChatAllowed($userId, (int)$conv['class_id'], $primarySupervisorId)) {
                    return [
                        'allowed' => false,
                        'message' => 'Forbidden: Student Private Chat permission is not enabled for your Co-Supervisor assignment in this class.'
                    ];
                }
                return [
                    'allowed' => true,
                    'conversation' => $conv,
                    'user' => $user,
                    'channel_role' => 'co_supervisor'
                ];
            }

            return ['allowed' => false, 'message' => 'Forbidden: Access restricted.'];
        }

        return ['allowed' => false, 'message' => 'Invalid conversation type.'];
    }

    /**
     * Fetch messages for a conversation in chronological order.
     * Supports polling (after_id) and lazy-loading history (before_id).
     */
    public static function getMessages(
        int $conversationId,
        int $userId,
        ?int $afterId = null,
        ?int $beforeId = null,
        int $limit = 30
    ): array {
        $auth = self::canAccessConversation($userId, $conversationId);
        if (!$auth['allowed']) {
            throw new RuntimeException($auth['message'] ?? 'Forbidden');
        }

        $params = [$conversationId];
        $where = ["cm.`conversation_id` = ?"];

        if ($afterId !== null && $afterId > 0) {
            $where[] = "cm.`id` > ?";
            $params[] = $afterId;
            $orderBy = "cm.`id` ASC";
        } elseif ($beforeId !== null && $beforeId > 0) {
            $where[] = "cm.`id` < ?";
            $params[] = $beforeId;
            $orderBy = "cm.`id` DESC"; // fetch previous N, will reverse
        } else {
            // Default: fetch the latest N messages
            $orderBy = "cm.`id` DESC";
        }

        $whereSql = implode(' AND ', $where);
        $limit = max(1, min($limit, 100));

        $sql = "SELECT cm.*, 
                       u.`name` AS `sender_name`, u.`username` AS `sender_username`, u.`role` AS `sender_role`,
                       sp.`roll_no` AS `sender_roll_no`
                FROM `chat_messages` cm
                JOIN `users` u ON cm.`sender_user_id` = u.`id`
                LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                WHERE {$whereSql}
                ORDER BY {$orderBy}
                LIMIT {$limit}";

        $rows = Database::fetchAll($sql, $params);

        // If fetched newest-first (default or beforeId), reverse to chronological order
        if ($orderBy === "cm.`id` DESC") {
            $rows = array_reverse($rows);
        }

        $tz = new DateTimeZone(self::TIMEZONE);
        $todayStr = (new DateTime('now', $tz))->format('Y-m-d');
        $yesterdayStr = (new DateTime('yesterday', $tz))->format('Y-m-d');

        $messages = [];
        foreach ($rows as $r) {
            $msgId = (int)$r['id'];

            // Fetch attachments
            $attachments = Database::fetchAll(
                "SELECT ca.`id`, ca.`original_name`, ca.`mime_type`, ca.`size_bytes`, ca.`stored_file_id`,
                        sf.`disk_key`
                 FROM `chat_attachments` ca
                 JOIN `stored_files` sf ON ca.`stored_file_id` = sf.`id`
                 WHERE ca.`message_id` = ?
                 ORDER BY ca.`id` ASC",
                [$msgId]
            );

            $formattedAttachments = [];
            $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
            if (empty($baseUrl)) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
            }
            foreach ($attachments as $att) {
                $ext = strtolower(pathinfo($att['original_name'], PATHINFO_EXTENSION));
                $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
                $isPdf = ($ext === 'pdf');
                $isZip = ($ext === 'zip');

                $formattedAttachments[] = [
                    'id' => (int)$att['id'],
                    'original_name' => $att['original_name'],
                    'mime_type' => $att['mime_type'],
                    'size_bytes' => (int)$att['size_bytes'],
                    'size_formatted' => self::formatBytes((int)$att['size_bytes']),
                    'extension' => $ext,
                    'is_image' => $isImage,
                    'is_pdf' => $isPdf,
                    'is_zip' => $isZip,
                    'download_url' => $baseUrl . '/chat/files/' . (int)$att['id'] . '/download',
                    'preview_url' => ($isImage || $isPdf) ? $baseUrl . '/chat/files/' . (int)$att['id'] . '/preview' : null,
                ];
            }

            // Timestamps in PKT
            $utcDate = new DateTime($r['created_at'], new DateTimeZone('UTC'));
            $utcDate->setTimezone($tz);

            $dateKey = $utcDate->format('Y-m-d');
            if ($dateKey === $todayStr) {
                $dateLabel = 'Today';
            } elseif ($dateKey === $yesterdayStr) {
                $dateLabel = 'Yesterday';
            } else {
                $dateLabel = $utcDate->format('F d, Y');
            }

            $messages[] = [
                'id' => $msgId,
                'conversation_id' => (int)$r['conversation_id'],
                'sender_user_id' => (int)$r['sender_user_id'],
                'sender_id' => (int)$r['sender_user_id'],
                'sender_name' => $r['sender_name'],
                'sender_username' => $r['sender_username'] ?? 'user' . $r['sender_user_id'],
                'sender_role' => $r['sender_role'],
                'sender_roll_no' => $r['sender_roll_no'],
                'is_mine' => ((int)$r['sender_user_id'] === $userId),
                'body' => $r['body'],
                'attachments' => $formattedAttachments,
                'has_attachments' => !empty($formattedAttachments),
                'created_at_utc' => $r['created_at'],
                'created_at' => $r['created_at'],
                'time_formatted' => $utcDate->format('h:i A'),
                'time_label' => $utcDate->format('h:i A'),
                'date_key' => $dateKey,
                'date_label' => $dateLabel,
            ];
        }

        // -------------------------------------------------------------------------
        // PART 1: WhatsApp-Style Delivery & Seen Receipt Engine
        // -------------------------------------------------------------------------
        $conv = $auth['conversation'];
        $convType = $conv['type'];
        $groupId = (int)$conv['group_id'];

        // Automatically acknowledge delivery for current user of all fetched incoming messages
        $maxIncomingId = 0;
        foreach ($rows as $r) {
            $msgId = (int)$r['id'];
            if ((int)$r['sender_user_id'] !== $userId && $msgId > $maxIncomingId) {
                $maxIncomingId = $msgId;
            }
        }
        if ($maxIncomingId > 0) {
            self::markMessagesDelivered($conversationId, $userId, $maxIncomingId);
        }

        // Calculate delivery/seen ticks for messages sent by the current user
        if ($convType === 'leader_supervisor') {
            $isLeader = ((int)$conv['leader_student_id'] === $userId);
            $otherUserId = $isLeader
                ? self::resolveEffectiveSupervisorId($conv)
                : (int)$conv['leader_student_id'];

            $otherReadId = (int)Database::fetchColumn(
                "SELECT `last_read_message_id` FROM `chat_read_states` WHERE `conversation_id` = ? AND `user_id` = ?",
                [$conversationId, $otherUserId]
            );
            $otherDeliveredId = (int)Database::fetchColumn(
                "SELECT `last_delivered_message_id` FROM `chat_delivery_states` WHERE `conversation_id` = ? AND `user_id` = ?",
                [$conversationId, $otherUserId]
            );

            foreach ($messages as &$m) {
                if ($m['is_mine']) {
                    $mid = (int)$m['id'];
                    if ($otherReadId >= $mid) {
                        $m['tick_status'] = 'seen'; // Double Blue Tick
                    } elseif ($otherDeliveredId >= $mid) {
                        $m['tick_status'] = 'delivered'; // Double Grey Tick
                    } else {
                        $m['tick_status'] = 'sent'; // Single Grey Tick
                    }
                } else {
                    $m['tick_status'] = null;
                }
            }
            unset($m);
        } elseif ($convType === 'group_chat') {
            $activeMembers = Database::fetchAll(
                "SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $activeMemberIds = array_map(fn($row) => (int)$row['student_id'], $activeMembers);

            // Fetch last_read_message_id for all members in this conversation
            $readStates = Database::fetchAll(
                "SELECT `user_id`, `last_read_message_id` FROM `chat_read_states` WHERE `conversation_id` = ?",
                [$conversationId]
            );
            $readMap = [];
            foreach ($readStates as $rs) {
                $readMap[(int)$rs['user_id']] = (int)$rs['last_read_message_id'];
            }

            // Fetch last_delivered_message_id for all members in this conversation
            $deliveredStates = Database::fetchAll(
                "SELECT `user_id`, `last_delivered_message_id` FROM `chat_delivery_states` WHERE `conversation_id` = ?",
                [$conversationId]
            );
            $deliveredMap = [];
            foreach ($deliveredStates as $ds) {
                $deliveredMap[(int)$ds['user_id']] = (int)$ds['last_delivered_message_id'];
            }

            foreach ($messages as &$m) {
                if ($m['is_mine']) {
                    $mid = (int)$m['id'];
                    $senderId = (int)$m['sender_user_id'];
                    $eligibleRecipients = array_values(array_filter($activeMemberIds, fn($id) => $id !== $senderId));
                    $totalRecipients = count($eligibleRecipients);

                    if ($totalRecipients === 0) {
                        $m['tick_status'] = 'sent';
                        $m['read_count'] = 0;
                        $m['delivered_count'] = 0;
                        $m['total_recipients'] = 0;
                    } else {
                        $readCount = 0;
                        $deliveredCount = 0;
                        foreach ($eligibleRecipients as $erId) {
                            $userRead = $readMap[$erId] ?? 0;
                            $userDeliv = $deliveredMap[$erId] ?? 0;
                            if ($userRead >= $mid) {
                                $readCount++;
                                $deliveredCount++;
                            } elseif ($userDeliv >= $mid) {
                                $deliveredCount++;
                            }
                        }

                        $m['read_count'] = $readCount;
                        $m['delivered_count'] = $deliveredCount;
                        $m['total_recipients'] = $totalRecipients;

                        if ($readCount >= $totalRecipients) {
                            $m['tick_status'] = 'seen'; // Double Blue Tick (All members read)
                        } elseif ($deliveredCount >= $totalRecipients) {
                            $m['tick_status'] = 'delivered'; // Double Grey Tick (All members delivered)
                        } else {
                            $m['tick_status'] = 'sent'; // Single Grey Tick (Saved in DB)
                        }
                    }
                } else {
                    $m['tick_status'] = null;
                }
            }
            unset($m);
        }

        // Calculate tick_updates map for recent messages sent by this user in this conversation
        $tickUpdates = [];
        $recentMine = Database::fetchAll(
            "SELECT `id` FROM `chat_messages` WHERE `conversation_id` = ? AND `sender_user_id` = ? ORDER BY `id` DESC LIMIT 50",
            [$conversationId, $userId]
        );
        if (!empty($recentMine)) {
            if ($convType === 'leader_supervisor') {
                foreach ($recentMine as $rm) {
                    $mid = (int)$rm['id'];
                    if (isset($otherReadId) && $otherReadId >= $mid) {
                        $tickUpdates[$mid] = 'seen';
                    } elseif (isset($otherDeliveredId) && $otherDeliveredId >= $mid) {
                        $tickUpdates[$mid] = 'delivered';
                    } else {
                        $tickUpdates[$mid] = 'sent';
                    }
                }
            } elseif ($convType === 'group_chat') {
                $eligibleRecipients = array_values(array_filter($activeMemberIds ?? [], fn($id) => $id !== $userId));
                $totalRecipients = count($eligibleRecipients);
                foreach ($recentMine as $rm) {
                    $mid = (int)$rm['id'];
                    if ($totalRecipients === 0) {
                        $tickUpdates[$mid] = 'sent';
                    } else {
                        $rc = 0;
                        $dc = 0;
                        foreach ($eligibleRecipients as $erId) {
                            $userRead = $readMap[$erId] ?? 0;
                            $userDeliv = $deliveredMap[$erId] ?? 0;
                            if ($userRead >= $mid) {
                                $rc++;
                                $dc++;
                            } elseif ($userDeliv >= $mid) {
                                $dc++;
                            }
                        }
                        if ($rc >= $totalRecipients) {
                            $tickUpdates[$mid] = 'seen';
                        } elseif ($dc >= $totalRecipients) {
                            $tickUpdates[$mid] = 'delivered';
                        } else {
                            $tickUpdates[$mid] = 'sent';
                        }
                    }
                }
            }
        }

        $oldestId = !empty($messages) ? (int)$messages[0]['id'] : 0;
        $newestId = !empty($messages) ? (int)end($messages)['id'] : 0;
        $hasMore = count($rows) >= $limit;

        return [
            'messages' => $messages,
            'tick_updates' => $tickUpdates,
            'has_more' => $hasMore,
            'oldest_message_id' => $oldestId,
            'newest_message_id' => $newestId,
            'count' => count($messages),
        ];
    }

    /**
     * Send a message with optional attachments in a conversation.
     */
    public static function sendMessage(
        int $conversationId,
        int $senderUserId,
        ?string $body,
        array $files = [],
        ?int $replyToId = null
    ): array {
        // 1. Authorization & Suspension Check
        $auth = self::canAccessConversation($senderUserId, $conversationId);
        if (!$auth['allowed']) {
            throw new RuntimeException($auth['message'] ?? 'Forbidden: You are not authorized to send messages in this conversation.');
        }

        $conv = $auth['conversation'];
        $sender = $auth['user'];
        $groupId = (int)$conv['group_id'];

        $body = trim((string)$body);

        // 2. Normalize and validate uploaded files
        $normalizedFiles = [];
        if (!empty($files['name'])) {
            if (is_array($files['name'])) {
                $count = count($files['name']);
                for ($i = 0; $i < $count; $i++) {
                    if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if ($files['error'][$i] !== UPLOAD_ERR_OK) {
                        throw new RuntimeException("File upload error code: {$files['error'][$i]} on file: {$files['name'][$i]}");
                    }
                    $normalizedFiles[] = [
                        'name' => $files['name'][$i],
                        'type' => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error' => $files['error'][$i],
                        'size' => $files['size'][$i],
                    ];
                }
            } elseif ($files['error'] === UPLOAD_ERR_OK) {
                $normalizedFiles[] = $files;
            }
        }

        if ($body === '' && empty($normalizedFiles)) {
            throw new RuntimeException('Please enter a message or select at least one file to attach.');
        }

        if (count($normalizedFiles) > self::MAX_ATTACHMENTS_PER_MESSAGE) {
            throw new RuntimeException('You can attach a maximum of ' . self::MAX_ATTACHMENTS_PER_MESSAGE . ' files per message.');
        }

        $maxBytes = self::getEffectiveMaxFileSize();
        $storageDir = self::getAttachmentStorageDir();

        foreach ($normalizedFiles as $f) {
            if ($f['size'] > $maxBytes) {
                $maxFormatted = self::formatBytes($maxBytes);
                throw new RuntimeException("File '{$f['name']}' exceeds the maximum allowed size of {$maxFormatted}.");
            }

            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                throw new RuntimeException("File extension '.{$ext}' is not permitted. Allowed: " . implode(', ', self::ALLOWED_EXTENSIONS));
            }

            // Security: detect script extensions or executable magic bytes
            if (preg_match('/\.(php|phtml|php3|php4|php5|php7|phps|exe|sh|bat|cmd|vbs|jar)$/i', $f['name'])) {
                throw new RuntimeException("Executable file '{$f['name']}' is strictly prohibited.");
            }
        }

        Database::beginTransaction();
        $storedAttachmentRecords = [];
        try {
            // 3. Insert chat message
            Database::execute(
                "INSERT INTO `chat_messages` (`conversation_id`, `sender_user_id`, `body`, `created_at`)
                 VALUES (?, ?, ?, UTC_TIMESTAMP())",
                [$conversationId, $senderUserId, $body !== '' ? $body : null]
            );
            $messageId = (int)Database::lastInsertId();

            // 4. Save and link attachments
            foreach ($normalizedFiles as $f) {
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                $diskKey = bin2hex(random_bytes(20)) . '.' . $ext;
                $destPath = $storageDir . '/' . $diskKey;

                if (!move_uploaded_file($f['tmp_name'], $destPath)) {
                    if (!copy($f['tmp_name'], $destPath)) {
                        throw new RuntimeException("Failed to save uploaded file '{$f['name']}' to private storage.");
                    }
                }

                $checksum = hash_file('sha256', $destPath);
                $mimeType = mime_content_type($destPath) ?: ($f['type'] ?? 'application/octet-stream');

                Database::execute(
                    "INSERT INTO `stored_files` (`disk_key`, `original_name`, `mime_type`, `size_bytes`, `checksum_sha256`, `uploaded_by`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                    [$diskKey, $f['name'], $mimeType, (int)$f['size'], $checksum, $senderUserId]
                );
                $storedFileId = (int)Database::lastInsertId();

                Database::execute(
                    "INSERT INTO `chat_attachments` (`message_id`, `stored_file_id`, `original_name`, `mime_type`, `size_bytes`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                    [$messageId, $storedFileId, $f['name'], $mimeType, (int)$f['size']]
                );
                $attId = (int)Database::lastInsertId();

                $isImg = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
                $isPdf = ($ext === 'pdf');
                $isZip = ($ext === 'zip');
                $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
                if (empty($baseUrl)) {
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
                    $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
                }
                $storedAttachmentRecords[] = [
                    'id' => $attId,
                    'original_name' => $f['name'],
                    'mime_type' => $mimeType,
                    'size_bytes' => (int)$f['size'],
                    'size_formatted' => self::formatBytes((int)$f['size']),
                    'extension' => $ext,
                    'is_image' => $isImg,
                    'is_pdf' => $isPdf,
                    'is_zip' => $isZip,
                    'download_url' => $baseUrl . '/chat/files/' . $attId . '/download',
                    'preview_url' => ($isImg || $isPdf) ? $baseUrl . '/chat/files/' . $attId . '/preview' : null,
                ];
            }

            // 5. Update sender's read state to current message (sender never has unread of own message)
            self::markConversationRead($conversationId, $senderUserId, $messageId);

            // 6. Update conversation timestamp
            Database::execute("UPDATE `chat_conversations` SET `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?", [$conversationId]);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            // Clean up any newly created disk files
            foreach ($storedAttachmentRecords as $rec) {
                // disk keys stored in stored_files table; roll back cleans DB records
            }
            throw $e;
        }

        // 7. Dispatch Notifications (In-app + Queued Emails)
        // Wrapped in try-catch so notification failures never break message delivery
        try {
            self::dispatchChatNotifications($conversationId, $messageId, $sender, $body, count($storedAttachmentRecords), $replyToId);
        } catch (\Throwable $ignored) {
            // Logged silently, message remains saved
        }

        $tz = new DateTimeZone(self::TIMEZONE);
        $now = new DateTime('now', $tz);

        $rollNo = ($sender['role'] === 'student')
            ? Database::fetchColumn("SELECT roll_no FROM student_profiles WHERE user_id = ?", [$senderUserId])
            : null;

        return [
            'id' => $messageId,
            'conversation_id' => $conversationId,
            'sender_user_id' => (int)$senderUserId,
            'sender_id' => (int)$senderUserId,
            'sender_name' => $sender['name'],
            'sender_username' => $sender['username'] ?? 'user' . $senderUserId,
            'sender_role' => $sender['role'],
            'sender_roll_no' => $rollNo ?: null,
            'is_mine' => true,
            'body' => $body !== '' ? $body : null,
            'attachments' => $storedAttachmentRecords,
            'has_attachments' => !empty($storedAttachmentRecords),
            'time_formatted' => $now->format('h:i A'),
            'time_label' => $now->format('h:i A'),
            'date_key' => $now->format('Y-m-d'),
            'date_label' => 'Today',
            'tick_status' => 'sent',
        ];
    }

    /**
     * Dispatch in-app notifications and safe email alerts for a new message.
     */
    private static function dispatchChatNotifications(
        int $conversationId,
        int $messageId,
        array $sender,
        string $bodySnippet,
        int $attachmentCount,
        ?int $replyToId = null
    ): void {
        $conv = Database::fetchOne(
            "SELECT cc.*, fg.`group_code`, COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                    fg.`leader_student_id`, COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) AS `supervisor_id`
             FROM `chat_conversations` cc
             JOIN `fyp_groups` fg ON cc.`group_id` = fg.`id`
             LEFT JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE cc.`id` = ?",
            [$conversationId]
        );

        if (!$conv) {
            return;
        }

        $senderName = $sender['name'];
        $senderUsername = $sender['username'] ? '@' . $sender['username'] : '@user' . $sender['id'];
        $groupCode = $conv['group_code'];
        $groupId = (int)$conv['group_id'];

        $snippet = $bodySnippet;
        if ($snippet === '' && $attachmentCount > 0) {
            $snippet = "[Attached {$attachmentCount} file" . ($attachmentCount > 1 ? 's' : '') . ']';
        } elseif (mb_strlen($snippet) > 80) {
            $snippet = mb_substr($snippet, 0, 77) . '...';
        }

        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $hourKey = date('YmdH');

        if ($conv['type'] === 'group_chat') {
            // Recipients: all other active group members
            $recipients = Database::fetchAll(
                "SELECT u.`id`, u.`name`, u.`email`
                 FROM `group_members` gm
                 JOIN `users` u ON gm.`student_id` = u.`id`
                 WHERE gm.`group_id` = ? AND gm.`is_active` = 1 AND u.`id` != ?",
                [$groupId, (int)$sender['id']]
            );

            $notifTitle = "New Group Chat Message ({$groupCode})";
            $notifBody = "{$senderName} ({$senderUsername}): {$snippet}";
            $chatUrl = $baseUrl . '/student/group/chat';

            foreach ($recipients as $recip) {
                $uid = (int)$recip['id'];

                // 1. In-app notification
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, 'group_chat_message', ?, ?, ?, UTC_TIMESTAMP())",
                    [$uid, $notifTitle, $notifBody, $conversationId]
                );
            }

            // 2. Phase 5: Complete Group Chat Email Notification System (New Message & Reply with Deduplication)
            try {
                ChatNotificationService::notifyGroupChatMessage(
                    $conversationId,
                    $messageId,
                    $sender,
                    $attachmentCount,
                    $replyToId,
                    $bodySnippet
                );
            } catch (\Throwable $chatErr) {
                \App\Core\Logger::error("[Chat Group Notification Error] " . $chatErr->getMessage());
            }
        } elseif ($conv['type'] === 'leader_supervisor') {
            $isSenderLeader = ((int)$sender['id'] === (int)$conv['leader_student_id']);
            $recipientId = $isSenderLeader ? self::resolveEffectiveSupervisorId($conv) : (int)$conv['leader_student_id'];

            $recip = Database::fetchOne("SELECT `id`, `name`, `email` FROM `users` WHERE `id` = ?", [$recipientId]);
            if ($recip) {
                $uid = (int)$recip['id'];
                $notifTitle = $isSenderLeader
                    ? "New message from Group Leader ({$groupCode})"
                    : "New message from Supervisor ({$groupCode})";
                $notifBody = "{$senderName} ({$senderUsername}): {$snippet}";

                // 1. In-app notification
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`, `created_at`)
                     VALUES (?, 'supervisor_communication', ?, ?, ?, UTC_TIMESTAMP())",
                    [$uid, $notifTitle, $notifBody, $conversationId]
                );
            }

            // 2. Phase 5: Complete Leader <-> Supervisor Email Notification System (Deduplicated, Live Leader Scoped)
            try {
                ChatNotificationService::notifyLeaderSupervisorMessage(
                    $conversationId,
                    $messageId,
                    $sender,
                    $attachmentCount
                );
            } catch (\Throwable $supErr) {
                \App\Core\Logger::error("[Chat Supervisor Notification Error] " . $supErr->getMessage());
            }
        }

        // Bounded queue processing: immediately attempt delivery of pending outbox notifications
        try {
            EmailQueueService::pumpQueue(2, 2);
        } catch (\Throwable $pumpErr) {
            // Non-blocking; retained in outbox for background worker or web cron
        }
    }

    /**
     * Update user's last-read message ID in a conversation and record granular read receipts.
     */
    public static function markConversationRead(int $conversationId, int $userId, ?int $lastMessageId = null): void
    {
        if ($lastMessageId === null || $lastMessageId <= 0) {
            $lastMessageId = (int)Database::fetchColumn(
                "SELECT COALESCE(MAX(`id`), 0) FROM `chat_messages` WHERE `conversation_id` = ?",
                [$conversationId]
            );
        }

        if ($lastMessageId <= 0) {
            return;
        }

        // Reading implies messages were delivered to the user's browser
        self::markMessagesDelivered($conversationId, $userId, $lastMessageId);

        try {
            Database::execute(
                "INSERT INTO `chat_read_states` (`conversation_id`, `user_id`, `last_read_message_id`, `last_read_at`)
                 VALUES (?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE 
                    `last_read_message_id` = GREATEST(`last_read_message_id`, VALUES(`last_read_message_id`)),
                    `last_read_at` = UTC_TIMESTAMP()",
                [$conversationId, $userId, $lastMessageId]
            );

            // Record read receipts for all incoming messages up to lastMessageId
            Database::execute(
                "INSERT INTO `chat_message_receipts` (`message_id`, `user_id`, `delivered_at`, `read_at`)
                 SELECT cm.`id`, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP()
                 FROM `chat_messages` cm
                 WHERE cm.`conversation_id` = ? AND cm.`id` <= ? AND cm.`sender_user_id` != ?
                 ON DUPLICATE KEY UPDATE 
                    `read_at` = COALESCE(`read_at`, VALUES(`read_at`)),
                    `delivered_at` = COALESCE(`delivered_at`, VALUES(`delivered_at`))",
                [$userId, $conversationId, $lastMessageId, $userId]
            );
        } catch (\Throwable $e) {
            // Receipt errors handled gracefully without blocking flow
        }
    }

    /**
     * Record delivery of messages to recipient browser (Double Grey Tick).
     */
    public static function markMessagesDelivered(int $conversationId, int $userId, int $lastMessageId): void
    {
        if ($lastMessageId <= 0) {
            return;
        }

        try {
            Database::execute(
                "INSERT INTO `chat_delivery_states` (`conversation_id`, `user_id`, `last_delivered_message_id`, `last_delivered_at`)
                 VALUES (?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE 
                    `last_delivered_message_id` = GREATEST(`last_delivered_message_id`, VALUES(`last_delivered_message_id`)),
                    `last_delivered_at` = UTC_TIMESTAMP()",
                [$conversationId, $userId, $lastMessageId]
            );

            Database::execute(
                "INSERT INTO `chat_message_receipts` (`message_id`, `user_id`, `delivered_at`)
                 SELECT cm.`id`, ?, UTC_TIMESTAMP()
                 FROM `chat_messages` cm
                 WHERE cm.`conversation_id` = ? AND cm.`id` <= ? AND cm.`sender_user_id` != ?
                 ON DUPLICATE KEY UPDATE `delivered_at` = COALESCE(`delivered_at`, VALUES(`delivered_at`))",
                [$userId, $conversationId, $lastMessageId, $userId]
            );
        } catch (\Throwable $e) {
            // Receipt errors handled gracefully
        }
    }

    /**
     * Get WhatsApp-style Message Info (Detailed per-member delivered and read timestamps).
     */
    public static function getMessageInfo(int $messageId, int $userId): array
    {
        $msg = Database::fetchOne(
            "SELECT cm.*, u.`name` AS `sender_name`, u.`role` AS `sender_role`
             FROM `chat_messages` cm
             JOIN `users` u ON cm.`sender_user_id` = u.`id`
             WHERE cm.`id` = ?",
            [$messageId]
        );

        if (!$msg) {
            throw new RuntimeException('Message not found.');
        }

        $conversationId = (int)$msg['conversation_id'];
        $auth = self::canAccessConversation($userId, $conversationId);
        if (!$auth['allowed']) {
            throw new RuntimeException('Forbidden: You do not have access to this conversation.');
        }

        $conv = $auth['conversation'];
        $tz = new DateTimeZone(self::TIMEZONE);
        $sentDate = new DateTime($msg['created_at'], new DateTimeZone('UTC'));
        $sentDate->setTimezone($tz);

        $formatTs = function(?string $dt) use ($tz): ?string {
            if (!$dt) return null;
            $d = new DateTime($dt, new DateTimeZone('UTC'));
            $d->setTimezone($tz);
            return $d->format('M d, Y \a\t h:i A');
        };

        $recipients = [];

        if ($conv['type'] === 'group_chat') {
            $groupId = (int)$conv['group_id'];
            $members = Database::fetchAll(
                "SELECT u.`id`, u.`name`, u.`email`, u.`role`, sp.`roll_no`,
                        (fg.`leader_student_id` = u.`id`) AS `is_leader`
                 FROM `group_members` gm
                 JOIN `users` u ON gm.`student_id` = u.`id`
                 JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
                 LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                 WHERE gm.`group_id` = ? AND gm.`is_active` = 1 AND u.`id` != ?
                 ORDER BY u.`name` ASC",
                [$groupId, (int)$msg['sender_user_id']]
            );

            foreach ($members as $m) {
                $uid = (int)$m['id'];
                $receipt = Database::fetchOne(
                    "SELECT `delivered_at`, `read_at` FROM `chat_message_receipts` WHERE `message_id` = ? AND `user_id` = ?",
                    [$messageId, $uid]
                );

                $deliveredAt = $receipt['delivered_at'] ?? null;
                $readAt = $receipt['read_at'] ?? null;

                if (!$readAt) {
                    $readState = Database::fetchOne(
                        "SELECT `last_read_message_id`, `last_read_at` FROM `chat_read_states` WHERE `conversation_id` = ? AND `user_id` = ?",
                        [$conversationId, $uid]
                    );
                    if ($readState && (int)$readState['last_read_message_id'] >= $messageId) {
                        $readAt = $readState['last_read_at'];
                    }
                }

                if (!$deliveredAt) {
                    $delivState = Database::fetchOne(
                        "SELECT `last_delivered_message_id`, `last_delivered_at` FROM `chat_delivery_states` WHERE `conversation_id` = ? AND `user_id` = ?",
                        [$conversationId, $uid]
                    );
                    if ($delivState && (int)$delivState['last_delivered_message_id'] >= $messageId) {
                        $deliveredAt = $delivState['last_delivered_at'];
                    } elseif ($readAt) {
                        $deliveredAt = $readAt;
                    }
                }

                $recipients[] = [
                    'user_id' => $uid,
                    'name' => $m['name'],
                    'roll_no' => $m['roll_no'] ?? null,
                    'role_label' => !empty($m['is_leader']) ? 'Group Leader' : 'Member',
                    'delivered' => !empty($deliveredAt),
                    'delivered_at' => $formatTs($deliveredAt),
                    'read' => !empty($readAt),
                    'read_at' => $formatTs($readAt),
                ];
            }
        } elseif ($conv['type'] === 'leader_supervisor') {
            $isSenderLeader = ((int)$msg['sender_user_id'] === (int)$conv['leader_student_id']);
            $otherUserId = $isSenderLeader
                ? self::resolveEffectiveSupervisorId($conv)
                : (int)$conv['leader_student_id'];

            $otherUser = Database::fetchOne(
                "SELECT u.`id`, u.`name`, u.`email`, u.`role`, sp.`roll_no`
                 FROM `users` u
                 LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                 WHERE u.`id` = ?",
                [$otherUserId]
            );

            if ($otherUser) {
                $uid = (int)$otherUser['id'];
                $receipt = Database::fetchOne(
                    "SELECT `delivered_at`, `read_at` FROM `chat_message_receipts` WHERE `message_id` = ? AND `user_id` = ?",
                    [$messageId, $uid]
                );

                $deliveredAt = $receipt['delivered_at'] ?? null;
                $readAt = $receipt['read_at'] ?? null;

                if (!$readAt) {
                    $readState = Database::fetchOne(
                        "SELECT `last_read_message_id`, `last_read_at` FROM `chat_read_states` WHERE `conversation_id` = ? AND `user_id` = ?",
                        [$conversationId, $uid]
                    );
                    if ($readState && (int)$readState['last_read_message_id'] >= $messageId) {
                        $readAt = $readState['last_read_at'];
                    }
                }

                if (!$deliveredAt) {
                    $delivState = Database::fetchOne(
                        "SELECT `last_delivered_message_id`, `last_delivered_at` FROM `chat_delivery_states` WHERE `conversation_id` = ? AND `user_id` = ?",
                        [$conversationId, $uid]
                    );
                    if ($delivState && (int)$delivState['last_delivered_message_id'] >= $messageId) {
                        $deliveredAt = $delivState['last_delivered_at'];
                    } elseif ($readAt) {
                        $deliveredAt = $readAt;
                    }
                }

                $recipients[] = [
                    'user_id' => $uid,
                    'name' => $otherUser['name'],
                    'roll_no' => $otherUser['roll_no'] ?? null,
                    'role_label' => ($otherUser['role'] === 'supervisor') ? 'Primary Supervisor' : 'Group Leader',
                    'delivered' => !empty($deliveredAt),
                    'delivered_at' => $formatTs($deliveredAt),
                    'read' => !empty($readAt),
                    'read_at' => $formatTs($readAt),
                ];
            }
        }

        return [
            'message_id' => $messageId,
            'body' => $msg['body'],
            'sent_at' => $sentDate->format('M d, Y \a\t h:i A'),
            'conversation_type' => $conv['type'],
            'recipients' => $recipients,
        ];
    }

    /**
     * Compute unread message count for a user in a specific conversation.
     */
    public static function getUnreadCount(int $conversationId, int $userId): int
    {
        $lastReadId = (int)Database::fetchColumn(
            "SELECT `last_read_message_id` FROM `chat_read_states` WHERE `conversation_id` = ? AND `user_id` = ?",
            [$conversationId, $userId]
        );

        return (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `chat_messages`
             WHERE `conversation_id` = ? AND `id` > ? AND `sender_user_id` != ?",
            [$conversationId, $lastReadId, $userId]
        );
    }

    /**
     * Compute total unread counts for navbar and dashboard indicators.
     */
    public static function getUserUnreadCounts(int $userId, string $role): array
    {
        if ($role === 'student') {
            $group = self::resolveStudentGroup($userId);
            if (!$group) {
                return ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];
            }

            $gid = (int)$group['id'];
            $activeCount = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$gid]
            );
            $isSolo = ($activeCount <= 1);

            $groupUnread = 0;
            if (!$isSolo) {
                $groupConv = self::getOrCreateConversation($gid, 'group_chat');
                $groupUnread = self::getUnreadCount((int)$groupConv['id'], $userId);
            }

            $supUnread = 0;
            if (!empty($group['is_leader']) || $isSolo) {
                $supConv = self::getOrCreateConversation($gid, 'leader_supervisor', 0);
                $supUnread += self::getUnreadCount((int)$supConv['id'], $userId);
                $classIdForCo = (int)($group['class_id'] ?? 0);
                $primaryIdForCo = (int)($group['supervisor_id'] ?? ($group['primary_supervisor_id'] ?? 0));
                if ($classIdForCo > 0) {
                    $coIds = Database::fetchAll(
                        "SELECT cs.`supervisor_id`
                         FROM `class_supervisors` cs
                         JOIN `users` u ON cs.`supervisor_id` = u.`id`
                         WHERE cs.`class_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active'
                           AND u.`role` = 'supervisor' AND u.`status` = 'active' AND u.`id` != ?",
                        [$classIdForCo, $primaryIdForCo]
                    );
                    foreach ($coIds as $ci) {
                        $coSupId = (int)$ci['supervisor_id'];
                        if (!self::isCoSupervisorPrivateChatAllowed($coSupId, $classIdForCo, $primaryIdForCo)) {
                            continue;
                        }
                        $coConv = self::getOrCreateConversation($gid, 'leader_supervisor', $coSupId);
                        $supUnread += self::getUnreadCount((int)$coConv['id'], $userId);
                    }
                }
            }

            return [
                'group_chat' => $groupUnread,
                'supervisor_messages' => $supUnread,
                'total' => $groupUnread + $supUnread,
            ];
        }

        if ($role === 'supervisor') {
            $convs = self::getSupervisorConversations($userId);
            $total = 0;
            foreach ($convs as $c) {
                $total += (int)$c['unread_count'];
            }
            return [
                'supervisor_messages' => $total,
                'total' => $total,
            ];
        }

        return ['total' => 0];
    }

    /**
     * Retrieve authorized chat attachment file stream for download or inline preview.
     */
    public static function getAttachmentFileStream(int $attachmentId, int $userId): array
    {
        $att = Database::fetchOne(
            "SELECT ca.*, sf.`disk_key`, cm.`conversation_id`
             FROM `chat_attachments` ca
             JOIN `stored_files` sf ON ca.`stored_file_id` = sf.`id`
             JOIN `chat_messages` cm ON ca.`message_id` = cm.`id`
             WHERE ca.`id` = ?",
            [$attachmentId]
        );

        if (!$att) {
            throw new RuntimeException('Chat attachment not found.');
        }

        // Check if requesting user has access to the conversation
        $auth = self::canAccessConversation($userId, (int)$att['conversation_id']);
        if (!$auth['allowed']) {
            throw new RuntimeException($auth['message'] ?? 'Forbidden: You are not authorized to access this attachment.');
        }

        $filePath = self::getAttachmentStorageDir() . '/' . $att['disk_key'];
        if (!file_exists($filePath)) {
            throw new RuntimeException('Physical attachment file missing from storage.');
        }

        return [
            'file_path' => $filePath,
            'download_filename' => $att['original_name'],
            'mime_type' => $att['mime_type'],
            'size_bytes' => (int)$att['size_bytes'],
        ];
    }
}
