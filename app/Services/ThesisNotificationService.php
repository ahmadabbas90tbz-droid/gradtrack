<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use Throwable;

/**
 * ThesisNotificationService
 *
 * Handles transactional, deduplicated email notifications for:
 * 1. Documentation Submission (Primary Supervisor + Active Class Co-Supervisors)
 * 2. Documentation Resubmission (Primary Supervisor + Active Class Co-Supervisors)
 * 3. Documentation Submission Confirmation (Group Leader ONLY)
 * 4. Documentation Approval (Group Leader ONLY)
 * 5. Documentation Rejection / Revision Required (Group Leader ONLY with mandatory written reason)
 *
 * Integrates with EmailQueueService, email_outbox, and honors Admin-only suspension policies.
 */
class ThesisNotificationService
{
    /**
     * Resolve base URL from configuration or environment.
     */
    private static function getBaseUrl(): string
    {
        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        return $baseUrl;
    }

    /**
     * Fetch active faculty supervisors (Primary Supervisor + Active Co-Supervisors) for a group's class.
     * Excludes suspended, pending, or offboarded supervisors.
     */
    public static function getEligibleSupervisors(int $groupId, int $classId): array
    {
        $supervisors = [];
        $seen = [];

        // 1. Group-level supervisor / Primary class supervisor
        $primary = Database::fetchOne(
            "SELECT u.`id`, u.`name`, u.`email`, u.`status`, 'primary' AS `role`
             FROM `fyp_groups` fg
             JOIN `users` u ON fg.`supervisor_id` = u.`id`
             WHERE fg.`id` = ? AND u.`status` = 'active'",
            [$groupId]
        );

        if (!$primary) {
            $primary = Database::fetchOne(
                "SELECT u.`id`, u.`name`, u.`email`, u.`status`, 'primary' AS `role`
                 FROM `fyp_classes` fc
                 JOIN `users` u ON fc.`primary_supervisor_id` = u.`id`
                 WHERE fc.`id` = ? AND u.`status` = 'active'",
                [$classId]
            );
        }

        if ($primary && !isset($seen[$primary['id']])) {
            $supervisors[] = $primary;
            $seen[$primary['id']] = true;
        }

        // 2. Active Co-Supervisors linked to this class
        $coSupervisors = Database::fetchAll(
            "SELECT u.`id`, u.`name`, u.`email`, u.`status`, cs.`role`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             WHERE cs.`class_id` = ? AND cs.`status` = 'active' AND u.`status` = 'active'",
            [$classId]
        );

        foreach ($coSupervisors as $cs) {
            if (!isset($seen[$cs['id']])) {
                $supervisors[] = $cs;
                $seen[$cs['id']] = true;
            }
        }

        return $supervisors;
    }

    /**
     * Notify Primary Supervisor and active Co-Supervisors when a final documentation is submitted or resubmitted.
     */
    public static function notifyThesisSubmitted(
        int $submissionId,
        int $versionId,
        bool $isResubmission = false
    ): array {
        $data = Database::fetchOne(
            "SELECT tv.`id` AS `version_id`, tv.`version_no`, tv.`title` AS `thesis_title`,
                    tv.`submitted_at`, tv.`student_notes`,
                    ts.`id` AS `submission_id`, ts.`group_id`,
                    fg.`title` AS `project_title`, fg.`group_code`, fg.`class_id`,
                    fc.`name` AS `class_name`, fc.`academic_session`,
                    leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`
             FROM `thesis_versions` tv
             JOIN `thesis_submissions` ts ON tv.`thesis_submission_id` = ts.`id`
             JOIN `fyp_groups` fg ON ts.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
             WHERE tv.`id` = ? AND ts.`id` = ?",
            [$versionId, $submissionId]
        );

        if (!$data) {
            Logger::error("[ThesisNotificationService] Documentation data not found for version {$versionId}.");
            return ['success' => false, 'queued' => 0];
        }

        $versionNo = (int)$data['version_no'];
        if ($versionNo > 1) {
            $isResubmission = true;
        }

        $eventType = $isResubmission ? 'thesis_resubmitted' : 'thesis_submitted';
        $subject = $isResubmission
            ? "GradTrack — Revised Final Documentation Submitted"
            : "GradTrack — Final Documentation Submitted for Review";

        $supervisors = self::getEligibleSupervisors((int)$data['group_id'], (int)$data['class_id']);
        if (empty($supervisors)) {
            Logger::warning("[ThesisNotificationService] No active supervisors found for Class {$data['class_id']}.");
            return ['success' => true, 'queued' => 0];
        }

        $baseUrl = self::getBaseUrl();
        $reviewLink = "{$baseUrl}/supervisor/thesis-reviews/{$data['group_id']}";
        $submittedDate = date('M d, Y · h:i A', strtotime($data['submitted_at']));
        $projectTitle = $data['project_title'] ?: $data['group_code'];
        $groupName = $data['group_code'] . ($data['project_title'] ? " ({$data['project_title']})" : '');

        $queuedCount = 0;
        foreach ($supervisors as $sup) {
            $recipientId = (int)$sup['id'];
            $recipientEmail = trim($sup['email']);
            $recipientName = trim($sup['name']);

            $dedupKey = "thesis-submitted:{$versionId}:recipient:{$recipientId}";

            $html = "
            <div style='font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; color: #1e293b; background: #ffffff;'>
                <div style='border-bottom: 3px solid #2563eb; padding-bottom: 16px; margin-bottom: 24px;'>
                    <h2 style='color: #0f172a; margin: 0 0 6px 0; font-size: 22px; font-weight: 700;'>GradTrack Academic Notification</h2>
                    <p style='color: #64748b; margin: 0; font-size: 14px;'>Final Year Project Documentation Review System</p>
                </div>
                <p style='font-size: 15px; line-height: 1.6;'>Dear <strong>{$recipientName}</strong>,</p>
                <p style='font-size: 15px; line-height: 1.6;'>
                    " . ($isResubmission ? "A <strong>revised</strong> Final Year Project Documentation" : "A new <strong>Final Year Project Documentation</strong>") . "
                    has been submitted by <strong>{$data['leader_name']}</strong> for your review and academic evaluation.
                </p>
                <div style='background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; margin: 20px 0;'>
                    <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b; width: 140px;'>Project Title:</td>
                            <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'>FYP Group:</td>
                            <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($data['group_code'], ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'>Group Leader:</td>
                            <td style='padding: 6px 0; color: #0f172a;'>" . htmlspecialchars($data['leader_name'], ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'>Class &amp; Session:</td>
                            <td style='padding: 6px 0; color: #0f172a;'>" . htmlspecialchars($data['class_name'] . ' (' . $data['academic_session'] . ')', ENT_QUOTES, 'UTF-8') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'>Documentation Version:</td>
                            <td style='padding: 6px 0;'><span style='background: #e0f2fe; color: #0369a1; padding: 2px 8px; border-radius: 12px; font-weight: 600; font-size: 12px;'>Version {$versionNo}</span></td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'>Submission Date:</td>
                            <td style='padding: 6px 0; color: #0f172a;'>{$submittedDate} PKT</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'>Status:</td>
                            <td style='padding: 6px 0; font-weight: 600; color: #d97706;'>Pending Supervisor Review</td>
                        </tr>
                    </table>
                </div>
                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$reviewLink}' style='background: #2563eb; color: #ffffff; padding: 12px 28px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 15px; display: inline-block; box-shadow: 0 2px 4px rgba(37,99,235,0.2);'>Review Final Documentation &rarr;</a>
                </div>
                <p style='font-size: 13px; color: #64748b; line-height: 1.5;'>
                    Please log in to inspect the submitted PDF, review completed development tasks, and record your formal approval or revision decision.
                </p>
                <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; margin-top: 30px; font-size: 12px; color: #94a3b8;'>
                    <p style='margin: 0;'>This is an automated academic notification from the GradTrack FYP Management System.</p>
                </div>
            </div>";

            $plain = "GradTrack Academic Notification\n\nDear {$recipientName},\n\n" .
                ($isResubmission ? "A revised Final Year Project Documentation" : "A new Final Year Project Documentation") .
                " has been submitted by {$data['leader_name']} for your review.\n\n" .
                "Project Title: {$projectTitle}\n" .
                "Group: {$data['group_code']}\n" .
                "Class: {$data['class_name']} ({$data['academic_session']})\n" .
                "Documentation Version: Version {$versionNo}\n" .
                "Submission Date: {$submittedDate} PKT\n" .
                "Status: Pending Supervisor Review\n\n" .
                "Review the documentation securely at: {$reviewLink}\n\n-- GradTrack Academic System";

            try {
                EmailQueueService::enqueue(
                    $eventType,
                    $recipientId,
                    $recipientEmail,
                    $subject,
                    $html,
                    $plain,
                    $dedupKey
                );
                $queuedCount++;
            } catch (Throwable $e) {
                Logger::error("[ThesisNotificationService] Failed to queue supervisor notification: " . $e->getMessage());
            }
        }

        return ['success' => true, 'queued' => $queuedCount];
    }

    /**
     * Send submission confirmation email to the Group Leader.
     */
    public static function notifySubmissionConfirmation(
        int $submissionId,
        int $versionId,
        bool $isResubmission = false
    ): array {
        $data = Database::fetchOne(
            "SELECT tv.`id` AS `version_id`, tv.`version_no`, tv.`title` AS `thesis_title`,
                    tv.`submitted_at`,
                    ts.`id` AS `submission_id`, ts.`group_id`,
                    fg.`title` AS `project_title`, fg.`group_code`,
                    leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`
             FROM `thesis_versions` tv
             JOIN `thesis_submissions` ts ON tv.`thesis_submission_id` = ts.`id`
             JOIN `fyp_groups` fg ON ts.`group_id` = fg.`id`
             LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
             WHERE tv.`id` = ? AND ts.`id` = ?",
            [$versionId, $submissionId]
        );

        if (!$data || empty($data['leader_email'])) {
            return ['success' => false, 'queued' => 0];
        }

        $versionNo = (int)$data['version_no'];
        if ($versionNo > 1) {
            $isResubmission = true;
        }

        $eventType = $isResubmission ? 'thesis_resubmission_confirmed' : 'thesis_submission_confirmed';
        $subject = $isResubmission
            ? "GradTrack — Revised Documentation Submitted Successfully"
            : "GradTrack — Your Final Documentation Has Been Submitted Successfully";

        $baseUrl = self::getBaseUrl();
        $statusLink = "{$baseUrl}/student/thesis";
        $submittedDate = date('M d, Y · h:i A', strtotime($data['submitted_at']));
        $projectTitle = $data['project_title'] ?: $data['group_code'];
        $leaderId = (int)$data['leader_id'];
        $dedupKey = "thesis-submission-confirmed:{$versionId}:recipient:{$leaderId}";

        $html = "
        <div style='font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; color: #1e293b; background: #ffffff;'>
            <div style='border-bottom: 3px solid #10b981; padding-bottom: 16px; margin-bottom: 24px;'>
                <h2 style='color: #0f172a; margin: 0 0 6px 0; font-size: 22px; font-weight: 700;'>Documentation Submission Confirmation</h2>
                <p style='color: #64748b; margin: 0; font-size: 14px;'>GradTrack Final Year Project System</p>
            </div>
            <p style='font-size: 15px; line-height: 1.6;'>Dear <strong>{$data['leader_name']}</strong>,</p>
            <p style='font-size: 15px; line-height: 1.6;'>
                Your Final Year Project documentation has been submitted successfully and is now awaiting Supervisor review. You will receive another notification when a decision is made.
            </p>
            <div style='background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px; margin: 20px 0;'>
                <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b; width: 140px;'>Project Title:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>FYP Group:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($data['group_code'], ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>Documentation Version:</td>
                        <td style='padding: 6px 0;'><span style='background: #e0f2fe; color: #0369a1; padding: 2px 8px; border-radius: 12px; font-weight: 600; font-size: 12px;'>Version {$versionNo}</span></td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>Submission Date:</td>
                        <td style='padding: 6px 0; color: #0f172a;'>{$submittedDate} PKT</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #64748b;'>Status:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #d97706;'>Pending Supervisor Review</td>
                    </tr>
                </table>
            </div>
            <div style='text-align: center; margin: 30px 0;'>
                <a href='{$statusLink}' style='background: #10b981; color: #ffffff; padding: 12px 28px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 15px; display: inline-block; box-shadow: 0 2px 4px rgba(16,185,129,0.2);'>Track Documentation Status &rarr;</a>
            </div>
            <p style='font-size: 13px; color: #64748b; line-height: 1.5;'>
                Please note that this is an acknowledgment of submission, not an approval notification. Your assigned supervisor will review the submitted document.
            </p>
            <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; margin-top: 30px; font-size: 12px; color: #94a3b8;'>
                <p style='margin: 0;'>This is an automated academic confirmation from the GradTrack FYP Management System.</p>
            </div>
        </div>";

        $plain = "GradTrack Submission Confirmation\n\nDear {$data['leader_name']},\n\n" .
            "Your Final Year Project documentation has been submitted successfully and is now awaiting Supervisor review. You will receive another notification when a decision is made.\n\n" .
            "Project Title: {$projectTitle}\n" .
            "Group: {$data['group_code']}\n" .
            "Documentation Version: Version {$versionNo}\n" .
            "Submission Date: {$submittedDate} PKT\n" .
            "Status: Pending Supervisor Review\n\n" .
            "Track status at: {$statusLink}\n\n-- GradTrack Academic System";

        try {
            EmailQueueService::enqueue(
                $eventType,
                $leaderId,
                $data['leader_email'],
                $subject,
                $html,
                $plain,
                $dedupKey
            );
            return ['success' => true, 'queued' => 1];
        } catch (Throwable $e) {
            Logger::error("[ThesisNotificationService] Failed to queue leader confirmation email: " . $e->getMessage());
            return ['success' => false, 'queued' => 0];
        }
    }

    /**
     * Notify Group Leader ONLY when the final documentation has been approved.
     */
    public static function notifyThesisApproved(
        int $submissionId,
        int $versionId,
        ?string $remarks = null,
        bool $isProjectCompleted = false
    ): array {
        $data = Database::fetchOne(
            "SELECT tv.`id` AS `version_id`, tv.`version_no`, tv.`title` AS `thesis_title`,
                    tv.`reviewed_at`, tv.`feedback_text`,
                    ts.`id` AS `submission_id`, ts.`group_id`,
                    fg.`title` AS `project_title`, fg.`group_code`,
                    leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                    reviewer.`name` AS `reviewer_name`
             FROM `thesis_versions` tv
             JOIN `thesis_submissions` ts ON tv.`thesis_submission_id` = ts.`id`
             JOIN `fyp_groups` fg ON ts.`group_id` = fg.`id`
             LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
             LEFT JOIN `users` reviewer ON tv.`reviewed_by` = reviewer.`id`
             WHERE tv.`id` = ? AND ts.`id` = ?",
            [$versionId, $submissionId]
        );

        if (!$data || empty($data['leader_email'])) {
            return ['success' => false, 'queued' => 0];
        }

        $subject = "GradTrack — Your Final Documentation Has Been Approved";
        $baseUrl = self::getBaseUrl();
        $statusLink = "{$baseUrl}/student/thesis";
        $approvalDate = !empty($data['reviewed_at'])
            ? date('M d, Y · h:i A', strtotime($data['reviewed_at']))
            : date('M d, Y · h:i A');
        $projectTitle = $data['project_title'] ?: $data['group_code'];
        $leaderId = (int)$data['leader_id'];
        $dedupKey = "thesis-approved:{$versionId}:recipient:{$leaderId}";
        $reviewerName = $data['reviewer_name'] ?: 'Faculty Supervisor';
        $remarksText = trim($remarks ?? ($data['feedback_text'] ?? ''));

        $html = "
        <div style='font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; color: #1e293b; background: #ffffff;'>
            <div style='border-bottom: 3px solid #16a34a; padding-bottom: 16px; margin-bottom: 24px;'>
                <h2 style='color: #0f172a; margin: 0 0 6px 0; font-size: 22px; font-weight: 700;'>Documentation Approval Notification</h2>
                <p style='color: #64748b; margin: 0; font-size: 14px;'>GradTrack Final Year Project System</p>
            </div>
            <p style='font-size: 15px; line-height: 1.6;'>Dear <strong>{$data['leader_name']}</strong>,</p>
            <p style='font-size: 15px; line-height: 1.6;'>
                Congratulations! Your Final Year Project documentation has been officially <strong>Approved</strong> by your supervisor.
            </p>
            <div style='background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 18px; margin: 20px 0;'>
                <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                    <tr>
                        <td style='padding: 6px 0; color: #166534; width: 140px;'>Project Title:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #166534;'>FYP Group:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($data['group_code'], ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #166534;'>Documentation Version:</td>
                        <td style='padding: 6px 0;'><span style='background: #dcfce7; color: #15803d; padding: 2px 8px; border-radius: 12px; font-weight: 600; font-size: 12px;'>Version {$data['version_no']}</span></td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #166534;'>Reviewing Supervisor:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($reviewerName, ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #166534;'>Approval Date:</td>
                        <td style='padding: 6px 0; color: #0f172a;'>{$approvalDate} PKT</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #166534;'>Documentation Status:</td>
                        <td style='padding: 6px 0; font-weight: 700; color: #16a34a;'>Approved</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #166534;'>Project Status:</td>
                        <td style='padding: 6px 0; font-weight: 700; color: #2563eb;'>" . ($isProjectCompleted ? "Completed (100%)" : "Thesis Approved · Concluding Project") . "</td>
                    </tr>
                </table>
            </div>";

        if (!empty($remarksText)) {
            $html .= "
            <div style='background: #f8fafc; border-left: 4px solid #16a34a; padding: 14px 18px; margin: 20px 0;'>
                <p style='margin: 0 0 6px 0; font-size: 13px; font-weight: 600; color: #475569;'>Supervisor Remarks:</p>
                <p style='margin: 0; font-size: 14px; color: #1e293b; line-height: 1.5; white-space: pre-wrap;'>" . htmlspecialchars($remarksText, ENT_QUOTES, 'UTF-8') . "</p>
            </div>";
        }

        $html .= "
            <div style='text-align: center; margin: 30px 0;'>
                <a href='{$statusLink}' style='background: #16a34a; color: #ffffff; padding: 12px 28px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 15px; display: inline-block; box-shadow: 0 2px 4px rgba(22,163,74,0.2);'>View Approved Documentation Details &rarr;</a>
            </div>
            <p style='font-size: 13px; color: #64748b; line-height: 1.5;'>
                Your group members can view the approval status directly on their student dashboard.
            </p>
            <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; margin-top: 30px; font-size: 12px; color: #94a3b8;'>
                <p style='margin: 0;'>This is an official academic notification from the GradTrack FYP Management System.</p>
            </div>
        </div>";

        $plain = "GradTrack Documentation Approved\n\nDear {$data['leader_name']},\n\n" .
            "Congratulations! Your Final Year Project documentation has been Approved by your supervisor ({$reviewerName}).\n\n" .
            "Project Title: {$projectTitle}\n" .
            "Group: {$data['group_code']}\n" .
            "Documentation Version: Version {$data['version_no']}\n" .
            "Approval Date: {$approvalDate} PKT\n" .
            "Documentation Status: Approved\n" .
            "Project Status: " . ($isProjectCompleted ? "Completed (100%)" : "Thesis Approved") . "\n\n" .
            (!empty($remarksText) ? "Supervisor Remarks:\n{$remarksText}\n\n" : "") .
            "View approved documentation details at: {$statusLink}\n\n-- GradTrack Academic System";

        try {
            EmailQueueService::enqueue(
                'thesis_approved',
                $leaderId,
                $data['leader_email'],
                $subject,
                $html,
                $plain,
                $dedupKey
            );
            return ['success' => true, 'queued' => 1];
        } catch (Throwable $e) {
            Logger::error("[ThesisNotificationService] Failed to queue leader approval email: " . $e->getMessage());
            return ['success' => false, 'queued' => 0];
        }
    }

    /**
     * Notify Group Leader ONLY when the final documentation has been rejected and requires revision.
     * Enforces inclusion of the complete written rejection reason.
     */
    public static function notifyThesisRejected(
        int $submissionId,
        int $versionId,
        string $rejectionReason
    ): array {
        $data = Database::fetchOne(
            "SELECT tv.`id` AS `version_id`, tv.`version_no`, tv.`title` AS `thesis_title`,
                    tv.`reviewed_at`,
                    ts.`id` AS `submission_id`, ts.`group_id`,
                    fg.`title` AS `project_title`, fg.`group_code`,
                    leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                    reviewer.`name` AS `reviewer_name`
             FROM `thesis_versions` tv
             JOIN `thesis_submissions` ts ON tv.`thesis_submission_id` = ts.`id`
             JOIN `fyp_groups` fg ON ts.`group_id` = fg.`id`
             LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
             LEFT JOIN `users` reviewer ON tv.`reviewed_by` = reviewer.`id`
             WHERE tv.`id` = ? AND ts.`id` = ?",
            [$versionId, $submissionId]
        );

        if (!$data || empty($data['leader_email'])) {
            return ['success' => false, 'queued' => 0];
        }

        $subject = "GradTrack — Your Final Documentation Requires Revision";
        $baseUrl = self::getBaseUrl();
        $resubmitLink = "{$baseUrl}/student/thesis";
        $rejectionDate = !empty($data['reviewed_at'])
            ? date('M d, Y · h:i A', strtotime($data['reviewed_at']))
            : date('M d, Y · h:i A');
        $projectTitle = $data['project_title'] ?: $data['group_code'];
        $leaderId = (int)$data['leader_id'];
        $dedupKey = "thesis-rejected:{$versionId}:recipient:{$leaderId}";
        $reviewerName = $data['reviewer_name'] ?: 'Faculty Supervisor';

        $html = "
        <div style='font-family: -apple-system, BlinkMacSystemFont, Segoe UI, Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 24px; color: #1e293b; background: #ffffff;'>
            <div style='border-bottom: 3px solid #dc2626; padding-bottom: 16px; margin-bottom: 24px;'>
                <h2 style='color: #0f172a; margin: 0 0 6px 0; font-size: 22px; font-weight: 700;'>Documentation Revision Required</h2>
                <p style='color: #64748b; margin: 0; font-size: 14px;'>GradTrack Final Year Project System</p>
            </div>
            <p style='font-size: 15px; line-height: 1.6;'>Dear <strong>{$data['leader_name']}</strong>,</p>
            <p style='font-size: 15px; line-height: 1.6;'>
                Your submitted Final Year Project documentation has been reviewed by your supervisor, and <strong>revisions are required</strong> before it can be officially accepted.
            </p>
            <div style='background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 18px; margin: 20px 0;'>
                <table style='width: 100%; border-collapse: collapse; font-size: 14px;'>
                    <tr>
                        <td style='padding: 6px 0; color: #991b1b; width: 140px;'>Project Title:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($projectTitle, ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #991b1b;'>FYP Group:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($data['group_code'], ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #991b1b;'>Reviewed Version:</td>
                        <td style='padding: 6px 0;'><span style='background: #fee2e2; color: #b91c1c; padding: 2px 8px; border-radius: 12px; font-weight: 600; font-size: 12px;'>Version {$data['version_no']}</span></td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #991b1b;'>Reviewing Supervisor:</td>
                        <td style='padding: 6px 0; font-weight: 600; color: #0f172a;'>" . htmlspecialchars($reviewerName, ENT_QUOTES, 'UTF-8') . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #991b1b;'>Review Date:</td>
                        <td style='padding: 6px 0; color: #0f172a;'>{$rejectionDate} PKT</td>
                    </tr>
                    <tr>
                        <td style='padding: 6px 0; color: #991b1b;'>Current Status:</td>
                        <td style='padding: 6px 0; font-weight: 700; color: #dc2626;'>Revision Required</td>
                    </tr>
                </table>
            </div>
            <div style='background: #fff1f2; border-left: 4px solid #dc2626; padding: 16px 20px; margin: 22px 0;'>
                <h4 style='color: #991b1b; margin: 0 0 8px 0; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px;'>Supervisor Written Feedback &amp; Required Revisions:</h4>
                <div style='font-size: 14px; color: #1e293b; line-height: 1.6; white-space: pre-wrap;'>" . htmlspecialchars($rejectionReason, ENT_QUOTES, 'UTF-8') . "</div>
            </div>
            <p style='font-size: 14px; line-height: 1.6; color: #334155;'>
                <strong>Next Steps:</strong> Please address all points raised by your supervisor in the document. Once your revisions are complete, you can upload the updated PDF as a new version through the documentation submission portal.
            </p>
            <div style='text-align: center; margin: 30px 0;'>
                <a href='{$resubmitLink}' style='background: #dc2626; color: #ffffff; padding: 12px 28px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 15px; display: inline-block; box-shadow: 0 2px 4px rgba(220,38,38,0.2);'>Revise &amp; Resubmit Documentation &rarr;</a>
            </div>
            <div style='border-top: 1px solid #e2e8f0; padding-top: 16px; margin-top: 30px; font-size: 12px; color: #94a3b8;'>
                <p style='margin: 0;'>This is an official academic notification from the GradTrack FYP Management System.</p>
            </div>
        </div>";

        $plain = "GradTrack Documentation Revision Required\n\nDear {$data['leader_name']},\n\n" .
            "Your submitted Final Year Project documentation has been reviewed by your supervisor ({$reviewerName}), and revisions are required.\n\n" .
            "Project Title: {$projectTitle}\n" .
            "Group: {$data['group_code']}\n" .
            "Reviewed Version: Version {$data['version_no']}\n" .
            "Review Date: {$rejectionDate} PKT\n" .
            "Status: Revision Required\n\n" .
            "Supervisor Written Feedback & Required Revisions:\n" .
            "--------------------------------------------------\n" .
            "{$rejectionReason}\n" .
            "--------------------------------------------------\n\n" .
            "Revise and upload your updated documentation at: {$resubmitLink}\n\n-- GradTrack Academic System";

        try {
            EmailQueueService::enqueue(
                'thesis_rejected',
                $leaderId,
                $data['leader_email'],
                $subject,
                $html,
                $plain,
                $dedupKey
            );
            return ['success' => true, 'queued' => 1];
        } catch (Throwable $e) {
            Logger::error("[ThesisNotificationService] Failed to queue leader rejection email: " . $e->getMessage());
            return ['success' => false, 'queued' => 0];
        }
    }
}
