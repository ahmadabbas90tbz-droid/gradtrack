<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

class SchedulerService
{
    /**
     * Compute academic weekly cycle boundaries around a reference point (default: now).
     * Cycle runs Tuesday 00:00:00 PKT to Monday 23:59:59 PKT.
     */
    public static function getAcademicWeeklyCycle(?DateTimeInterface $ref = null): array
    {
        $tzPkt = new DateTimeZone(Config::get('app.timezone', 'Asia/Karachi'));
        $tzUtc = new DateTimeZone('UTC');

        $nowPkt = $ref ? (new DateTime($ref->format('Y-m-d H:i:s'), $ref->getTimezone()))->setTimezone($tzPkt) : new DateTime('now', $tzPkt);

        // Day of week: 1 = Monday, 2 = Tuesday, ..., 7 = Sunday
        $dayOfWeek = (int)$nowPkt->format('N');

        $tuesdayPkt = clone $nowPkt;
        if ($dayOfWeek === 1) { // Monday -> belongs to the cycle that started last Tuesday (-6 days)
            $tuesdayPkt->modify('-6 days');
        } else { // Tuesday through Sunday
            $offset = $dayOfWeek - 2;
            $tuesdayPkt->modify("-{$offset} days");
        }
        $tuesdayPkt->setTime(0, 0, 0);

        $mondayPkt = clone $tuesdayPkt;
        $mondayPkt->modify('+6 days');
        $mondayPkt->setTime(23, 59, 59);

        // Convert cycle boundaries to UTC
        $tuesdayUtc = (clone $tuesdayPkt)->setTimezone($tzUtc);
        $mondayUtc = (clone $mondayPkt)->setTimezone($tzUtc);

        return [
            'tuesday_pkt_date' => $tuesdayPkt->format('Y-m-d'),
            'tuesday_pkt_datetime' => $tuesdayPkt->format('Y-m-d H:i:s'),
            'monday_pkt_datetime' => $mondayPkt->format('Y-m-d H:i:s'),
            'cycle_start_utc' => $tuesdayUtc->format('Y-m-d H:i:s'),
            'cycle_end_utc' => $mondayUtc->format('Y-m-d H:i:s'),
            'standard_deadline_pkt_formatted' => $mondayPkt->format('l, M d, Y \a\t h:i A \P\K\T'),
            'is_saturday' => ((int)$nowPkt->format('N') === 6),
            'current_hour_pkt' => (int)$nowPkt->format('G'),
            'now_pkt' => $nowPkt->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Check if Saturday 6:00 PM PKT reminder window is active.
     */
    public static function isSaturdayReminderDue(?DateTimeInterface $ref = null): bool
    {
        $cycle = self::getAcademicWeeklyCycle($ref);
        $targetHour = (int)Config::get('settings.saturday_reminder_hour', 18);
        return ($cycle['is_saturday'] && $cycle['current_hour_pkt'] >= $targetHour);
    }

    /**
     * Fetch all outstanding weekly tasks requiring Saturday reminder for students.
     * Criteria:
     * - State in ('pending', 'in_progress', 'changes_requested')
     * - Has assigned student who is active
     * - Task cycle matches current cycle or has passed/approaching deadline without submission
     * - Excludes submitted, approved, cancelled
     * - Saving draft progress alone does NOT exclude a task.
     */
    public static function getPendingTasksForReminder(array $cycle): array
    {
        $sql = "SELECT wt.*, u.`name` AS `student_name`, u.`email` AS `student_email`,
                       fg.`title` AS `group_name`, fg.`group_code`,
                       fc.`name` AS `class_name`, fc.`class_code`,
                       sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`
                FROM `weekly_tasks` wt
                JOIN `users` u ON wt.`assignee_student_id` = u.`id`
                JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `users` sup ON wt.`supervisor_id` = sup.`id`
                WHERE wt.`assignee_student_id` IS NOT NULL
                  AND u.`status` = 'active'
                  AND wt.`state` IN ('pending', 'in_progress', 'changes_requested')
                  AND (
                      wt.`week_start_date` = ?
                      OR (wt.`due_at` <= ? AND wt.`state` NOT IN ('submitted', 'approved', 'cancelled'))
                  )
                ORDER BY u.`id` ASC, wt.`week_number` ASC, wt.`due_at` ASC";

        $tasks = Database::fetchAll($sql, [
            $cycle['tuesday_pkt_date'],
            $cycle['cycle_end_utc']
        ]);

        $tzPkt = new DateTimeZone(Config::get('app.timezone', 'Asia/Karachi'));
        $tzUtc = new DateTimeZone('UTC');

        // Group tasks by student ID
        $students = [];
        foreach ($tasks as $t) {
            $studentId = (int)$t['assignee_student_id'];
            if (!isset($students[$studentId])) {
                $students[$studentId] = [
                    'student_id' => $studentId,
                    'student_name' => $t['student_name'],
                    'student_email' => $t['student_email'],
                    'tasks' => [],
                ];
            }

            // Format deadline in PKT
            $dueUtc = new DateTime($t['due_at'], $tzUtc);
            $duePkt = clone $dueUtc;
            $duePkt->setTimezone($tzPkt);
            $t['due_at_pkt_formatted'] = $duePkt->format('M d, Y h:i A');

            // Revision deadline if applicable
            if (!empty($t['revision_due_at'])) {
                $revUtc = new DateTime($t['revision_due_at'], $tzUtc);
                $revPkt = clone $revUtc;
                $revPkt->setTimezone($tzPkt);
                $t['revision_due_at_pkt_formatted'] = $revPkt->format('M d, Y h:i A');
            } else {
                $t['revision_due_at_pkt_formatted'] = null;
            }

            $students[$studentId]['tasks'][] = $t;
        }

        return $students;
    }

    /**
     * Dispatch Saturday Reminders to students with pending weekly tasks.
     * Enqueues ONE consolidated email per student with unique idempotency keys.
     * Creates deduplicated in-app notifications.
     */
    public static function runSaturdayReminders(bool $force = false, ?DateTimeInterface $ref = null): array
    {
        $logId = self::logJobStart('saturday_reminders');
        $cycle = self::getAcademicWeeklyCycle($ref);

        if (!$force && !self::isSaturdayReminderDue($ref)) {
            self::logJobFinish($logId, 'success', 0, [
                'skipped' => true,
                'reason' => 'Scheduled for Saturday at 6:00 PM PKT. Current PKT time: ' . $cycle['now_pkt'],
            ]);
            return [
                'success' => true,
                'executed' => false,
                'reason' => 'Not Saturday 18:00 PKT yet. Use force=true to trigger manually.',
                'students_count' => 0,
                'tasks_count' => 0,
                'emails_enqueued' => 0,
            ];
        }

        $studentsWithTasks = self::getPendingTasksForReminder($cycle);

        $emailsEnqueued = 0;
        $notificationsCreated = 0;
        $totalTasksCount = 0;

        foreach ($studentsWithTasks as $studentId => $studentData) {
            $tasks = $studentData['tasks'];
            $totalTasksCount += count($tasks);

            // 1. Build Consolidated Email Content
            $subject = "GradTrack — Your Weekly FYP Tasks Are Pending";

            // Plain text body
            $plain = "GradTrack — FYP Management System\n\n";
            $plain .= "Dear {$studentData['student_name']},\n\n";
            $plain .= "Your assigned FYP tasks for this week are still pending.\n\n";
            $plain .= "Pending Tasks:\n";
            foreach ($tasks as $i => $task) {
                $idx = $i + 1;
                $deadlineNote = !empty($task['revision_due_at_pkt_formatted'])
                    ? "Revision Deadline: {$task['revision_due_at_pkt_formatted']} PKT"
                    : "Deadline: {$task['due_at_pkt_formatted']} PKT";

                $plain .= "{$idx}. {$task['title']} ({$task['group_code']})\n";
                $plain .= "   Deliverable: {$task['expected_deliverable']}\n";
                $plain .= "   {$deadlineNote}\n";
                if ($task['state'] === 'changes_requested') {
                    $plain .= "   Status: Changes Requested by Supervisor\n";
                } elseif ($task['state'] === 'in_progress') {
                    $plain .= "   Status: In Progress (Draft: {$task['progress_percent']}%)\n";
                } else {
                    $plain .= "   Status: Pending\n";
                }
                $plain .= "\n";
            }
            $plain .= "Please complete your assigned tasks and submit your progress through GradTrack before the applicable deadline.\n\n";
            $plain .= "Standard Weekly Deadline: Monday, 11:59 PM PKT.\n";
            $plain .= "If a task has a Supervisor-defined revision deadline, clearly adhere to that task's actual revision deadline instead.\n\n";
            $plain .= "Regards,\nGradTrack — FYP Management System\n";

            // HTML body
            $html = "<!DOCTYPE html><html><head><meta charset='UTF-8'></head><body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>";
            $html .= "<div style='max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>";
            $html .= "<div style='background: #0284c7; color: white; padding: 15px; border-radius: 6px; text-align: center;'>";
            $html .= "<h2 style='margin: 0;'>GradTrack Reminder</h2>";
            $html .= "<p style='margin: 5px 0 0 0; font-size: 14px;'>Weekly FYP Task Submissions Pending</p>";
            $html .= "</div>";
            $html .= "<p style='margin-top: 20px;'>Dear <strong>" . htmlspecialchars($studentData['student_name'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>";
            $html .= "<p>Your assigned FYP tasks for this week are still pending.</p>";
            $html .= "<h4 style='color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 6px;'>Pending Tasks (" . count($tasks) . "):</h4>";
            $html .= "<ol style='padding-left: 20px;'>";
            foreach ($tasks as $task) {
                $deadlineBadge = !empty($task['revision_due_at_pkt_formatted'])
                    ? "<span style='color: #d97706; font-weight: bold;'>Revision Deadline: " . htmlspecialchars($task['revision_due_at_pkt_formatted'], ENT_QUOTES, 'UTF-8') . " PKT</span>"
                    : "<span style='color: #475569;'>Deadline: " . htmlspecialchars($task['due_at_pkt_formatted'], ENT_QUOTES, 'UTF-8') . " PKT</span>";

                $stateBadge = "";
                if ($task['state'] === 'changes_requested') {
                    $stateBadge = "<span style='background: #fef3c7; color: #b45309; padding: 2px 6px; border-radius: 4px; font-size: 12px;'>Changes Requested</span>";
                } elseif ($task['state'] === 'in_progress') {
                    $stateBadge = "<span style='background: #e0f2fe; color: #0369a1; padding: 2px 6px; border-radius: 4px; font-size: 12px;'>In Progress (" . (int)$task['progress_percent'] . "%)</span>";
                } else {
                    $stateBadge = "<span style='background: #f1f5f9; color: #475569; padding: 2px 6px; border-radius: 4px; font-size: 12px;'>Pending</span>";
                }

                $html .= "<li style='margin-bottom: 12px;'>";
                $html .= "<strong>" . htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') . "</strong> " . $stateBadge . "<br>";
                $html .= "<small style='color: #64748b;'>Deliverable: " . htmlspecialchars($task['expected_deliverable'], ENT_QUOTES, 'UTF-8') . "</small><br>";
                $html .= "<small>" . $deadlineBadge . "</small>";
                $html .= "</li>";
            }
            $html .= "</ol>";
            $html .= "<div style='background: #f8fafc; border-left: 4px solid #0284c7; padding: 12px; margin: 20px 0;'>";
            $html .= "<p style='margin: 0; font-size: 13px;'><strong>Standard Weekly Deadline:</strong> Monday, 11:59 PM PKT.<br>";
            $html .= "If a task has a Supervisor-defined revision deadline, clearly display that task's actual revision deadline instead.</p>";
            $html .= "</div>";
            $html .= "<p style='font-size: 13px; color: #64748b;'>Please sign in to GradTrack to update and submit your work on time.</p>";
            $html .= "<p style='margin-top: 25px; border-top: 1px solid #e2e8f0; padding-top: 15px; font-size: 12px; color: #94a3b8;'>Regards,<br><strong>GradTrack — FYP Management System</strong></p>";
            $html .= "</div></body></html>";

            // 2. Enqueue Consolidated Email with Idempotency Key
            $idempotencyKey = "weekly-reminder:{$cycle['tuesday_pkt_date']}:{$studentId}";

            $enqueuedId = EmailQueueService::enqueue(
                'weekly_reminder',
                $studentId,
                $studentData['student_email'],
                $subject,
                $html,
                $plain,
                $idempotencyKey
            );

            if ($enqueuedId) {
                $emailsEnqueued++;
            }

            // 3. Deduplicated In-App Notification
            $notifKey = "Weekly FYP Tasks Pending ({$cycle['tuesday_pkt_date']})";
            $existingNotif = Database::fetchOne(
                "SELECT `id` FROM `notifications` WHERE `user_id` = ? AND `type` = 'weekly_reminder' AND `title` = ?",
                [$studentId, $notifKey]
            );

            if (!$existingNotif) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'weekly_reminder', ?, ?)",
                    [
                        $studentId,
                        $notifKey,
                        "You have " . count($tasks) . " pending FYP task(s) for this week due by Monday 11:59 PM PKT."
                    ]
                );
                $notificationsCreated++;
            }
        }

        $summary = [
            'cycle_tuesday_pkt' => $cycle['tuesday_pkt_date'],
            'students_reminded' => count($studentsWithTasks),
            'tasks_count' => $totalTasksCount,
            'emails_enqueued' => $emailsEnqueued,
            'notifications_created' => $notificationsCreated,
        ];

        self::logJobFinish($logId, 'success', $emailsEnqueued, $summary);

        return [
            'success' => true,
            'executed' => true,
            'cycle' => $cycle,
            'students_count' => count($studentsWithTasks),
            'tasks_count' => $totalTasksCount,
            'emails_enqueued' => $emailsEnqueued,
            'notifications_created' => $notificationsCreated,
            'summary' => $summary,
        ];
    }

    /**
     * Check, detect, and flag overdue tasks.
     * Rules:
     * 1. Task in ('pending', 'in_progress', 'changes_requested') and effective due date < UTC_TIMESTAMP() -> overdue.
     * 2. Submitted tasks awaiting Supervisor review must NOT be marked overdue.
     * 3. Approved tasks are never overdue.
     * 4. Cancelled tasks are excluded.
     * 5. Revision deadline takes priority over original deadline.
     */
    public static function checkAndFlagOverdueTasks(): array
    {
        $logId = self::logJobStart('deadline_overdue_check');

        // 1. Flag newly overdue tasks
        $sqlNewlyOverdue = "SELECT wt.*, u.`name` AS `student_name`, u.`id` AS `student_id`,
                                   sup.`id` AS `supervisor_id`, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`
                            FROM `weekly_tasks` wt
                            JOIN `users` u ON wt.`assignee_student_id` = u.`id`
                            JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
                            JOIN `users` sup ON wt.`supervisor_id` = sup.`id`
                            WHERE wt.`is_overdue` = 0
                              AND wt.`state` IN ('pending', 'in_progress', 'changes_requested')
                              AND COALESCE(wt.`revision_due_at`, wt.`due_at`) < UTC_TIMESTAMP()";

        $overdueTasks = Database::fetchAll($sqlNewlyOverdue);
        $flaggedCount = 0;

        foreach ($overdueTasks as $task) {
            $taskId = (int)$task['id'];

            // Mark as overdue
            Database::execute("UPDATE `weekly_tasks` SET `is_overdue` = 1, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?", [$taskId]);
            $flaggedCount++;

            // Student in-app alert
            $existingStuAlert = Database::fetchOne(
                "SELECT `id` FROM `notifications` WHERE `user_id` = ? AND `type` = 'task_overdue' AND `source_id` = ?",
                [(int)$task['student_id'], $taskId]
            );
            if (!$existingStuAlert) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`)
                     VALUES (?, 'task_overdue', 'Task Overdue Notice', ?, ?)",
                    [
                        (int)$task['student_id'],
                        "The submission deadline for task \"{$task['title']}\" has passed without a submission.",
                        $taskId
                    ]
                );
            }

            // Supervisor in-app alert
            $existingSupAlert = Database::fetchOne(
                "SELECT `id` FROM `notifications` WHERE `user_id` = ? AND `type` = 'task_overdue_supervisor' AND `source_id` = ?",
                [(int)$task['supervisor_id'], $taskId]
            );
            if (!$existingSupAlert) {
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`, `source_id`)
                     VALUES (?, 'task_overdue_supervisor', 'Student Task Overdue Alert', ?, ?)",
                    [
                        (int)$task['supervisor_id'],
                        "Student {$task['student_name']} has not submitted task \"{$task['title']}\" ({$task['group_name']}) past the deadline.",
                        $taskId
                    ]
                );
            }
        }

        // 2. Clear overdue flag for submitted, approved, or cancelled tasks (e.g. submitted timely or approved)
        $cleared = Database::execute(
            "UPDATE `weekly_tasks` 
             SET `is_overdue` = 0, `updated_at` = UTC_TIMESTAMP() 
             WHERE `is_overdue` = 1 AND `state` IN ('submitted', 'approved', 'cancelled')"
        );

        $summary = [
            'flagged_overdue' => $flaggedCount,
            'cleared_overdue' => $cleared,
        ];

        self::logJobFinish($logId, 'success', $flaggedCount, $summary);

        return [
            'success' => true,
            'flagged_count' => $flaggedCount,
            'cleared_count' => $cleared,
        ];
    }

    /**
     * Master Scheduler entry point.
     * Executes deadline check, Saturday reminders (if due or forced), and email queue worker.
     */
    public static function runMasterScheduler(bool $forceReminders = false, int $emailLimit = 20): array
    {
        $logId = self::logJobStart('master_scheduler');

        $overdueResult = self::checkAndFlagOverdueTasks();
        $reminderResult = self::runSaturdayReminders($forceReminders);
        $meetingReminderResult = ['checked' => 0, 'reminded_meetings' => 0, 'queued_emails' => 0];
        try {
            if (class_exists(\App\Services\MeetingService::class)) {
                $meetingReminderResult = \App\Services\MeetingService::processDueMeetingReminders();
            }
        } catch (\Throwable $e) {
            Logger::error('[SchedulerService::runMasterScheduler] Meeting reminders skipped: ' . $e->getMessage());
        }
        $emailResult = EmailQueueService::processQueue($emailLimit);

        $summary = [
            'overdue' => $overdueResult,
            'reminders' => $reminderResult,
            'meeting_reminders' => $meetingReminderResult,
            'email_worker' => $emailResult,
        ];

        self::logJobFinish($logId, 'success', $emailResult['sent'] ?? 0, $summary);

        return [
            'success' => true,
            'timestamp' => date('Y-m-d H:i:s T'),
            'results' => $summary,
        ];
    }

    /**
     * Log the beginning of a scheduled job in scheduler_logs.
     */
    private static function logJobStart(string $jobName): int
    {
        try {
            Database::execute(
                "INSERT INTO `scheduler_logs` (`job_name`, `started_at`, `status`)
                 VALUES (?, UTC_TIMESTAMP(), 'running')",
                [$jobName]
            );
            return (int)Database::lastInsertId();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Log job completion in scheduler_logs.
     */
    private static function logJobFinish(int $logId, string $status, int $count, array $details, ?string $errorMessage = null): void
    {
        if ($logId <= 0) return;
        try {
            Database::execute(
                "UPDATE `scheduler_logs`
                 SET `finished_at` = UTC_TIMESTAMP(), `status` = ?, `processed_count` = ?, `details_json` = ?, `error_message` = ?
                 WHERE `id` = ?",
                [
                    $status,
                    $count,
                    json_encode($details, JSON_UNESCAPED_SLASHES),
                    $errorMessage,
                    $logId
                ]
            );
        } catch (\Throwable $e) {
            // Non-blocking log update
        }
    }
}
