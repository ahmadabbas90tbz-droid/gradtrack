<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use RuntimeException;

/**
 * ProposalNotificationService
 *
 * Handles transactional, deduplicated email notifications for:
 * 1. Proposal Submission (Primary Supervisor + Active Co-Supervisors)
 * 2. Proposal Resubmission (Primary Supervisor + Active Co-Supervisors)
 * 3. Proposal Approval (Group Leader ONLY)
 * 4. Proposal Rejection / Revision Required (Group Leader ONLY)
 *
 * Integrates with Phase 1 EmailQueueService, email_outbox, and honors Admin-only suspension policies.
 */
class ProposalNotificationService
{
    /**
     * Notify authorized faculty supervisors when an FYP proposal is submitted or resubmitted.
     * Recipients: Primary Supervisor + Active Co-Supervisors of the class.
     *
     * @param int $proposalId
     * @param int $versionId
     * @param bool $isResubmission
     * @return array Summary of notifications queued
     */
    public static function notifyProposalSubmitted(
        int $proposalId,
        int $versionId,
        bool $isResubmission = false
    ): array {
        // 1. Fetch proposal version, group, class, and leader details
        $sql = "SELECT pv.`id` AS `version_id`, pv.`version_no`, pv.`title`, pv.`submitted_at`, pv.`status` AS `version_status`,
                       p.`id` AS `proposal_id`,
                       fg.`id` AS `group_id`, fg.`title` AS `group_name`, fg.`group_code`, fg.`supervisor_id`, fg.`leader_student_id`,
                       fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`, fc.`academic_session`,
                       fc.`primary_supervisor_id`,
                       leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`
                FROM `proposal_versions` pv
                JOIN `proposals` p ON pv.`proposal_id` = p.`id`
                JOIN `fyp_groups` fg ON p.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                WHERE pv.`id` = ? AND p.`id` = ?
                LIMIT 1";

        $data = Database::fetchOne($sql, [$versionId, $proposalId]);
        if (!$data) {
            Logger::error("[ProposalNotificationService] Proposal or version not found (Proposal: {$proposalId}, Version: {$versionId}).");
            return ['success' => false, 'message' => 'Proposal data not found.'];
        }

        // Determine submission vs resubmission
        $versionNo = (int)$data['version_no'];
        if ($versionNo > 1) {
            $isResubmission = true;
        }

        $eventType = $isResubmission ? 'proposal_resubmitted' : 'proposal_submitted';
        $subject = $isResubmission
            ? "GradTrack — Revised FYP Proposal Submitted"
            : "GradTrack — New FYP Proposal Submitted";

        // 2. Resolve eligible faculty supervisors (Primary + Active Co-Supervisors)
        $supervisors = self::getEligibleSupervisors((int)$data['group_id'], (int)$data['class_id']);

        if (empty($supervisors)) {
            Logger::warning("[ProposalNotificationService] No eligible active faculty supervisors found for Class {$data['class_id']}.");
            return ['success' => true, 'recipients_count' => 0, 'queued' => 0];
        }

        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $reviewLink = "{$baseUrl}/supervisor/proposals/{$proposalId}?version_id={$versionId}";

        $submittedDate = !empty($data['submitted_at'])
            ? date('M d, Y · h:i A', strtotime($data['submitted_at']))
            : date('M d, Y · h:i A');

        $queuedCount = 0;
        $recipientEmails = [];

        foreach ($supervisors as $supervisor) {
            $recipientId = (int)$supervisor['id'];
            $recipientEmail = trim($supervisor['email']);
            $recipientName = trim($supervisor['name']);

            // Deduplication by email address across recipients
            if (in_array(strtolower($recipientEmail), $recipientEmails, true)) {
                continue;
            }
            $recipientEmails[] = strtolower($recipientEmail);

            // Construct unique notification identifier
            $idempotencyKey = $isResubmission
                ? "proposal-resubmitted:{$versionId}:recipient:{$recipientId}"
                : "proposal-submitted:{$versionId}:recipient:{$recipientId}";

            // Build HTML and Plaintext contents
            $bodyHtml = self::buildSupervisorNotificationHtml([
                'is_resubmission' => $isResubmission,
                'recipient_name' => $recipientName,
                'project_title' => $data['title'],
                'group_name' => $data['group_name'],
                'group_code' => $data['group_code'],
                'leader_name' => $data['leader_name'] ?? 'Designated Group Leader',
                'leader_email' => $data['leader_email'] ?? '',
                'class_name' => $data['class_name'],
                'class_code' => $data['class_code'],
                'section' => $data['section'] ?? '',
                'version_no' => $versionNo,
                'submitted_date' => $submittedDate,
                'review_link' => $reviewLink,
                'role_label' => ($supervisor['class_role'] ?? 'Primary Supervisor'),
            ]);

            $bodyPlain = self::buildSupervisorNotificationPlain([
                'is_resubmission' => $isResubmission,
                'recipient_name' => $recipientName,
                'project_title' => $data['title'],
                'group_name' => $data['group_name'],
                'group_code' => $data['group_code'],
                'leader_name' => $data['leader_name'] ?? 'Designated Group Leader',
                'class_name' => $data['class_name'],
                'class_code' => $data['class_code'],
                'version_no' => $versionNo,
                'submitted_date' => $submittedDate,
                'review_link' => $reviewLink,
            ]);

            try {
                $jobId = EmailQueueService::enqueue(
                    $eventType,
                    $recipientId,
                    $recipientEmail,
                    $subject,
                    $bodyHtml,
                    $bodyPlain,
                    $idempotencyKey
                );

                if ($jobId) {
                    $queuedCount++;
                }

                // In-app notification for co-supervisors if not already notified
                if (!empty($supervisor['class_role']) && $supervisor['class_role'] !== 'Primary Supervisor') {
                    $existingNotif = Database::fetchOne(
                        "SELECT `id` FROM `notifications` WHERE `user_id` = ? AND `type` = 'proposal_submitted' AND `created_at` >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)",
                        [$recipientId]
                    );
                    if (!$existingNotif) {
                        Database::execute(
                            "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `created_at`)
                             VALUES (?, 'proposal_submitted', 'Proposal Submitted', ?, UTC_TIMESTAMP())",
                            [
                                $recipientId,
                                "Group \"{$data['group_name']}\" ({$data['group_code']}) submitted proposal v{$versionNo}: \"{$data['title']}\"."
                            ]
                        );
                    }
                }
            } catch (\Throwable $err) {
                Logger::error("[ProposalNotificationService] Failed to queue submission email for supervisor {$recipientId}: " . $err->getMessage());
            }
        }

        return [
            'success' => true,
            'recipients_count' => count($supervisors),
            'queued' => $queuedCount,
            'event' => $eventType,
        ];
    }

    /**
     * Notify the Group Leader or Solo Student when their proposal is Approved or Rejected.
     * Recipient: ONLY the designated Group Leader or Solo Student.
     *
     * @param int $proposalVersionId
     * @param string $decision ('approved' or 'rejected')
     * @param string $feedbackText Mandatory supervisor feedback
     * @param int $supervisorUserId
     * @param array|null $resubmissionData Optional resubmission deadline info when rejected
     * @return array
     */
    public static function notifyProposalDecision(
        int $proposalVersionId,
        string $decision,
        string $feedbackText,
        int $supervisorUserId,
        ?array $resubmissionData = null
    ): array {
        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException("Invalid proposal decision: {$decision}.");
        }

        // 1. Fetch proposal version, group, solo, and leader details
        $sql = "SELECT pv.`id` AS `version_id`, pv.`version_no`, pv.`title`, pv.`submitted_at`,
                       p.`id` AS `proposal_id`, p.`group_id`, p.`solo_project_id`,
                       COALESCE(fg.`title`, sp.`title`, 'Solo Project') AS `group_name`,
                       COALESCE(fg.`group_code`, 'SOLO') AS `group_code`,
                       leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       leader.`status` AS `leader_status`,
                       CASE WHEN p.`solo_project_id` IS NOT NULL THEN 1 ELSE 0 END AS `is_solo`
                FROM `proposal_versions` pv
                JOIN `proposals` p ON pv.`proposal_id` = p.`id`
                LEFT JOIN `fyp_groups` fg ON p.`group_id` = fg.`id`
                LEFT JOIN `solo_projects` sp ON p.`solo_project_id` = sp.`id`
                LEFT JOIN `users` leader ON COALESCE(fg.`leader_student_id`, sp.`student_id`) = leader.`id`
                WHERE pv.`id` = ?
                LIMIT 1";

        $pv = Database::fetchOne($sql, [$proposalVersionId]);
        if (!$pv) {
            Logger::error("[ProposalNotificationService] Proposal version {$proposalVersionId} not found for decision notification.");
            return ['success' => false, 'message' => 'Proposal version not found.'];
        }

        $leaderId = (int)$pv['leader_id'];
        $leaderEmail = trim((string)$pv['leader_email']);
        $leaderName = trim((string)$pv['leader_name']);

        if (empty($leaderEmail)) {
            Logger::error("[ProposalNotificationService] Submitter {$leaderId} does not have a registered email address.");
            return ['success' => false, 'message' => 'Recipient email address is missing.'];
        }

        // 2. Fetch Reviewing Supervisor Name
        $reviewer = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$supervisorUserId]);
        $supervisorName = !empty($reviewer['name']) ? trim($reviewer['name']) : 'Faculty Supervisor';

        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $proposalStatusLink = "{$baseUrl}/student/dashboard#proposal-workspace";
        $decisionDate = date('M d, Y · h:i A');

        $isApproved = ($decision === 'approved');
        $eventType = $isApproved ? 'proposal_approved' : 'proposal_rejected';
        $subject = $isApproved
            ? "GradTrack — Your FYP Proposal Has Been Approved"
            : "GradTrack — Your FYP Proposal Requires Revision";

        // Deduplication key based on version and recipient
        $cycleSuffix = !empty($resubmissionData['cycle_number']) ? ":c" . (int)$resubmissionData['cycle_number'] : '';
        $idempotencyKey = $isApproved
            ? "proposal-approved:{$proposalVersionId}:recipient:{$leaderId}"
            : "proposal-rejected:{$proposalVersionId}:recipient:{$leaderId}{$cycleSuffix}";

        // 3. Build HTML and Plaintext content
        $bodyHtml = self::buildStudentDecisionHtml([
            'is_approved' => $isApproved,
            'leader_name' => $leaderName,
            'group_name' => $pv['group_name'],
            'group_code' => $pv['group_code'],
            'project_title' => $pv['title'],
            'version_no' => (int)$pv['version_no'],
            'supervisor_name' => $supervisorName,
            'decision_date' => $decisionDate,
            'feedback_text' => $feedbackText,
            'action_link' => $proposalStatusLink,
            'is_solo' => !empty($pv['is_solo']),
            'resubmission_data' => $resubmissionData,
        ]);

        $bodyPlain = self::buildStudentDecisionPlain([
            'is_approved' => $isApproved,
            'leader_name' => $leaderName,
            'group_name' => $pv['group_name'],
            'group_code' => $pv['group_code'],
            'project_title' => $pv['title'],
            'version_no' => (int)$pv['version_no'],
            'supervisor_name' => $supervisorName,
            'decision_date' => $decisionDate,
            'feedback_text' => $feedbackText,
            'action_link' => $proposalStatusLink,
            'is_solo' => !empty($pv['is_solo']),
            'resubmission_data' => $resubmissionData,
        ]);

        // 4. Enqueue email via EmailQueueService
        $jobId = EmailQueueService::enqueue(
            $eventType,
            $leaderId,
            $leaderEmail,
            $subject,
            $bodyHtml,
            $bodyPlain,
            $idempotencyKey
        );

        return [
            'success' => true,
            'queued' => (bool)$jobId,
            'job_id' => $jobId,
            'recipient_id' => $leaderId,
            'recipient_email' => $leaderEmail,
            'event' => $eventType,
        ];
    }

    /**
     * Retrieve authorized faculty supervisors for a class and group:
     * - Primary Supervisor responsible for the group/class
     * - Active Co-Supervisors assigned to that class
     *
     * Strictly filters out:
     * - Suspended user accounts (Admin-only suspension rule)
     * - Pending, suspended, or revoked co-supervisors
     * - Unrelated faculty members
     *
     * @param int $groupId
     * @param int $classId
     * @return array List of unique supervisor records
     */
    public static function getEligibleSupervisors(int $groupId, int $classId): array
    {
        $supervisors = [];
        $seenIds = [];

        // 1. Fetch Primary Supervisor(s) from class and group
        $sqlPrimary = "SELECT u.`id`, u.`name`, u.`email`, u.`status`, 'Primary Supervisor' AS `class_role`
                       FROM `fyp_classes` fc
                       LEFT JOIN `fyp_groups` fg ON fg.`id` = ?
                       JOIN `users` u ON u.`id` = COALESCE(fg.`supervisor_id`, fc.`primary_supervisor_id`)
                       WHERE fc.`id` = ?
                         AND u.`role` = 'supervisor'
                         AND u.`status` = 'active'
                       LIMIT 1";

        $primary = Database::fetchOne($sqlPrimary, [$groupId, $classId]);
        if ($primary && !isset($seenIds[$primary['id']])) {
            $seenIds[$primary['id']] = true;
            $supervisors[] = $primary;
        }

        // Also check if class has an explicit primary supervisor different from group supervisor
        $sqlClassPrimary = "SELECT u.`id`, u.`name`, u.`email`, u.`status`, 'Primary Supervisor' AS `class_role`
                            FROM `fyp_classes` fc
                            JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
                            WHERE fc.`id` = ?
                              AND u.`role` = 'supervisor'
                              AND u.`status` = 'active'
                            LIMIT 1";
        $classPrimary = Database::fetchOne($sqlClassPrimary, [$classId]);
        if ($classPrimary && !isset($seenIds[$classPrimary['id']])) {
            $seenIds[$classPrimary['id']] = true;
            $supervisors[] = $classPrimary;
        }

        // 2. Fetch Active Co-Supervisors assigned to this specific class
        $sqlCoSupervisors = "SELECT u.`id`, u.`name`, u.`email`, u.`status`,
                                    CASE 
                                        WHEN cs.`role` = 'primary' THEN 'Primary Supervisor'
                                        ELSE 'Co-Supervisor'
                                    END AS `class_role`
                             FROM `class_supervisors` cs
                             JOIN `users` u ON cs.`supervisor_id` = u.`id`
                             WHERE cs.`class_id` = ?
                               AND cs.`status` = 'active'
                               AND u.`role` = 'supervisor'
                               AND u.`status` = 'active'
                             ORDER BY cs.`role` ASC, u.`name` ASC";

        $coSupervisors = Database::fetchAll($sqlCoSupervisors, [$classId]);
        foreach ($coSupervisors as $coSup) {
            $supId = (int)$coSup['id'];
            if (!isset($seenIds[$supId])) {
                $seenIds[$supId] = true;
                $supervisors[] = $coSup;
            }
        }

        return $supervisors;
    }

    /**
     * Build HTML email for Supervisor proposal submission notification.
     */
    private static function buildSupervisorNotificationHtml(array $params): string
    {
        $isResubmission = !empty($params['is_resubmission']);
        $bannerBg = $isResubmission ? '#eff6ff' : '#f0fdf4';
        $bannerBorder = $isResubmission ? '#2563eb' : '#16a34a';
        $bannerTitleColor = $isResubmission ? '#1e40af' : '#15803d';

        $bannerHeading = $isResubmission
            ? "Revised FYP Proposal Resubmitted (v{$params['version_no']})"
            : "New FYP Proposal Submitted for Review";

        $bannerText = $isResubmission
            ? "The student group has resubmitted an updated project proposal incorporating supervisor feedback. Please review and evaluate the revised submission."
            : "A new Final Year Project proposal has been officially submitted by the group leader and is awaiting supervisor review and evaluation.";

        $btnColor = $isResubmission ? '#2563eb' : '#1a56db';
        $btnText = $isResubmission ? "Review Revised Proposal" : "Review Proposal Submission";

        $escRecipient = htmlspecialchars($params['recipient_name'], ENT_QUOTES, 'UTF-8');
        $escTitle = htmlspecialchars($params['project_title'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($params['group_name'], ENT_QUOTES, 'UTF-8');
        $escGroupCode = htmlspecialchars($params['group_code'], ENT_QUOTES, 'UTF-8');
        $escLeader = htmlspecialchars($params['leader_name'], ENT_QUOTES, 'UTF-8');
        $escClass = htmlspecialchars($params['class_name'], ENT_QUOTES, 'UTF-8');
        $escClassCode = htmlspecialchars($params['class_code'], ENT_QUOTES, 'UTF-8');
        $escDate = htmlspecialchars($params['submitted_date'], ENT_QUOTES, 'UTF-8');
        $escLink = htmlspecialchars($params['review_link'], ENT_QUOTES, 'UTF-8');
        $escRole = htmlspecialchars($params['role_label'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8');

        return "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management Portal</span>
                </div>
                
                <div style='background-color: {$bannerBg}; border-left: 4px solid {$bannerBorder}; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <h3 style='margin: 0 0 4px 0; color: {$bannerTitleColor}; font-size: 1.1rem;'>{$bannerHeading}</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #334155;'>{$bannerText}</p>
                </div>

                <p style='margin-bottom: 16px;'>Hello <strong>{$escRecipient}</strong> ({$escRole}),</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    The student group detailed below has submitted an FYP proposal for your evaluation:
                </p>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Project Title:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #0f172a;'>{$escTitle}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>FYP Group:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escGroup} <span style='font-family: monospace; color: #64748b;'>({$escGroupCode})</span></td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Group Leader:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escLeader}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Academic Class:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escClass} <span style='color: #64748b;'>({$escClassCode})</span></td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Proposal Version:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'><strong style='color: #1a56db;'>Version {$params['version_no']}</strong></td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Submission Date:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escDate}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Current Status:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>
                            <span style='background-color: #fef3c7; color: #92400e; padding: 4px 10px; border-radius: 4px; font-weight: bold; font-size: 0.85rem;'>Pending Review</span>
                        </td>
                    </tr>
                </table>

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$escLink}' style='background-color: {$btnColor}; color: #ffffff; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(26, 86, 219, 0.2);'>{$btnText}</a>
                </div>

                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 20px;'>
                    Please sign in to the GradTrack supervisor portal to inspect the proposal document, evaluate project milestones, and provide written feedback or an approval/rejection decision.
                </p>

                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP System &middot; This is an automated academic notification. Please do not reply directly.
                </p>
            </div>
        ";
    }

    /**
     * Build plain text email for Supervisor proposal submission notification.
     */
    private static function buildSupervisorNotificationPlain(array $params): string
    {
        $type = !empty($params['is_resubmission']) ? 'Revised FYP Proposal Submitted' : 'New FYP Proposal Submitted';
        return "GradTrack — {$type}\n\n"
             . "Hello {$params['recipient_name']},\n\n"
             . "A proposal submission is awaiting your review in GradTrack:\n\n"
             . "Project Title: {$params['project_title']}\n"
             . "FYP Group: {$params['group_name']} ({$params['group_code']})\n"
             . "Group Leader: {$params['leader_name']}\n"
             . "Class: {$params['class_name']} ({$params['class_code']})\n"
             . "Version: v{$params['version_no']}\n"
             . "Status: Pending Review\n"
             . "Submission Date: {$params['submitted_date']}\n\n"
             . "Please log in to review the proposal:\n"
             . "{$params['review_link']}\n\n"
             . "GradTrack FYP Management System";
    }

    /**
     * Build HTML email for Student Group Leader decision notification.
     */
    private static function buildStudentDecisionHtml(array $params): string
    {
        $isApproved = !empty($params['is_approved']);

        $bannerBg = $isApproved ? '#f0fdf4' : '#fff1f2';
        $bannerBorder = $isApproved ? '#16a34a' : '#e11d48';
        $bannerHeadingColor = $isApproved ? '#15803d' : '#be123c';

        $bannerHeading = $isApproved
            ? "✓ Your FYP Proposal Has Been Approved"
            : "✕ Your FYP Proposal Requires Revision";

        $bannerText = $isApproved
            ? "Congratulations! Your Final Year Project proposal has been officially approved by your faculty supervisor."
            : "Your proposal has been evaluated and requires revisions before official approval can be granted. Please review the mandatory supervisor feedback below.";

        $statusBadge = $isApproved
            ? "<span style='background-color: #dcfce7; color: #166534; padding: 4px 10px; border-radius: 4px; font-weight: bold; font-size: 0.85rem;'>✓ APPROVED</span>"
            : "<span style='background-color: #ffe4e6; color: #9f1239; padding: 4px 10px; border-radius: 4px; font-weight: bold; font-size: 0.85rem;'>✕ REVISION REQUIRED (REJECTED)</span>";

        $btnColor = $isApproved ? '#16a34a' : '#e11d48';
        $btnText = $isApproved ? "View Approved Proposal" : "Revise and Resubmit Proposal";

        $escLeader = htmlspecialchars($params['leader_name'], ENT_QUOTES, 'UTF-8');
        $escTitle = htmlspecialchars($params['project_title'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($params['group_name'], ENT_QUOTES, 'UTF-8');
        $escGroupCode = htmlspecialchars($params['group_code'], ENT_QUOTES, 'UTF-8');
        $escSupervisor = htmlspecialchars($params['supervisor_name'], ENT_QUOTES, 'UTF-8');
        $escDate = htmlspecialchars($params['decision_date'], ENT_QUOTES, 'UTF-8');
        $escFeedback = nl2br(htmlspecialchars($params['feedback_text'], ENT_QUOTES, 'UTF-8'));
        $escLink = htmlspecialchars($params['action_link'], ENT_QUOTES, 'UTF-8');

        $isSolo = !empty($params['is_solo']);
        $recipientRole = $isSolo ? 'Solo Student' : 'Group Leader';
        $resubDeadline = $params['resubmission_data']['deadline_formatted'] ?? null;
        $cycleNo = $params['resubmission_data']['cycle_number'] ?? null;

        $resubRowHtml = '';
        if (!$isApproved && $resubDeadline) {
            $cycleText = $cycleNo ? " (Cycle #{$cycleNo})" : "";
            $resubRowHtml = "
                <tr>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #fff1f2; font-weight: bold; color: #be123c;'>Resubmission Deadline{$cycleText}:</td>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #be123c;'>{$resubDeadline}</td>
                </tr>";
        }

        $nextStepsHtml = $isApproved
            ? "<p style='font-size: 0.92rem; color: #334155;'>
                   <strong>Next Steps:</strong> You and your group members may now proceed with project timeline setup, task management, and weekly milestones in accordance with the approved schedule.
               </p>"
            : "<p style='font-size: 0.92rem; color: #334155;'>
                   <strong>Next Steps:</strong> Please review your supervisor's feedback above carefully, revise your proposal, and submit a revised version" . ($resubDeadline ? " before the resubmission deadline of <strong>{$resubDeadline}</strong>" : "") . ".
               </p>";

        return "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management Portal</span>
                </div>
                
                <div style='background-color: {$bannerBg}; border-left: 4px solid {$bannerBorder}; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <h3 style='margin: 0 0 4px 0; color: {$bannerHeadingColor}; font-size: 1.1rem;'>{$bannerHeading}</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #334155;'>{$bannerText}</p>
                </div>

                <p style='margin-bottom: 16px;'>Dear <strong>{$escLeader}</strong>,</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    Your faculty supervisor has completed the formal evaluation of the project proposal submitted for <strong>{$escGroup}</strong>:
                </p>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Project Title:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #0f172a;'>{$escTitle}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>FYP Unit:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escGroup} <span style='font-family: monospace; color: #64748b;'>({$escGroupCode})</span></td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Proposal Version:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>Version {$params['version_no']}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Review Decision:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$statusBadge}</td>
                    </tr>
                    {$resubRowHtml}
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Reviewing Supervisor:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escSupervisor}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Evaluation Date:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escDate}</td>
                    </tr>
                </table>

                <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid " . ($isApproved ? '#16a34a' : '#e11d48') . "; padding: 16px; border-radius: 6px; margin-bottom: 24px;'>
                    <h4 style='margin: 0 0 8px 0; color: #1e293b; font-size: 0.98rem;'>Supervisor Official Written Feedback:</h4>
                    <div style='font-size: 0.92rem; color: #334155; line-height: 1.6;'>{$escFeedback}</div>
                </div>

                {$nextStepsHtml}

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$escLink}' style='background-color: {$btnColor}; color: #ffffff; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);'>{$btnText}</a>
                </div>

                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 20px;'>
                    <em>Note: As the appointed {$recipientRole}, you are authorized to submit the revised proposal version in GradTrack.</em>
                </p>

                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP System &middot; This is an automated academic notification. Please do not reply directly.
                </p>
            </div>
        ";
    }

    /**
     * Build plain text email for Student Group Leader decision notification.
     */
    private static function buildStudentDecisionPlain(array $params): string
    {
        $decisionLabel = !empty($params['is_approved']) ? 'APPROVED' : 'REVISION REQUIRED (REJECTED)';
        $resubDeadline = $params['resubmission_data']['deadline_formatted'] ?? null;
        $cycleNo = $params['resubmission_data']['cycle_number'] ?? null;

        $resubText = '';
        if (!empty($resubDeadline)) {
            $resubText = "Resubmission Deadline" . ($cycleNo ? " (Cycle #{$cycleNo})" : "") . ": {$resubDeadline}\n";
        }

        return "GradTrack — FYP Proposal Evaluation: {$decisionLabel}\n\n"
             . "Dear {$params['leader_name']},\n\n"
             . "Your FYP proposal for {$params['group_name']} has been reviewed by {$params['supervisor_name']}.\n\n"
             . "Project Title: {$params['project_title']}\n"
             . "Version: v{$params['version_no']}\n"
             . "Decision: {$decisionLabel}\n"
             . $resubText
             . "Reviewing Supervisor: {$params['supervisor_name']}\n"
             . "Date: {$params['decision_date']}\n\n"
             . "Supervisor Feedback:\n"
             . "----------------------------------------\n"
             . "{$params['feedback_text']}\n"
             . "----------------------------------------\n\n"
             . "View status and next steps in GradTrack:\n"
             . "{$params['action_link']}\n\n"
             . "GradTrack FYP Management System";
    }

    /**
     * Send email to Group Leader or Solo Student when supervisor sets/updates the proposal submission deadline.
     */
    public static function notifyDeadlineAssigned(
        array $recipient,
        array $deadlineData,
        bool $isUpdate = false
    ): array {
        $recipientId = (int)$recipient['user_id'];
        $recipientEmail = trim((string)$recipient['email']);
        $recipientName = trim((string)$recipient['name']);

        if (empty($recipientEmail)) {
            return ['success' => false, 'message' => 'Recipient email is missing.'];
        }

        $eventType = $isUpdate ? 'proposal_deadline_updated' : 'proposal_deadline_set';
        $actionVerb = $isUpdate ? 'Extended / Updated' : 'Set';
        $subject = "GradTrack — Proposal Submission Deadline {$actionVerb}";

        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $submissionLink = "{$baseUrl}/student/dashboard#proposal-workspace";

        $safeDeadlineTs = strtotime($deadlineData['deadline_at']);
        $idempotencyKey = "deadline-assigned:spd:{$deadlineData['deadline_id']}:u:{$recipientId}:ts:{$safeDeadlineTs}";

        $bodyHtml = self::buildDeadlineAssignedHtml([
            'is_update' => $isUpdate,
            'recipient_name' => $recipientName,
            'group_name' => $recipient['group_name'] ?? 'FYP Project',
            'group_code' => $recipient['group_code'] ?? '',
            'role' => $recipient['role'] ?? 'leader',
            'supervisor_name' => $deadlineData['supervisor_name'],
            'deadline_formatted' => $deadlineData['deadline_formatted'],
            'previous_deadline' => $deadlineData['previous_deadline'] ?? null,
            'notes' => $deadlineData['notes'] ?? null,
            'action_link' => $submissionLink,
        ]);

        $bodyPlain = self::buildDeadlineAssignedPlain([
            'is_update' => $isUpdate,
            'recipient_name' => $recipientName,
            'group_name' => $recipient['group_name'] ?? 'FYP Project',
            'group_code' => $recipient['group_code'] ?? '',
            'supervisor_name' => $deadlineData['supervisor_name'],
            'deadline_formatted' => $deadlineData['deadline_formatted'],
            'previous_deadline' => $deadlineData['previous_deadline'] ?? null,
            'notes' => $deadlineData['notes'] ?? null,
            'action_link' => $submissionLink,
        ]);

        $jobId = EmailQueueService::enqueue(
            $eventType,
            $recipientId,
            $recipientEmail,
            $subject,
            $bodyHtml,
            $bodyPlain,
            $idempotencyKey
        );

        return ['success' => true, 'queued' => (bool)$jobId, 'job_id' => $jobId];
    }

    /**
     * Send automated reminder email (3 days before or 1 day before deadline).
     */
    public static function notifyDeadlineReminder(
        array $recipient,
        array $deadlineData,
        string $reminderType
    ): array {
        $recipientId = (int)$recipient['user_id'];
        $recipientEmail = trim((string)$recipient['email']);
        $recipientName = trim((string)$recipient['name']);

        if (empty($recipientEmail)) {
            return ['success' => false, 'message' => 'Recipient email is missing.'];
        }

        $isInitial = ($deadlineData['deadline_type'] ?? 'initial') === 'initial';
        $timeLabel = ($reminderType === '1_day') ? '1 Day (24 Hours)' : '3 Days';
        $subject = $isInitial
            ? "GradTrack Reminder — Proposal Submission Due in {$timeLabel}"
            : "GradTrack Reminder — Revised Proposal Due in {$timeLabel}";

        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $submissionLink = "{$baseUrl}/student/dashboard#proposal-workspace";

        $bodyHtml = self::buildDeadlineReminderHtml([
            'reminder_type' => $reminderType,
            'is_initial' => $isInitial,
            'recipient_name' => $recipientName,
            'group_name' => $recipient['group_name'] ?? 'FYP Project',
            'group_code' => $recipient['group_code'] ?? '',
            'supervisor_name' => $deadlineData['supervisor_name'],
            'deadline_formatted' => $deadlineData['deadline_formatted'],
            'notes' => $deadlineData['notes'] ?? null,
            'rejection_reason' => $deadlineData['rejection_reason'] ?? null,
            'action_link' => $submissionLink,
        ]);

        $bodyPlain = self::buildDeadlineReminderPlain([
            'reminder_type' => $reminderType,
            'is_initial' => $isInitial,
            'recipient_name' => $recipientName,
            'group_name' => $recipient['group_name'] ?? 'FYP Project',
            'group_code' => $recipient['group_code'] ?? '',
            'supervisor_name' => $deadlineData['supervisor_name'],
            'deadline_formatted' => $deadlineData['deadline_formatted'],
            'notes' => $deadlineData['notes'] ?? null,
            'rejection_reason' => $deadlineData['rejection_reason'] ?? null,
            'action_link' => $submissionLink,
        ]);

        $idempotencyKey = "proposal-rem-queue:{$deadlineData['deadline_type']}:u:{$recipientId}:t:{$reminderType}:ts:" . strtotime($deadlineData['deadline_at']);

        $jobId = EmailQueueService::enqueue(
            'proposal_deadline_reminder',
            $recipientId,
            $recipientEmail,
            $subject,
            $bodyHtml,
            $bodyPlain,
            $idempotencyKey
        );

        return ['success' => true, 'queued' => (bool)$jobId, 'job_id' => $jobId];
    }

    /**
     * Build HTML email for deadline assignment/update.
     */
    private static function buildDeadlineAssignedHtml(array $params): string
    {
        $isUpdate = !empty($params['is_update']);
        $bannerBg = $isUpdate ? '#eff6ff' : '#f0fdf4';
        $bannerBorder = $isUpdate ? '#2563eb' : '#16a34a';
        $heading = $isUpdate ? 'Proposal Submission Deadline Updated' : 'Official Proposal Submission Deadline Set';

        $escRecipient = htmlspecialchars($params['recipient_name'], ENT_QUOTES, 'UTF-8');
        $escSupervisor = htmlspecialchars($params['supervisor_name'], ENT_QUOTES, 'UTF-8');
        $escDeadline = htmlspecialchars($params['deadline_formatted'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($params['group_name'], ENT_QUOTES, 'UTF-8');
        $escLink = htmlspecialchars($params['action_link'], ENT_QUOTES, 'UTF-8');
        $roleLabel = ($params['role'] === 'solo') ? 'Solo Student' : 'Group Leader';

        $notesHtml = '';
        if (!empty($params['notes'])) {
            $escNotes = nl2br(htmlspecialchars($params['notes'], ENT_QUOTES, 'UTF-8'));
            $notesHtml = "
                <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #3b82f6; padding: 14px; border-radius: 6px; margin-bottom: 22px;'>
                    <h4 style='margin: 0 0 6px 0; color: #1e293b; font-size: 0.95rem;'>Supervisor Notes:</h4>
                    <div style='font-size: 0.9rem; color: #334155;'>{$escNotes}</div>
                </div>";
        }

        $prevHtml = '';
        if ($isUpdate && !empty($params['previous_deadline'])) {
            $escPrev = htmlspecialchars($params['previous_deadline'], ENT_QUOTES, 'UTF-8');
            $prevHtml = "<tr><td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Previous Deadline:</td><td style='padding: 10px 14px; border: 1px solid #e2e8f0; color: #64748b; text-decoration: line-through;'>{$escPrev}</td></tr>";
        }

        return "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management Portal</span>
                </div>
                
                <div style='background-color: {$bannerBg}; border-left: 4px solid {$bannerBorder}; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <h3 style='margin: 0 0 4px 0; color: #1e40af; font-size: 1.1rem;'>{$heading}</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #334155;'>Your faculty supervisor has defined the proposal submission schedule for your project.</p>
                </div>

                <p style='margin-bottom: 16px;'>Dear <strong>{$escRecipient}</strong> ({$roleLabel}),</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    Please be advised of the official proposal submission deadline configured for <strong>{$escGroup}</strong>:
                </p>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Assigned Supervisor:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold;'>{$escSupervisor}</td>
                    </tr>
                    {$prevHtml}
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #eff6ff; font-weight: bold; color: #1d4ed8;'>Official Deadline:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #1d4ed8; font-size: 1rem;'>{$escDeadline}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Timezone:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>Asia/Karachi (UTC+05:00)</td>
                    </tr>
                </table>

                {$notesHtml}

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$escLink}' style='background-color: #1a56db; color: #ffffff; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(26, 86, 219, 0.2);'>Go to Proposal Workspace</a>
                </div>

                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 20px;'>
                    <em>Important: Submissions are automatically locked once the deadline passes. Please submit your completed proposal before this date to avoid delays in your FYP evaluation.</em>
                </p>

                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP System &middot; This is an automated academic notification. Please do not reply directly.
                </p>
            </div>";
    }

    /**
     * Build plain text email for deadline assignment/update.
     */
    private static function buildDeadlineAssignedPlain(array $params): string
    {
        $status = !empty($params['is_update']) ? 'UPDATED / EXTENDED' : 'SET';
        $prev = !empty($params['previous_deadline']) ? "Previous Deadline: {$params['previous_deadline']}\n" : "";
        $notes = !empty($params['notes']) ? "Supervisor Notes:\n{$params['notes']}\n\n" : "";

        return "GradTrack — Proposal Submission Deadline {$status}\n\n"
             . "Dear {$params['recipient_name']},\n\n"
             . "Your supervisor {$params['supervisor_name']} has set the proposal submission deadline for {$params['group_name']}.\n\n"
             . $prev
             . "Official Deadline: {$params['deadline_formatted']}\n"
             . "Timezone: Asia/Karachi (UTC+05:00)\n\n"
             . $notes
             . "Please submit your completed FYP proposal before this deadline:\n"
             . "{$params['action_link']}\n\n"
             . "GradTrack FYP Management System";
    }

    /**
     * Build HTML email for automated deadline reminder.
     */
    private static function buildDeadlineReminderHtml(array $params): string
    {
        $timeRemainingLabel = ($params['reminder_type'] === '1_day') ? '1 Day (Final 24 Hours)' : '3 Days';
        $badgeBg = ($params['reminder_type'] === '1_day') ? '#ef4444' : '#f59e0b';
        $title = !empty($params['is_initial']) ? "Proposal Submission Reminder" : "Revised Proposal Resubmission Reminder";

        $escRecipient = htmlspecialchars($params['recipient_name'], ENT_QUOTES, 'UTF-8');
        $escSupervisor = htmlspecialchars($params['supervisor_name'], ENT_QUOTES, 'UTF-8');
        $escDeadline = htmlspecialchars($params['deadline_formatted'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($params['group_name'], ENT_QUOTES, 'UTF-8');
        $escLink = htmlspecialchars($params['action_link'], ENT_QUOTES, 'UTF-8');

        return "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>Automated Academic Deadline Reminder</span>
                </div>
                
                <div style='background-color: #fffbeb; border-left: 4px solid {$badgeBg}; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <div style='display: inline-block; background-color: {$badgeBg}; color: #ffffff; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 0.8rem; text-transform: uppercase; margin-bottom: 6px;'>
                        {$timeRemainingLabel} Remaining
                    </div>
                    <h3 style='margin: 0 0 4px 0; color: #92400e; font-size: 1.1rem;'>{$title}</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #334155;'>Your proposal deadline is approaching. Submissions will close upon expiration.</p>
                </div>

                <p style='margin-bottom: 16px;'>Dear <strong>{$escRecipient}</strong>,</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    This is an automated reminder that the FYP proposal submission for <strong>{$escGroup}</strong> is due in <strong>{$timeRemainingLabel}</strong>:
                </p>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>Supervisor:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escSupervisor}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #fef2f2; font-weight: bold; color: #991b1b;'>Deadline:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #991b1b; font-size: 1rem;'>{$escDeadline}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Timezone:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>Asia/Karachi (UTC+05:00)</td>
                    </tr>
                </table>

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$escLink}' style='background-color: #1a56db; color: #ffffff; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(26, 86, 219, 0.2);'>Submit Proposal Now</a>
                </div>

                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 20px;'>
                    <em>Note: If you have already saved a draft, please ensure you perform the final submission before the deadline expires.</em>
                </p>

                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP System &middot; This is an automated academic notification. Please do not reply directly.
                </p>
            </div>";
    }

    /**
     * Build plain text email for automated deadline reminder.
     */
    private static function buildDeadlineReminderPlain(array $params): string
    {
        $timeRemainingLabel = ($params['reminder_type'] === '1_day') ? '1 Day (24 Hours)' : '3 Days';
        return "GradTrack — Proposal Submission Reminder ({$timeRemainingLabel} Remaining)\n\n"
             . "Dear {$params['recipient_name']},\n\n"
             . "Your FYP proposal deadline for {$params['group_name']} is approaching in {$timeRemainingLabel}.\n\n"
             . "Supervisor: {$params['supervisor_name']}\n"
             . "Deadline: {$params['deadline_formatted']}\n"
             . "Timezone: Asia/Karachi (UTC+05:00)\n\n"
             . "Please submit your proposal before the deadline passes:\n"
             . "{$params['action_link']}\n\n"
             . "GradTrack FYP Management System";
    }
}
