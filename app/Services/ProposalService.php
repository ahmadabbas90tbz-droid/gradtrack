<?php

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use RuntimeException;
use ZipArchive;

class ProposalService
{
    /**
     * Storage root for private proposal files.
     */
    private static function getStorageDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/private/proposals';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Sanitize a group name into a clean, safe filename.
     * e.g., "Group 1" -> "group1.pdf", "Alpha Team" -> "alphateam.pdf"
     */
    public static function sanitizeGroupFilename(string $groupName, string $suffix = ''): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', str_replace(' ', '', strtolower($groupName)));
        if (empty($clean)) {
            $clean = 'group';
        }
        if (!empty($suffix)) {
            $clean .= '_' . preg_replace('/[^a-zA-Z0-9_-]/', '', strtolower($suffix));
        }
        return $clean . '.pdf';
    }

    /**
     * Fetch complete student group and proposal data.
     */
    public static function getStudentProposalData(int $studentUserId): ?array
    {
        // Self-healing: Correct any proposal version timestamps that were stored in US server time (-12 hours offset from Asia/Karachi)
        try {
            Database::execute(
                "UPDATE `proposal_versions`
                 SET `submitted_at` = DATE_ADD(`submitted_at`, INTERVAL 12 HOUR)
                 WHERE `submitted_at` BETWEEN '2026-10-29 18:00:00' AND '2026-10-29 23:59:59'
                   AND `status` = 'pending_review'"
            );
        } catch (\Throwable $e) {}

        // 1. Fetch active group membership for student
        $sql = "SELECT gm.`group_id`, fg.`group_code`, fg.`title` AS `group_name`, fg.`title` AS `name`, fg.`status` AS `group_status`,
                       fg.`class_id`, fg.`cohort_id`, fg.`supervisor_id`, fg.`leader_student_id`,
                       fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`section`, fc.`academic_session`,
                       sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                       dept.`name` AS `department_name`, coh.`label` AS `cohort_label`
                FROM `group_members` gm
                JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `departments` dept ON fc.`department_id` = dept.`id`
                JOIN `cohorts` coh ON fc.`cohort_id` = coh.`id`
                LEFT JOIN `users` sup ON COALESCE(fg.`supervisor_id`, fc.`primary_supervisor_id`) = sup.`id`
                WHERE gm.`student_id` = ? AND gm.`is_active` = 1
                LIMIT 1";
        $group = Database::fetchOne($sql, [$studentUserId]);

        if (!$group) {
            // Check if student is a Solo student (not in any active group)
            if (SoloProjectService::isSoloStudent($studentUserId)) {
                $soloProject = SoloProjectService::getOrCreateSoloProject($studentUserId);
                if ($soloProject) {
                    $soloProjectId = (int)$soloProject['id'];
                    $proposal = Database::fetchOne(
                        "SELECT * FROM `proposals` WHERE `solo_project_id` = ?",
                        [$soloProjectId]
                    );

                    $currentVersion = null;
                    $latestReview = null;
                    $history = [];
                    $draftVersion = null;

                    if ($proposal) {
                        $versions = Database::fetchAll(
                            "SELECT pv.*, u.`name` AS `submitted_by_name`, u.`email` AS `submitted_by_email`,
                                    sf.`original_name` AS `file_original_name`, sf.`size_bytes` AS `file_size`, sf.`disk_key` AS `file_disk_key`
                             FROM `proposal_versions` pv
                             JOIN `users` u ON pv.`submitted_by` = u.`id`
                             LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                             WHERE pv.`proposal_id` = ?
                             ORDER BY pv.`version_no` DESC",
                            [(int)$proposal['id']]
                        );

                        foreach ($versions as $v) {
                            if ($v['status'] === 'draft') {
                                if (!$draftVersion) {
                                    $draftVersion = $v;
                                }
                            } else {
                                $history[] = $v;
                                if (!$currentVersion && (int)$v['id'] === (int)($proposal['current_version_id'] ?? 0)) {
                                    $currentVersion = $v;
                                }
                            }
                        }

                        if (!$currentVersion && !empty($history)) {
                            $currentVersion = $history[0];
                        }

                        if ($currentVersion) {
                            $review = Database::fetchOne(
                                "SELECT pr.*, u.`name` AS `supervisor_name`
                                 FROM `proposal_reviews` pr
                                 JOIN `users` u ON pr.`supervisor_id` = u.`id`
                                 WHERE pr.`proposal_version_id` = ?
                                 LIMIT 1",
                                [(int)$currentVersion['id']]
                            );
                            if ($review) {
                                $latestReview = [
                                    'id' => (int)$review['id'],
                                    'decision' => $review['decision'],
                                    'decided_at' => $review['decided_at'],
                                    'supervisor_name' => $review['supervisor_name'],
                                    'feedback_text' => $review['feedback_text'],
                                ];
                            }
                        }
                    }

                    return [
                        'is_solo' => true,
                        'is_leader' => false,
                        'project_unit' => 'solo',
                        'solo_project' => $soloProject,
                        'group' => null,
                        'members' => [[
                            'student_id' => $studentUserId,
                            'student_name' => $soloProject['student_name'],
                            'roll_no' => $soloProject['roll_no'] ?? '',
                            'student_email' => $soloProject['student_email'],
                            'department_name' => $soloProject['department_name'],
                            'is_leader' => 0,
                            'is_solo' => 1,
                        ]],
                        'proposal' => $proposal,
                        'current_version' => $currentVersion,
                        'latest_review' => $latestReview,
                        'history' => $history,
                        'draft_version' => $draftVersion,
                        'co_supervisors' => [],
                        'pending_change_request' => null,
                        'project_plan' => null,
                        'supervisor_name' => $soloProject['supervisor_name'],
                        'supervisor_email' => $soloProject['supervisor_email'],
                        'class_name' => $soloProject['class_name'],
                        'class_code' => $soloProject['class_code'],
                        'academic_program' => $soloProject['academic_program'] ?? null,
                        'department_name' => $soloProject['department_name'],
                        'cohort_label' => $soloProject['cohort_label'],
                    ];
                }
            }
            return null;
        }

        // 2. Fetch all active members with skills
        $members = GroupService::getGroupMembers((int)$group['group_id']);
        $isSolo = (count($members) === 1);
        $isLeader = (!$isSolo && (int)$group['leader_student_id'] === $studentUserId);
        $canManage = ($isSolo || $isLeader);

        // 3. Fetch proposal record
        $proposal = Database::fetchOne(
            "SELECT * FROM `proposals` WHERE `group_id` = ?",
            [(int)$group['group_id']]
        );

        $currentVersion = null;
        $latestReview = null;
        $history = [];

        if ($proposal && !empty($proposal['current_version_id'])) {
            $currentVersion = Database::fetchOne(
                "SELECT pv.*, sf.`original_name`, sf.`size_bytes`, sf.`checksum_sha256`,
                        u.`name` AS `submitter_name`
                 FROM `proposal_versions` pv
                 LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                 JOIN `users` u ON pv.`submitted_by` = u.`id`
                 WHERE pv.`id` = ?",
                [(int)$proposal['current_version_id']]
            );

            // Fetch review for current version
            $review = Database::fetchOne(
                "SELECT pr.*, u.`name` AS `supervisor_name`
                 FROM `proposal_reviews` pr
                 JOIN `users` u ON pr.`supervisor_id` = u.`id`
                 WHERE pr.`proposal_version_id` = ?",
                [(int)$proposal['current_version_id']]
            );

            if ($review) {
                $latestReview = [
                    'id' => (int)$review['id'],
                    'decision' => $review['decision'],
                    'decided_at' => $review['decided_at'],
                    'supervisor_name' => $review['supervisor_name'],
                    // Critical Privacy Rule: Only Group Leader or Solo Project Owner can view written feedback
                    'feedback_text' => ($isLeader || $isSolo) ? $review['feedback_text'] : null,
                ];
            }

            // Fetch complete version history
            $versions = Database::fetchAll(
                "SELECT pv.*, sf.`original_name`, sf.`size_bytes`,
                        sub.`name` AS `submitter_name`,
                        pr.`id` AS `review_id`, pr.`decision`, pr.`feedback_text`, pr.`decided_at`,
                        rev.`name` AS `reviewer_name`
                 FROM `proposal_versions` pv
                 LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                 JOIN `users` sub ON pv.`submitted_by` = sub.`id`
                 LEFT JOIN `proposal_reviews` pr ON pr.`proposal_version_id` = pv.`id`
                 LEFT JOIN `users` rev ON pr.`supervisor_id` = rev.`id`
                 WHERE pv.`proposal_id` = ?
                 ORDER BY pv.`version_no` DESC",
                [(int)$proposal['id']]
            );

            foreach ($versions as $v) {
                $history[] = [
                    'id' => (int)$v['id'],
                    'version_no' => (int)$v['version_no'],
                    'title' => $v['title'],
                    'introduction' => $v['introduction'] ?? ($v['description'] ?? ($v['summary'] ?? '')),
                    'summary' => $v['summary'],
                    'description' => $v['description'],
                    'problem_statement' => $v['problem_statement'],
                    'objective' => $v['objective'] ?? ($v['objectives'] ?? ''),
                    'objectives' => $v['objectives'] ?? ($v['objective'] ?? ''),
                    'scope' => $v['scope'],
                    'methodology' => $v['methodology'],
                    'resources' => $v['resources'] ?? '',
                    'project_timeline' => $v['project_timeline'] ?? '',
                    'estimated_budget' => $v['estimated_budget'] ?? '',
                    'conclusion' => $v['conclusion'] ?? '',
                    'technologies' => $v['technologies'],
                    'expected_outcomes' => $v['expected_outcomes'],
                    'additional_notes' => $v['additional_notes'],
                    'change_reason' => $v['change_reason'],
                    'file_id' => $v['file_id'] ? (int)$v['file_id'] : null,
                    'original_name' => $v['original_name'],
                    'size_bytes' => $v['size_bytes'] ? (int)$v['size_bytes'] : 0,
                    'submitted_by' => $v['submitter_name'],
                    'submitted_at' => $v['submitted_at'],
                    'status' => $v['status'],
                    'decision' => $v['decision'],
                    'decided_at' => $v['decided_at'],
                    'reviewer_name' => $v['reviewer_name'],
                    // Mask private feedback if not leader or solo project owner
                    'feedback_text' => ($isLeader || $isSolo) ? $v['feedback_text'] : null,
                ];
            }
        }

        // Fetch any pending change request
        $pendingChangeRequest = Database::fetchOne(
            "SELECT pcr.*, prop_pv.`version_no` AS `proposed_version_no`, prop_pv.`title` AS `proposed_title`
             FROM `proposal_change_requests` pcr
             JOIN `proposal_versions` prop_pv ON pcr.`proposed_version_id` = prop_pv.`id`
             WHERE pcr.`group_id` = ? AND pcr.`status` = 'pending'
             ORDER BY pcr.`id` DESC LIMIT 1",
            [(int)$group['group_id']]
        );

        // Fetch draft version if one exists
        $draftVersion = null;
        if ($proposal) {
            $draftVersion = Database::fetchOne(
                "SELECT pv.*, sf.`original_name`, sf.`size_bytes`
                 FROM `proposal_versions` pv
                 LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                 WHERE pv.`proposal_id` = ? AND pv.`status` = 'draft'
                 ORDER BY pv.`id` DESC LIMIT 1",
                [(int)$proposal['id']]
            );
        }

        // Fetch active co-supervisors assigned to the class (strictly excluding the Primary Supervisor)
        $coSupervisors = Database::fetchAll(
            "SELECT u.`id`, u.`name`, u.`email`
             FROM `class_supervisors` cs
             JOIN `users` u ON cs.`supervisor_id` = u.`id`
             WHERE cs.`class_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active'
               AND cs.`supervisor_id` != (SELECT COALESCE(fc.`primary_supervisor_id`, 0) FROM `fyp_classes` fc WHERE fc.`id` = ?)
             ORDER BY u.`name` ASC",
            [(int)$group['class_id'], (int)$group['class_id']]
        );

        // Fetch latest student-proposed project plan
        $projectPlan = null;
        try {
            $planRow = Database::fetchOne(
                "SELECT pp.*, u.`name` AS `reviewer_name`
                 FROM `project_plans` pp
                 LEFT JOIN `users` u ON pp.`reviewed_by` = u.`id`
                 WHERE pp.`group_id` = ? AND pp.`status` != 'archived'
                 ORDER BY CASE 
                    WHEN pp.`status` = 'approved' THEN 1 
                    WHEN pp.`status` = 'pending_review' THEN 2 
                    WHEN pp.`status` = 'revision_required' THEN 3 
                    ELSE 4 
                 END, pp.`version_no` DESC LIMIT 1",
                [(int)$group['group_id']]
            );
            if ($planRow) {
                $planTasks = Database::fetchAll(
                    "SELECT * FROM `project_planned_tasks` 
                     WHERE `plan_id` = ? 
                     ORDER BY `week_number` ASC, COALESCE(`order_num`, 1) ASC, `id` ASC",
                    [(int)$planRow['id']]
                );
                $projectPlan = [
                    'plan' => $planRow,
                    'tasks' => $planTasks,
                ];
            }
        } catch (\Throwable $e) {}

        return [
            'group' => $group,
            'is_solo' => $isSolo,
            'is_leader' => $isLeader,
            'can_manage' => $canManage,
            'members' => $members,
            'co_supervisors' => $coSupervisors,
            'proposal' => $proposal,
            'current_version' => $currentVersion,
            'draft_version' => $draftVersion,
            'pending_change_request' => $pendingChangeRequest,
            'latest_review' => $latestReview,
            'history' => $history,
            'project_plan' => $projectPlan,
        ];
    }

    /**
     * Submit or resubmit an FYP proposal (Group Leader only).
     * Supports structured written proposal form, Draft saving, and optional PDF upload.
     */
    public static function submitProposal(int $studentUserId, array $data, array $file = []): array
    {
        // 1. Fetch student's active group
        $membership = Database::fetchOne(
            "SELECT gm.`group_id`, fg.`leader_student_id`, fg.`supervisor_id`, fg.`title` AS `group_name`, fg.`title` AS `name`,
                    fg.`group_code`, fc.`status` AS `class_status`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1",
            [$studentUserId]
        );

        $isSolo = false;
        $soloProject = null;
        $groupId = null;
        $soloProjectId = null;

        if (!$membership) {
            // Check if user is a Solo student (has an active solo project)
            if (SoloProjectService::isSoloStudent($studentUserId)) {
                $soloProject = SoloProjectService::getSoloProjectByStudentId($studentUserId);
                if (!$soloProject) {
                    throw new RuntimeException("You are currently not part of an FYP group. Please create or join a group before submitting a proposal.");
                }
                $isSolo = true;
                $soloProjectId = (int)$soloProject['id'];
            } else {
                throw new RuntimeException("You are currently not part of an FYP group. Please create or join a group before submitting a proposal.");
            }
        } else {
            if ($membership['class_status'] === 'archived') {
                throw new RuntimeException("Cannot submit proposals for an archived class.");
            }
            // Rule: Only the appointed Group Leader can submit/resubmit for a group
            if ((int)$membership['leader_student_id'] !== $studentUserId) {
                throw new RuntimeException("Forbidden: Only the appointed Group Leader can submit the FYP proposal.");
            }
            $groupId = (int)$membership['group_id'];
        }

        // 2. Extract and sanitize 10 proposal fields
        $title = trim($data['title'] ?? ($data['project_title'] ?? ''));
        $introduction = trim($data['introduction'] ?? ($data['description'] ?? ($data['summary'] ?? '')));
        $problemStatement = trim($data['problem_statement'] ?? '');
        $objective = trim($data['objective'] ?? ($data['objectives'] ?? ''));
        $scope = trim($data['scope'] ?? '');
        $methodology = trim($data['methodology'] ?? '');
        $resources = trim($data['resources'] ?? '');
        $projectTimeline = trim($data['project_timeline'] ?? '');
        $estimatedBudget = trim($data['estimated_budget'] ?? '');
        $conclusion = trim($data['conclusion'] ?? '');
        $isDraft = !empty($data['is_draft']);

        // Legacy compatibility sync
        $summary = $introduction;
        $description = $introduction;
        $objectives = $objective;
        $technologies = trim($data['technologies'] ?? '');
        $expectedOutcomes = trim($data['expected_outcomes'] ?? '');
        $additionalNotes = trim($data['additional_notes'] ?? '');

        $hasUploadedPdf = (!empty($file['tmp_name']) && isset($file['error']) && (int)$file['error'] === UPLOAD_ERR_OK);

        if (empty($title) && $hasUploadedPdf) {
            $derived = trim((string)preg_replace('/[_\-]+/', ' ', pathinfo((string)($file['name'] ?? ''), PATHINFO_FILENAME)));
            $title = $derived !== '' ? mb_substr($derived, 0, 255) : 'FYP Proposal Document';
        }
        if (empty($title)) {
            $title = 'FYP Proposal Document';
        }

        // Enforce deadline and require a PDF file when submitting for official review
        if (!$isDraft) {
            $deadlineInfo = ProposalDeadlineService::getStudentActiveProposalDeadline($studentUserId);
            if (!empty($deadlineInfo['is_expired'])) {
                $expiredMsg = ($deadlineInfo['deadline_type'] === 'resubmission')
                    ? "The proposal resubmission deadline expired on " . ($deadlineInfo['deadline_formatted'] ?? 'the scheduled date') . ". New submissions cannot be accepted without supervisor deadline extension."
                    : "The proposal submission deadline expired on " . ($deadlineInfo['deadline_formatted'] ?? 'the scheduled date') . ". New initial submissions cannot be accepted without supervisor deadline extension.";
                throw new RuntimeException($expiredMsg);
            }
            if (!$hasUploadedPdf) {
                throw new RuntimeException("Please select and upload your proposal PDF file before submitting.");
            }
        }

        // 3. Check existing proposal state
        if ($isSolo) {
            $existingProposal = Database::fetchOne(
                "SELECT * FROM `proposals` WHERE `solo_project_id` = ?",
                [$soloProjectId]
            );
        } else {
            $existingProposal = Database::fetchOne(
                "SELECT * FROM `proposals` WHERE `group_id` = ?",
                [$groupId]
            );
        }

        $versionNo = 1;
        $updatingDraftId = null;

        if ($existingProposal) {
            if ($existingProposal['status'] === 'pending_review') {
                throw new RuntimeException("A proposal is currently pending supervisor review and cannot be replaced or resubmitted.");
            }
            if ($existingProposal['status'] === 'approved') {
                throw new RuntimeException("This proposal has already been approved. Please use 'Request Proposal Changes' to submit edits.");
            }
            if ($existingProposal['status'] === 'draft') {
                $draftVer = Database::fetchOne(
                    "SELECT `id`, `version_no`, `file_id` FROM `proposal_versions` WHERE `proposal_id` = ? AND `status` = 'draft' ORDER BY `id` DESC LIMIT 1",
                    [(int)$existingProposal['id']]
                );
                if ($draftVer) {
                    $updatingDraftId = (int)$draftVer['id'];
                    $versionNo = (int)$draftVer['version_no'];
                }
            } elseif ($existingProposal['status'] === 'rejected') {
                $maxVer = Database::fetchOne(
                    "SELECT COALESCE(MAX(`version_no`), 0) AS `max_v` FROM `proposal_versions` WHERE `proposal_id` = ?",
                    [(int)$existingProposal['id']]
                );
                $versionNo = (int)($maxVer['max_v'] ?? 0) + 1;
            }
        }

        // 4. Validate optional PDF upload
        $fileId = null;
        $destPath = null;
        $hasFile = !empty($file['name']) && isset($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE;

        if ($hasFile) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errorCode = $file['error'];
                $msg = match ($errorCode) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "File size exceeds the allowable limit.",
                    UPLOAD_ERR_PARTIAL => "File upload was interrupted. Please try again.",
                    default => "File upload failed with error code: {$errorCode}."
                };
                throw new RuntimeException($msg);
            }

            $tmpPath = $file['tmp_name'];
            $originalName = basename($file['name']);
            $fileSize = (int)$file['size'];

            $maxBytes = (int)Config::get('settings.uploads.proposal_max_bytes', 10 * 1024 * 1024);
            if ($fileSize > $maxBytes) {
                throw new RuntimeException("Proposal file size must not exceed " . round($maxBytes / 1024 / 1024) . " MB.");
            }

            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                throw new RuntimeException("Only PDF files are permitted for proposal submission.");
            }

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $tmpPath);
            finfo_close($finfo);

            if ($mimeType !== 'application/pdf') {
                throw new RuntimeException("Invalid file type ({$mimeType}). Only valid PDF documents are accepted.");
            }

            $handle = fopen($tmpPath, 'rb');
            if (!$handle) {
                throw new RuntimeException("Unable to read uploaded file for validation.");
            }
            $header = fread($handle, 4);
            fclose($handle);

            if ($header !== '%PDF') {
                throw new RuntimeException("The uploaded file does not contain a valid PDF signature.");
            }

            $storageDir = self::getStorageDir();
            $diskKey = bin2hex(random_bytes(20)) . '.pdf';
            $destPath = $storageDir . '/' . $diskKey;

            if (!move_uploaded_file($tmpPath, $destPath)) {
                if (!copy($tmpPath, $destPath)) {
                    throw new RuntimeException("Failed to persist uploaded proposal to secure storage.");
                }
            }

            $checksum = hash_file('sha256', $destPath);

            Database::execute(
                "INSERT INTO `stored_files` (`disk_key`, `original_name`, `mime_type`, `size_bytes`, `checksum_sha256`, `uploaded_by`)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$diskKey, $originalName, 'application/pdf', $fileSize, $checksum, $studentUserId]
            );
            $fileId = (int)Database::lastInsertId();
        }

        $targetStatus = $isDraft ? 'draft' : 'pending_review';

        // Parse structured weekly plan data if present
        $decodedTimeline = json_decode($projectTimeline, true);
        $isStructuredJson = (json_last_error() === JSON_ERROR_NONE && is_array($decodedTimeline) && isset($decodedTimeline['duration_weeks']));
        $durationWeeks = (int)($data['timeline_duration_weeks'] ?? ($decodedTimeline['duration_weeks'] ?? 8));
        $weeksInput = $data['weeks'] ?? ($decodedTimeline['weeks'] ?? null);

        $savedPlanId = null;

        Database::beginTransaction();
        try {
            // Ensure proposals record exists
            if (!$existingProposal) {
                if ($isSolo) {
                    Database::execute(
                        "INSERT INTO `proposals` (`group_id`, `solo_project_id`, `status`) VALUES (?, ?, ?)",
                        [$groupId ?: null, $soloProjectId, $targetStatus]
                    );
                } else {
                    Database::execute(
                        "INSERT INTO `proposals` (`group_id`, `status`) VALUES (?, ?)",
                        [$groupId, $targetStatus]
                    );
                }
                $proposalId = (int)Database::lastInsertId();
            } else {
                $proposalId = (int)$existingProposal['id'];
                Database::execute(
                    "UPDATE `proposals` SET `status` = ?, `group_id` = COALESCE(?, `group_id`), `solo_project_id` = COALESCE(?, `solo_project_id`) WHERE `id` = ?",
                    [$targetStatus, $groupId ?: null, $soloProjectId ?: null, $proposalId]
                );
            }

            // Synchronize student-proposed weekly plan (groups only)
            if (!$isSolo && ($isStructuredJson || !empty($data['timeline_duration_weeks']) || !empty($data['weeks']))) {
                try {
                    $planResult = PlanningService::saveProposedWeeklyPlan(
                        $groupId,
                        $studentUserId,
                        $durationWeeks,
                        $weeksInput,
                        $isDraft,
                        $proposalId,
                        $updatingDraftId ?: null
                    );
                    $projectTimeline = $planResult['timeline_json'];
                    $savedPlanId = (int)$planResult['plan_id'];
                } catch (\Throwable $planEx) {
                    if (!$isDraft) {
                        throw $planEx;
                    }
                }
            }

            $tzApp = new \DateTimeZone(\App\Core\Config::get('app.timezone', 'Asia/Karachi'));
            $nowPkt = (new \DateTime('now', $tzApp))->format('Y-m-d H:i:s');

            if ($updatingDraftId) {
                // Update existing draft version
                $updateVerSql = "UPDATE `proposal_versions` SET
                    `title` = ?, `introduction` = ?, `summary` = ?, `description` = ?,
                    `problem_statement` = ?, `objective` = ?, `objectives` = ?,
                    `scope` = ?, `methodology` = ?, `resources` = ?,
                    `project_timeline` = ?, `estimated_budget` = ?, `conclusion` = ?,
                    `technologies` = COALESCE(NULLIF(?, ''), `technologies`),
                    `expected_outcomes` = COALESCE(NULLIF(?, ''), `expected_outcomes`),
                    `additional_notes` = COALESCE(NULLIF(?, ''), `additional_notes`),
                    `file_id` = COALESCE(?, `file_id`), `submitted_by` = ?, `submitted_at` = ?, `status` = ?
                    WHERE `id` = ?";
                Database::execute($updateVerSql, [
                    $title,
                    $introduction,
                    $summary,
                    $description,
                    $problemStatement,
                    $objective,
                    $objectives,
                    $scope,
                    $methodology,
                    $resources,
                    $projectTimeline,
                    $estimatedBudget,
                    $conclusion,
                    $technologies,
                    $expectedOutcomes,
                    $additionalNotes,
                    $fileId,
                    $studentUserId,
                    $nowPkt,
                    $targetStatus,
                    $updatingDraftId
                ]);
                $versionId = $updatingDraftId;
            } else {
                // Insert new version
                $insertVerSql = "INSERT INTO `proposal_versions`
                    (`proposal_id`, `version_no`, `title`, `introduction`, `summary`, `description`,
                     `problem_statement`, `objective`, `objectives`,
                     `scope`, `methodology`, `resources`,
                     `project_timeline`, `estimated_budget`, `conclusion`,
                     `technologies`, `expected_outcomes`, `additional_notes`,
                     `file_id`, `submitted_by`, `status`, `submitted_at`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                Database::execute($insertVerSql, [
                    $proposalId,
                    $versionNo,
                    $title,
                    $introduction,
                    $summary,
                    $description,
                    $problemStatement,
                    $objective,
                    $objectives,
                    $scope,
                    $methodology,
                    $resources,
                    $projectTimeline,
                    $estimatedBudget,
                    $conclusion,
                    $technologies,
                    $expectedOutcomes,
                    $additionalNotes,
                    $fileId,
                    $studentUserId,
                    $targetStatus,
                    $nowPkt
                ]);
                $versionId = (int)Database::lastInsertId();
            }

            // Link proposals current_version_id
            Database::execute(
                "UPDATE `proposals` SET `current_version_id` = ?, `status` = ? WHERE `id` = ?",
                [$versionId, $targetStatus, $proposalId]
            );

            if ($savedPlanId) {
                Database::execute(
                    "UPDATE `project_plans` SET `proposal_id` = ?, `proposal_version_id` = ? WHERE `id` = ?",
                    [$proposalId, $versionId, $savedPlanId]
                );
            }

            if ($isSolo) {
                Database::execute(
                    "UPDATE `solo_projects` SET `title` = ? WHERE `id` = ?",
                    [$title, $soloProjectId]
                );
            }

            if (!$isDraft) {
                // Notify assigned supervisor in-app
                $supervisorId = $isSolo ? (int)$soloProject['supervisor_id'] : (int)$membership['supervisor_id'];
                $unitLabel = $isSolo ? "Solo Student \"{$soloProject['student_name']}\"" : "Group \"{$membership['group_name']}\" ({$membership['group_code']})";
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'proposal_submitted', 'New Proposal Submitted', ?)",
                    [
                        $supervisorId,
                        "{$unitLabel} submitted proposal v{$versionNo}: \"{$title}\"."
                    ]
                );
            }

            // Audit log
            $auditAction = $isDraft ? 'PROPOSAL_DRAFT_SAVED' : 'PROPOSAL_SUBMITTED';
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, ?, 'proposal_version', ?, ?, ?)",
                [
                    $studentUserId,
                    $auditAction,
                    $versionId,
                    json_encode([
                        'group_id' => $groupId,
                        'solo_project_id' => $soloProjectId,
                        'is_solo' => $isSolo,
                        'proposal_id' => $proposalId,
                        'version_no' => $versionNo,
                        'title' => $title,
                        'is_draft' => $isDraft,
                        'file_id' => $fileId,
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            // Phase 4: Enqueue automatic email notifications for Proposal Submission / Resubmission
            if (!$isDraft) {
                try {
                    ProposalNotificationService::notifyProposalSubmitted(
                        $proposalId,
                        $versionId,
                        ($versionNo > 1)
                    );
                } catch (\Throwable $notifErr) {
                    Logger::error("[Proposal Submission Email Error] " . $notifErr->getMessage());
                }
            }

            $msg = $isDraft 
                ? "Proposal draft saved successfully. You can return and update it anytime before official submission."
                : "Proposal version v{$versionNo} submitted successfully for supervisor review.";

            return [
                'success' => true,
                'is_draft' => $isDraft,
                'proposal_id' => $proposalId,
                'version_id' => $versionId,
                'version_no' => $versionNo,
                'message' => $msg
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            if ($destPath && file_exists($destPath)) {
                unlink($destPath);
            }
            throw $e;
        }
    }

    /**
     * Group Leader submits a proposal change request for an approved proposal.
     * Keeps original approved version active while supervisor reviews change request.
     */
    public static function submitChangeRequest(int $studentUserId, array $data, array $file = []): array
    {
        // 1. Fetch student's active group
        $membership = Database::fetchOne(
            "SELECT gm.`group_id`, fg.`leader_student_id`, fg.`supervisor_id`, fg.`title` AS `group_name`, fg.`title` AS `name`,
                    fg.`group_code`, fc.`status` AS `class_status`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1",
            [$studentUserId]
        );

        if (!$membership) {
            throw new RuntimeException("You do not belong to an active FYP group.");
        }

        if ($membership['class_status'] === 'archived') {
            throw new RuntimeException("Cannot modify proposals for an archived class.");
        }

        if ((int)$membership['leader_student_id'] !== $studentUserId) {
            throw new RuntimeException("Forbidden: Only the appointed Group Leader can request proposal changes.");
        }

        $groupId = (int)$membership['group_id'];

        // 2. Fetch existing approved proposal
        $proposal = Database::fetchOne(
            "SELECT * FROM `proposals` WHERE `group_id` = ?",
            [$groupId]
        );

        if (!$proposal || $proposal['status'] !== 'approved' || empty($proposal['current_version_id'])) {
            throw new RuntimeException("Only approved proposals can be submitted for change requests.");
        }

        // 3. Ensure no pending change request is currently open
        $pendingCR = Database::fetchOne(
            "SELECT `id` FROM `proposal_change_requests` WHERE `group_id` = ? AND `status` = 'pending'",
            [$groupId]
        );
        if ($pendingCR) {
            throw new RuntimeException("A proposal change request is already pending supervisor review for your group.");
        }

        // 4. Validate change reason
        $changeReason = trim($data['change_reason'] ?? '');
        if (empty($changeReason) || strlen($changeReason) < 10) {
            throw new RuntimeException("Please explain the reason for requesting proposal changes (minimum 10 characters).");
        }

        // 5. Validate structured 10 fields
        $title = trim($data['title'] ?? ($data['project_title'] ?? ''));
        $introduction = trim($data['introduction'] ?? ($data['description'] ?? ($data['summary'] ?? '')));
        $problemStatement = trim($data['problem_statement'] ?? '');
        $objective = trim($data['objective'] ?? ($data['objectives'] ?? ''));
        $scope = trim($data['scope'] ?? '');
        $methodology = trim($data['methodology'] ?? '');
        $resources = trim($data['resources'] ?? '');
        $projectTimeline = trim($data['project_timeline'] ?? '');
        $estimatedBudget = trim($data['estimated_budget'] ?? '');
        $conclusion = trim($data['conclusion'] ?? '');

        // Backward compatibility sync
        $summary = $introduction;
        $description = $introduction;
        $objectives = $objective;
        $technologies = trim($data['technologies'] ?? '');
        $expectedOutcomes = trim($data['expected_outcomes'] ?? '');
        $additionalNotes = trim($data['additional_notes'] ?? '');

        if (empty($title) || strlen($title) < 3 || strlen($title) > 255) {
            throw new RuntimeException("Project Title is required and must be between 3 and 255 characters.");
        }
        if (empty($introduction) || strlen($introduction) < 5) {
            throw new RuntimeException("Introduction is required (minimum 5 characters).");
        }
        if (empty($problemStatement) || strlen($problemStatement) < 5) {
            throw new RuntimeException("Problem Statement is required (minimum 5 characters).");
        }
        if (empty($objective) || strlen($objective) < 5) {
            throw new RuntimeException("Objective is required (minimum 5 characters).");
        }
        if (empty($scope) || strlen($scope) < 5) {
            throw new RuntimeException("Scope is required (minimum 5 characters).");
        }
        if (empty($methodology) || strlen($methodology) < 5) {
            throw new RuntimeException("Methodology is required (minimum 5 characters).");
        }
        if (empty($resources) || strlen($resources) < 5) {
            throw new RuntimeException("Resources are required (minimum 5 characters).");
        }
        if (empty($projectTimeline) || strlen($projectTimeline) < 5) {
            throw new RuntimeException("Project Timeline is required (minimum 5 characters).");
        }
        if (empty($estimatedBudget) || strlen($estimatedBudget) < 2) {
            throw new RuntimeException("Estimated Budget is required (please describe estimated expenses or mention if no additional budget required).");
        }
        if (empty($conclusion) || strlen($conclusion) < 5) {
            throw new RuntimeException("Conclusion is required (minimum 5 characters).");
        }

        // 6. Optional file upload
        $fileId = null;
        $destPath = null;
        $hasFile = !empty($file['name']) && isset($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE;

        if ($hasFile) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException("File upload failed with error code: " . $file['error']);
            }
            $tmpPath = $file['tmp_name'];
            $originalName = basename($file['name']);
            $fileSize = (int)$file['size'];
            $maxBytes = (int)Config::get('settings.uploads.proposal_max_bytes', 10 * 1024 * 1024);
            if ($fileSize > $maxBytes) {
                throw new RuntimeException("File size exceeds 10 MB limit.");
            }
            $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                throw new RuntimeException("Only PDF files are accepted.");
            }
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $tmpPath);
            finfo_close($finfo);
            if ($mimeType !== 'application/pdf') {
                throw new RuntimeException("Invalid file format ({$mimeType}). Only valid PDF documents are accepted.");
            }

            $storageDir = self::getStorageDir();
            $diskKey = bin2hex(random_bytes(20)) . '.pdf';
            $destPath = $storageDir . '/' . $diskKey;
            if (!move_uploaded_file($tmpPath, $destPath)) {
                if (!copy($tmpPath, $destPath)) {
                    throw new RuntimeException("Failed to persist uploaded document.");
                }
            }
            $checksum = hash_file('sha256', $destPath);

            Database::execute(
                "INSERT INTO `stored_files` (`disk_key`, `original_name`, `mime_type`, `size_bytes`, `checksum_sha256`, `uploaded_by`)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$diskKey, $originalName, 'application/pdf', $fileSize, $checksum, $studentUserId]
            );
            $fileId = (int)Database::lastInsertId();
        }

        // Next version number
        $maxVer = Database::fetchOne(
            "SELECT COALESCE(MAX(`version_no`), 0) AS `max_v` FROM `proposal_versions` WHERE `proposal_id` = ?",
            [(int)$proposal['id']]
        );
        $nextVersionNo = (int)($maxVer['max_v'] ?? 0) + 1;

        Database::beginTransaction();
        try {
            // A. Insert proposed proposal_versions record
            Database::execute(
                "INSERT INTO `proposal_versions`
                 (`proposal_id`, `version_no`, `title`, `introduction`, `summary`, `description`,
                  `problem_statement`, `objective`, `objectives`,
                  `scope`, `methodology`, `resources`,
                  `project_timeline`, `estimated_budget`, `conclusion`,
                  `technologies`, `expected_outcomes`, `additional_notes`, `change_reason`,
                  `file_id`, `submitted_by`, `status`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_review')",
                [
                    (int)$proposal['id'],
                    $nextVersionNo,
                    $title,
                    $introduction,
                    $summary,
                    $description,
                    $problemStatement,
                    $objective,
                    $objectives,
                    $scope,
                    $methodology,
                    $resources,
                    $projectTimeline,
                    $estimatedBudget,
                    $conclusion,
                    $technologies,
                    $expectedOutcomes,
                    $additionalNotes,
                    $changeReason,
                    $fileId,
                    $studentUserId
                ]
            );
            $proposedVersionId = (int)Database::lastInsertId();

            // B. Insert into proposal_change_requests
            Database::execute(
                "INSERT INTO `proposal_change_requests`
                 (`proposal_id`, `group_id`, `current_version_id`, `proposed_version_id`, `change_reason`, `status`)
                 VALUES (?, ?, ?, ?, ?, 'pending')",
                [
                    (int)$proposal['id'],
                    $groupId,
                    (int)$proposal['current_version_id'],
                    $proposedVersionId,
                    $changeReason
                ]
            );
            $changeRequestId = (int)Database::lastInsertId();

            // NOTE: proposals.current_version_id and proposals.status remain APPROVED! Original is active!

            // C. In-app notification to supervisor
            $supervisorId = (int)$membership['supervisor_id'];
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'proposal_change_requested', 'Proposal Change Request Submitted', ?)",
                [
                    $supervisorId,
                    "Group \"{$membership['group_name']}\" ({$membership['group_code']}) submitted a proposal change request (v{$nextVersionNo}) for your review."
                ]
            );

            // D. Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PROPOSAL_CHANGE_REQUESTED', 'proposal_change_requests', ?, ?, ?)",
                [
                    $studentUserId,
                    $changeRequestId,
                    json_encode([
                        'group_id' => $groupId,
                        'current_version_id' => (int)$proposal['current_version_id'],
                        'proposed_version_id' => $proposedVersionId,
                        'version_no' => $nextVersionNo,
                        'change_reason' => $changeReason,
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            Database::commit();

            return [
                'success' => true,
                'change_request_id' => $changeRequestId,
                'proposed_version_id' => $proposedVersionId,
                'version_no' => $nextVersionNo,
                'message' => "Proposal change request (v{$nextVersionNo}) submitted successfully. Your current approved proposal remains active while your supervisor reviews the proposed changes."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            if ($destPath && file_exists($destPath)) {
                unlink($destPath);
            }
            throw $e;
        }
    }

    /**
     * Get all pending proposal change requests under a supervisor.
     */
    public static function getPendingChangeRequests(int $supervisorUserId, ?int $classId = null): array
    {
        $sql = "SELECT pcr.*, 
                       fg.`title` AS `group_name`, fg.`group_code`, fg.`leader_student_id`,
                       fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                       leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       sp.`roll_no` AS `leader_roll_no`,
                       cur_pv.`title` AS `current_title`, cur_pv.`version_no` AS `current_version_no`,
                       prop_pv.`title` AS `proposed_title`, prop_pv.`version_no` AS `proposed_version_no`,
                       prop_pv.`submitted_at` AS `proposed_submitted_at`
                FROM `proposal_change_requests` pcr
                JOIN `fyp_groups` fg ON pcr.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                LEFT JOIN `student_profiles` sp ON leader.`id` = sp.`user_id`
                JOIN `proposal_versions` cur_pv ON pcr.`current_version_id` = cur_pv.`id`
                JOIN `proposal_versions` prop_pv ON pcr.`proposed_version_id` = prop_pv.`id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                WHERE (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                  AND pcr.`status` = 'pending'";
        
        $params = [$supervisorUserId, $supervisorUserId, $supervisorUserId];
        if ($classId) {
            $sql .= " AND fc.`id` = ?";
            $params[] = $classId;
        }

        $sql .= " ORDER BY pcr.`created_at` DESC";
        return Database::fetchAll($sql, $params);
    }

    /**
     * Get details of a change request for supervisor comparison review.
     */
    public static function getChangeRequestDetail(int $changeRequestId, int $supervisorUserId): ?array
    {
        $sql = "SELECT pcr.*, 
                       fg.`title` AS `group_name`, fg.`group_code`, fg.`leader_student_id`, fg.`supervisor_id`,
                       fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`, fc.`academic_session`,
                       dept.`name` AS `department_name`,
                       leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       sp.`roll_no` AS `leader_roll_no`
                FROM `proposal_change_requests` pcr
                JOIN `fyp_groups` fg ON pcr.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `departments` dept ON fc.`department_id` = dept.`id`
                JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                LEFT JOIN `student_profiles` sp ON leader.`id` = sp.`user_id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                WHERE pcr.`id` = ? 
                  AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)";
        
        $cr = Database::fetchOne($sql, [$supervisorUserId, $changeRequestId, $supervisorUserId, $supervisorUserId]);
        if (!$cr) {
            return null;
        }

        // Fetch current approved version
        $currentVersion = Database::fetchOne(
            "SELECT pv.*, sf.`original_name` AS `file_name`, sf.`size_bytes`
             FROM `proposal_versions` pv
             LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
             WHERE pv.`id` = ?",
            [(int)$cr['current_version_id']]
        );

        // Fetch proposed version
        $proposedVersion = Database::fetchOne(
            "SELECT pv.*, sf.`original_name` AS `file_name`, sf.`size_bytes`, u.`name` AS `submitter_name`
             FROM `proposal_versions` pv
             LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
             LEFT JOIN `users` u ON pv.`submitted_by` = u.`id`
             WHERE pv.`id` = ?",
            [(int)$cr['proposed_version_id']]
        );

        // Fetch members
        $members = GroupService::getGroupMembers((int)$cr['group_id']);

        // Diff helper: compare fields
        $fields = [
            'title' => 'Project Title',
            'introduction' => 'Introduction',
            'problem_statement' => 'Problem Statement',
            'objective' => 'Objective',
            'scope' => 'Scope',
            'methodology' => 'Methodology',
            'resources' => 'Resources',
            'project_timeline' => 'Project Timeline',
            'estimated_budget' => 'Estimated Budget',
            'conclusion' => 'Conclusion',
        ];

        $comparison = [];
        foreach ($fields as $key => $label) {
            $curVal = trim((string)($currentVersion[$key] ?? ''));
            // Backwards compatibility fallback for legacy current versions
            if ($curVal === '') {
                if ($key === 'introduction') {
                    $curVal = trim((string)($currentVersion['description'] ?? ($currentVersion['summary'] ?? '')));
                } elseif ($key === 'objective') {
                    $curVal = trim((string)($currentVersion['objectives'] ?? ''));
                }
            }

            $propVal = trim((string)($proposedVersion[$key] ?? ''));
            if ($propVal === '') {
                if ($key === 'introduction') {
                    $propVal = trim((string)($proposedVersion['description'] ?? ($proposedVersion['summary'] ?? '')));
                } elseif ($key === 'objective') {
                    $propVal = trim((string)($proposedVersion['objectives'] ?? ''));
                }
            }

            $isModified = ($curVal !== $propVal);
            $comparison[$key] = [
                'label' => $label,
                'current' => $curVal,
                'proposed' => $propVal,
                'is_modified' => $isModified,
            ];
        }

        // Include legacy fields in comparison if either version has content
        $legacyFields = [
            'technologies' => 'Technologies & Tools (Legacy)',
            'expected_outcomes' => 'Expected Outcomes (Legacy)',
            'additional_notes' => 'Additional Notes (Legacy)',
        ];
        foreach ($legacyFields as $lKey => $lLabel) {
            $cLegacy = trim((string)($currentVersion[$lKey] ?? ''));
            $pLegacy = trim((string)($proposedVersion[$lKey] ?? ''));
            if ($cLegacy !== '' || $pLegacy !== '') {
                $comparison[$lKey] = [
                    'label' => $lLabel,
                    'current' => $cLegacy,
                    'proposed' => $pLegacy,
                    'is_modified' => ($cLegacy !== $pLegacy),
                ];
            }
        }

        // Compare PDF attachment
        $curFile = $currentVersion['file_name'] ?? null;
        $propFile = $proposedVersion['file_name'] ?? null;
        $comparison['file'] = [
            'label' => 'Proposal PDF Attachment',
            'current' => $curFile ? "Attached: {$curFile}" : 'No PDF attached (Written Form)',
            'proposed' => $propFile ? "Attached: {$propFile}" : 'No PDF attached (Written Form)',
            'is_modified' => ($curFile !== $propFile),
        ];

        return [
            'change_request' => $cr,
            'current_version' => $currentVersion,
            'proposed_version' => $proposedVersion,
            'members' => $members,
            'comparison' => $comparison,
        ];
    }

    /**
     * Supervisor reviews a proposal change request (Accept or Decline).
     */
    public static function reviewChangeRequest(
        int $supervisorUserId,
        int $changeRequestId,
        string $decision,
        string $feedbackText = ''
    ): array {
        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['accepted', 'declined'], true)) {
            throw new RuntimeException("Invalid decision. Must be 'accepted' or 'declined'.");
        }

        $feedbackText = trim($feedbackText);
        if ($decision === 'declined' && (empty($feedbackText) || strlen($feedbackText) < 5)) {
            throw new RuntimeException("Supervisor feedback reason is mandatory when declining a change request (minimum 5 characters).");
        }

        // Fetch change request with authorization
        $sql = "SELECT pcr.*, 
                       fg.`title` AS `group_name`, fg.`group_code`, fg.`leader_student_id`, fg.`supervisor_id`,
                       fc.`name` AS `class_name`,
                       leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       prop_pv.`title` AS `proposed_title`, prop_pv.`version_no` AS `proposed_version_no`
                FROM `proposal_change_requests` pcr
                JOIN `fyp_groups` fg ON pcr.`group_id` = fg.`id`
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                JOIN `proposal_versions` prop_pv ON pcr.`proposed_version_id` = prop_pv.`id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                WHERE pcr.`id` = ? 
                  AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)";
        
        $cr = Database::fetchOne($sql, [$supervisorUserId, $changeRequestId, $supervisorUserId, $supervisorUserId]);
        if (!$cr) {
            throw new RuntimeException("Change request not found or you are not authorized to review it.");
        }

        if ($cr['status'] !== 'pending') {
            throw new RuntimeException("This change request has already been reviewed ({$cr['status']}).");
        }

        Database::beginTransaction();
        try {
            if ($decision === 'accepted') {
                // Update proposal_change_requests
                Database::execute(
                    "UPDATE `proposal_change_requests` 
                     SET `status` = 'accepted', `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `supervisor_feedback` = ? 
                     WHERE `id` = ?",
                    [$supervisorUserId, $feedbackText, $changeRequestId]
                );

                // Update proposed version to approved
                Database::execute(
                    "UPDATE `proposal_versions` SET `status` = 'approved' WHERE `id` = ?",
                    [(int)$cr['proposed_version_id']]
                );

                // Promote proposed version to active version in proposals
                Database::execute(
                    "UPDATE `proposals` SET `current_version_id` = ?, `status` = 'approved' WHERE `id` = ?",
                    [(int)$cr['proposed_version_id'], (int)$cr['proposal_id']]
                );

                // Insert into proposal_reviews for audit & history
                Database::execute(
                    "INSERT INTO `proposal_reviews` (`proposal_version_id`, `supervisor_id`, `decision`, `feedback_text`, `decided_at`)
                     VALUES (?, ?, 'approved', ?, UTC_TIMESTAMP())",
                    [(int)$cr['proposed_version_id'], $supervisorUserId, $feedbackText ?: 'Proposal change request accepted.']
                );

                // Notify Leader
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'proposal_change_accepted', 'Proposal Changes Accepted', ?)",
                    [
                        (int)$cr['leader_student_id'],
                        "Your proposal change request for \"{$cr['group_name']}\" was approved and promoted to active proposal v{$cr['proposed_version_no']}."
                    ]
                );

                $msg = "Proposal change request accepted successfully. Version v{$cr['proposed_version_no']} is now the active approved proposal.";
            } else {
                // Declined
                Database::execute(
                    "UPDATE `proposal_change_requests` 
                     SET `status` = 'declined', `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `supervisor_feedback` = ? 
                     WHERE `id` = ?",
                    [$supervisorUserId, $feedbackText, $changeRequestId]
                );

                // Mark proposed version as declined
                Database::execute(
                    "UPDATE `proposal_versions` SET `status` = 'declined' WHERE `id` = ?",
                    [(int)$cr['proposed_version_id']]
                );

                // Original proposal remains active!

                // Record review
                Database::execute(
                    "INSERT INTO `proposal_reviews` (`proposal_version_id`, `supervisor_id`, `decision`, `feedback_text`, `decided_at`)
                     VALUES (?, ?, 'rejected', ?, UTC_TIMESTAMP())",
                    [(int)$cr['proposed_version_id'], $supervisorUserId, $feedbackText]
                );

                // Notify Leader
                Database::execute(
                    "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                     VALUES (?, 'proposal_change_declined', 'Proposal Change Request Declined', ?)",
                    [
                        (int)$cr['leader_student_id'],
                        "Your proposal change request for \"{$cr['group_name']}\" was declined by your supervisor. Reason: {$feedbackText}"
                    ]
                );

                $msg = "Proposal change request declined. The existing approved proposal remains active and unchanged.";
            }

            Database::commit();

            return [
                'success' => true,
                'decision' => $decision,
                'message' => $msg,
                'proposal_id' => (int)$cr['proposal_id'],
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Supervisor reviews a proposal version (Approve or Reject).
     * Enforces mandatory feedback, mandatory resubmission deadline when rejected,
     * and sends decision email strictly to the current Group Leader or Solo Student.
     */
    public static function reviewProposal(
        int $supervisorUserId,
        int $proposalVersionId,
        string $decision,
        string $feedbackText,
        ?string $resubmissionDeadline = null
    ): array {
        // 1. Validate decision
        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException("Invalid proposal decision. Must be 'approved' or 'rejected'.");
        }

        // 2. Validate mandatory feedback
        $feedbackText = trim($feedbackText);
        if (empty($feedbackText) || strlen($feedbackText) < 5) {
            throw new RuntimeException("Supervisor written feedback is mandatory for both approval and rejection (minimum 5 characters).");
        }

        // 2b. Mandatory resubmission deadline when rejecting
        if ($decision === 'rejected') {
            if (empty($resubmissionDeadline) || trim($resubmissionDeadline) === '') {
                throw new RuntimeException("A mandatory resubmission deadline (future date and time) is required when rejecting a proposal.");
            }
        }

        // 3. Fetch proposal version, group/solo, class, and leader/student details
        $sql = "SELECT pv.`id` AS `version_id`, pv.`version_no`, pv.`title`, pv.`status` AS `version_status`,
                       p.`id` AS `proposal_id`, p.`status` AS `proposal_status`, p.`group_id`, p.`solo_project_id`,
                       COALESCE(fg.`title`, sp.`title`, 'Solo Project') AS `group_name`,
                       COALESCE(fg.`group_code`, 'SOLO') AS `group_code`,
                       COALESCE(fg.`supervisor_id`, sp.`supervisor_id`) AS `supervisor_id`,
                       COALESCE(fg.`leader_student_id`, sp.`student_id`) AS `leader_student_id`,
                       fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`primary_supervisor_id`,
                       leader.`id` AS `leader_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       CASE WHEN p.`solo_project_id` IS NOT NULL THEN 1 ELSE 0 END AS `is_solo`
                FROM `proposal_versions` pv
                JOIN `proposals` p ON pv.`proposal_id` = p.`id`
                LEFT JOIN `fyp_groups` fg ON p.`group_id` = fg.`id`
                LEFT JOIN `solo_projects` sp ON p.`solo_project_id` = sp.`id`
                LEFT JOIN `fyp_classes` fc ON COALESCE(fg.`class_id`, sp.`class_id`) = fc.`id`
                LEFT JOIN `users` leader ON COALESCE(fg.`leader_student_id`, sp.`student_id`) = leader.`id`
                WHERE pv.`id` = ?";
        $pv = Database::fetchOne($sql, [$proposalVersionId]);

        if (!$pv) {
            throw new RuntimeException("Proposal version not found.");
        }

        // 4. Object-Level Authorization: verify assigned supervisor
        $isAssigned = ((int)$pv['supervisor_id'] === $supervisorUserId || (int)($pv['primary_supervisor_id'] ?? 0) === $supervisorUserId);
        if (!$isAssigned) {
            $isCoSup = (bool)Database::fetchOne(
                "SELECT 1 FROM `class_supervisors` cs 
                 WHERE cs.`class_id` = ? AND cs.`supervisor_id` = ? AND cs.`status` = 'active'",
                [(int)$pv['class_id'], $supervisorUserId]
            );
            if (!$isCoSup) {
                throw new RuntimeException("Forbidden: You are not authorized to review proposals for this group.");
            }
            if (!\App\Services\CoSupervisorPermissionService::isPermissionGranted($supervisorUserId, (int)$pv['class_id'], 'can_review_proposals')) {
                throw new RuntimeException("Forbidden: Proposal review permission has been restricted by the Primary Supervisor.");
            }
        }

        // 5. Ensure proposal is currently pending review
        if ($pv['version_status'] !== 'pending_review') {
            throw new RuntimeException("This proposal version is not in pending review status.");
        }

        // 6. Check for duplicate review
        $existingReview = Database::fetchOne(
            "SELECT `id` FROM `proposal_reviews` WHERE `proposal_version_id` = ?",
            [$proposalVersionId]
        );
        if ($existingReview) {
            throw new RuntimeException("This proposal version has already been reviewed.");
        }

        $supervisor = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$supervisorUserId]);
        $supervisorName = $supervisor['name'] ?? 'Assigned Supervisor';

        // 7. Transactional execution
        Database::beginTransaction();
        try {
            // A. Insert proposal_review
            $reviewSql = "INSERT INTO `proposal_reviews`
                (`proposal_version_id`, `supervisor_id`, `decision`, `feedback_text`, `decided_at`)
                VALUES (?, ?, ?, ?, UTC_TIMESTAMP())";
            Database::execute($reviewSql, [
                $proposalVersionId,
                $supervisorUserId,
                $decision,
                $feedbackText
            ]);
            $reviewId = (int)Database::lastInsertId();

            // B. Update proposal_version status
            Database::execute(
                "UPDATE `proposal_versions` SET `status` = ? WHERE `id` = ?",
                [$decision, $proposalVersionId]
            );

            // C. Update proposal aggregate status
            Database::execute(
                "UPDATE `proposals` SET `status` = ? WHERE `id` = ?",
                [$decision, (int)$pv['proposal_id']]
            );

            if ($decision === 'approved') {
                if (!empty($pv['group_id'])) {
                    Database::execute(
                        "UPDATE `fyp_groups` SET `status` = 'active', `title` = COALESCE(NULLIF(`title`, ''), ?) WHERE `id` = ?",
                        [$pv['title'], (int)$pv['group_id']]
                    );
                } elseif (!empty($pv['solo_project_id'])) {
                    Database::execute(
                        "UPDATE `solo_projects` SET `status` = 'active', `title` = COALESCE(NULLIF(`title`, ''), ?) WHERE `id` = ?",
                        [$pv['title'], (int)$pv['solo_project_id']]
                    );
                }
            }

            // D. In-app notification for Group Leader or Solo Student
            $submitterUnit = !empty($pv['is_solo']) ? "Solo Student" : "Group Leader";
            Database::execute(
                "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                 VALUES (?, 'proposal_decision', ?, ?)",
                [
                    (int)$pv['leader_id'],
                    "Proposal {$decisionLabel}",
                    "Your proposal \"{$pv['title']}\" (v{$pv['version_no']}) has been {$decision} by {$supervisorName}."
                ]
            );

            // F. In-app notification for regular group members (status only, no private feedback)
            if (!empty($pv['group_id'])) {
                $otherMembers = Database::fetchAll(
                    "SELECT `student_id` FROM `group_members` 
                     WHERE `group_id` = ? AND `student_id` != ? AND `is_active` = 1",
                    [(int)$pv['group_id'], (int)$pv['leader_id']]
                );
                foreach ($otherMembers as $om) {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'proposal_status_update', ?, ?)",
                        [
                            (int)$om['student_id'],
                            "Proposal {$decisionLabel}",
                            "The FYP proposal for your group \"{$pv['group_name']}\" was {$decision} by {$supervisorName}."
                        ]
                    );
                }
            }

            // G. Audit log
            Database::execute(
                "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                 VALUES (?, 'PROPOSAL_REVIEWED', 'proposal_review', ?, ?, ?)",
                [
                    $supervisorUserId,
                    $reviewId,
                    json_encode([
                        'group_id' => (int)$pv['group_id'],
                        'proposal_version_id' => $proposalVersionId,
                        'version_no' => (int)$pv['version_no'],
                        'decision' => $decision,
                        'leader_id' => (int)$pv['leader_id'],
                    ]),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]
            );

            // Record rejection resubmission deadline or clear open resubmissions if approved
            $resubData = null;
            if ($decision === 'rejected') {
                $resubData = ProposalDeadlineService::recordRejectionDeadline(
                    (int)$pv['proposal_id'],
                    $proposalVersionId,
                    $supervisorUserId,
                    $feedbackText,
                    (string)$resubmissionDeadline
                );
            } else {
                ProposalDeadlineService::ensureDeadlineSchema();
                Database::execute(
                    "UPDATE `proposal_resubmission_deadlines` SET `is_active` = 0 WHERE `proposal_id` = ?",
                    [(int)$pv['proposal_id']]
                );
                Database::execute(
                    "UPDATE `proposal_deadline_reminders` SET `status` = 'cancelled' WHERE `proposal_id` = ? AND `status` = 'pending'",
                    [(int)$pv['proposal_id']]
                );
            }

            Database::commit();

            // Phase 4: Enqueue automatic email notification strictly to the Group Leader or Solo Student
            try {
                ProposalNotificationService::notifyProposalDecision(
                    $proposalVersionId,
                    $decision,
                    $feedbackText,
                    $supervisorUserId,
                    $resubData
                );
            } catch (\Throwable $notifErr) {
                Logger::error("[Proposal Decision Email Error] " . $notifErr->getMessage());
            }

            return [
                'success' => true,
                'review_id' => $reviewId,
                'decision' => $decision,
                'group_id' => (int)$pv['group_id'],
                'group_code' => $pv['group_code'],
                'group_name' => $pv['group_name'],
                'resubmission_deadline' => $resubData['deadline_formatted'] ?? null,
                'message' => ($decision === 'rejected' && !empty($resubData['deadline_formatted']))
                    ? "Proposal v{$pv['version_no']} marked as rejected. Resubmission deadline set to {$resubData['deadline_formatted']}."
                    : "Proposal v{$pv['version_no']} was marked as {$decision} successfully."
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Fetch all proposals and groups under a supervisor for management dashboard.
     */
    public static function getSupervisorProposals(int $supervisorUserId, array $filters = []): array
    {
        $whereClauses = ["(fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)"];
        $whereParams = [$supervisorUserId, $supervisorUserId];

        if (!empty($filters['class_id'])) {
            $whereClauses[] = "fg.`class_id` = ?";
            $whereParams[] = (int)$filters['class_id'];
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'not_submitted') {
                $whereClauses[] = "(p.`status` IS NULL OR p.`status` = 'not_submitted')";
            } else {
                $whereClauses[] = "p.`status` = ?";
                $whereParams[] = $filters['status'];
            }
        }

        if (!empty($filters['search'])) {
            $term = '%' . trim($filters['search']) . '%';
            $whereClauses[] = "(fg.`title` LIKE ? OR fg.`group_code` LIKE ? OR pv.`title` LIKE ? OR leader.`name` LIKE ?)";
            $whereParams[] = $term;
            $whereParams[] = $term;
            $whereParams[] = $term;
            $whereParams[] = $term;
        }

        $whereSql = implode(' AND ', $whereClauses);
        $params = array_merge([$supervisorUserId], $whereParams);

        $sql = "SELECT fg.`id` AS `group_id`, NULL AS `solo_project_id`,
                       fg.`title` AS `group_name`, fg.`title` AS `name`, fg.`group_code`,
                       fg.`class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                       fg.`leader_student_id`, leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       sp.`roll_no` AS `leader_roll_no`,
                       p.`id` AS `proposal_id`,
                       COALESCE(p.`status`, 'not_submitted') AS `proposal_status`,
                       pv.`id` AS `current_version_id`, pv.`version_no`, pv.`title` AS `project_title`,
                       pv.`summary`, pv.`objectives`, pv.`submitted_at`,
                       sf.`id` AS `file_id`, sf.`original_name` AS `file_original_name`, sf.`size_bytes` AS `file_size`,
                       pr.`id` AS `review_id`, pr.`decision` AS `review_decision`, pr.`feedback_text`, pr.`decided_at`,
                       0 AS `is_solo`, 'group' AS `project_type`
                FROM `fyp_groups` fg
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                LEFT JOIN `student_profiles` sp ON leader.`id` = sp.`user_id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                LEFT JOIN `proposals` p ON fg.`id` = p.`group_id`
                LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
                LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                LEFT JOIN `proposal_reviews` pr ON pr.`proposal_version_id` = pv.`id`
                WHERE {$whereSql}
                ORDER BY 
                    CASE WHEN p.`status` = 'pending_review' THEN 1
                         WHEN p.`status` = 'rejected' THEN 2
                         WHEN p.`status` = 'approved' THEN 3
                         ELSE 4 END,
                    pv.`submitted_at` DESC,
                    fg.`id` DESC";

        $groupProposals = Database::fetchAll($sql, $params);

        // Fetch Solo student proposals for this supervisor
        $soloWhere = ["(sp.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)"];
        $soloParams = [$supervisorUserId, $supervisorUserId];

        if (!empty($filters['class_id'])) {
            $soloWhere[] = "sp.`class_id` = ?";
            $soloParams[] = (int)$filters['class_id'];
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'not_submitted') {
                $soloWhere[] = "(p.`status` IS NULL OR p.`status` = 'not_submitted')";
            } else {
                $soloWhere[] = "p.`status` = ?";
                $soloParams[] = $filters['status'];
            }
        }

        if (!empty($filters['search'])) {
            $term = '%' . trim($filters['search']) . '%';
            $soloWhere[] = "(stu.`name` LIKE ? OR prof.`roll_no` LIKE ? OR pv.`title` LIKE ? OR sp.`title` LIKE ?)";
            $soloParams[] = $term;
            $soloParams[] = $term;
            $soloParams[] = $term;
            $soloParams[] = $term;
        }

        $soloWhereSql = implode(' AND ', $soloWhere);
        $soloAllParams = array_merge([$supervisorUserId], $soloParams);

        $soloSql = "SELECT NULL AS `group_id`, sp.`id` AS `solo_project_id`, 
                           'Solo Project' AS `group_name`, 'Solo Project' AS `name`, 'SOLO' AS `group_code`,
                           sp.`class_id`, fc.`name` AS `class_name`, fc.`class_code`, fc.`section`,
                           sp.`student_id` AS `leader_student_id`, stu.`name` AS `leader_name`, stu.`email` AS `leader_email`,
                           prof.`roll_no` AS `leader_roll_no`,
                           p.`id` AS `proposal_id`,
                           COALESCE(p.`status`, 'not_submitted') AS `proposal_status`,
                           pv.`id` AS `current_version_id`, pv.`version_no`, pv.`title` AS `project_title`,
                           pv.`summary`, pv.`objectives`, pv.`submitted_at`,
                           sf.`id` AS `file_id`, sf.`original_name` AS `file_original_name`, sf.`size_bytes` AS `file_size`,
                           pr.`id` AS `review_id`, pr.`decision` AS `review_decision`, pr.`feedback_text`, pr.`decided_at`,
                           1 AS `is_solo`, 'solo' AS `project_type`
                    FROM `solo_projects` sp
                    JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                    JOIN `users` stu ON sp.`student_id` = stu.`id`
                    LEFT JOIN `student_profiles` prof ON stu.`id` = prof.`user_id`
                    LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                    LEFT JOIN `proposals` p ON p.`solo_project_id` = sp.`id`
                    LEFT JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
                    LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                    LEFT JOIN `proposal_reviews` pr ON pr.`proposal_version_id` = pv.`id`
                    WHERE {$soloWhereSql}
                      AND NOT EXISTS (
                          SELECT 1 FROM `group_members` gm WHERE gm.`student_id` = sp.`student_id` AND gm.`is_active` = 1
                      )";

        $soloProposals = [];
        try {
            $soloProposals = Database::fetchAll($soloSql, $soloAllParams);
        } catch (\Throwable $e) {}

        $merged = array_merge($groupProposals, $soloProposals);

        usort($merged, function($a, $b) {
            $statusWeight = [
                'pending_review' => 1,
                'rejected' => 2,
                'approved' => 3,
                'not_submitted' => 4,
            ];
            $wA = $statusWeight[$a['proposal_status'] ?? 'not_submitted'] ?? 5;
            $wB = $statusWeight[$b['proposal_status'] ?? 'not_submitted'] ?? 5;
            if ($wA !== $wB) {
                return $wA <=> $wB;
            }
            $tA = strtotime($a['submitted_at'] ?? '1970-01-01');
            $tB = strtotime($b['submitted_at'] ?? '1970-01-01');
            return $tB <=> $tA;
        });

        return $merged;
    }

    /**
     * Retrieve authorized proposal PDF for streaming or single download.
     * Enforces object-level authorization and returns group-based filename.
     */
    public static function getProposalFile(
        int $userId,
        string $userRole,
        int $versionId,
        bool $forDownload = true
    ): array {
        $sql = "SELECT pv.`id` AS `version_id`, pv.`version_no`, pv.`title`,
                       p.`id` AS `proposal_id`, p.`group_id`, p.`solo_project_id`,
                       fg.`title` AS `group_name`, fg.`title` AS `name`, fg.`group_code`,
                       COALESCE(fg.`supervisor_id`, sp.`supervisor_id`) AS `supervisor_id`,
                       COALESCE(fg.`leader_student_id`, sp.`student_id`) AS `leader_student_id`,
                       sf.`id` AS `file_id`, sf.`disk_key`, sf.`original_name`, sf.`mime_type`, sf.`size_bytes`
                FROM `proposal_versions` pv
                JOIN `proposals` p ON pv.`proposal_id` = p.`id`
                LEFT JOIN `fyp_groups` fg ON p.`group_id` = fg.`id`
                LEFT JOIN `solo_projects` sp ON p.`solo_project_id` = sp.`id`
                LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
                WHERE pv.`id` = ?";
        $record = Database::fetchOne($sql, [$versionId]);

        if (!$record) {
            throw new RuntimeException("Proposal file not found.");
        }

        // Object-level authorization checks
        if ($userRole === 'supervisor') {
            if ((int)$record['supervisor_id'] !== $userId) {
                $hasAccess = false;
                if (!empty($record['group_id'])) {
                    $hasAccess = (bool)Database::fetchOne(
                        "SELECT 1 FROM `fyp_groups` fg 
                         JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                         LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                         WHERE fg.`id` = ? AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
                        [$userId, (int)$record['group_id'], $userId, $userId]
                    );
                } elseif (!empty($record['solo_project_id'])) {
                    $hasAccess = (bool)Database::fetchOne(
                        "SELECT 1 FROM `solo_projects` sp
                         JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                         LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                         WHERE sp.`id` = ? AND (sp.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
                        [$userId, (int)$record['solo_project_id'], $userId, $userId]
                    );
                }
                if (!$hasAccess) {
                    throw new RuntimeException("Forbidden: You are not authorized to access this proposal file.");
                }
            }
        } elseif ($userRole === 'student') {
            $isMember = false;
            if (!empty($record['group_id'])) {
                $isMember = (bool)Database::fetchOne(
                    "SELECT `id` FROM `group_members` WHERE `group_id` = ? AND `student_id` = ? AND `is_active` = 1",
                    [(int)$record['group_id'], $userId]
                );
            }
            if (!$isMember && !empty($record['solo_project_id'])) {
                $isMember = ((int)$record['leader_student_id'] === $userId);
            }
            if (!$isMember) {
                throw new RuntimeException("Forbidden: You do not belong to this FYP project.");
            }
        } elseif ($userRole !== 'admin') {
            throw new RuntimeException("Forbidden: Unauthorized file access.");
        }

        if (!$forDownload) {
            // Preview / View PDF must serve ONLY the original uploaded PDF for this exact version.
            // Never regenerate a replacement PDF from structured fields and present it as original.
            if (empty($record['file_id']) || empty($record['disk_key'])) {
                throw new RuntimeException("PDF not available for this proposal version.");
            }
            $diskKey = basename((string)$record['disk_key']);
            $existingPath = self::getStorageDir() . '/' . $diskKey;
            if (!is_file($existingPath) || !is_readable($existingPath)) {
                throw new RuntimeException("PDF not available for this proposal version.");
            }
            $groupLabel = (string)($record['group_name'] ?? 'Proposal');
            return [
                'file_path'         => $existingPath,
                'download_filename' => self::sanitizeGroupFilename($groupLabel, '_v' . (int)$record['version_no']),
                'mime_type'         => $record['mime_type'] ?? 'application/pdf',
                'size_bytes'        => (int)($record['size_bytes'] ?? filesize($existingPath)),
                'version_no'        => (int)$record['version_no'],
                'group_name'        => $groupLabel,
                'is_generated'      => false,
            ];
        }

        return ProposalPdfService::getOrGeneratePdfPath($versionId);
    }

    /**
     * Retrieve latest proposal PDF for a specific group (by group ID).
     */
    public static function getLatestGroupProposalFile(int $userId, string $userRole, int $groupId): array
    {
        $proposal = Database::fetchOne(
            "SELECT `current_version_id` FROM `proposals` WHERE `group_id` = ?",
            [$groupId]
        );

        if (!$proposal || empty($proposal['current_version_id'])) {
            throw new RuntimeException("No proposal has been submitted for this group.");
        }

        return self::getProposalFile($userId, $userRole, (int)$proposal['current_version_id'], true);
    }

    /**
     * Generate bulk ZIP download of proposals for selected or all groups under a supervisor.
     */
    public static function generateProposalsZip(int $supervisorUserId, array $groupIds = []): array
    {
        // 1. Fetch authorized groups
        if (!empty($groupIds)) {
            // Strictly check that EVERY requested group belongs to this supervisor
            $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
            $params = array_merge([$supervisorUserId, $supervisorUserId, $supervisorUserId], $groupIds);
            $authorizedGroups = Database::fetchAll(
                "SELECT fg.`id`, fg.`title` AS `name`, fg.`title`, fg.`group_code`, fc.`class_code`, fc.`section`
                 FROM `fyp_groups` fg
                 JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                 LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                 WHERE (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                   AND fg.`id` IN ({$placeholders})",
                $params
            );

            if (count($authorizedGroups) !== count($groupIds)) {
                throw new RuntimeException("Forbidden: One or more selected groups do not belong to you.");
            }
        } else {
            // Fetch all groups under this supervisor
            $authorizedGroups = Database::fetchAll(
                "SELECT fg.`id`, fg.`title` AS `name`, fg.`title`, fg.`group_code`, fc.`class_code`, fc.`section`
                 FROM `fyp_groups` fg
                 JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                 LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                 WHERE (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)",
                [$supervisorUserId, $supervisorUserId, $supervisorUserId]
            );
        }

        if (empty($authorizedGroups)) {
            return [
                'success' => false,
                'message' => 'No FYP groups found under your supervision.',
                'skipped_groups' => [],
                'exported_count' => 0,
            ];
        }

        // 2. Identify latest proposal files for groups and track skipped groups
        $exportItems = [];
        $skippedGroups = [];

        foreach ($authorizedGroups as $group) {
            $groupId = (int)$group['id'];
            $proposal = Database::fetchOne(
                "SELECT p.`id`, p.`status`, p.`current_version_id`,
                        pv.`id` AS `version_id`, pv.`version_no`, pv.`title`
                 FROM `proposals` p
                 JOIN `proposal_versions` pv ON p.`current_version_id` = pv.`id`
                 WHERE p.`group_id` = ?",
                [$groupId]
            );

            if (!$proposal || empty($proposal['version_id'])) {
                $skippedGroups[] = $group['name'] . " ({$group['group_code']}) — No proposal submitted";
                continue;
            }

            try {
                $pdfInfo = ProposalPdfService::getOrGeneratePdfPath((int)$proposal['version_id']);
                if (empty($pdfInfo['file_path']) || !file_exists($pdfInfo['file_path'])) {
                    $skippedGroups[] = $group['name'] . " ({$group['group_code']}) — File missing or could not be generated";
                    continue;
                }

                $exportItems[] = [
                    'group' => $group,
                    'disk_path' => $pdfInfo['file_path'],
                    'version_no' => (int)$proposal['version_no'],
                ];
            } catch (\Throwable $e) {
                $skippedGroups[] = $group['name'] . " ({$group['group_code']}) — " . $e->getMessage();
            }
        }

        if (empty($exportItems)) {
            return [
                'success' => false,
                'message' => "None of your supervised groups have submitted proposal PDF documents available for download yet.",
                'skipped_groups' => $skippedGroups,
                'exported_count' => 0,
            ];
        }

        // 3. Create temporary ZIP archive
        $tempZipPath = tempnam(sys_get_temp_dir(), 'gt_proposals_');
        $zipPath = $tempZipPath . '.zip';
        rename($tempZipPath, $zipPath);

        $zip = new ZipArchive();
        $status = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($status !== true) {
            throw new RuntimeException("Failed to initialize ZIP archive (Error code: {$status}).");
        }

        // Prevent filename collisions: track used filenames inside ZIP
        $usedFilenames = [];
        foreach ($exportItems as $item) {
            $group = $item['group'];
            $baseFilename = self::sanitizeGroupFilename($group['name']);

            // If collision occurs (e.g. multiple groups named "Group 1" across classes), append group_code
            if (isset($usedFilenames[$baseFilename])) {
                $entryName = self::sanitizeGroupFilename($group['name'], $group['group_code']);
            } else {
                $entryName = $baseFilename;
            }

            $usedFilenames[$entryName] = true;
            $zip->addFile($item['disk_path'], $entryName);
        }

        $zip->close();

        // 4. Audit log
        Database::execute(
            "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
             VALUES (?, 'PROPOSALS_BULK_DOWNLOADED', 'zip_archive', NULL, ?, ?)",
            [
                $supervisorUserId,
                json_encode([
                    'exported_count' => count($exportItems),
                    'skipped_count' => count($skippedGroups),
                    'total_requested' => count($authorizedGroups),
                ]),
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
            ]
        );

        return [
            'success' => true,
            'zip_path' => $zipPath,
            'zip_filename' => 'GradTrack_Proposals_' . date('Ymd_His') . '.zip',
            'exported_count' => count($exportItems),
            'skipped_groups' => $skippedGroups,
        ];
    }

    /**
     * Fetch complete project proposal details, group info, submission metadata,
     * and review history for supervisor detailed project view.
     */
    public static function getProposalDetail(int $id, int $supervisorUserId, ?int $versionId = null): ?array
    {
        // 1. Find proposal by proposal_id, group_id, solo_project_id, or version_id
        $proposal = Database::fetchOne(
            "SELECT p.`id` AS `proposal_id`, p.`group_id`, p.`solo_project_id`, p.`current_version_id`, p.`status` AS `proposal_status`, p.`updated_at`
             FROM `proposals` p
             WHERE p.`id` = ? OR p.`group_id` = ? OR p.`solo_project_id` = ?
             LIMIT 1",
            [$id, $id, $id]
        );

        if (!$proposal) {
            // Check if $id was a proposal_version ID
            $pvMatch = Database::fetchOne("SELECT `proposal_id` FROM `proposal_versions` WHERE `id` = ?", [$id]);
            if ($pvMatch) {
                $versionId = $versionId ?: $id;
                $proposal = Database::fetchOne(
                    "SELECT p.`id` AS `proposal_id`, p.`group_id`, p.`solo_project_id`, p.`current_version_id`, p.`status` AS `proposal_status`, p.`updated_at`
                     FROM `proposals` p WHERE p.`id` = ?",
                    [(int)$pvMatch['proposal_id']]
                );
            }
        }

        if (!$proposal) {
            return null;
        }

        $isSolo = !empty($proposal['solo_project_id']);
        $group = null;

        if ($isSolo) {
            $soloProjectId = (int)$proposal['solo_project_id'];
            $authSql = "
                SELECT sp.`id`, 'SOLO' AS `group_code`, sp.`title` AS `group_title`, sp.`title` AS `name`,
                       sp.`class_id`, fc.`cohort_id`, sp.`student_id` AS `leader_student_id`,
                       fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`section`, fc.`academic_session`,
                       dept.`name` AS `department_name`, dept.`code` AS `department_code`,
                       coh.`label` AS `cohort_label`, coh.`academic_year`,
                       stu.`name` AS `leader_name`, stu.`email` AS `leader_email`,
                       prof.`roll_no` AS `leader_roll_no`
                FROM `solo_projects` sp
                JOIN `fyp_classes` fc ON sp.`class_id` = fc.`id`
                JOIN `departments` dept ON fc.`department_id` = dept.`id`
                JOIN `cohorts` coh ON fc.`cohort_id` = coh.`id`
                JOIN `users` stu ON sp.`student_id` = stu.`id`
                LEFT JOIN `student_profiles` prof ON stu.`id` = prof.`user_id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                WHERE sp.`id` = ?
                  AND (sp.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                LIMIT 1";

            $group = Database::fetchOne($authSql, [$supervisorUserId, $soloProjectId, $supervisorUserId, $supervisorUserId]);
            if (!$group) {
                return null; // Forbidden
            }

            $group['members'] = [[
                'student_id' => $group['leader_student_id'],
                'student_name' => $group['leader_name'],
                'roll_no' => $group['leader_roll_no'] ?? 'N/A',
                'student_email' => $group['leader_email'],
                'department_name' => $group['department_name'],
                'is_leader' => 0,
                'is_solo' => 1
            ]];
        } else {
            $groupId = (int)$proposal['group_id'];

            // 2. Authorize supervisor: group.supervisor_id OR class_supervisors OR class.primary_supervisor_id
            $authSql = "
                SELECT fg.`id`, fg.`group_code`, fg.`title` AS `group_title`, fg.`class_id`, fg.`cohort_id`, fg.`leader_student_id`,
                       fc.`name` AS `class_name`, fc.`class_code`, fc.`academic_program`, fc.`section`, fc.`academic_session`,
                       dept.`name` AS `department_name`, dept.`code` AS `department_code`,
                       coh.`label` AS `cohort_label`, coh.`academic_year`,
                       leader.`name` AS `leader_name`, leader.`email` AS `leader_email`,
                       sp.`roll_no` AS `leader_roll_no`
                FROM `fyp_groups` fg
                JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                JOIN `departments` dept ON fc.`department_id` = dept.`id`
                JOIN `cohorts` coh ON fc.`cohort_id` = coh.`id`
                LEFT JOIN `users` leader ON fg.`leader_student_id` = leader.`id`
                LEFT JOIN `student_profiles` sp ON leader.`id` = sp.`user_id`
                LEFT JOIN `class_supervisors` cs ON cs.`class_id` = fc.`id` AND cs.`supervisor_id` = ? AND cs.`status` = 'active'
                WHERE fg.`id` = ?
                  AND (fg.`supervisor_id` = ? OR fc.`primary_supervisor_id` = ? OR cs.`supervisor_id` IS NOT NULL)
                LIMIT 1";

            $group = Database::fetchOne($authSql, [$supervisorUserId, $groupId, $supervisorUserId, $supervisorUserId]);

            if (!$group) {
                return null; // Forbidden / Not authorized
            }

            // 3. Fetch active members with skills
            $group['members'] = GroupService::getGroupMembers($groupId);
        }

        // 4. Fetch all versions for this proposal
        $versions = Database::fetchAll(
            "SELECT pv.`id`, pv.`version_no`, pv.`title`, pv.`introduction`, pv.`summary`, pv.`description`,
                    pv.`problem_statement`, pv.`objective`, pv.`objectives`, pv.`scope`, pv.`methodology`,
                    pv.`resources`, pv.`project_timeline`, pv.`estimated_budget`, pv.`conclusion`,
                    pv.`technologies`, pv.`expected_outcomes`, pv.`additional_notes`, pv.`change_reason`,
                    pv.`submitted_at`, pv.`status`,
                    u.`name` AS `submitter_name`, u.`email` AS `submitter_email`,
                    sf.`original_name` AS `file_name`, sf.`size_bytes`, sf.`mime_type`, sf.`disk_key`,
                    pr.`id` AS `review_id`, pr.`decision` AS `review_decision`, pr.`feedback_text`, pr.`decided_at`,
                    reviewer.`name` AS `reviewer_name`
             FROM `proposal_versions` pv
             JOIN `users` u ON pv.`submitted_by` = u.`id`
             LEFT JOIN `stored_files` sf ON pv.`file_id` = sf.`id`
             LEFT JOIN `proposal_reviews` pr ON pr.`proposal_version_id` = pv.`id`
             LEFT JOIN `users` reviewer ON pr.`supervisor_id` = reviewer.`id`
             WHERE pv.`proposal_id` = ?
             ORDER BY pv.`version_no` DESC",
            [(int)$proposal['proposal_id']]
        );

        // 5. Select active viewing version
        $activeVersion = null;
        if (!empty($versions)) {
            if ($versionId) {
                foreach ($versions as $v) {
                    if ((int)$v['id'] === $versionId) {
                        $activeVersion = $v;
                        break;
                    }
                }
            }
            if (!$activeVersion && !empty($proposal['current_version_id'])) {
                foreach ($versions as $v) {
                    if ((int)$v['id'] === (int)$proposal['current_version_id']) {
                        $activeVersion = $v;
                        break;
                    }
                }
            }
            if (!$activeVersion) {
                $activeVersion = $versions[0];
            }
        }

        // 6. Fetch group's weekly project plan
        $projectPlan = null;
        try {
            $planRow = Database::fetchOne(
                "SELECT pp.*, u.`name` AS `reviewer_name`
                 FROM `project_plans` pp
                 LEFT JOIN `users` u ON pp.`reviewed_by` = u.`id`
                 WHERE pp.`group_id` = ? AND pp.`status` != 'archived'
                 ORDER BY CASE 
                    WHEN pp.`status` = 'approved' THEN 1 
                    WHEN pp.`status` = 'pending_review' THEN 2 
                    WHEN pp.`status` = 'revision_required' THEN 3 
                    ELSE 4 
                 END, pp.`version_no` DESC LIMIT 1",
                [$groupId]
            );
            if ($planRow) {
                $planTasks = Database::fetchAll(
                    "SELECT * FROM `project_planned_tasks` 
                     WHERE `plan_id` = ? 
                     ORDER BY `week_number` ASC, COALESCE(`order_num`, 1) ASC, `id` ASC",
                    [(int)$planRow['id']]
                );
                $projectPlan = [
                    'plan' => $planRow,
                    'tasks' => $planTasks,
                ];
            }
        } catch (\Throwable $e) {}

        return [
            'proposal' => $proposal,
            'group' => $group,
            'activeVersion' => $activeVersion,
            'versions' => $versions,
            'project_plan' => $projectPlan,
            'is_solo' => $isSolo,
        ];
    }

    /**
     * Format proposal specification content for read-only display.
     * Ensures consistent, strictly left-aligned presentation for academic project documents.
     * Removes accidental leading line indentation and normalizes inline/class center-alignments.
     */
    public static function renderSpecContent(?string $content, string $fallback = 'Not provided.'): string
    {
        if ($content === null || trim($content) === '') {
            return '<span class="text-muted fst-italic">' . htmlspecialchars($fallback, ENT_QUOTES, 'UTF-8') . '</span>';
        }

        $raw = trim($content);

        // Check if content contains HTML tags
        if ($raw !== strip_tags($raw)) {
            // Remove <center> tags while keeping inner content
            $cleanHtml = preg_replace('/<center\b[^>]*>(.*?)<\/center>/is', '$1', $raw);
            // Override inline text-align center, right, or justify to left
            $cleanHtml = preg_replace('/text-align\s*:\s*(?:center|right|justify)\s*;?/i', 'text-align: left;', $cleanHtml);
            // Override align="center|right|justify" attributes
            $cleanHtml = preg_replace('/\balign\s*=\s*["\']?(?:center|right|justify)["\']?/i', 'align="left"', $cleanHtml);
            // Replace common center-align class names
            $cleanHtml = preg_replace('/\b(text-center|ql-align-center|align-center)\b/i', 'text-start', $cleanHtml);
            return $cleanHtml;
        }

        // Plain text: normalize line endings and trim any accidental indentation from line starts
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $raw));
        $cleanedLines = [];
        foreach ($lines as $line) {
            // Strip accidental leading spaces/tabs so the line starts at the true left edge
            $cleanedLines[] = ltrim($line, " \t\r\0\x0B");
        }

        $result = implode("\n", $cleanedLines);
        return htmlspecialchars($result, ENT_QUOTES, 'UTF-8');
    }
}

