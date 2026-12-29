<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use Throwable;

/**
 * PlanningNotificationService
 *
 * Handles transactional, deduplicated email notifications for:
 * 1. Proposed Weekly Plan Submitted (Primary Supervisor + Active Class Co-Supervisors)
 * 2. Proposed Weekly Plan Resubmitted (Primary Supervisor + Active Class Co-Supervisors)
 * 3. Weekly Plan Rejected / Revision Required (Group Leader ONLY with mandatory written feedback)
 * 4. Weekly Plan Approved (Group Leader ONLY with tasks activation link)
 *
 * Integrates with EmailQueueService, email_outbox, and honors GradTrack notification policies.
 */
class PlanningNotificationService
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
     * Notify Primary Supervisor and active Co-Supervisors when a student-proposed weekly plan is submitted or resubmitted.
     */
    public static function notifyPlanSubmitted(int $planId, bool $isResubmission = false): array
    {
        $sql = "SELECT pp.`id` AS `plan_id`, pp.`version_no`, pp.`title` AS `plan_title`, pp.`duration_weeks`, pp.`submitted_at`,
                       fg.`id` AS `group_id`, fg.`title` AS `group_name`, fg.`group_code`,
                       fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_session`,
                       leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`
                FROM `project_plans` pp
                JOIN `fyp_groups` fg ON pp.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                WHERE pp.`id` = ?
                LIMIT 1";
        $data = Database::fetchOne($sql, [$planId]);

        if (!$data) {
            Logger::error("[PlanningNotificationService] Plan #{$planId} not found for submission notification.");
            return ['success' => false, 'message' => 'Plan data not found.'];
        }

        $supervisors = self::getEligibleSupervisors((int)$data['group_id'], (int)$data['class_id']);
        if (empty($supervisors)) {
            Logger::warning("[PlanningNotificationService] No eligible faculty supervisors found for Class {$data['class_id']}.");
            return ['success' => true, 'recipients_count' => 0, 'queued' => 0];
        }

        $baseUrl = self::getBaseUrl();
        $reviewLink = "{$baseUrl}/supervisor/plans/{$planId}";
        $submittedDate = !empty($data['submitted_at'])
            ? date('M d, Y · h:i A', strtotime($data['submitted_at']))
            : date('M d, Y · h:i A');

        $versionNo = (int)$data['version_no'];
        $eventType = $isResubmission ? 'weekly_plan_resubmitted' : 'weekly_plan_submitted';
        $subject = $isResubmission
            ? "GradTrack — Revised Weekly Project Plan Submitted for Review ({$data['group_code']})"
            : "GradTrack — Student-Proposed Weekly Project Plan Submitted ({$data['group_code']})";

        $queuedCount = 0;
        $recipientEmails = [];

        foreach ($supervisors as $supervisor) {
            $recipientId = (int)$supervisor['id'];
            $recipientEmail = trim($supervisor['email']);
            $recipientName = trim($supervisor['name']);

            if (in_array(strtolower($recipientEmail), $recipientEmails, true)) {
                continue;
            }
            $recipientEmails[] = strtolower($recipientEmail);

            $idempotencyKey = "plan_sub_{$planId}_v{$versionNo}_{$recipientId}";

            $bodyHtml = "
            <div style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; max-width: 620px; margin: 0 auto; padding: 24px; color: #1e293b; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px;'>
                <div style='border-bottom: 2px solid #0284c7; padding-bottom: 12px; margin-bottom: 20px;'>
                    <h2 style='color: #0284c7; margin: 0; font-size: 20px;'>GradTrack — Weekly Project Plan " . ($isResubmission ? "Resubmitted" : "Submitted") . "</h2>
                    <p style='color: #64748b; margin: 4px 0 0 0; font-size: 13px;'>Final Year Project Management System</p>
                </div>
                <p style='font-size: 15px;'>Dear <strong>" . htmlspecialchars($recipientName) . "</strong>,</p>
                <p style='font-size: 14px; line-height: 1.6;'>
                    The student team for <strong>" . htmlspecialchars($data['group_name']) . " (" . htmlspecialchars($data['group_code']) . ")</strong> has submitted their proposed <strong>" . (int)$data['duration_weeks'] . "-Week Project Timeline &amp; Task Schedule</strong> (Version v{$versionNo}) for your official faculty review.
                </p>
                <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 16px; margin: 20px 0;'>
                    <table style='width: 100%; font-size: 13px; border-collapse: collapse;'>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b; width: 140px;'><strong>Project Title:</strong></td>
                            <td style='padding: 6px 0; color: #0f172a;'><strong>" . htmlspecialchars($data['plan_title']) . "</strong></td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'><strong>Proposed Duration:</strong></td>
                            <td style='padding: 6px 0; color: #0f172a;'>" . (int)$data['duration_weeks'] . " Weeks</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'><strong>Group Leader:</strong></td>
                            <td style='padding: 6px 0; color: #0f172a;'>" . htmlspecialchars($data['leader_name'] ?? 'Group Leader') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'><strong>Class / Session:</strong></td>
                            <td style='padding: 6px 0; color: #0f172a;'>" . htmlspecialchars($data['class_name'] . ' (' . $data['academic_session'] . ')') . "</td>
                        </tr>
                        <tr>
                            <td style='padding: 6px 0; color: #64748b;'><strong>Submission Date:</strong></td>
                            <td style='padding: 6px 0; color: #0f172a;'>" . htmlspecialchars($submittedDate) . "</td>
                        </tr>
                    </table>
                </div>
                <p style='font-size: 14px; line-height: 1.6;'>
                    Please review the proposed week-by-week workload, task descriptions, and expected deliverables, and record your approval or request revisions:
                </p>
                <div style='text-align: center; margin: 28px 0;'>
                    <a href='" . htmlspecialchars($reviewLink) . "' style='background-color: #0284c7; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 14px; display: inline-block;'>
                        Review Proposed Weekly Plan &rarr;
                    </a>
                </div>
                <p style='font-size: 12px; color: #94a3b8; border-top: 1px solid #f1f5f9; padding-top: 16px; margin-top: 24px;'>
                    If the button above does not work, copy and paste this link into your browser:<br>
                    <a href='" . htmlspecialchars($reviewLink) . "' style='color: #0284c7; word-break: break-all;'>" . htmlspecialchars($reviewLink) . "</a>
                </p>
            </div>";

            $bodyPlain = "GradTrack — Weekly Project Plan " . ($isResubmission ? "Resubmitted" : "Submitted") . "\n\n"
                . "Dear {$recipientName},\n\n"
                . "The student team for {$data['group_name']} ({$data['group_code']}) has submitted their proposed {$data['duration_weeks']}-Week Project Timeline & Task Schedule (Version v{$versionNo}) for your official faculty review.\n\n"
                . "Project Title: {$data['plan_title']}\n"
                . "Proposed Duration: {$data['duration_weeks']} Weeks\n"
                . "Group Leader: " . ($data['leader_name'] ?? 'Group Leader') . "\n"
                . "Class / Session: {$data['class_name']} ({$data['academic_session']})\n"
                . "Submission Date: {$submittedDate}\n\n"
                . "Please review the proposed schedule at: {$reviewLink}\n\n"
                . "GradTrack FYP Management System";

            $enqueued = EmailQueueService::enqueue(
                $eventType,
                $recipientId,
                $recipientEmail,
                $subject,
                $bodyHtml,
                $bodyPlain,
                $idempotencyKey
            );

            if ($enqueued) {
                $queuedCount++;
            }
        }

        return ['success' => true, 'queued' => $queuedCount];
    }

    /**
     * Notify ONLY the Group Leader when the weekly project plan is rejected / revision is requested.
     * Includes mandatory supervisor written feedback and secure revision link.
     */
    public static function notifyPlanRejected(int $planId, string $feedbackText, int $supervisorUserId): array
    {
        $sql = "SELECT pp.`id` AS `plan_id`, pp.`version_no`, pp.`title` AS `plan_title`, pp.`duration_weeks`,
                       fg.`id` AS `group_id`, fg.`title` AS `group_name`, fg.`group_code`,
                       leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       sup.`name` AS `supervisor_name`
                FROM `project_plans` pp
                JOIN `fyp_groups` fg ON pp.`group_id` = fg.`id`
                LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                LEFT JOIN `users` sup ON sup.`id` = ?
                WHERE pp.`id` = ?
                LIMIT 1";
        $data = Database::fetchOne($sql, [$supervisorUserId, $planId]);

        if (!$data || empty($data['leader_email'])) {
            Logger::error("[PlanningNotificationService] Leader data not found for Plan #{$planId} rejection notification.");
            return ['success' => false, 'message' => 'Group leader email not found.'];
        }

        $baseUrl = self::getBaseUrl();
        $revisionLink = "{$baseUrl}/student/proposals";
        $supervisorName = trim($data['supervisor_name'] ?? 'Primary Supervisor');
        $leaderName = trim($data['leader_name'] ?? 'Group Leader');
        $versionNo = (int)$data['version_no'];

        $idempotencyKey = "plan_rej_{$planId}_v{$versionNo}_" . time();
        $subject = "GradTrack — Action Required: Weekly Project Plan Revision Requested ({$data['group_code']})";

        $bodyHtml = "
        <div style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; max-width: 620px; margin: 0 auto; padding: 24px; color: #1e293b; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px;'>
            <div style='border-bottom: 2px solid #ef4444; padding-bottom: 12px; margin-bottom: 20px;'>
                <h2 style='color: #ef4444; margin: 0; font-size: 20px;'>GradTrack — Weekly Project Plan Revision Requested</h2>
                <p style='color: #64748b; margin: 4px 0 0 0; font-size: 13px;'>Final Year Project Management System</p>
            </div>
            <p style='font-size: 15px;'>Dear <strong>" . htmlspecialchars($leaderName) . "</strong>,</p>
            <p style='font-size: 14px; line-height: 1.6;'>
                Your Primary Supervisor, <strong>" . htmlspecialchars($supervisorName) . "</strong>, has reviewed your proposed weekly project schedule for <strong>" . htmlspecialchars($data['plan_title']) . "</strong> and has requested adjustments before the weekly schedule can become active.
            </p>
            <div style='background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 6px; padding: 16px; margin: 20px 0;'>
                <h4 style='color: #b91c1c; margin: 0 0 8px 0; font-size: 14px;'>Supervisor Written Feedback &amp; Requested Changes:</h4>
                <div style='font-size: 13px; color: #7f1d1d; white-space: pre-wrap; line-height: 1.6; background-color: #ffffff; padding: 12px; border: 1px solid #fca5a5; border-radius: 4px;'>" . htmlspecialchars($feedbackText) . "</div>
            </div>
            <div style='background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px; margin: 20px 0; font-size: 13px;'>
                <table style='width: 100%; border-collapse: collapse;'>
                    <tr>
                        <td style='padding: 4px 0; color: #64748b; width: 140px;'><strong>Project Title:</strong></td>
                        <td style='padding: 4px 0; color: #0f172a;'><strong>" . htmlspecialchars($data['plan_title']) . "</strong></td>
                    </tr>
                    <tr>
                        <td style='padding: 4px 0; color: #64748b;'><strong>Proposed Duration:</strong></td>
                        <td style='padding: 4px 0; color: #0f172a;'>" . (int)$data['duration_weeks'] . " Weeks</td>
                    </tr>
                    <tr>
                        <td style='padding: 4px 0; color: #64748b;'><strong>Reviewed By:</strong></td>
                        <td style='padding: 4px 0; color: #0f172a;'>" . htmlspecialchars($supervisorName) . "</td>
                    </tr>
                </table>
            </div>
            <p style='font-size: 14px; line-height: 1.6;'>
                As Group Leader, please adjust the project duration and week-by-week tasks according to your supervisor's instructions, then resubmit the plan for review:
            </p>
            <div style='text-align: center; margin: 28px 0;'>
                <a href='" . htmlspecialchars($revisionLink) . "' style='background-color: #ef4444; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 14px; display: inline-block;'>
                    Revise &amp; Resubmit Weekly Plan &rarr;
                </a>
            </div>
            <p style='font-size: 12px; color: #94a3b8; border-top: 1px solid #f1f5f9; padding-top: 16px; margin-top: 24px;'>
                Secure Revision Link: <a href='" . htmlspecialchars($revisionLink) . "' style='color: #ef4444; word-break: break-all;'>" . htmlspecialchars($revisionLink) . "</a>
            </p>
        </div>";

        $bodyPlain = "GradTrack — Weekly Project Plan Revision Requested\n\n"
            . "Dear {$leaderName},\n\n"
            . "Your Primary Supervisor ({$supervisorName}) has reviewed your proposed weekly project schedule for \"{$data['plan_title']}\" and requested adjustments.\n\n"
            . "Supervisor Written Feedback:\n"
            . "--------------------------------------------------\n"
            . "{$feedbackText}\n"
            . "--------------------------------------------------\n\n"
            . "Project Title: {$data['plan_title']}\n"
            . "Proposed Duration: {$data['duration_weeks']} Weeks\n"
            . "Reviewed By: {$supervisorName}\n\n"
            . "Please revise your duration and weekly tasks at: {$revisionLink}\n\n"
            . "GradTrack FYP Management System";

        $enqueued = EmailQueueService::enqueue(
            'weekly_plan_rejected',
            (int)$data['leader_id'],
            $data['leader_email'],
            $subject,
            $bodyHtml,
            $bodyPlain,
            $idempotencyKey
        );

        return ['success' => (bool)$enqueued];
    }

    /**
     * Notify ONLY the Group Leader when the weekly project plan is approved.
     * Includes project title, approved duration, supervisor name, approval date, and secure weekly tasks link.
     */
    public static function notifyPlanApproved(int $planId, int $supervisorUserId): array
    {
        $sql = "SELECT pp.`id` AS `plan_id`, pp.`version_no`, pp.`title` AS `plan_title`, pp.`duration_weeks`, pp.`approved_at`,
                       fg.`id` AS `group_id`, fg.`title` AS `group_name`, fg.`group_code`,
                       leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       sup.`name` AS `supervisor_name`
                FROM `project_plans` pp
                JOIN `fyp_groups` fg ON pp.`group_id` = fg.`id`
                LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                LEFT JOIN `users` sup ON sup.`id` = ?
                WHERE pp.`id` = ?
                LIMIT 1";
        $data = Database::fetchOne($sql, [$supervisorUserId, $planId]);

        if (!$data || empty($data['leader_email'])) {
            Logger::error("[PlanningNotificationService] Leader data not found for Plan #{$planId} approval notification.");
            return ['success' => false, 'message' => 'Group leader email not found.'];
        }

        $baseUrl = self::getBaseUrl();
        $tasksLink = "{$baseUrl}/student/tasks/manage";
        $supervisorName = trim($data['supervisor_name'] ?? 'Primary Supervisor');
        $leaderName = trim($data['leader_name'] ?? 'Group Leader');
        $versionNo = (int)$data['version_no'];
        $approvalDate = !empty($data['approved_at'])
            ? date('M d, Y · h:i A', strtotime($data['approved_at']))
            : date('M d, Y · h:i A');

        $idempotencyKey = "plan_app_{$planId}_v{$versionNo}_" . time();
        $subject = "GradTrack — Congratulations! Weekly Project Plan Approved ({$data['group_code']})";

        $bodyHtml = "
        <div style='font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; max-width: 620px; margin: 0 auto; padding: 24px; color: #1e293b; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px;'>
            <div style='border-bottom: 2px solid #10b981; padding-bottom: 12px; margin-bottom: 20px;'>
                <h2 style='color: #10b981; margin: 0; font-size: 20px;'>GradTrack — Weekly Project Plan Approved!</h2>
                <p style='color: #64748b; margin: 4px 0 0 0; font-size: 13px;'>Final Year Project Management System</p>
            </div>
            <p style='font-size: 15px;'>Dear <strong>" . htmlspecialchars($leaderName) . "</strong>,</p>
            <p style='font-size: 14px; line-height: 1.6;'>
                Great news! Your Primary Supervisor, <strong>" . htmlspecialchars($supervisorName) . "</strong>, has officially approved the proposed weekly project plan for <strong>" . htmlspecialchars($data['plan_title']) . "</strong>.
            </p>
            <div style='background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 16px; margin: 20px 0;'>
                <h4 style='color: #15803d; margin: 0 0 10px 0; font-size: 14px;'>Official Project Schedule Details:</h4>
                <table style='width: 100%; font-size: 13px; border-collapse: collapse;'>
                    <tr>
                        <td style='padding: 4px 0; color: #166534; width: 140px;'><strong>Project Title:</strong></td>
                        <td style='padding: 4px 0; color: #0f172a;'><strong>" . htmlspecialchars($data['plan_title']) . "</strong></td>
                    </tr>
                    <tr>
                        <td style='padding: 4px 0; color: #166534;'><strong>Approved Duration:</strong></td>
                        <td style='padding: 4px 0; color: #0f172a;'><strong>" . (int)$data['duration_weeks'] . " Weeks</strong></td>
                    </tr>
                    <tr>
                        <td style='padding: 4px 0; color: #166534;'><strong>Approved By:</strong></td>
                        <td style='padding: 4px 0; color: #0f172a;'>" . htmlspecialchars($supervisorName) . "</td>
                    </tr>
                    <tr>
                        <td style='padding: 4px 0; color: #166534;'><strong>Approval Date:</strong></td>
                        <td style='padding: 4px 0; color: #0f172a;'>" . htmlspecialchars($approvalDate) . "</td>
                    </tr>
                </table>
            </div>
            <p style='font-size: 14px; line-height: 1.6;'>
                Your weekly development tasks have now been activated in GradTrack. As Group Leader, you can now assign tasks to team members, upload deliverables, and track weekly progress toward your Final Documentation Submission in Week " . (int)$data['duration_weeks'] . ".
            </p>
            <div style='text-align: center; margin: 28px 0;'>
                <a href='" . htmlspecialchars($tasksLink) . "' style='background-color: #10b981; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: 600; font-size: 14px; display: inline-block;'>
                    Go to Weekly Project Tasks &rarr;
                </a>
            </div>
            <p style='font-size: 12px; color: #94a3b8; border-top: 1px solid #f1f5f9; padding-top: 16px; margin-top: 24px;'>
                Direct Link: <a href='" . htmlspecialchars($tasksLink) . "' style='color: #10b981; word-break: break-all;'>" . htmlspecialchars($tasksLink) . "</a>
            </p>
        </div>";

        $bodyPlain = "GradTrack — Weekly Project Plan Approved!\n\n"
            . "Dear {$leaderName},\n\n"
            . "Your Primary Supervisor ({$supervisorName}) has officially approved the proposed weekly project plan for \"{$data['plan_title']}\".\n\n"
            . "Project Title: {$data['plan_title']}\n"
            . "Approved Duration: {$data['duration_weeks']} Weeks\n"
            . "Approved By: {$supervisorName}\n"
            . "Approval Date: {$approvalDate}\n\n"
            . "Your weekly tasks are now active. Manage them at: {$tasksLink}\n\n"
            . "GradTrack FYP Management System";

        $enqueued = EmailQueueService::enqueue(
            'weekly_plan_approved',
            (int)$data['leader_id'],
            $data['leader_email'],
            $subject,
            $bodyHtml,
            $bodyPlain,
            $idempotencyKey
        );

        return ['success' => (bool)$enqueued];
    }
}
