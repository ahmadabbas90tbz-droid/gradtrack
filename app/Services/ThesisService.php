<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use DateTime;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * ThesisService
 *
 * Core domain service for the Final Documentation Submission, Review, Revision,
 * and Project Completion System.
 */
class ThesisService
{
    /**
     * Maximum upload size in bytes for official final documentation PDF (25MB).
     */
    public const MAX_THESIS_FILE_SIZE = 26214400; // 25 MB

    /**
     * Retrieve private storage path for documentation PDFs.
     */
    public static function getPrivateStorageDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/private/thesis';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir;
    }

    /**
     * Ensure the mandatory Final Documentation Submission task exists in the last scheduled week for a group.
     * Prevents duplicate documentation tasks.
     *
     * @param int $groupId
     * @param int|null $planId
     * @return int|null The weekly_task ID of the documentation task
     */
    public static function ensureFinalThesisTaskExists(int $groupId, ?int $planId = null): ?int
    {
        // 1. Check if a final documentation task already exists in weekly_tasks for this group
        $existing = Database::fetchOne(
            "SELECT `id`, `week_number`, `state` FROM `weekly_tasks`
             WHERE `group_id` = ? AND (`is_final_thesis` = 1 OR `title` = 'Final Documentation Submission')
             ORDER BY `id` ASC LIMIT 1",
            [$groupId]
        );

        if ($existing) {
            // Ensure flag is set
            Database::execute(
                "UPDATE `weekly_tasks` SET `is_final_thesis` = 1, `task_type` = 'final_thesis' WHERE `id` = ?",
                [(int)$existing['id']]
            );

            // Ensure thesis_submissions record exists and is linked
            self::ensureSubmissionRecordExists($groupId, (int)$existing['id']);

            return (int)$existing['id'];
        }

        // 2. Resolve plan details and final week
        if (!$planId) {
            $plan = Database::fetchOne(
                "SELECT `id`, `duration_weeks`, `start_date`, `supervisor_id` 
                 FROM `project_plans` 
                 WHERE `group_id` = ? AND `status` = 'approved' 
                 ORDER BY `version_no` DESC LIMIT 1",
                [$groupId]
            );
        } else {
            $plan = Database::fetchOne(
                "SELECT `id`, `duration_weeks`, `start_date`, `supervisor_id` 
                 FROM `project_plans` WHERE `id` = ?",
                [$planId]
            );
        }

        if (!$plan) {
            return null;
        }

        $durationWeeks = (int)$plan['duration_weeks'];
        $startDate = $plan['start_date'];
        $supervisorId = (int)$plan['supervisor_id'];

        // Get group leader
        $group = Database::fetchOne("SELECT `leader_student_id` FROM `fyp_groups` WHERE `id` = ?", [$groupId]);
        $leaderId = $group ? (int)$group['leader_student_id'] : 0;

        // Calculate timeline for final week
        $timeline = PlanningService::calculateWeeklyTimeline($startDate, $durationWeeks);
        $finalTimeline = $timeline[$durationWeeks] ?? $timeline[count($timeline)];

        // Insert weekly_task
        Database::execute(
            "INSERT INTO `weekly_tasks`
             (`group_id`, `plan_id`, `supervisor_id`, `assignee_student_id`, `title`, `description`, `expected_deliverable`,
              `week_number`, `week_start_date`, `due_at`, `state`, `priority`, `is_final_thesis`, `task_type`)
             VALUES (?, ?, ?, ?, 'Final Documentation Submission',
                     'Compile and submit comprehensive university final FYP documentation report (PDF), user manual, and documentation for supervisor review.',
                     'Final FYP Documentation Report (PDF)',
                     ?, ?, ?, 'pending', 'high', 1, 'final_thesis')",
            [
                $groupId,
                (int)$plan['id'],
                $supervisorId,
                $leaderId ?: $supervisorId,
                $durationWeeks,
                $finalTimeline['start_date_pkt'],
                $finalTimeline['due_at_utc']
            ]
        );
        $wtId = (int)Database::lastInsertId();

        // Ensure submission record exists
        self::ensureSubmissionRecordExists($groupId, $wtId);

        return $wtId;
    }

    /**
     * Ensure a thesis_submissions row exists for the group.
     */
    public static function ensureSubmissionRecordExists(int $groupId, ?int $weeklyTaskId = null): int
    {
        $existing = Database::fetchOne(
            "SELECT `id` FROM `thesis_submissions` WHERE `group_id` = ?",
            [$groupId]
        );

        if ($existing) {
            if ($weeklyTaskId) {
                Database::execute(
                    "UPDATE `thesis_submissions` SET `weekly_task_id` = ? WHERE `id` = ? AND `weekly_task_id` IS NULL",
                    [$weeklyTaskId, (int)$existing['id']]
                );
            }
            return (int)$existing['id'];
        }

        Database::execute(
            "INSERT INTO `thesis_submissions` (`group_id`, `weekly_task_id`, `status`)
             VALUES (?, ?, 'not_submitted')",
            [$groupId, $weeklyTaskId]
        );

        return (int)Database::lastInsertId();
    }

    /**
     * Check if a group is eligible to upload/submit the Final Thesis.
     * Rule: Documentation upload is unlocked ONLY when all required development tasks are completed & approved.
     */
    public static function checkThesisSubmissionEligibility(int $groupId): array
    {
        // 1. Fetch all development tasks from weekly_tasks (excluding the documentation task)
        $devTasks = Database::fetchAll(
            "SELECT `id`, `title`, `week_number`, `state`
             FROM `weekly_tasks`
             WHERE `group_id` = ? AND `is_final_thesis` = 0 AND `title` != 'Final Documentation Submission'
             ORDER BY `week_number` ASC, `id` ASC",
            [$groupId]
        );

        $totalDevTasks = count($devTasks);
        $approvedCount = 0;
        $unapprovedTasks = [];

        foreach ($devTasks as $task) {
            if ($task['state'] === 'approved') {
                $approvedCount++;
            } else {
                $unapprovedTasks[] = $task;
            }
        }

        // Also check group_tasks if project uses group leader task management
        $unapprovedGroupTasks = Database::fetchAll(
            "SELECT `id`, `title`, `status`
             FROM `group_tasks`
             WHERE `group_id` = ? AND `is_archived` = 0 AND `status` != 'completed'",
            [$groupId]
        );

        $hasUnfinishedWork = (!empty($unapprovedTasks) || !empty($unapprovedGroupTasks));

        // If there are zero development tasks defined, we consider whether project plan exists
        if ($totalDevTasks === 0 && empty($unapprovedGroupTasks)) {
            // Check if group has an approved plan
            $hasPlan = Database::fetchOne("SELECT 1 FROM `project_plans` WHERE `group_id` = ? AND `status` = 'approved'", [$groupId]);
            if (!$hasPlan) {
                return [
                    'eligible' => false,
                    'total_dev_tasks' => 0,
                    'approved_dev_tasks' => 0,
                    'unfinished_count' => 1,
                    'message' => 'Project plan must be generated and approved before documentation submission.',
                    'unapproved_tasks' => [],
                ];
            }
        }

        if ($hasUnfinishedWork) {
            $unfinishedCount = count($unapprovedTasks) + count($unapprovedGroupTasks);
            return [
                'eligible' => false,
                'total_dev_tasks' => $totalDevTasks,
                'approved_dev_tasks' => $approvedCount,
                'unfinished_count' => $unfinishedCount,
                'message' => 'Final Documentation Submission will become available after all required project development tasks have been completed.',
                'unapproved_tasks' => $unapprovedTasks,
                'unapproved_group_tasks' => $unapprovedGroupTasks,
            ];
        }

        return [
            'eligible' => true,
            'total_dev_tasks' => $totalDevTasks,
            'approved_dev_tasks' => $approvedCount,
            'unfinished_count' => 0,
            'message' => 'Your project development tasks are complete. The Group Leader can now submit the Final Documentation for Supervisor review.',
            'unapproved_tasks' => [],
            'unapproved_group_tasks' => [],
        ];
    }

    /**
     * Retrieve complete documentation details, versions, feedback, and permissions for student or supervisor dashboard.
     */
    public static function getThesisDetails(int $groupId, ?int $userId = null, ?string $userRole = null): ?array
    {
        // 1. Fetch group, class, supervisor, and leader
        $group = Database::fetchOne(
            "SELECT fg.*, COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`section`, fc.`academic_session`,
                    fc.`primary_supervisor_id`, fc.`status` AS `class_status`,
                    sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                    lead.`name` AS `leader_name`, lead.`email` AS `leader_email`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `users` sup ON COALESCE(fg.`supervisor_id`, fc.`primary_supervisor_id`) = sup.`id`
             LEFT JOIN `users` lead ON fg.`leader_student_id` = lead.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            return null;
        }

        // 2. Ensure Final Documentation task exists in weekly_tasks
        $thesisTaskId = self::ensureFinalThesisTaskExists($groupId);
        $thesisTask = null;
        if ($thesisTaskId) {
            $thesisTask = Database::fetchOne(
                "SELECT wt.*, u.`name` AS `assignee_name`
                 FROM `weekly_tasks` wt
                 LEFT JOIN `users` u ON wt.`assignee_student_id` = u.`id`
                 WHERE wt.`id` = ?",
                [$thesisTaskId]
            );
        }

        // 3. Fetch submission record
        $submission = Database::fetchOne(
            "SELECT ts.*, approver.`name` AS `approver_name`
             FROM `thesis_submissions` ts
             LEFT JOIN `users` approver ON ts.`final_approved_by` = approver.`id`
             WHERE ts.`group_id` = ?",
            [$groupId]
        );

        // 4. Fetch all versions with file metadata and reviewer details
        $versions = [];
        if ($submission) {
            $versions = Database::fetchAll(
                "SELECT tv.*, sf.`original_name` AS `file_name`, sf.`size_bytes`, sf.`disk_key`,
                        submitter.`name` AS `submitter_name`,
                        reviewer.`name` AS `reviewer_name`
                 FROM `thesis_versions` tv
                 JOIN `stored_files` sf ON tv.`file_id` = sf.`id`
                 JOIN `users` submitter ON tv.`submitted_by` = submitter.`id`
                 LEFT JOIN `users` reviewer ON tv.`reviewed_by` = reviewer.`id`
                 WHERE tv.`thesis_submission_id` = ?
                 ORDER BY tv.`version_no` DESC",
                [(int)$submission['id']]
            );
        }

        $currentVersion = null;
        if (!empty($versions)) {
            $currentVersion = $versions[0];
        }

        // 5. Eligibility check
        $eligibility = self::checkThesisSubmissionEligibility($groupId);

        // 6. User permission evaluation
        $isLeader = ($userId && (int)$group['leader_student_id'] === $userId);
        $isMember = false;
        if ($userId && $userRole === 'student') {
            $isMember = (bool)Database::fetchColumn(
                "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                [$groupId, $userId]
            );
        }

        $isSupervisor = false;
        if ($userId && ($userRole === 'supervisor' || $userRole === 'admin')) {
            $isClassSupervisor = (bool)Database::fetchColumn(
                "SELECT 1 FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'",
                [(int)$group['class_id'], $userId]
            );
            $isSupervisor = ((int)$group['supervisor_id'] === $userId || (int)$group['primary_supervisor_id'] === $userId || $isClassSupervisor || $userRole === 'admin');
        }

        // Co-supervisors list
        $coSupervisors = Database::fetchAll(
            "SELECT u.`name`, u.`email`, cs.`role`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             WHERE cs.`class_id` = ? AND cs.`status` = 'active'",
            [(int)$group['class_id']]
        );

        return [
            'group' => $group,
            'thesis_task' => $thesisTask,
            'submission' => $submission,
            'current_version' => $currentVersion,
            'versions' => $versions,
            'eligibility' => $eligibility,
            'is_leader' => $isLeader,
            'is_member' => $isMember,
            'is_supervisor' => $isSupervisor,
            'co_supervisors' => $coSupervisors,
            'max_file_size_bytes' => self::MAX_THESIS_FILE_SIZE,
            'max_file_size_mb' => round(self::MAX_THESIS_FILE_SIZE / (1024 * 1024)),
        ];
    }

    /**
     * Group Leader submits or resubmits the Final Documentation PDF.
     */
    public static function submitThesis(int $groupId, int $studentUserId, array $data, array $file): array
    {
        // 1. Authorize: MUST be Group Leader
        $group = Database::fetchOne("SELECT * FROM `fyp_groups` WHERE `id` = ?", [$groupId]);
        if (!$group) {
            throw new RuntimeException("FYP Group not found.");
        }

        if ((int)$group['leader_student_id'] !== $studentUserId) {
            throw new RuntimeException("Unauthorized: Only the designated Group Leader can submit the official Final Thesis.");
        }

        // 2. Validate Development Tasks Completion
        $eligibility = self::checkThesisSubmissionEligibility($groupId);
        if (!$eligibility['eligible']) {
            throw new RuntimeException("Final Documentation Submission will become available after all required project development tasks have been completed.");
        }

        // 3. Check current submission status
        $subId = self::ensureSubmissionRecordExists($groupId);
        $submission = Database::fetchOne("SELECT * FROM `thesis_submissions` WHERE `id` = ?", [$subId]);
        if ($submission && $submission['status'] === 'pending_review') {
            throw new RuntimeException("Your submitted documentation (v" . ($submission['current_version_id'] ? 'current' : '1') . ") is currently awaiting supervisor review. You cannot submit another version until a formal review decision has been recorded.");
        }

        // 4. File Validation
        if (empty($file) || empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            $errCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
            $msg = match ($errCode) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Uploaded file exceeds maximum allowed size.",
                UPLOAD_ERR_PARTIAL => "File upload was interrupted. Please try again.",
                UPLOAD_ERR_NO_FILE => "Please choose a PDF file to submit.",
                default => "File upload error occurred (Code: {$errCode})."
            };
            throw new RuntimeException($msg);
        }

        if ($file['size'] > self::MAX_THESIS_FILE_SIZE) {
            throw new RuntimeException("Thesis file size exceeds the maximum limit of " . round(self::MAX_THESIS_FILE_SIZE / (1024 * 1024)) . "MB.");
        }

        // Real MIME type check via finfo and magic bytes
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if ($realMime !== 'application/pdf') {
            throw new RuntimeException("Invalid file format. The official final documentation must be a valid PDF document (Detected: {$realMime}).");
        }

        $handle = fopen($file['tmp_name'], 'rb');
        $magicHeader = fread($handle, 5);
        fclose($handle);
        if ($magicHeader !== '%PDF-') {
            throw new RuntimeException("The uploaded file does not appear to be a genuine PDF document.");
        }

        $title = trim($data['title'] ?? '');
        if (empty($title)) {
            $title = $group['title'] ? "Final Documentation — {$group['title']}" : "Final Documentation — Group {$group['group_code']}";
        }

        $studentNotes = trim($data['student_notes'] ?? ($data['notes'] ?? ''));

        // 5. Store File Securely
        $storageDir = self::getPrivateStorageDir();
        $checksum = hash_file('sha256', $file['tmp_name']);
        $origName = basename($file['name']);
        $safeExt = 'pdf';

        // Version determination
        $maxVer = (int)Database::fetchColumn(
            "SELECT COALESCE(MAX(`version_no`), 0) FROM `thesis_versions` WHERE `thesis_submission_id` = ?",
            [$subId]
        );
        $versionNo = $maxVer + 1;
        $isResubmission = ($versionNo > 1);

        $diskKey = 'thesis_' . $groupId . '_v' . $versionNo . '_' . bin2hex(random_bytes(8)) . '.' . $safeExt;
        $destPath = $storageDir . '/' . $diskKey;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            throw new RuntimeException("Failed to store documentation PDF in private storage. Check server folder permissions.");
        }

        Database::beginTransaction();
        try {
            // Insert into stored_files
            Database::execute(
                "INSERT INTO `stored_files` (`disk_key`, `original_name`, `mime_type`, `size_bytes`, `checksum_sha256`, `uploaded_by`)
                 VALUES (?, ?, 'application/pdf', ?, ?, ?)",
                [$diskKey, $origName, (int)$file['size'], $checksum, $studentUserId]
            );
            $fileId = (int)Database::lastInsertId();

            // Insert into thesis_versions
            Database::execute(
                "INSERT INTO `thesis_versions`
                 (`thesis_submission_id`, `version_no`, `title`, `file_id`, `student_notes`, `submitted_by`, `status`)
                 VALUES (?, ?, ?, ?, ?, ?, 'pending_review')",
                [
                    $subId,
                    $versionNo,
                    $title,
                    $fileId,
                    $studentNotes ?: null,
                    $studentUserId
                ]
            );
            $versionId = (int)Database::lastInsertId();

            // Update thesis_submissions
            Database::execute(
                "UPDATE `thesis_submissions`
                 SET `current_version_id` = ?, `status` = 'pending_review', `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$versionId, $subId]
            );

            // Update final documentation weekly_task state to submitted
            $thesisTaskId = self::ensureFinalThesisTaskExists($groupId);
            if ($thesisTaskId) {
                Database::execute(
                    "UPDATE `weekly_tasks`
                     SET `state` = 'submitted', `progress_percent` = 100, `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [$thesisTaskId]
                );
            }

            // In-app notification for supervisor
            $supId = (int)$group['supervisor_id'];
            if ($supId > 0) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'thesis_submitted', 'Final Documentation Submitted for Review', ?)",
                    [
                        $supId,
                        "Group Leader for {$group['group_code']} has submitted the Final Documentation (v{$versionNo}) for review."
                    ]
                );
            }

            // Audit log
            $auditAction = $isResubmission ? 'THESIS_RESUBMITTED' : 'THESIS_SUBMITTED';
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, ?, 'thesis_submissions', ?, ?, ?)",
                [
                    $studentUserId,
                    $auditAction,
                    $subId,
                    json_encode([
                        'group_id' => $groupId,
                        'version_no' => $versionNo,
                        'version_id' => $versionId,
                        'title' => $title,
                        'file_size' => (int)$file['size'],
                        'checksum' => $checksum,
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // Queue Email Notifications Post-Commit
            ThesisNotificationService::notifyThesisSubmitted($subId, $versionId, $isResubmission);
            ThesisNotificationService::notifySubmissionConfirmation($subId, $versionId, $isResubmission);

            return [
                'success' => true,
                'submission_id' => $subId,
                'version_id' => $versionId,
                'version_no' => $versionNo,
                'is_resubmission' => $isResubmission,
                'message' => "Your Final Documentation (Version {$versionNo}) has been submitted successfully and is now awaiting Supervisor review.",
            ];
        } catch (Throwable $e) {
            Database::rollBack();
            if (file_exists($destPath)) {
                @unlink($destPath);
            }
            throw $e;
        }
    }

    /**
     * Supervisor reviews a submitted documentation version (Approve or Reject with mandatory reason).
     */
    public static function reviewThesis(
        int $submissionId,
        int $versionId,
        int $supervisorUserId,
        string $decision,
        ?string $feedbackText
    ): array {
        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException("Invalid decision. Must be 'approved' or 'rejected'.");
        }

        // 1. Fetch version and submission
        $version = Database::fetchOne(
            "SELECT tv.*, ts.`group_id`, ts.`status` AS `sub_status`,
                    fg.`class_id`, fg.`supervisor_id` AS `group_supervisor_id`,
                    fc.`primary_supervisor_id`
             FROM `thesis_versions` tv
             JOIN `thesis_submissions` ts ON tv.`thesis_submission_id` = ts.`id`
             JOIN `fyp_groups` fg ON ts.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE tv.`id` = ? AND ts.`id` = ?",
            [$versionId, $submissionId]
        );

        if (!$version) {
            throw new RuntimeException("Thesis version record not found.");
        }

        if ($version['status'] !== 'pending_review') {
            throw new RuntimeException("This documentation version has already been reviewed ({$version['status']}). Conflicting reviews are blocked.");
        }

        $groupId = (int)$version['group_id'];
        $classId = (int)$version['class_id'];

        // 2. Authorize Supervisor (Primary or active class Co-Supervisor, or Admin)
        $isClassSupervisor = (bool)Database::fetchColumn(
            "SELECT 1 FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'",
            [$classId, $supervisorUserId]
        );

        $isAuthorized = (
            (int)$version['group_supervisor_id'] === $supervisorUserId ||
            (int)$version['primary_supervisor_id'] === $supervisorUserId ||
            $isClassSupervisor
        );

        // Check if supervisor is admin
        $userRole = Database::fetchColumn("SELECT `role` FROM `users` WHERE `id` = ?", [$supervisorUserId]);
        if ($userRole === 'admin') {
            $isAuthorized = true;
        }

        if (!$isAuthorized) {
            throw new RuntimeException("Unauthorized: You are not an authorized Supervisor for this FYP class.");
        }

        // 3. MANDATORY WRITTEN REJECTION REASON VALIDATION
        $feedbackText = trim($feedbackText ?? '');
        if ($decision === 'rejected') {
            if (empty($feedbackText) || strlen($feedbackText) < 5) {
                throw new RuntimeException("A written rejection reason is mandatory when requesting revisions on a final documentation (minimum 5 characters).");
            }
        }

        Database::beginTransaction();
        try {
            $newVersionStatus = ($decision === 'approved') ? 'approved' : 'revision_required';
            $newSubStatus = ($decision === 'approved') ? 'approved' : 'revision_required';

            // Update thesis_versions
            Database::execute(
                "UPDATE `thesis_versions`
                 SET `status` = ?,
                     `reviewed_by` = ?,
                     `reviewed_at` = UTC_TIMESTAMP(),
                     `review_decision` = ?,
                     `feedback_text` = ?
                 WHERE `id` = ?",
                [
                    $newVersionStatus,
                    $supervisorUserId,
                    $decision,
                    $feedbackText ?: null,
                    $versionId
                ]
            );

            // Update thesis_submissions
            if ($decision === 'approved') {
                Database::execute(
                    "UPDATE `thesis_submissions`
                     SET `status` = 'approved',
                         `final_approved_by` = ?,
                         `final_approved_at` = UTC_TIMESTAMP(),
                         `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [$supervisorUserId, $submissionId]
                );
            } else {
                Database::execute(
                    "UPDATE `thesis_submissions`
                     SET `status` = 'revision_required',
                         `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [$submissionId]
                );
            }

            // Update Final Documentation weekly_task state
            $thesisTaskId = self::ensureFinalThesisTaskExists($groupId);
            if ($thesisTaskId) {
                $taskState = ($decision === 'approved') ? 'approved' : 'changes_requested';
                Database::execute(
                    "UPDATE `weekly_tasks`
                     SET `state` = ?, `updated_at` = UTC_TIMESTAMP()
                     WHERE `id` = ?",
                    [$taskState, $thesisTaskId]
                );
            }

            // Audit log
            $auditAction = ($decision === 'approved') ? 'THESIS_APPROVED' : 'THESIS_REJECTED';
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, ?, 'thesis_submissions', ?, ?, ?)",
                [
                    $supervisorUserId,
                    $auditAction,
                    $submissionId,
                    json_encode([
                        'version_id' => $versionId,
                        'version_no' => (int)$version['version_no'],
                        'decision' => $decision,
                        'has_feedback' => !empty($feedbackText),
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            // 4. Project Completion Evaluation (If Approved)
            $isProjectCompleted = false;
            if ($decision === 'approved') {
                $isProjectCompleted = self::checkAndCompleteProject($groupId, $supervisorUserId);
            }

            Database::commit();

            // Queue Notifications Post-Commit
            if ($decision === 'approved') {
                ThesisNotificationService::notifyThesisApproved($submissionId, $versionId, $feedbackText, $isProjectCompleted);
            } else {
                ThesisNotificationService::notifyThesisRejected($submissionId, $versionId, $feedbackText);
            }

            $msg = ($decision === 'approved')
                ? "The Final Documentation has been officially Approved." . ($isProjectCompleted ? " The FYP Project has been marked as officially COMPLETED!" : "")
                : "The Final Documentation has been rejected and marked for revision. Feedback has been sent to the Group Leader.";

            return [
                'success' => true,
                'decision' => $decision,
                'version_id' => $versionId,
                'version_no' => (int)$version['version_no'],
                'is_project_completed' => $isProjectCompleted,
                'message' => $msg,
            ];
        } catch (Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Check if all development tasks and the final documentation are complete and approved.
     * If so, automatically transitions fyp_groups.status to 'completed'.
     */
    public static function checkAndCompleteProject(int $groupId, int $actorUserId): bool
    {
        // 1. Verify all development tasks in weekly_tasks are approved
        $unapprovedDevTasksCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `weekly_tasks`
             WHERE `group_id` = ? AND `is_final_thesis` = 0 AND `state` != 'approved'",
            [$groupId]
        );

        if ($unapprovedDevTasksCount > 0) {
            return false;
        }

        // 2. Verify all active group_tasks are completed
        $unapprovedGroupTasksCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `group_tasks`
             WHERE `group_id` = ? AND `is_archived` = 0 AND `status` != 'completed'",
            [$groupId]
        );

        if ($unapprovedGroupTasksCount > 0) {
            return false;
        }

        // 3. Verify final documentation submission is approved
        $thesisStatus = Database::fetchColumn(
            "SELECT `status` FROM `thesis_submissions` WHERE `group_id` = ?",
            [$groupId]
        );

        if ($thesisStatus !== 'approved') {
            return false;
        }

        // All conditions met: Officially complete project
        Database::execute(
            "UPDATE `fyp_groups`
             SET `status` = 'completed', `updated_at` = UTC_TIMESTAMP()
             WHERE `id` = ?",
            [$groupId]
        );

        // Notify all group members
        $members = Database::fetchAll("SELECT `student_id` FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1", [$groupId]);
        foreach ($members as $m) {
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'project_completed', 'FYP Project Officially Completed', 'Congratulations! All project development tasks and the Final Documentation have been officially approved. Your Final Year Project is completed.')",
                [(int)$m['student_id']]
            );
        }

        // Record in audit_logs
        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
             VALUES (?, 'PROJECT_COMPLETED', 'fyp_groups', ?, ?, ?)",
            [
                $actorUserId,
                $groupId,
                json_encode([
                    'group_id' => $groupId,
                    'status' => 'completed',
                    'completed_at' => gmdate('Y-m-d H:i:s'),
                ]),
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
            ]
        );

        return true;
    }

    /**
     * Retrieve authorized file stream parameters for a documentation PDF.
     */
    public static function getThesisFileStream(int $versionId, int $userId, string $userRole): array
    {
        $version = Database::fetchOne(
            "SELECT tv.*, ts.`group_id`, sf.`disk_key`, sf.`original_name`, sf.`mime_type`, sf.`size_bytes`,
                    fg.`class_id`, fg.`supervisor_id` AS `group_supervisor_id`,
                    fc.`primary_supervisor_id`
             FROM `thesis_versions` tv
             JOIN `thesis_submissions` ts ON tv.`thesis_submission_id` = ts.`id`
             JOIN `stored_files` sf ON tv.`file_id` = sf.`id`
             JOIN `fyp_groups` fg ON ts.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE tv.`id` = ?",
            [$versionId]
        );

        if (!$version) {
            throw new RuntimeException("Thesis document not found.");
        }

        $groupId = (int)$version['group_id'];
        $classId = (int)$version['class_id'];

        $isAuthorized = false;
        if ($userRole === 'admin') {
            $isAuthorized = true;
        } elseif ($userRole === 'supervisor') {
            $isClassSupervisor = (bool)Database::fetchColumn(
                "SELECT 1 FROM `class_supervisors` WHERE `class_id` = ? AND `supervisor_id` = ? AND `status` = 'active'",
                [$classId, $userId]
            );
            $isAuthorized = ((int)$version['group_supervisor_id'] === $userId || (int)$version['primary_supervisor_id'] === $userId || $isClassSupervisor);
        } elseif ($userRole === 'student') {
            $isAuthorized = (bool)Database::fetchColumn(
                "SELECT 1 FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                [$groupId, $userId]
            );
        }

        if (!$isAuthorized) {
            throw new RuntimeException("Forbidden: You do not have permission to view or download this documentation document.");
        }

        $filePath = self::getPrivateStorageDir() . '/' . $version['disk_key'];
        if (!file_exists($filePath)) {
            // Check fallback private dir
            $fallbackPath = dirname(__DIR__, 2) . '/storage/private/' . $version['disk_key'];
            if (file_exists($fallbackPath)) {
                $filePath = $fallbackPath;
            } else {
                throw new RuntimeException("Physical documentation PDF file not found on disk.");
            }
        }

        return [
            'file_path' => $filePath,
            'original_name' => $version['original_name'],
            'mime_type' => $version['mime_type'],
            'size_bytes' => $version['size_bytes'],
        ];
    }

    /**
     * Retrieve supervisor review directory of supervised groups.
     */
    public static function getSupervisorThesisQueue(int $supervisorUserId, array $filters = []): array
    {
        $statusFilter = $filters['status'] ?? 'all';
        $classIdFilter = !empty($filters['class_id']) ? (int)$filters['class_id'] : 0;
        $search = trim($filters['search'] ?? '');

        // Resolve classes supervised (primary or active co-supervisor)
        $classes = Database::fetchAll(
            "SELECT DISTINCT fc.`id`
             FROM `fyp_classes` fc
             LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
             WHERE fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL",
            [$supervisorUserId, $supervisorUserId]
        );

        if (empty($classes)) {
            return [];
        }

        $classIds = array_map(fn($c) => (int)$c['id'], $classes);
        $classClause = implode(',', $classIds);

        $params = [];
        $where = ["fg.`class_id` IN ({$classClause})"];

        if ($classIdFilter > 0 && in_array($classIdFilter, $classIds, true)) {
            $where[] = "fg.`class_id` = ?";
            $params[] = $classIdFilter;
        }

        if ($search !== '') {
            $where[] = "(fg.`group_code` LIKE ? OR fg.`title` LIKE ? OR lead.`name` LIKE ?)";
            $searchTerm = '%' . $search . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT fg.`id` AS `group_id`, fg.`group_code`, fg.`title` AS `project_title`,
                       fg.`status` AS `group_status`, fg.`class_id`,
                       fc.`name` AS `class_name`, fc.`class_code`, fc.`section`, fc.`academic_session`,
                       lead.`name` AS `leader_name`, lead.`email` AS `leader_email`,
                       ts.`id` AS `submission_id`, ts.`status` AS `thesis_status`,
                       ts.`final_approved_at`,
                       tv.`id` AS `latest_version_id`, tv.`version_no`, tv.`submitted_at` AS `latest_submission_at`,
                       tv.`reviewed_at`, tv.`feedback_text`,
                       approver.`name` AS `approved_by_name`
                FROM `fyp_groups` fg
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                LEFT JOIN `users` lead ON fg.`leader_student_id` = lead.`id`
                LEFT JOIN `thesis_submissions` ts ON ts.`group_id` = fg.`id`
                LEFT JOIN `thesis_versions` tv ON ts.`current_version_id` = tv.`id`
                LEFT JOIN `users` approver ON ts.`final_approved_by` = approver.`id`
                WHERE {$whereSql}
                ORDER BY 
                    CASE WHEN ts.`status` = 'pending_review' THEN 1
                         WHEN ts.`status` = 'revision_required' THEN 2
                         WHEN ts.`status` = 'not_submitted' OR ts.`status` IS NULL THEN 3
                         WHEN ts.`status` = 'approved' THEN 4
                         ELSE 5 END,
                    tv.`submitted_at` DESC,
                    fg.`id` DESC";

        $rows = Database::fetchAll($sql, $params);

        // Calculate progress for each row
        $results = [];
        foreach ($rows as $r) {
            $gid = (int)$r['group_id'];
            $r['id'] = $gid;
            $r['group_name'] = $r['project_title'] ?: $r['group_code'];
            $eligibility = self::checkThesisSubmissionEligibility($gid);
            $r['thesis_status'] = $r['thesis_status'] ?? 'not_submitted';
            $r['eligibility'] = $eligibility;

            // Apply status filter if specified
            if ($statusFilter !== 'all') {
                if ($statusFilter === 'pending_review' && $r['thesis_status'] !== 'pending_review') continue;
                if ($statusFilter === 'revision_required' && $r['thesis_status'] !== 'revision_required') continue;
                if ($statusFilter === 'approved' && $r['thesis_status'] !== 'approved') continue;
                if ($statusFilter === 'not_submitted' && $r['thesis_status'] !== 'not_submitted') continue;
            }

            $results[] = $r;
        }

        return $results;
    }
}
