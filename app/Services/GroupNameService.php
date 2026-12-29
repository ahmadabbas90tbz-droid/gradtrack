<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;

class GroupNameService
{
    /**
     * Group Leader submits a request to rename their FYP Group.
     * Enforces:
     * - Requester is active Group Leader of the group.
     * - Group is active/eligible (not completed or archived).
     * - Requested name is valid, trimmed, distinct from current name, and <= 255 chars.
     * - Reason is non-empty and meaningful.
     * - No duplicate pending request exists for the same group.
     */
    public static function requestRename(int $groupId, int $studentId, string $requestedName, string $reason): array
    {
        $requestedName = trim($requestedName);
        $reason = trim($reason);

        // 1. Validate inputs
        if (empty($requestedName)) {
            return ['success' => false, 'message' => 'Requested new group name cannot be empty.'];
        }

        if (mb_strlen($requestedName) > 255) {
            return ['success' => false, 'message' => 'Group name cannot exceed 255 characters.'];
        }

        if (mb_strlen($requestedName) < 2) {
            return ['success' => false, 'message' => 'Group name must be at least 2 characters long.'];
        }

        if (empty($reason) || mb_strlen($reason) < 5) {
            return ['success' => false, 'message' => 'Please provide a meaningful reason for the name change request (at least 5 characters).'];
        }

        // 2. Fetch group details and authorize Group Leader
        $group = Database::fetchOne(
            "SELECT fg.`id`, fg.`title`, fg.`group_code`, fg.`status`, fg.`leader_student_id`,
                    fg.`supervisor_id`, fg.`class_id`, fc.`name` AS `class_name`, fc.`class_code`,
                    fc.`primary_supervisor_id`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            return ['success' => false, 'message' => 'FYP Group not found.'];
        }

        if ((int)$group['leader_student_id'] !== $studentId) {
            return ['success' => false, 'message' => 'Unauthorized: Only the designated Group Leader can submit a rename request.'];
        }

        // Verify active membership of leader
        $isMember = Database::fetchOne(
            "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
            [$groupId, $studentId]
        );
        if (!$isMember) {
            return ['success' => false, 'message' => 'Unauthorized: You are not an active member of this group.'];
        }

        // Check suspension
        if (SuspensionService::isUserSuspended($studentId)) {
            return ['success' => false, 'message' => 'Your account is currently suspended. You cannot submit rename requests.'];
        }

        // 3. Completed/Archived group gating
        if (in_array($group['status'], ['completed', 'archived'], true)) {
            return ['success' => false, 'message' => 'This FYP group is completed or archived. Rename requests cannot be submitted for finalized academic projects.'];
        }

        // Check if new name matches current name
        $currentName = (string)($group['title'] ?? '');
        if (mb_strtolower($currentName) === mb_strtolower($requestedName)) {
            return ['success' => false, 'message' => 'The requested name is identical to the current group name. Please enter a different name.'];
        }

        // 4. Duplicate pending request prevention
        $existingPending = Database::fetchOne(
            "SELECT `id`, `requested_name`, `requested_at` 
             FROM `group_rename_requests` 
             WHERE `group_id` = ? AND `status` = 'pending'",
            [$groupId]
        );
        if ($existingPending) {
            return [
                'success' => false,
                'message' => "A rename request for '{$existingPending['requested_name']}' is already pending Primary Supervisor review. Please wait for a decision before submitting another."
            ];
        }

        // 5. Insert rename request
        Database::beginTransaction();
        try {
            Database::execute(
                "INSERT INTO `group_rename_requests` 
                 (`group_id`, `requested_by`, `old_name`, `requested_name`, `reason`, `status`, `requested_at`)
                 VALUES (?, ?, ?, ?, ?, 'pending', UTC_TIMESTAMP())",
                [$groupId, $studentId, $currentName, $requestedName, $reason]
            );
            $requestId = (int)Database::lastInsertId();

            // Resolve Primary Supervisor to notify
            $primarySupervisorId = (int)($group['primary_supervisor_id'] ?: $group['supervisor_id']);
            $leaderUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$studentId]);
            $leaderName = $leaderUser['name'] ?? 'Group Leader';

            if ($primarySupervisorId > 0) {
                // In-app notification to Primary Supervisor
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_rename_requested', 'Group Name Change Request', ?)",
                    [
                        $primarySupervisorId,
                        "Group Leader {$leaderName} of '{$currentName}' ({$group['group_code']}) requested to rename the group to '{$requestedName}'. Reason: {$reason}"
                    ]
                );

                // Enqueue email notification
                $supervisor = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$primarySupervisorId]);
                if ($supervisor && !empty($supervisor['email'])) {
                    $appUrl = rtrim(Config::get('app.url'), '/');
                    $reviewLink = "{$appUrl}/supervisor/group-changes?tab=rename";

                    $subject = "GradTrack — Group Name Change Request from {$currentName}";
                    $bodyHtml = "
                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                            <h2 style='color: #0284c7; margin-bottom: 15px;'>Group Name Change Request</h2>
                            <p>Hello <strong>" . htmlspecialchars($supervisor['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                            <p>Group Leader <strong>" . htmlspecialchars($leaderName, ENT_QUOTES, 'UTF-8') . "</strong> has submitted a request to rename their FYP Group in class <strong>" . htmlspecialchars($group['class_name'], ENT_QUOTES, 'UTF-8') . "</strong>.</p>
                            <div style='background-color: #f8fafc; border-left: 4px solid #0284c7; padding: 12px 16px; margin: 15px 0;'>
                                <p style='margin: 0;'><strong>Current Group Name:</strong> " . htmlspecialchars($currentName, ENT_QUOTES, 'UTF-8') . " (<code>" . htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8') . "</code>)</p>
                                <p style='margin: 8px 0 0;'><strong>Requested New Name:</strong> <span style='color: #0284c7; font-weight: bold;'>" . htmlspecialchars($requestedName, ENT_QUOTES, 'UTF-8') . "</span></p>
                                <p style='margin: 8px 0 0;'><strong>Justification / Reason:</strong> " . nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')) . "</p>
                            </div>
                            <p style='text-align: center; margin: 25px 0;'>
                                <a href='" . htmlspecialchars($reviewLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #0284c7; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Review Rename Request</a>
                            </p>
                            <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                            <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                        </div>
                    ";
                    $bodyPlain = "Hello {$supervisor['name']},\n\nGroup Leader {$leaderName} of '{$currentName}' ({$group['group_code']}) requested to rename the group to '{$requestedName}'.\nReason: {$reason}\n\nReview at: {$reviewLink}";

                    EmailQueueService::enqueue(
                        'group_rename_requested',
                        $primarySupervisorId,
                        $supervisor['email'],
                        $subject,
                        $bodyHtml,
                        $bodyPlain,
                        "grp_rename_req_{$requestId}_submitted"
                    );
                }
            }

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'GROUP_RENAME_REQUESTED', 'group_rename_requests', ?, ?, ?)",
                [
                    $studentId,
                    $requestId,
                    json_encode([
                        'group_id' => $groupId,
                        'old_name' => $currentName,
                        'requested_name' => $requestedName,
                        'reason' => $reason
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'request_id' => $requestId,
                'message' => "Your group name change request to '{$requestedName}' has been submitted to your Primary Supervisor for review."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[GroupNameService Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to submit group rename request: ' . $e->getMessage()];
        }
    }

    /**
     * Primary Supervisor reviews (approves or rejects) a group rename request.
     * Enforces:
     * - Supervisor is assigned Primary Supervisor over the group's class.
     * - Group is active (not completed/archived).
     * - Rejection REQUIRES mandatory written feedback.
     * - Atomic row-locking (FOR UPDATE) prevents concurrent rename overwrites.
     * - Records permanent history in group_rename_history.
     * - Notifies Group Leader via in-app and email.
     */
    public static function reviewRenameRequest(int $requestId, int $supervisorId, string $decision, ?string $feedback = null): array
    {
        $decision = strtolower(trim($decision));
        $feedback = trim((string)$feedback);

        if (!in_array($decision, ['approved', 'rejected'], true)) {
            return ['success' => false, 'message' => 'Invalid review decision. Must be approved or rejected.'];
        }

        // Rejection requires mandatory feedback
        if ($decision === 'rejected') {
            if (empty($feedback) || mb_strlen($feedback) < 5) {
                return ['success' => false, 'message' => 'Mandatory written feedback explaining the rejection reason is required (minimum 5 characters).'];
            }
        }

        Database::beginTransaction();

        try {
            // Fetch request and group details
            $request = Database::fetchOne(
                "SELECT grr.*, fg.`title` AS `current_group_title`, fg.`group_code`, fg.`status` AS `group_status`,
                        fg.`class_id`, fg.`supervisor_id` AS `group_supervisor_id`, fg.`leader_student_id`,
                        fc.`name` AS `class_name`, fc.`primary_supervisor_id`
                 FROM `group_rename_requests` grr
                 JOIN `fyp_groups` fg ON grr.`group_id` = fg.`id`
                 JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                 WHERE grr.`id` = ?",
                [$requestId]
            );

            if (!$request) {
                Database::rollBack();
                return ['success' => false, 'message' => 'Group rename request not found.'];
            }

            if ($request['status'] !== 'pending') {
                Database::rollBack();
                return ['success' => false, 'message' => "This rename request has already been processed with status '{$request['status']}'."];
            }

            // Verify Supervisor authorization
            $isAuthorized = (
                (int)$request['primary_supervisor_id'] === $supervisorId ||
                (int)$request['group_supervisor_id'] === $supervisorId ||
                ClassService::isSupervisorOfClass((int)$request['class_id'], $supervisorId)
            );

            if (!$isAuthorized) {
                Database::rollBack();
                return ['success' => false, 'message' => 'Unauthorized: You are not authorized to review rename requests for this FYP group.'];
            }

            // Gating: Completed groups cannot be renamed or approved by Supervisor
            if (in_array($request['group_status'], ['completed', 'archived'], true)) {
                Database::rollBack();
                return ['success' => false, 'message' => 'This group is marked as completed. Completed groups can only be renamed directly by an Administrator.'];
            }

            $groupId = (int)$request['group_id'];
            $leaderId = (int)$request['leader_student_id'];
            $supervisorUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$supervisorId]);
            $supervisorName = $supervisorUser['name'] ?? 'Primary Supervisor';
            $now = gmdate('Y-m-d H:i:s');

            if ($decision === 'approved') {
                // Lock group row for concurrent safety
                $lockedGroup = Database::fetchOne(
                    "SELECT `id`, `title`, `status` FROM `fyp_groups` WHERE `id` = ? FOR UPDATE",
                    [$groupId]
                );

                if (!$lockedGroup) {
                    Database::rollBack();
                    return ['success' => false, 'message' => 'FYP Group could not be locked.'];
                }

                if (in_array($lockedGroup['status'], ['completed', 'archived'], true)) {
                    Database::rollBack();
                    return ['success' => false, 'message' => 'Group status changed to completed. Cannot approve rename.'];
                }

                $previousName = $lockedGroup['title'] ?? $request['old_name'];
                $newName = $request['requested_name'];

                // Update official group name
                Database::execute(
                    "UPDATE `fyp_groups` SET `title` = ? WHERE `id` = ?",
                    [$newName, $groupId]
                );

                // Update request status
                Database::execute(
                    "UPDATE `group_rename_requests` 
                     SET `status` = 'approved', `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `reviewer_feedback` = ?
                     WHERE `id` = ?",
                    [$supervisorId, $feedback ?: 'Approved by Primary Supervisor', $requestId]
                );

                // Insert into permanent rename history
                Database::execute(
                    "INSERT INTO `group_rename_history` 
                     (`group_id`, `old_name`, `new_name`, `changed_by`, `changed_by_role`, `reason`, `related_request_id`, `created_at`)
                     VALUES (?, ?, ?, ?, 'supervisor', ?, ?, UTC_TIMESTAMP())",
                    [$groupId, $previousName, $newName, $supervisorId, "Approved Group Leader request: {$request['reason']}", $requestId]
                );

                // In-app notification to Group Leader
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_rename_approved', 'Group Name Change Approved', ?)",
                    [
                        $leaderId,
                        "Your request to rename the FYP group from '{$previousName}' to '{$newName}' has been approved by your Supervisor {$supervisorName}."
                    ]
                );

                // Enqueue email notification to Group Leader
                $leaderUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$leaderId]);
                if ($leaderUser && !empty($leaderUser['email'])) {
                    $appUrl = rtrim(Config::get('app.url'), '/');
                    $groupLink = "{$appUrl}/student/dashboard";

                    $subject = "GradTrack — FYP Group Name Approved: {$newName}";
                    $bodyHtml = "
                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                            <h2 style='color: #16a34a; margin-bottom: 15px;'>Group Name Change Approved</h2>
                            <p>Hello <strong>" . htmlspecialchars($leaderUser['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                            <p>Your request to rename your FYP group has been <strong>approved</strong> by your Primary Supervisor <strong>" . htmlspecialchars($supervisorName, ENT_QUOTES, 'UTF-8') . "</strong>.</p>
                            <div style='background-color: #f0fdf4; border-left: 4px solid #16a34a; padding: 12px 16px; margin: 15px 0;'>
                                <p style='margin: 0;'><strong>Previous Group Name:</strong> " . htmlspecialchars($previousName, ENT_QUOTES, 'UTF-8') . "</p>
                                <p style='margin: 8px 0 0;'><strong>Approved Official Name:</strong> <span style='color: #16a34a; font-weight: bold;'>" . htmlspecialchars($newName, ENT_QUOTES, 'UTF-8') . "</span></p>
                                <p style='margin: 8px 0 0;'><strong>Approved By:</strong> " . htmlspecialchars($supervisorName, ENT_QUOTES, 'UTF-8') . "</p>
                                <p style='margin: 8px 0 0;'><strong>Approval Timestamp:</strong> " . date('Y-m-d H:i:s') . " UTC</p>
                            </div>
                            <p style='text-align: center; margin: 25px 0;'>
                                <a href='" . htmlspecialchars($groupLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #16a34a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>View Group Details</a>
                            </p>
                            <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                            <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                        </div>
                    ";
                    $bodyPlain = "Hello {$leaderUser['name']},\n\nYour request to rename your FYP group from '{$previousName}' to '{$newName}' has been approved by {$supervisorName}.\n\nView at: {$groupLink}";

                    EmailQueueService::enqueue(
                        'group_rename_approved',
                        $leaderId,
                        $leaderUser['email'],
                        $subject,
                        $bodyHtml,
                        $bodyPlain,
                        "grp_rename_req_{$requestId}_approved"
                    );
                }

                // Audit Log
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'GROUP_RENAME_APPROVED', 'fyp_groups', ?, ?, ?)",
                    [
                        $supervisorId,
                        $groupId,
                        json_encode([
                            'request_id' => $requestId,
                            'old_name' => $previousName,
                            'new_name' => $newName,
                            'feedback' => $feedback
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );

                Database::commit();

                return [
                    'success' => true,
                    'message' => "Group rename request approved successfully. The official group name has been updated to '{$newName}'."
                ];

            } else {
                // Decision: REJECTED
                Database::execute(
                    "UPDATE `group_rename_requests` 
                     SET `status` = 'rejected', `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `reviewer_feedback` = ?
                     WHERE `id` = ?",
                    [$supervisorId, $feedback, $requestId]
                );

                // In-app notification to Group Leader with feedback
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_rename_rejected', 'Group Name Change Request Rejected', ?)",
                    [
                        $leaderId,
                        "Your request to rename the FYP group to '{$request['requested_name']}' was rejected by Supervisor {$supervisorName}. Feedback: {$feedback}"
                    ]
                );

                // Enqueue email notification to Group Leader
                $leaderUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$leaderId]);
                if ($leaderUser && !empty($leaderUser['email'])) {
                    $appUrl = rtrim(Config::get('app.url'), '/');
                    $groupLink = "{$appUrl}/student/dashboard";

                    $subject = "GradTrack — Group Name Change Request Feedback";
                    $bodyHtml = "
                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                            <h2 style='color: #dc2626; margin-bottom: 15px;'>Group Name Change Rejected</h2>
                            <p>Hello <strong>" . htmlspecialchars($leaderUser['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                            <p>Your request to rename your FYP group to <strong>" . htmlspecialchars($request['requested_name'], ENT_QUOTES, 'UTF-8') . "</strong> has been rejected by Supervisor <strong>" . htmlspecialchars($supervisorName, ENT_QUOTES, 'UTF-8') . "</strong>.</p>
                            <div style='background-color: #fef2f2; border-left: 4px solid #dc2626; padding: 12px 16px; margin: 15px 0;'>
                                <p style='margin: 0;'><strong>Requested Name:</strong> " . htmlspecialchars($request['requested_name'], ENT_QUOTES, 'UTF-8') . "</p>
                                <p style='margin: 8px 0 0;'><strong>Supervisor Feedback:</strong> " . nl2br(htmlspecialchars($feedback, ENT_QUOTES, 'UTF-8')) . "</p>
                            </div>
                            <p>You may submit a revised rename request addressing the supervisor's feedback from your Group Details page.</p>
                            <p style='text-align: center; margin: 25px 0;'>
                                <a href='" . htmlspecialchars($groupLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #dc2626; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Go to Group Dashboard</a>
                            </p>
                            <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                            <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                        </div>
                    ";
                    $bodyPlain = "Hello {$leaderUser['name']},\n\nYour request to rename your group to '{$request['requested_name']}' was rejected by {$supervisorName}.\nFeedback: {$feedback}\n\nYou can review and submit a revised request at: {$groupLink}";

                    EmailQueueService::enqueue(
                        'group_rename_rejected',
                        $leaderId,
                        $leaderUser['email'],
                        $subject,
                        $bodyHtml,
                        $bodyPlain,
                        "grp_rename_req_{$requestId}_rejected"
                    );
                }

                // Audit log
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'GROUP_RENAME_REJECTED', 'group_rename_requests', ?, ?, ?)",
                    [
                        $supervisorId,
                        $requestId,
                        json_encode([
                            'requested_name' => $request['requested_name'],
                            'feedback' => $feedback
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );

                Database::commit();

                return [
                    'success' => true,
                    'message' => "Group rename request has been rejected with feedback provided to the Group Leader."
                ];
            }

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[GroupNameService Review Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to process rename review: ' . $e->getMessage()];
        }
    }

    /**
     * Primary Supervisor directly renames an active FYP Group.
     * Enforces:
     * - Supervisor is assigned Primary Supervisor over the group's class.
     * - Group must NOT be completed (completed is Admin-only).
     * - Reason is mandatory and non-empty.
     * - Supersedes any existing pending rename request for this group.
     * - Inserts permanent rename history record.
     * - Notifies Group Leader.
     */
    public static function supervisorDirectRename(int $groupId, int $supervisorId, string $newName, string $reason): array
    {
        $newName = trim($newName);
        $reason = trim($reason);

        if (empty($newName) || mb_strlen($newName) > 255) {
            return ['success' => false, 'message' => 'New group name is required and must not exceed 255 characters.'];
        }

        if (empty($reason) || mb_strlen($reason) < 5) {
            return ['success' => false, 'message' => 'A mandatory reason for changing the group name must be provided (at least 5 characters).'];
        }

        Database::beginTransaction();

        try {
            $group = Database::fetchOne(
                "SELECT fg.`id`, fg.`title`, fg.`group_code`, fg.`status`, fg.`class_id`, fg.`supervisor_id`,
                        fg.`leader_student_id`, fc.`primary_supervisor_id`
                 FROM `fyp_groups` fg
                 JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                 WHERE fg.`id` = ? FOR UPDATE",
                [$groupId]
            );

            if (!$group) {
                Database::rollBack();
                return ['success' => false, 'message' => 'FYP Group not found.'];
            }

            // Verify supervisor authorization
            $isAuthorized = (
                (int)$group['primary_supervisor_id'] === $supervisorId ||
                (int)$group['supervisor_id'] === $supervisorId ||
                ClassService::isSupervisorOfClass((int)$group['class_id'], $supervisorId)
            );

            if (!$isAuthorized) {
                Database::rollBack();
                return ['success' => false, 'message' => 'Unauthorized: Only an assigned Primary Supervisor can rename this group.'];
            }

            // Completed groups restriction
            if (in_array($group['status'], ['completed', 'archived'], true)) {
                Database::rollBack();
                return ['success' => false, 'message' => 'Primary Supervisors cannot rename completed or archived groups. Completed group renaming is strictly restricted to Administrators.'];
            }

            $oldName = (string)($group['title'] ?? '');
            if (mb_strtolower($oldName) === mb_strtolower($newName)) {
                Database::rollBack();
                return ['success' => false, 'message' => 'The new group name is identical to the current group name.'];
            }

            // Update official group name
            Database::execute(
                "UPDATE `fyp_groups` SET `title` = ? WHERE `id` = ?",
                [$newName, $groupId]
            );

            // Supersede any pending rename requests for this group
            Database::execute(
                "UPDATE `group_rename_requests` 
                 SET `status` = 'superseded', `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(),
                     `reviewer_feedback` = 'Superseded by Supervisor direct rename'
                 WHERE `group_id` = ? AND `status` = 'pending'",
                [$supervisorId, $groupId]
            );

            // Insert into permanent rename history
            Database::execute(
                "INSERT INTO `group_rename_history` 
                 (`group_id`, `old_name`, `new_name`, `changed_by`, `changed_by_role`, `reason`, `related_request_id`, `created_at`)
                 VALUES (?, ?, ?, ?, 'supervisor', ?, NULL, UTC_TIMESTAMP())",
                [$groupId, $oldName, $newName, $supervisorId, $reason]
            );

            $supervisorUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$supervisorId]);
            $supervisorName = $supervisorUser['name'] ?? 'Primary Supervisor';
            $leaderId = (int)$group['leader_student_id'];

            // In-app notification to Group Leader
            if ($leaderId > 0) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_renamed_by_supervisor', 'FYP Group Renamed', ?)",
                    [
                        $leaderId,
                        "Your FYP group '{$oldName}' was renamed to '{$newName}' by your Supervisor {$supervisorName}. Reason: {$reason}"
                    ]
                );

                // Enqueue email
                $leaderUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$leaderId]);
                if ($leaderUser && !empty($leaderUser['email'])) {
                    $appUrl = rtrim(Config::get('app.url'), '/');
                    $subject = "GradTrack — FYP Group Renamed to {$newName}";
                    $bodyHtml = "
                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                            <h2 style='color: #0284c7; margin-bottom: 15px;'>FYP Group Renamed</h2>
                            <p>Hello <strong>" . htmlspecialchars($leaderUser['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                            <p>Your Primary Supervisor <strong>" . htmlspecialchars($supervisorName, ENT_QUOTES, 'UTF-8') . "</strong> has directly updated your FYP Group name.</p>
                            <div style='background-color: #f8fafc; border-left: 4px solid #0284c7; padding: 12px 16px; margin: 15px 0;'>
                                <p style='margin: 0;'><strong>Previous Group Name:</strong> " . htmlspecialchars($oldName, ENT_QUOTES, 'UTF-8') . "</p>
                                <p style='margin: 8px 0 0;'><strong>New Group Name:</strong> <span style='color: #0284c7; font-weight: bold;'>" . htmlspecialchars($newName, ENT_QUOTES, 'UTF-8') . "</span></p>
                                <p style='margin: 8px 0 0;'><strong>Reason for Change:</strong> " . nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')) . "</p>
                            </div>
                            <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                        </div>
                    ";
                    $bodyPlain = "Hello {$leaderUser['name']},\n\nYour FYP group '{$oldName}' has been renamed to '{$newName}' by your Supervisor {$supervisorName}.\nReason: {$reason}";

                    EmailQueueService::enqueue(
                        'group_renamed_by_supervisor',
                        $leaderId,
                        $leaderUser['email'],
                        $subject,
                        $bodyHtml,
                        $bodyPlain,
                        "grp_direct_rename_{$groupId}_" . time()
                    );
                }
            }

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'GROUP_DIRECT_RENAMED_SUPERVISOR', 'fyp_groups', ?, ?, ?)",
                [
                    $supervisorId,
                    $groupId,
                    json_encode([
                        'old_name' => $oldName,
                        'new_name' => $newName,
                        'reason' => $reason
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'new_name' => $newName,
                'message' => "FYP Group successfully renamed to '{$newName}'."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[GroupNameService Supervisor Direct Rename Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to rename FYP group: ' . $e->getMessage()];
        }
    }

    /**
     * Administrator directly renames an FYP Group.
     * Enforces:
     * - Admin role.
     * - Can rename Active, In-Progress, and COMPLETED groups.
     * - Reason is strictly MANDATORY and recorded in permanent history.
     * - Supersedes any pending rename requests.
     * - Preserves academic snapshots and submission identity.
     * - Notifies Group Leader and Primary Supervisor.
     */
    public static function adminDirectRename(int $groupId, int $adminId, string $newName, string $reason): array
    {
        $newName = trim($newName);
        $reason = trim($reason);

        if (empty($newName) || mb_strlen($newName) > 255) {
            return ['success' => false, 'message' => 'New group name is required and must not exceed 255 characters.'];
        }

        if (empty($reason) || mb_strlen($reason) < 5) {
            return ['success' => false, 'message' => 'A mandatory reason for Admin group renaming must be provided (at least 5 characters).'];
        }

        Database::beginTransaction();

        try {
            $group = Database::fetchOne(
                "SELECT fg.`id`, fg.`title`, fg.`group_code`, fg.`status`, fg.`class_id`, fg.`supervisor_id`,
                        fg.`leader_student_id`, fc.`name` AS `class_name`, fc.`primary_supervisor_id`
                 FROM `fyp_groups` fg
                 JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                 WHERE fg.`id` = ? FOR UPDATE",
                [$groupId]
            );

            if (!$group) {
                Database::rollBack();
                return ['success' => false, 'message' => 'FYP Group not found.'];
            }

            $oldName = (string)($group['title'] ?? '');
            if (mb_strtolower($oldName) === mb_strtolower($newName)) {
                Database::rollBack();
                return ['success' => false, 'message' => 'The new group name is identical to the current group name.'];
            }

            // Update official group name
            Database::execute(
                "UPDATE `fyp_groups` SET `title` = ? WHERE `id` = ?",
                [$newName, $groupId]
            );

            // Supersede any pending rename requests
            Database::execute(
                "UPDATE `group_rename_requests` 
                 SET `status` = 'superseded', `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(),
                     `reviewer_feedback` = 'Superseded by Administrator direct rename'
                 WHERE `group_id` = ? AND `status` = 'pending'",
                [$adminId, $groupId]
            );

            // Record in permanent rename history
            Database::execute(
                "INSERT INTO `group_rename_history` 
                 (`group_id`, `old_name`, `new_name`, `changed_by`, `changed_by_role`, `reason`, `related_request_id`, `created_at`)
                 VALUES (?, ?, ?, ?, 'admin', ?, NULL, UTC_TIMESTAMP())",
                [$groupId, $oldName, $newName, $adminId, $reason]
            );

            $adminUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$adminId]);
            $adminName = $adminUser['name'] ?? 'Administrator';
            $leaderId = (int)$group['leader_student_id'];
            $supervisorId = (int)($group['primary_supervisor_id'] ?: $group['supervisor_id']);
            $appUrl = rtrim(Config::get('app.url'), '/');

            // Notify Group Leader
            if ($leaderId > 0) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_renamed_by_admin', 'FYP Group Renamed by Admin', ?)",
                    [
                        $leaderId,
                        "Your FYP group '{$oldName}' was renamed to '{$newName}' by the Administrator. Reason: {$reason}"
                    ]
                );

                $leaderUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$leaderId]);
                if ($leaderUser && !empty($leaderUser['email'])) {
                    $subject = "GradTrack — FYP Group Name Updated by Admin: {$newName}";
                    $bodyHtml = "
                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                            <h2 style='color: #4338ca; margin-bottom: 15px;'>FYP Group Renamed by Admin</h2>
                            <p>Hello <strong>" . htmlspecialchars($leaderUser['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                            <p>An Administrator has updated your FYP Group name:</p>
                            <div style='background-color: #f8fafc; border-left: 4px solid #4338ca; padding: 12px 16px; margin: 15px 0;'>
                                <p style='margin: 0;'><strong>Previous Name:</strong> " . htmlspecialchars($oldName, ENT_QUOTES, 'UTF-8') . "</p>
                                <p style='margin: 8px 0 0;'><strong>New Name:</strong> <span style='color: #4338ca; font-weight: bold;'>" . htmlspecialchars($newName, ENT_QUOTES, 'UTF-8') . "</span></p>
                                <p style='margin: 8px 0 0;'><strong>Reason:</strong> " . nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')) . "</p>
                            </div>
                            <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                        </div>
                    ";
                    $bodyPlain = "Hello {$leaderUser['name']},\n\nYour FYP group '{$oldName}' has been renamed to '{$newName}' by Admin {$adminName}.\nReason: {$reason}";

                    EmailQueueService::enqueue(
                        'group_renamed_by_admin',
                        $leaderId,
                        $leaderUser['email'],
                        $subject,
                        $bodyHtml,
                        $bodyPlain,
                        "grp_admin_rename_{$groupId}_leader_" . time()
                    );
                }
            }

            // Notify Primary Supervisor
            if ($supervisorId > 0) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'group_renamed_by_admin', 'FYP Group Renamed by Admin', ?)",
                    [
                        $supervisorId,
                        "FYP group '{$oldName}' ({$group['group_code']}) in class {$group['class_name']} was renamed to '{$newName}' by the Administrator. Reason: {$reason}"
                    ]
                );

                $supUser = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$supervisorId]);
                if ($supUser && !empty($supUser['email'])) {
                    $subject = "GradTrack — FYP Group '{$oldName}' Renamed by Admin";
                    $bodyHtml = "
                        <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                            <h2 style='color: #4338ca; margin-bottom: 15px;'>FYP Group Renamed by Admin</h2>
                            <p>Hello <strong>" . htmlspecialchars($supUser['name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                            <p>An Administrator has updated the name of an FYP Group under your supervision:</p>
                            <div style='background-color: #f8fafc; border-left: 4px solid #4338ca; padding: 12px 16px; margin: 15px 0;'>
                                <p style='margin: 0;'><strong>Class:</strong> " . htmlspecialchars($group['class_name'], ENT_QUOTES, 'UTF-8') . "</p>
                                <p style='margin: 8px 0 0;'><strong>Previous Name:</strong> " . htmlspecialchars($oldName, ENT_QUOTES, 'UTF-8') . " (<code>" . htmlspecialchars($group['group_code'], ENT_QUOTES, 'UTF-8') . "</code>)</p>
                                <p style='margin: 8px 0 0;'><strong>New Name:</strong> <span style='color: #4338ca; font-weight: bold;'>" . htmlspecialchars($newName, ENT_QUOTES, 'UTF-8') . "</span></p>
                                <p style='margin: 8px 0 0;'><strong>Reason:</strong> " . nl2br(htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')) . "</p>
                            </div>
                            <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                        </div>
                    ";
                    $bodyPlain = "Hello {$supUser['name']},\n\nFYP group '{$oldName}' ({$group['group_code']}) in class {$group['class_name']} has been renamed to '{$newName}' by Admin {$adminName}.\nReason: {$reason}";

                    EmailQueueService::enqueue(
                        'group_renamed_by_admin',
                        $supervisorId,
                        $supUser['email'],
                        $subject,
                        $bodyHtml,
                        $bodyPlain,
                        "grp_admin_rename_{$groupId}_sup_" . time()
                    );
                }
            }

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'GROUP_DIRECT_RENAMED_ADMIN', 'fyp_groups', ?, ?, ?)",
                [
                    $adminId,
                    $groupId,
                    json_encode([
                        'old_name' => $oldName,
                        'new_name' => $newName,
                        'reason' => $reason,
                        'group_status' => $group['status']
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'new_name' => $newName,
                'message' => "FYP Group name successfully updated to '{$newName}'."
            ];

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            Logger::error("[GroupNameService Admin Direct Rename Error] " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to rename group: ' . $e->getMessage()];
        }
    }

    /**
     * Get permanent rename history for an FYP group.
     */
    public static function getGroupRenameHistory(int $groupId): array
    {
        return Database::fetchAll(
            "SELECT grh.*, u.`name` AS `changer_name`, u.`email` AS `changer_email`
             FROM `group_rename_history` grh
             JOIN `users` u ON grh.`changed_by` = u.`id`
             WHERE grh.`group_id` = ?
             ORDER BY grh.`created_at` DESC",
            [$groupId]
        );
    }

    /**
     * Get active pending rename request for a group, if any.
     */
    public static function getPendingRenameRequest(int $groupId): ?array
    {
        $res = Database::fetchOne(
            "SELECT grr.*, u.`name` AS `requester_name`, u.`email` AS `requester_email`
             FROM `group_rename_requests` grr
             JOIN `users` u ON grr.`requested_by` = u.`id`
             WHERE grr.`group_id` = ? AND grr.`status` = 'pending'
             ORDER BY grr.`id` DESC LIMIT 1",
            [$groupId]
        );

        return $res ?: null;
    }

    /**
     * Get recent rename requests for a group (all statuses).
     */
    public static function getGroupRenameRequests(int $groupId, int $limit = 10): array
    {
        return Database::fetchAll(
            "SELECT grr.*, req.`name` AS `requester_name`, rev.`name` AS `reviewer_name`
             FROM `group_rename_requests` grr
             JOIN `users` req ON grr.`requested_by` = req.`id`
             LEFT JOIN `users` rev ON grr.`reviewed_by` = rev.`id`
             WHERE grr.`group_id` = ?
             ORDER BY grr.`id` DESC LIMIT ?",
            [$groupId, $limit]
        );
    }

    /**
     * Get rename requests for all groups in classes overseen by a Primary Supervisor.
     */
    public static function getSupervisorRenameRequests(int $supervisorId, string $status = 'pending'): array
    {
        $params = [];
        if ($status === 'all') {
            $statusCondition = "1=1";
        } else {
            $statusCondition = "grr.`status` = ?";
            $params[] = $status;
        }

        $sql = "
            SELECT 
                grr.*,
                fg.`group_code`, fg.`title` AS `current_group_title`, fg.`status` AS `group_status`,
                fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`,
                req.`name` AS `requester_name`, req.`email` AS `requester_email`,
                rev.`name` AS `reviewer_name`
            FROM `group_rename_requests` grr
            JOIN `fyp_groups` fg ON grr.`group_id` = fg.`id`
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            JOIN `users` req ON grr.`requested_by` = req.`id`
            LEFT JOIN `users` rev ON grr.`reviewed_by` = rev.`id`
            WHERE {$statusCondition}
              AND (
                  fc.`primary_supervisor_id` = ? 
                  OR fg.`supervisor_id` = ?
                  OR EXISTS (SELECT 1 FROM `class_supervisors` cs WHERE cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active')
              )
            ORDER BY grr.`created_at` DESC
        ";

        $params[] = $supervisorId;
        $params[] = $supervisorId;
        $params[] = $supervisorId;

        return Database::fetchAll($sql, $params);
    }

    /**
     * Count pending rename requests for a supervisor.
     */
    public static function getSupervisorPendingRenameCount(int $supervisorId): int
    {
        $sql = "
            SELECT COUNT(*) 
            FROM `group_rename_requests` grr
            JOIN `fyp_groups` fg ON grr.`group_id` = fg.`id`
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            WHERE grr.`status` = 'pending'
              AND (
                  fc.`primary_supervisor_id` = ? 
                  OR fg.`supervisor_id` = ?
                  OR EXISTS (SELECT 1 FROM `class_supervisors` cs WHERE cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active')
              )
        ";

        return (int)Database::fetchColumn($sql, [$supervisorId, $supervisorId, $supervisorId]);
    }

    /**
     * Get all rename history across the system (for Admin or class reporting).
     */
    public static function getAllRenameHistory(?int $groupId = null, int $limit = 50): array
    {
        $params = [];
        $where = "1=1";
        if ($groupId !== null) {
            $where = "grh.`group_id` = ?";
            $params[] = $groupId;
        }
        $params[] = $limit;

        $sql = "
            SELECT 
                grh.*,
                fg.`group_code`, fg.`status` AS `group_status`,
                fc.`name` AS `class_name`, fc.`class_code`,
                u.`name` AS `changer_name`, u.`email` AS `changer_email`, u.`role` AS `changer_user_role`
            FROM `group_rename_history` grh
            JOIN `fyp_groups` fg ON grh.`group_id` = fg.`id`
            JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
            JOIN `users` u ON grh.`changed_by` = u.`id`
            WHERE {$where}
            ORDER BY grh.`created_at` DESC
            LIMIT ?
        ";

        return Database::fetchAll($sql, $params);
    }
}
