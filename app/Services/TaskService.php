<?php

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use DateTime;
use DateTimeZone;
use RuntimeException;

class TaskService
{
    /**
     * Storage directory for private task evidence files.
     */
    private static function getEvidenceStorageDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/private/evidence';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Calculate hybrid skill-based recommendation scores for all eligible members of a task's FYP group.
     * Formula: 50% Skill Coverage + 20% Proficiency Suitability + 20% Current Workload + 10% Past Performance.
     */
    public static function calculateStudentTaskRecommendations(int $taskId, int $supervisorId): array
    {
        // 1. Fetch task details
        $task = Database::fetchOne(
            "SELECT wt.*, fg.`supervisor_id`, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`, fg.`group_code`
             FROM `weekly_tasks` wt
             JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
             WHERE wt.`id` = ?",
            [$taskId]
        );

        if (!$task) {
            throw new RuntimeException("Weekly task not found.");
        }

        if ((int)$task['supervisor_id'] !== $supervisorId) {
            throw new RuntimeException("Forbidden: You are not authorized to manage tasks for this group.");
        }

        $groupId = (int)$task['group_id'];

        // 2. Fetch task required skills
        $requiredSkills = Database::fetchAll(
            "SELECT trs.*, s.`name` AS `skill_name`, s.`category`
             FROM `task_required_skills` trs
             JOIN `skills` s ON trs.`skill_id` = s.`id`
             WHERE trs.`task_id` = ?",
            [$taskId]
        );

        $profWeights = ['beginner' => 1, 'intermediate' => 2, 'advanced' => 3];

        // 3. Fetch all active, approved group members
        $members = Database::fetchAll(
            "SELECT gm.`student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no`
             FROM `group_members` gm
             JOIN `users` u ON gm.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE gm.`group_id` = ? AND gm.`is_active` = 1 AND u.`status` = 'active'",
            [$groupId]
        );

        if (empty($members)) {
            throw new RuntimeException("No active approved students found in this FYP group.");
        }

        $recommendations = [];

        foreach ($members as $m) {
            $studentId = (int)$m['student_id'];

            // Fetch student's registered skills
            $studentSkillsRaw = Database::fetchAll(
                "SELECT ss.`skill_id`, ss.`proficiency`, s.`name` AS `skill_name`
                 FROM `student_skills` ss
                 JOIN `skills` s ON ss.`skill_id` = s.`id`
                 WHERE ss.`student_id` = ?",
                [$studentId]
            );

            $studentSkills = [];
            foreach ($studentSkillsRaw as $sk) {
                $studentSkills[(int)$sk['skill_id']] = [
                    'name' => $sk['skill_name'],
                    'proficiency' => $sk['proficiency'],
                    'level' => $profWeights[$sk['proficiency']] ?? 1,
                ];
            }

            // A. Component 1: Skill Coverage (50%)
            $matchedSkills = [];
            $missingSkills = [];
            $totalReq = count($requiredSkills);

            if ($totalReq === 0) {
                $skillCoverage = 1.0;
                $proficiencySuitability = 1.0;
            } else {
                $matchedCount = 0;
                $profSum = 0.0;

                foreach ($requiredSkills as $req) {
                    $reqId = (int)$req['skill_id'];
                    $reqProf = $req['min_proficiency'];
                    $reqLevel = $profWeights[$reqProf] ?? 1;

                    if (isset($studentSkills[$reqId])) {
                        $matchedCount++;
                        $stuLevel = $studentSkills[$reqId]['level'];
                        $suitability = min(1.0, $stuLevel / max(1, $reqLevel));
                        $profSum += $suitability;

                        $matchedSkills[] = [
                            'name' => $req['skill_name'],
                            'student_prof' => $studentSkills[$reqId]['proficiency'],
                            'required_prof' => $reqProf,
                            'suitability' => round($suitability * 100, 1),
                        ];
                    } else {
                        $missingSkills[] = [
                            'name' => $req['skill_name'],
                            'required_prof' => $reqProf,
                        ];
                    }
                }

                $skillCoverage = $matchedCount / max(1, $totalReq);
                $proficiencySuitability = ($matchedCount > 0) ? ($profSum / $totalReq) : 0.0;
            }

            // B. Component 2: Current Workload Availability (20%)
            // Count active unfinished tasks assigned to this student
            $activeTaskCount = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `weekly_tasks` 
                 WHERE `assignee_student_id` = ? AND `state` IN ('pending', 'in_progress', 'changes_requested') AND `id` != ?",
                [$studentId, $taskId]
            );

            // Workload score: 0 active tasks = 1.0, -0.25 for each active task (clamped to 0.0)
            $workloadScore = max(0.0, 1.0 - ($activeTaskCount * 0.25));

            // C. Component 3: Previous Task Performance (10%)
            // Query past reviewed submissions
            $performanceData = Database::fetchOne(
                "SELECT 
                    COUNT(tr.`id`) AS `total_reviews`,
                    SUM(CASE WHEN tr.`decision` = 'approved' AND ts.`is_late` = 0 THEN 1 ELSE 0 END) AS `on_time_approved`
                 FROM `task_submissions` ts
                 JOIN `task_reviews` tr ON tr.`task_submission_id` = ts.`id`
                 WHERE ts.`student_id` = ?",
                [$studentId]
            );

            $totalReviews = (int)($performanceData['total_reviews'] ?? 0);
            $onTimeApproved = (int)($performanceData['on_time_approved'] ?? 0);

            if ($totalReviews === 0) {
                // Neutral baseline for students without prior submission history: 50%
                $performanceScore = 0.50;
                $performanceExplanation = "Neutral baseline (no prior completed tasks)";
            } else {
                $performanceScore = $onTimeApproved / max(1, $totalReviews);
                $performanceExplanation = "{$onTimeApproved} of {$totalReviews} tasks completed on time & approved";
            }

            // D. Total Hybrid Score: (50% * Coverage) + (20% * Suitability) + (20% * Workload) + (10% * Performance)
            $totalScore = (50.0 * $skillCoverage) +
                          (20.0 * $proficiencySuitability) +
                          (20.0 * $workloadScore) +
                          (10.0 * $performanceScore);

            $totalScore = round($totalScore, 1);

            $recommendations[] = [
                'student_id' => $studentId,
                'student_name' => $m['student_name'],
                'student_email' => $m['student_email'],
                'roll_no' => $m['roll_no'] ?? 'N/A',
                'is_current_assignee' => ((int)$task['assignee_student_id'] === $studentId),
                'total_score' => $totalScore,
                'final_score' => $totalScore,
                'rank' => 1,
                'breakdown' => [
                    'coverage_score' => round($skillCoverage * 50, 1),
                    'proficiency_score' => round($proficiencySuitability * 20, 1),
                    'workload_score' => round($workloadScore * 20, 1),
                    'performance_score' => round($performanceScore * 10, 1),
                    'active_tasks' => $activeTaskCount,
                    'performance_summary' => $performanceExplanation,
                    'matched_skills' => $matchedSkills,
                    'missing_skills' => $missingSkills,
                ],
                'components' => [
                    'skill_coverage_score' => round($skillCoverage * 100, 1),
                    'proficiency_suitability_score' => round($proficiencySuitability * 100, 1),
                    'workload_availability_score' => round($workloadScore * 100, 1),
                    'previous_performance_score' => round($performanceScore * 100, 1),
                    'active_unfinished_tasks' => $activeTaskCount,
                    'matched_skills_count' => count($matchedSkills),
                    'required_skills_count' => count($requiredSkills),
                    'historical_completed_tasks' => $totalReviews,
                    'historical_on_time_tasks' => $onTimeApproved,
                ],
            ];
        }

        // Sort candidates by total score descending, then coverage, then least active tasks
        usort($recommendations, function ($a, $b) {
            if ($b['total_score'] !== $a['total_score']) {
                return $b['total_score'] <=> $a['total_score'];
            }
            if ($b['breakdown']['coverage_score'] !== $a['breakdown']['coverage_score']) {
                return $b['breakdown']['coverage_score'] <=> $a['breakdown']['coverage_score'];
            }
            return $a['breakdown']['active_tasks'] <=> $b['breakdown']['active_tasks'];
        });

        foreach ($recommendations as $idx => &$recItem) {
            $recItem['rank'] = $idx + 1;
        }
        unset($recItem);

        return [
            'task' => $task,
            'required_skills' => $requiredSkills,
            'recommendations' => $recommendations,
        ];
    }

    /**
     * Assign a task to an eligible group member with snapshot recording.
     * Enforces explicit Supervisor confirmation.
     */
    public static function assignTask(int $taskId, int $assigneeStudentId, int $supervisorId): array
    {
        $task = Database::fetchOne(
            "SELECT wt.*, fg.`supervisor_id`, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`
             FROM `weekly_tasks` wt
             JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
             WHERE wt.`id` = ?",
            [$taskId]
        );

        if (!$task) {
            throw new RuntimeException("Weekly task not found.");
        }

        if ((int)$task['supervisor_id'] !== $supervisorId) {
            throw new RuntimeException("Forbidden: You are not authorized to assign tasks for this group.");
        }

        $groupId = (int)$task['group_id'];

        // Verify that the chosen student is an active member of this FYP group
        $isMember = Database::fetchOne(
            "SELECT `id` FROM `group_members` 
             WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
            [$groupId, $assigneeStudentId]
        );

        if (!$isMember) {
            throw new RuntimeException("Invalid Assignee: The selected student is not an active member of this FYP group.");
        }

        // Calculate recommendations snapshot before saving assignment
        $recData = self::calculateStudentTaskRecommendations($taskId, $supervisorId);
        $studentRec = null;
        foreach ($recData['recommendations'] as $r) {
            if ($r['student_id'] === $assigneeStudentId) {
                $studentRec = $r;
                break;
            }
        }

        Database::beginTransaction();
        try {
            // Update weekly_tasks
            Database::execute(
                "UPDATE `weekly_tasks` SET `assignee_student_id` = ?, `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
                [$assigneeStudentId, $taskId]
            );

            // Update project_planned_tasks if linked
            Database::execute(
                "UPDATE `project_planned_tasks` SET `assigned_student_id` = ? WHERE `weekly_task_id` = ?",
                [$assigneeStudentId, $taskId]
            );

            // Record recommendation snapshot
            if ($studentRec) {
                Database::execute(
                    "INSERT INTO `recommendation_snapshots` (`task_id`, `student_id`, `score`, `components_json`)
                     VALUES (?, ?, ?, ?)",
                    [
                        $taskId,
                        $assigneeStudentId,
                        $studentRec['total_score'],
                        json_encode($studentRec['breakdown'])
                    ]
                );
            }

            // In-app notification for the assigned student
            $tzPkt = new DateTimeZone('Asia/Karachi');
            $dueDt = new DateTime($task['due_at'], new DateTimeZone('UTC'));
            $dueDt->setTimezone($tzPkt);
            $duePktFormatted = $dueDt->format('M d, Y h:i A');

            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'task_assigned', 'New Task Assigned', ?)",
                [
                    $assigneeStudentId,
                    "You have been assigned task: \"{$task['title']}\" (Week {$task['week_number']}). Submission deadline is {$duePktFormatted} PKT."
                ]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'TASK_ASSIGNED', 'weekly_tasks', ?, ?, ?)",
                [
                    $supervisorId,
                    $taskId,
                    json_encode([
                        'group_id' => $groupId,
                        'assignee_id' => $assigneeStudentId,
                        'task_title' => $task['title'],
                        'week_number' => $task['week_number'],
                        'match_score' => $studentRec['total_score'] ?? null
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'task_id' => $taskId,
                'assignee_id' => $assigneeStudentId,
                'message' => "Task '{$task['title']}' successfully assigned."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Fetch student's assigned weekly tasks with computed status and deadlines.
     */
    public static function getStudentTasks(int $studentId, array $filters = []): array
    {
        $params = [$studentId];
        $whereClauses = ["wt.`assignee_student_id` = ?"];

        $filter = $filters['filter'] ?? 'all';
        $nowUtc = gmdate('Y-m-d H:i:s');

        if ($filter === 'current_week') {
            // Find current week based on date
            $whereClauses[] = "wt.`week_start_date` <= CURRENT_DATE() AND wt.`due_at` >= UTC_TIMESTAMP()";
        } elseif ($filter === 'upcoming') {
            $whereClauses[] = "wt.`week_start_date` > CURRENT_DATE()";
        } elseif ($filter === 'pending') {
            $whereClauses[] = "wt.`state` = 'pending'";
        } elseif ($filter === 'in_progress') {
            $whereClauses[] = "wt.`state` = 'in_progress'";
        } elseif ($filter === 'submitted') {
            $whereClauses[] = "wt.`state` = 'submitted'";
        } elseif ($filter === 'approved') {
            $whereClauses[] = "wt.`state` = 'approved'";
        } elseif ($filter === 'changes_requested') {
            $whereClauses[] = "wt.`state` = 'changes_requested'";
        } elseif ($filter === 'overdue') {
            $whereClauses[] = "wt.`due_at` < UTC_TIMESTAMP() AND wt.`state` NOT IN ('submitted', 'approved', 'cancelled')";
        }

        $whereSql = implode(' AND ', $whereClauses);

        $sql = "SELECT wt.*, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`, fg.`group_code`,
                       fc.`name` AS `class_name`, fc.`class_code`,
                       sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                       (SELECT COUNT(*) FROM `task_submissions` ts WHERE ts.`task_id` = wt.`id`) AS `submission_count`,
                       (SELECT tr.`feedback_text` FROM `task_reviews` tr 
                        JOIN `task_submissions` ts ON tr.`task_submission_id` = ts.`id`
                        WHERE ts.`task_id` = wt.`id` ORDER BY tr.`reviewed_at` DESC LIMIT 1) AS `latest_supervisor_feedback`,
                       (SELECT tr.`revision_due_at` FROM `task_reviews` tr 
                        JOIN `task_submissions` ts ON tr.`task_submission_id` = ts.`id`
                        WHERE ts.`task_id` = wt.`id` ORDER BY tr.`reviewed_at` DESC LIMIT 1) AS `latest_revision_due_at`
                FROM `weekly_tasks` wt
                JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `users` sup ON wt.`supervisor_id` = sup.`id`
                WHERE {$whereSql}
                ORDER BY wt.`week_number` ASC, wt.`due_at` ASC";

        $tasks = Database::fetchAll($sql, $params);

        $tzPkt = new DateTimeZone('Asia/Karachi');
        $tzUtc = new DateTimeZone('UTC');

        foreach ($tasks as &$t) {
            // Formatted PKT display deadlines
            $dueUtc = new DateTime($t['due_at'], $tzUtc);
            $duePkt = clone $dueUtc;
            $duePkt->setTimezone($tzPkt);
            $t['due_at_pkt_formatted'] = $duePkt->format('M d, Y h:i A');

            // Revision deadline if applicable
            $revisionDueVal = !empty($t['latest_revision_due_at']) ? $t['latest_revision_due_at'] : (!empty($t['revision_due_at']) ? $t['revision_due_at'] : null);
            if (!empty($revisionDueVal)) {
                $revUtc = new DateTime($revisionDueVal, $tzUtc);
                $revPkt = clone $revUtc;
                $revPkt->setTimezone($tzPkt);
                $t['revision_due_at_pkt_formatted'] = $revPkt->format('M d, Y h:i A');
                $effectiveDeadlineUtc = $revUtc;
            } else {
                $t['revision_due_at_pkt_formatted'] = null;
                $effectiveDeadlineUtc = $dueUtc;
            }

            // Effective overdue flag based on applicable deadline (revision deadline takes priority)
            $isOverdue = (time() > $effectiveDeadlineUtc->getTimestamp()) && !in_array($t['state'], ['submitted', 'approved', 'cancelled'], true);
            $t['is_overdue'] = $isOverdue;

            // Approaching deadline flag (within 48 hours)
            $diffHours = ($effectiveDeadlineUtc->getTimestamp() - time()) / 3600;
            $t['is_approaching'] = ($diffHours > 0 && $diffHours <= 48 && in_array($t['state'], ['pending', 'in_progress', 'changes_requested'], true));
            $t['hours_remaining'] = max(0, (int)round($diffHours));

            // Attach required skills
            $t['required_skills'] = Database::fetchAll(
                "SELECT s.`id`, s.`name`, trs.`min_proficiency`
                 FROM `task_required_skills` trs
                 JOIN `skills` s ON trs.`skill_id` = s.`id`
                 WHERE trs.`task_id` = ?",
                [(int)$t['id']]
            );
        }

        return $tasks;
    }

    /**
     * Student saves draft progress (percentage and notes) without submitting for review.
     * Rule: Saving progress does NOT count as a submitted task.
     */
    public static function saveDraftProgress(
        int $taskId,
        int $studentId,
        int $progressPercent,
        string $draftNote
    ): array {
        $task = Database::fetchOne("SELECT * FROM `weekly_tasks` WHERE `id` = ?", [$taskId]);

        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        if ((int)$task['assignee_student_id'] !== $studentId) {
            throw new RuntimeException("Forbidden: You are not the assigned student for this task.");
        }

        if ($task['state'] === 'approved') {
            throw new RuntimeException("Cannot modify progress on an approved task.");
        }

        $progressPercent = max(0, min(100, $progressPercent));
        $newState = ($task['state'] === 'pending') ? 'in_progress' : $task['state'];

        Database::execute(
            "UPDATE `weekly_tasks`
             SET `progress_percent` = ?, `draft_note` = ?, `state` = ?, `updated_at` = UTC_TIMESTAMP()
             WHERE `id` = ?",
            [$progressPercent, trim($draftNote), $newState, $taskId]
        );

        return [
            'success' => true,
            'task_id' => $taskId,
            'progress_percent' => $progressPercent,
            'state' => $newState,
            'message' => "Task progress saved as draft ({$progressPercent}% complete)."
        ];
    }

    /**
     * Student manually submits completed work for Supervisor review.
     * Supports optional evidence upload (PDF, ZIP, PNG, JPG; max 15MB).
     */
    public static function submitTask(
        int $taskId,
        int $studentId,
        string $completionNote,
        ?array $evidenceFile = null
    ): array {
        $task = Database::fetchOne(
            "SELECT wt.*, u.`name` AS `student_name`, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`
             FROM `weekly_tasks` wt
             JOIN `users` u ON wt.`assignee_student_id` = u.`id`
             JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
             WHERE wt.`id` = ?",
            [$taskId]
        );

        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        if ((int)$task['assignee_student_id'] !== $studentId) {
            throw new RuntimeException("Forbidden: Only the assigned student can submit completed work for this task.");
        }

        if ($task['state'] === 'approved') {
            throw new RuntimeException("This task has already been approved.");
        }

        $completionNote = trim($completionNote);
        if (strlen($completionNote) < 10) {
            throw new RuntimeException("Please provide a written completion explanation (at least 10 characters).");
        }

        // Validate and persist evidence file if uploaded
        $fileId = null;
        if ($evidenceFile && isset($evidenceFile['error']) && $evidenceFile['error'] === UPLOAD_ERR_OK) {
            $maxBytes = (int)Config::get('settings.uploads.evidence_max_bytes', 15 * 1024 * 1024);
            if ($evidenceFile['size'] > $maxBytes) {
                throw new RuntimeException("Evidence file size exceeds the 15 MB limit (maximum allowable size is " . round($maxBytes / 1024 / 1024) . " MB).");
            }

            $origName = basename($evidenceFile['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExts = Config::get('settings.uploads.evidence_allowed_extensions', ['pdf', 'zip', 'png', 'jpg', 'jpeg']);

            if (!in_array($ext, $allowedExts, true)) {
                throw new RuntimeException("Invalid evidence file type / format (.{$ext}). Allowed formats: " . implode(', ', $allowedExts));
            }

            // Real server-side MIME type detection using finfo
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $realMime = finfo_file($finfo, $evidenceFile['tmp_name']);
            finfo_close($finfo);

            $allowedMimes = [
                'pdf' => ['application/pdf'],
                'zip' => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip', 'application/octet-stream'],
                'png' => ['image/png'],
                'jpg' => ['image/jpeg', 'image/pjpeg'],
                'jpeg' => ['image/jpeg', 'image/pjpeg']
            ];

            if (!isset($allowedMimes[$ext]) || !in_array($realMime, $allowedMimes[$ext], true)) {
                throw new RuntimeException("File content signature mismatch for .{$ext} (detected MIME: {$realMime}). Please upload an authentic document/image.");
            }

            $storageDir = self::getEvidenceStorageDir();
            $diskKey = bin2hex(random_bytes(20)) . '.' . $ext;
            $destPath = $storageDir . '/' . $diskKey;

            if (!move_uploaded_file($evidenceFile['tmp_name'], $destPath)) {
                if (!copy($evidenceFile['tmp_name'], $destPath)) {
                    throw new RuntimeException("Failed to persist evidence document.");
                }
            }

            $checksum = hash_file('sha256', $destPath);
            $mimeType = $realMime ?: ($evidenceFile['type'] ?? 'application/octet-stream');

            Database::execute(
                "INSERT INTO `stored_files` (`disk_key`, `original_name`, `mime_type`, `size_bytes`, `checksum_sha256`, `uploaded_by`)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$diskKey, $origName, $mimeType, (int)$evidenceFile['size'], $checksum, $studentId]
            );
            $fileId = (int)Database::lastInsertId();
        }

        // Calculate on-time vs late flag
        // If revision due date exists, compare with revision due date; otherwise compare with task due date
        $effectiveDeadline = !empty($task['revision_due_at']) ? strtotime($task['revision_due_at']) : strtotime($task['due_at']);
        $latestRev = Database::fetchOne(
            "SELECT tr.`revision_due_at` FROM `task_reviews` tr
             JOIN `task_submissions` ts ON tr.`task_submission_id` = ts.`id`
             WHERE ts.`task_id` = ? AND tr.`revision_due_at` IS NOT NULL
             ORDER BY tr.`reviewed_at` DESC LIMIT 1",
            [$taskId]
        );
        if ($latestRev && !empty($latestRev['revision_due_at'])) {
            $effectiveDeadline = strtotime($latestRev['revision_due_at']);
        }

        $isLate = (time() > $effectiveDeadline) ? 1 : 0;

        // Determine submission version number
        $maxVer = Database::fetchOne(
            "SELECT COALESCE(MAX(`version_no`), 0) AS `max_v` FROM `task_submissions` WHERE `task_id` = ?",
            [$taskId]
        );
        $versionNo = (int)($maxVer['max_v'] ?? 0) + 1;

        Database::beginTransaction();
        try {
            // Insert task_submission record
            $subSql = "INSERT INTO `task_submissions`
                (`task_id`, `student_id`, `version_no`, `student_note`, `evidence_file_id`, `submitted_at`, `is_late`)
                VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)";
            Database::execute($subSql, [
                $taskId,
                $studentId,
                $versionNo,
                $completionNote,
                $fileId,
                $isLate
            ]);
            $submissionId = (int)Database::lastInsertId();

            // Transition weekly_tasks state to submitted
            Database::execute(
                "UPDATE `weekly_tasks`
                 SET `state` = 'submitted', `progress_percent` = 100, `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$taskId]
            );

            // In-app notification for Supervisor
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'task_submitted', 'Task Submitted for Review', ?)",
                [
                    (int)$task['supervisor_id'],
                    "Student {$task['student_name']} ({$task['group_name']}) submitted task: \"{$task['title']}\" (v{$versionNo})."
                ]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'TASK_SUBMITTED', 'task_submissions', ?, ?, ?)",
                [
                    $studentId,
                    $submissionId,
                    json_encode([
                        'task_id' => $taskId,
                        'version_no' => $versionNo,
                        'is_late' => $isLate,
                        'has_evidence' => ($fileId !== null),
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'submission_id' => $submissionId,
                'version_no' => $versionNo,
                'is_late' => (bool)$isLate,
                'message' => "Task submitted for supervisor review successfully (v{$versionNo})."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Supervisor reviews completed weekly work (Approve or Request Changes).
     */
    public static function reviewTask(
        int $taskId,
        int $supervisorId,
        string $decision,
        string $feedbackText,
        ?string $revisionDueAt = null
    ): array {
        $task = Database::fetchOne(
            "SELECT wt.*, fg.`supervisor_id`, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`,
                    u.`name` AS `student_name`, u.`email` AS `student_email`
             FROM `weekly_tasks` wt
             JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
             JOIN `users` u ON wt.`assignee_student_id` = u.`id`
             WHERE wt.`id` = ?",
            [$taskId]
        );

        if (!$task) {
            throw new RuntimeException("Task not found.");
        }

        if ((int)$task['supervisor_id'] !== $supervisorId) {
            throw new RuntimeException("Forbidden: You are not authorized to review tasks for this group.");
        }

        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approved', 'changes_requested'], true)) {
            throw new RuntimeException("Invalid decision. Must be 'approved' or 'changes_requested'.");
        }

        $feedbackText = trim($feedbackText);
        if (strlen($feedbackText) < 5) {
            throw new RuntimeException("Supervisor written feedback is mandatory (minimum 5 characters).");
        }

        // Fetch latest submission for this task
        $submission = Database::fetchOne(
            "SELECT * FROM `task_submissions` WHERE `task_id` = ? ORDER BY `version_no` DESC LIMIT 1",
            [$taskId]
        );

        if (!$submission) {
            throw new RuntimeException("No student submissions found to review for this task.");
        }

        // Parse optional revision due date
        $revDueUtc = null;
        if ($decision === 'changes_requested' && !empty($revisionDueAt)) {
            $tzPkt = new DateTimeZone('Asia/Karachi');
            $tzUtc = new DateTimeZone('UTC');
            $rawRev = trim((string)$revisionDueAt);
            if (strlen($rawRev) === 10) { // 'YYYY-MM-DD'
                $rawRev .= ' 23:59:59';
            }
            $dt = new DateTime($rawRev, $tzPkt);
            $dt->setTimezone($tzUtc);
            $revDueUtc = $dt->format('Y-m-d H:i:s');
        }

        Database::beginTransaction();
        try {
            // Insert task_review
            $revSql = "INSERT INTO `task_reviews`
                (`task_submission_id`, `supervisor_id`, `decision`, `feedback_text`, `revision_due_at`, `reviewed_at`)
                VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())";
            Database::execute($revSql, [
                (int)$submission['id'],
                $supervisorId,
                $decision,
                $feedbackText,
                $revDueUtc
            ]);
            $reviewId = (int)Database::lastInsertId();

            // Update weekly_tasks state
            Database::execute(
                "UPDATE `weekly_tasks`
                 SET `state` = ?, `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$decision, $taskId]
            );

            // In-app notification for assigned student
            $decisionLabel = ($decision === 'approved') ? 'Approved' : 'Changes Requested';
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'task_reviewed', ?, ?)",
                [
                    (int)$task['assignee_student_id'],
                    "Task {$decisionLabel}",
                    "Your submission for \"{$task['title']}\" was marked as {$decisionLabel} by your supervisor."
                ]
            );

            // Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'TASK_REVIEWED', 'task_reviews', ?, ?, ?)",
                [
                    $supervisorId,
                    $reviewId,
                    json_encode([
                        'task_id' => $taskId,
                        'decision' => $decision,
                        'has_revision_deadline' => ($revDueUtc !== null),
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'review_id' => $reviewId,
                'decision' => $decision,
                'message' => "Task review committed successfully ({$decisionLabel})."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Compute comprehensive group weekly progress tracking metrics.
     */
    public static function getGroupWeeklyProgress(int $groupId, ?int $supervisorId = null): array
    {
        $group = Database::fetchOne(
            "SELECT fg.*, COALESCE(fg.`title`, fg.`group_code`) AS `group_name`, fg.`title` AS `name`,
                    fc.`name` AS `class_name`, fc.`class_code`, fc.`section`
             FROM `fyp_groups` fg
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE fg.`id` = ?",
            [$groupId]
        );

        if (!$group) {
            throw new RuntimeException("Group not found.");
        }

        if ($supervisorId !== null && (int)$group['supervisor_id'] !== $supervisorId) {
            throw new RuntimeException("Forbidden: Access denied.");
        }

        // Fetch all weekly tasks for this group
        $tasks = Database::fetchAll(
            "SELECT wt.*, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no` AS `student_roll_no`
             FROM `weekly_tasks` wt
             LEFT JOIN `users` u ON wt.`assignee_student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE wt.`group_id` = ?
             ORDER BY wt.`week_number` ASC, wt.`due_at` ASC",
            [$groupId]
        );

        $now = time();
        $metrics = [
            'total_tasks' => count($tasks),
            'pending' => 0,
            'in_progress' => 0,
            'submitted' => 0,
            'approved' => 0,
            'changes_requested' => 0,
            'overdue' => 0,
            'completion_percent' => 0,
        ];

        // Initialize contributions for all active group members
        $members = Database::fetchAll(
            "SELECT gm.`student_id`, u.`name` AS `student_name`, u.`email` AS `student_email`,
                    sp.`roll_no` AS `student_roll_no`
             FROM `group_members` gm
             JOIN `users` u ON gm.`student_id` = u.`id`
             LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
             WHERE gm.`group_id` = ? AND gm.`is_active` = 1",
            [$groupId]
        );

        $studentContributions = [];
        foreach ($members as $m) {
            $mid = (int)$m['student_id'];
            $studentContributions[$mid] = [
                'student_id' => $mid,
                'name' => $m['student_name'],
                'student_name' => $m['student_name'],
                'email' => $m['student_email'],
                'student_email' => $m['student_email'],
                'roll_no' => $m['student_roll_no'] ?? 'N/A',
                'assigned_count' => 0,
                'assigned_tasks' => 0,
                'submitted_count' => 0,
                'approved_count' => 0,
                'completed_tasks' => 0,
                'in_progress_tasks' => 0,
                'overdue_tasks' => 0,
                'on_time_count' => 0,
                'completion_percent' => 0,
            ];
        }

        foreach ($tasks as $t) {
            $state = $t['state'];
            if (isset($metrics[$state])) {
                $metrics[$state]++;
            }

            // Calculate overdue flag
            $dueTimestamp = strtotime($t['due_at']);
            if ($now > $dueTimestamp && !in_array($state, ['submitted', 'approved', 'cancelled'], true)) {
                $metrics['overdue']++;
            }

            // Track individual student contribution
            $stuId = (int)$t['assignee_student_id'];
            if ($stuId > 0 && isset($studentContributions[$stuId])) {
                $studentContributions[$stuId]['assigned_count']++;
                $studentContributions[$stuId]['assigned_tasks']++;
                if ($state === 'in_progress') {
                    $studentContributions[$stuId]['in_progress_tasks']++;
                }
                if ($now > $dueTimestamp && !in_array($state, ['submitted', 'approved', 'cancelled'], true)) {
                    $studentContributions[$stuId]['overdue_tasks']++;
                }
                if (in_array($state, ['submitted', 'approved'], true)) {
                    $studentContributions[$stuId]['submitted_count']++;
                }
                if ($state === 'approved') {
                    $studentContributions[$stuId]['approved_count']++;
                    $studentContributions[$stuId]['completed_tasks']++;
                }
            }
        }

        foreach ($studentContributions as &$sc) {
            if ($sc['assigned_tasks'] > 0) {
                $sc['completion_percent'] = round(($sc['completed_tasks'] / $sc['assigned_tasks']) * 100, 1);
            }
        }
        unset($sc);

        if ($metrics['total_tasks'] > 0) {
            $metrics['completion_percent'] = round(($metrics['approved'] / $metrics['total_tasks']) * 100, 1);
        }

        return [
            'group' => $group,
            'metrics' => $metrics,
            'tasks' => $tasks,
            'student_contributions' => array_values($studentContributions),
        ];
    }

    /**
     * Retrieve authorized evidence file stream.
     */
    public static function getEvidenceFileStream(int $fileId, int $userId, string $userRole): array
    {
        $fileRecord = Database::fetchOne(
            "SELECT sf.*, ts.`task_id`, wt.`group_id`, fg.`supervisor_id`
             FROM `stored_files` sf
             JOIN `task_submissions` ts ON ts.`evidence_file_id` = sf.`id`
             JOIN `weekly_tasks` wt ON ts.`task_id` = wt.`id`
             JOIN `fyp_groups` fg ON wt.`group_id` = fg.`id`
             WHERE sf.`id` = ?",
            [$fileId]
        );

        if (!$fileRecord) {
            throw new RuntimeException("Evidence file not found.");
        }

        // Authorization checks
        if ($userRole === 'supervisor' && (int)$fileRecord['supervisor_id'] !== $userId) {
            throw new RuntimeException("Forbidden: You are not authorized to view evidence for this group.");
        }

        if ($userRole === 'student') {
            $isMember = Database::fetchOne(
                "SELECT `id` FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                [(int)$fileRecord['group_id'], $userId]
            );
            if (!$isMember) {
                throw new RuntimeException("Forbidden: You are not a member of this FYP group.");
            }
        }

        $filePath = self::getEvidenceStorageDir() . '/' . $fileRecord['disk_key'];
        if (!file_exists($filePath)) {
            throw new RuntimeException("Physical evidence document file missing from storage.");
        }

        return [
            'file_path' => $filePath,
            'download_filename' => $fileRecord['original_name'],
            'mime_type' => $fileRecord['mime_type'],
            'size_bytes' => (int)$fileRecord['size_bytes'],
        ];
    }
}
