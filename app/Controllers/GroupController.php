<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ClassService;
use App\Services\EnrollmentService;
use App\Services\GroupService;
use App\Services\GroupNameService;
use App\Services\PlanningService;

class GroupController
{
    /**
     * Enforce supervisor role and active account status.
     */
    private function requireSupervisor(): void
    {
        if (!Auth::check() || Auth::role() !== 'supervisor' || Auth::user()['status'] !== 'active') {
            Session::flash('error', 'Access restricted to approved supervisors only.');
            Response::redirect('/login');
        }
    }

    /**
     * Show Group Creation Wizard for a specific class.
     */
    public function create(Request $req, string $classId): void
    {
        $this->requireSupervisor();
        $classIdInt = (int)$classId;
        $supervisorId = Auth::id();

        $class = ClassService::getClassDetail($classIdInt, $supervisorId);
        if (!$class) {
            Session::flash('error', 'Class not found or access denied.');
            Response::redirect('/supervisor/classes');
        }

        if ($class['status'] !== 'active') {
            Session::flash('error', 'Cannot create groups in an archived class.');
            Response::redirect("/supervisor/classes/{$classIdInt}");
        }

        // Fetch enrolled students with skills and check active group status
        $students = EnrollmentService::getClassEnrolledStudents($classIdInt);

        View::render('supervisor/groups/create', [
            'class' => $class,
            'students' => $students,
            'user' => Auth::user(),
            'old' => Session::flash('_old_input') ?? [],
            'errors' => Session::flash('_errors') ?? [],
        ]);
    }

    /**
     * Store newly created FYP group.
     */
    public function store(Request $req, string $classId): void
    {
        $this->requireSupervisor();
        $classIdInt = (int)$classId;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/classes/{$classIdInt}/groups/create");
        }

        $data = [
            'name' => trim($req->input('name', '')),
            'student_ids' => $req->input('student_ids', []),
            'leader_student_id' => (int)$req->input('leader_student_id', 0),
        ];

        $result = GroupService::createGroup($classIdInt, $supervisorId, $data);

        if (!$result['success']) {
            Session::flash('error', $result['errors']['student_ids'] ?? $result['errors']['leader_student_id'] ?? $result['errors']['name'] ?? $result['errors']['general'] ?? 'Failed to create group. Please check form errors.');
            Session::flashOldInput($req->all());
            Session::flashErrors($result['errors'] ?? []);
            Response::redirect("/supervisor/classes/{$classIdInt}/groups/create");
            return;
        }

        Session::flash('success', $result['message']);
        Response::redirect("/supervisor/groups/{$result['group_id']}");
    }

    /**
     * Dedicated Group Dashboard.
     */
    public function show(Request $req, string $id): void
    {
        if (!Auth::check()) {
            Response::redirect('/login');
        }

        $groupId = (int)$id;
        $userId = Auth::id();
        $role = Auth::role();

        $group = GroupService::getGroupDetail($groupId, $userId, $role);
        if (!$group) {
            Session::flash('error', 'FYP Group not found or access denied.');
            if ($role === 'supervisor') {
                Response::redirect('/supervisor/classes');
            } elseif ($role === 'admin') {
                Response::redirect('/admin/classes');
            } else {
                Response::redirect('/dashboard');
            }
        }

        $members = GroupService::getGroupMembers($groupId);
        $historicalMembers = GroupService::getGroupHistoricalMembers($groupId);

        // Fetch enrolled students of this class if supervisor wants to request adding a student
        $classStudents = [];
        if ($role === 'supervisor') {
            $classStudents = EnrollmentService::getClassEnrolledStudents((int)$group['class_id']);
        }

        // Fetch active plan if present
        $activePlan = null;
        if ($role === 'supervisor') {
            $planDetails = PlanningService::getGroupPlan($groupId);
            if ($planDetails && !empty($planDetails['plan'])) {
                $activePlan = $planDetails['plan'];
            }
        }

        // Fetch rename history and pending rename request
        $renameHistory = GroupNameService::getGroupRenameHistory($groupId);
        $pendingRenameRequest = GroupNameService::getPendingRenameRequest($groupId);
        $canManageMembers = ($role === 'supervisor')
            ? GroupService::canSupervisorManageGroupMembers($group, $userId)
            : false;

        View::render('supervisor/groups/show', [
            'group' => $group,
            'members' => $members,
            'historicalMembers' => $historicalMembers,
            'classStudents' => $classStudents,
            'activePlan' => $activePlan,
            'renameHistory' => $renameHistory,
            'pendingRenameRequest' => $pendingRenameRequest,
            'canManageMembers' => $canManageMembers,
            'user' => Auth::user(),
        ]);
    }

    /**
     * Disabled for Supervisors: Group change requests must be initiated by the Group Leader.
     */
    public function requestMemberChange(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $groupId = (int)$id;
        Session::flash('error', 'Group membership change requests must be initiated by the Group Leader. Supervisors can add, remove, or update group members directly on this page.');
        Response::redirect("/supervisor/groups/{$groupId}");
    }

    /**
     * Supervisor directly adds one or more enrolled students to an FYP group.
     * Route: POST /supervisor/groups/{id}/members/add
     */
    public function directAddMember(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $groupId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/groups/{$groupId}");
            return;
        }

        $rawIds = $req->input('student_ids', []);
        if (!is_array($rawIds)) {
            $rawIds = !empty($rawIds) ? [$rawIds] : [];
        }
        $singleId = (int)$req->input('student_id', $req->input('target_student_id', 0));
        if ($singleId > 0) {
            $rawIds[] = $singleId;
        }
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0)));
        $reason = trim((string)$req->input('reason', ''));

        $result = GroupService::supervisorDirectAddMembers($groupId, $supervisorId, $studentIds, $reason);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/supervisor/groups/{$groupId}");
    }

    /**
     * Supervisor directly removes an active member from an FYP group.
     * Route: POST /supervisor/groups/{id}/members/remove
     */
    public function directRemoveMember(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $groupId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/groups/{$groupId}");
            return;
        }

        $studentId = (int)$req->input('student_id', $req->input('target_student_id', 0));
        $reason = trim((string)$req->input('reason', ''));

        $result = GroupService::supervisorDirectRemoveMember($groupId, $supervisorId, $studentId, $reason);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/supervisor/groups/{$groupId}");
    }

    /**
     * Supervisor directly designates a new Group Leader for a multi-member FYP group.
     * Route: POST /supervisor/groups/{id}/leader
     */
    public function directChangeLeader(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $groupId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/groups/{$groupId}");
            return;
        }

        $newLeaderId = (int)$req->input('new_leader_id', $req->input('student_id', 0));
        $reason = trim((string)$req->input('reason', ''));

        $result = GroupService::supervisorDirectChangeLeader($groupId, $supervisorId, $newLeaderId, $reason);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/supervisor/groups/{$groupId}");
    }

    /**
     * Supervisor views group membership change requests for their authorized groups.
     */
    public function supervisorGroupChanges(Request $req): void
    {
        $this->requireSupervisor();
        $supervisorId = Auth::id();
        $status = $req->query('status', 'pending');
        $tab = $req->query('tab', 'membership');

        $requests = GroupService::getSupervisorGroupChanges($supervisorId, $status);
        $pendingCount = GroupService::getSupervisorPendingGroupChangesCount($supervisorId);

        $renameRequests = GroupNameService::getSupervisorRenameRequests($supervisorId, $status);
        $pendingRenameCount = GroupNameService::getSupervisorPendingRenameCount($supervisorId);

        View::render('supervisor/group_changes', [
            'requests' => $requests,
            'currentStatus' => $status,
            'pendingCount' => $pendingCount,
            'renameRequests' => $renameRequests,
            'pendingRenameCount' => $pendingRenameCount,
            'activeTab' => $tab,
            'user' => Auth::user(),
            'title' => 'Group Change & Rename Requests',
        ]);
    }

    /**
     * Supervisor reviews (approves or rejects) a group member change request.
     */
    public function reviewGroupChange(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $requestId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect($req->input('redirect', '/supervisor/group-changes'));
        }

        $decision = $req->input('decision', '');
        $reviewerNotes = trim($req->input('admin_notes', $req->input('reviewer_notes', '')));
        $targetStudentId = (int)$req->input('target_student_id', 0);

        $result = GroupService::supervisorReviewMemberChange($requestId, $supervisorId, $decision, $reviewerNotes, $targetStudentId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        $redirect = $req->input('redirect', $req->query('redirect', '/supervisor/group-changes'));
        Response::redirect($redirect);
    }

    /**
     * Group Leader requests a membership change in their FYP group.
     * Route: POST /student/group/request-change
     */
    public function studentRequestMemberChange(Request $req): void
    {
        if (!Auth::check() || Auth::role() !== 'student') {
            Session::flash('error', 'Access restricted to active students only.');
            Response::redirect('/login');
        }

        $userId = (int)Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token. Please try again.');
            Response::redirect('/student/dashboard');
        }

        // Verify that the student is the designated Group Leader of an active group
        $membership = Database::fetchOne(
            "SELECT gm.`group_id`, fg.`title` AS `group_name`, fg.`group_code`, fg.`supervisor_id`,
                    fg.`class_id`, fc.`primary_supervisor_id`, fg.`leader_student_id`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             LEFT JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1 AND fg.`leader_student_id` = ?",
            [$userId, $userId]
        );

        if (!$membership) {
            Session::flash('error', 'Only the designated Group Leader or Solo Project Owner can submit a group change request.');
            Response::redirect('/student/dashboard');
        }

        $groupId = (int)$membership['group_id'];

        // Collect all authorized supervisors for this group/class
        $targetSupervisorIds = [];
        if (!empty($membership['supervisor_id'])) {
            $targetSupervisorIds[] = (int)$membership['supervisor_id'];
        }
        if (!empty($membership['primary_supervisor_id'])) {
            $targetSupervisorIds[] = (int)$membership['primary_supervisor_id'];
        }
        if (!empty($membership['class_id'])) {
            $csList = Database::fetchAll(
                "SELECT `supervisor_id` FROM `class_supervisors` WHERE `class_id` = ? AND `status` = 'active'",
                [(int)$membership['class_id']]
            );
            foreach ($csList as $cs) {
                if (!empty($cs['supervisor_id'])) {
                    $targetSupervisorIds[] = (int)$cs['supervisor_id'];
                }
            }
        }
        $targetSupervisorIds = array_unique(array_filter($targetSupervisorIds));

        $requestType = trim((string)$req->input('request_type', ''));
        $targetStudentId = (int)$req->input('target_student_id', 0);
        if ($targetStudentId <= 0 && $requestType === 'add_member') {
            $targetStudentId = (int)$req->input('add_target_student_id', 0);
        }
        if ($targetStudentId <= 0 && $requestType === 'remove_member') {
            $targetStudentId = (int)$req->input('remove_target_student_id', 0);
        }
        $candidateInfo = trim((string)$req->input('candidate_info', ''));
        $reason = trim((string)$req->input('reason', ''));

        if ($requestType === 'exchange_member') {
            $outgoingId = (int)$req->input('exchange_outgoing_id', 0);
            if ($outgoingId > 0) {
                $targetStudentId = $outgoingId;
            }
            $incomingId = (int)$req->input('exchange_incoming_id', 0);
            $incomingInfo = trim((string)$req->input('exchange_incoming_info', ''));
            if ($incomingId > 0) {
                $incStu = Database::fetchOne(
                    "SELECT u.`name`, sp.`roll_no`
                     FROM `users` u
                     LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
                     WHERE u.`id` = ?",
                    [$incomingId]
                );
                if ($incStu) {
                    $candidateInfo = $incStu['name'] . (!empty($incStu['roll_no']) ? ' (' . $incStu['roll_no'] . ')' : '');
                }
            } elseif (!empty($incomingInfo)) {
                $candidateInfo = $incomingInfo;
            }
        }

        // Validate allowed request types
        $allowedTypes = ['add_member', 'remove_member', 'exchange_member', 'other'];
        if (!in_array($requestType, $allowedTypes, true)) {
            Session::flash('error', 'Please select a valid group change option.');
            Response::redirect('/student/dashboard');
        }

        // Rule: When selecting 'other', reason is COMPULSORY. For first 3 options, reason is OPTIONAL.
        if ($requestType === 'other') {
            if (empty($reason)) {
                Session::flash('error', 'When selecting "Other", writing an explanation reason is compulsory.');
                Response::redirect('/student/dashboard');
            }
        }

        $typeLabel = match($requestType) {
            'add_member' => 'Add Member',
            'remove_member' => 'Remove Member',
            'exchange_member' => 'Exchange Member',
            'other' => 'Other Change',
            default => 'Group Change'
        };

        // For add_member, if targetStudentId was not selected from dropdown, attempt resolving candidate by roll number or email
        if ($requestType === 'add_member' && $targetStudentId <= 0 && !empty($candidateInfo)) {
            $candUser = Database::fetchOne(
                "SELECT u.`id`, u.`name`, sp.`roll_no` 
                 FROM `users` u 
                 LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id` 
                 WHERE u.`role` = 'student' 
                   AND (sp.`roll_no` = ? OR u.`email` = ? OR u.`username` = ? OR LOWER(u.`name`) = LOWER(?)) 
                 LIMIT 1",
                [$candidateInfo, $candidateInfo, $candidateInfo, $candidateInfo]
            );
            if ($candUser) {
                $targetStudentId = (int)$candUser['id'];
            }
        }

        // Resolve target student name/roll number if available
        $targetStudentInfo = '';
        if ($targetStudentId > 0) {
            $ts = Database::fetchOne(
                "SELECT u.`name`, sp.`roll_no` 
                 FROM `users` u 
                 LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id` 
                 WHERE u.`id` = ?",
                [$targetStudentId]
            );
            if ($ts) {
                $targetStudentInfo = $ts['name'] . (!empty($ts['roll_no']) ? ' (' . $ts['roll_no'] . ')' : '');
            }
        }

        // Build formatted details string
        if ($requestType === 'exchange_member') {
            $fullReason = "[Exchange Member: Release {$targetStudentInfo} &rarr; Replace with: {$candidateInfo}]" . (!empty($reason) ? " Reason: {$reason}" : "");
        } elseif ($requestType === 'add_member') {
            $candDisplay = !empty($targetStudentInfo) ? $targetStudentInfo : $candidateInfo;
            $fullReason = "[Add Member: Candidate {$candDisplay}]" . (!empty($reason) ? " Reason: {$reason}" : "");
        } elseif ($requestType === 'remove_member') {
            $fullReason = "[Remove Member: {$targetStudentInfo}]" . (!empty($reason) ? " Reason: {$reason}" : "");
        } else {
            $fullReason = $reason;
        }

        // Target student id (foreign key references users.id)
        $dbStudentId = ($targetStudentId > 0) ? $targetStudentId : null;

        Database::beginTransaction();

        try {
            try {
                Database::execute(
                    "INSERT INTO `group_member_change_requests` (`group_id`, `requested_by`, `request_type`, `student_id`, `reason`, `status`)
                     VALUES (?, ?, ?, ?, ?, 'pending')",
                    [$groupId, $userId, $requestType, $dbStudentId, $fullReason]
                );
            } catch (\Throwable $colErr) {
                // If migration 023 was not yet executed or student_id cannot be null or request_type is enum:
                // Attempt auto-migration of the table first
                try {
                    Database::execute("ALTER TABLE `group_member_change_requests` 
                        MODIFY COLUMN `request_type` VARCHAR(50) NOT NULL,
                        MODIFY COLUMN `student_id` BIGINT UNSIGNED NULL DEFAULT NULL,
                        MODIFY COLUMN `reason` TEXT NULL");
                    Database::execute(
                        "INSERT INTO `group_member_change_requests` (`group_id`, `requested_by`, `request_type`, `student_id`, `reason`, `status`)
                         VALUES (?, ?, ?, ?, ?, 'pending')",
                        [$groupId, $userId, $requestType, $dbStudentId, $fullReason]
                    );
                } catch (\Throwable $alterErr) {
                    // Fallback for strict database environments: map to allowed legacy enum and requester id
                    $legacyType = in_array($requestType, ['add_member', 'remove_member'], true) ? $requestType : 'add_member';
                    $safeStudentId = ($targetStudentId > 0 ? $targetStudentId : $userId);
                    Database::execute(
                        "INSERT INTO `group_member_change_requests` (`group_id`, `requested_by`, `request_type`, `student_id`, `reason`, `status`)
                         VALUES (?, ?, ?, ?, ?, 'pending')",
                        [$groupId, $userId, $legacyType, $safeStudentId, $fullReason]
                    );
                }
            }
            $requestId = (int)Database::lastInsertId();

            // Notify all relevant Supervisors (in-app & email)
            foreach ($targetSupervisorIds as $sId) {
                try {
                    Database::execute(
                        "INSERT INTO `notifications` (`user_id`, `type`, `title`, `body`)
                         VALUES (?, 'group_change_requested', 'Group Change Request Received', ?)",
                        [
                            $sId,
                            "Group Leader of '{$membership['group_name']}' ({$membership['group_code']}) submitted a '{$typeLabel}' request for your review."
                        ]
                    );
                } catch (\Throwable $notifErr) {
                    \App\Core\Logger::error("[Group Change In-App Notif Warning] " . $notifErr->getMessage());
                }

                // Enqueue email notification to Supervisor (safely isolated)
                try {
                    $supervisor = Database::fetchOne("SELECT `name`, `email` FROM `users` WHERE `id` = ?", [$sId]);
                    if ($supervisor && !empty($supervisor['email'])) {
                        $appUrl = rtrim(\App\Core\Config::get('app.url', ''), '/');
                        if (empty($appUrl)) {
                            $appUrl = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'gradtrack.alc.onl') . '/public';
                        }
                        $reviewLink = "{$appUrl}/supervisor/group-changes?status=pending";
                        $studentUser = Auth::user();

                        $subject = "GradTrack — New Group Change Request from {$membership['group_name']}";
                        $bodyHtml = "
                            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 8px;'>
                                <h2 style='color: #d97706; margin-bottom: 15px;'>Group Change Request</h2>
                                <p>Hello <strong>" . htmlspecialchars($supervisor['name'] ?? 'Supervisor', ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                                <p>Group Leader <strong>" . htmlspecialchars($studentUser['name'] ?? 'Student', ENT_QUOTES, 'UTF-8') . "</strong> of FYP Group <strong>" . htmlspecialchars($membership['group_name'], ENT_QUOTES, 'UTF-8') . "</strong> has submitted a formal group change request:</p>
                                <div style='background-color: #f8fafc; border-left: 4px solid #d97706; padding: 12px 16px; margin: 15px 0;'>
                                    <p style='margin: 0;'><strong>Request Action:</strong> " . htmlspecialchars($typeLabel, ENT_QUOTES, 'UTF-8') . "</p>
                                    <p style='margin: 5px 0 0;'><strong>Details / Reason:</strong> " . nl2br(htmlspecialchars($fullReason, ENT_QUOTES, 'UTF-8')) . "</p>
                                </div>
                                <p style='text-align: center; margin: 25px 0;'>
                                    <a href='" . htmlspecialchars($reviewLink, ENT_QUOTES, 'UTF-8') . "' style='background-color: #d97706; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;'>Review in Group Changes Queue</a>
                                </p>
                                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                                <p style='font-size: 0.8em; color: #94a3b8;'>GradTrack FYP System · Official University Academic Portal</p>
                            </div>
                        ";
                        $bodyPlain = "Hello " . ($supervisor['name'] ?? 'Supervisor') . ",\n\nGroup Leader " . ($studentUser['name'] ?? 'Student') . " submitted a '{$typeLabel}' request for {$membership['group_name']}.\nDetails: {$fullReason}\n\nReview at: {$reviewLink}";

                        $dedupKey = "group-change-req-{$requestId}-sup-{$sId}-" . time();
                        \App\Services\EmailQueueService::enqueue(
                            'group_change_requested',
                            $sId,
                            $supervisor['email'],
                            $subject,
                            $bodyHtml,
                            $bodyPlain,
                            $dedupKey
                        );
                    }
                } catch (\Throwable $emailErr) {
                    \App\Core\Logger::error("[Group Change Email Enqueue Warning] " . $emailErr->getMessage());
                }
            }

            // Audit Log (safely isolated)
            try {
                Database::execute(
                    "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
                     VALUES (?, 'LEADER_GROUP_CHANGE_REQUESTED', 'group_member_change_requests', ?, ?, ?)",
                    [
                        $userId,
                        $requestId,
                        json_encode([
                            'group_id' => $groupId,
                            'request_type' => $requestType,
                            'target_student_id' => $dbStudentId,
                            'reason' => $fullReason
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                    ]
                );
            } catch (\Throwable $auditErr) {
                \App\Core\Logger::error("[Group Change Audit Log Warning] " . $auditErr->getMessage());
            }

            Database::commit();

            Session::flash('success', "Your {$typeLabel} request has been successfully submitted to your Supervisor.");

        } catch (\Throwable $e) {
            if (Database::getConnection()->inTransaction()) {
                Database::rollBack();
            }
            \App\Core\Logger::error("[GradTrack Group Change Request Error] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
            Session::flash('error', 'Failed to submit group change request. Please try again.');
        }

        Response::redirect('/student/dashboard');
    }

    /**
     * Group Leader requests to rename their FYP Group.
     * Route: POST /student/group/rename-request
     */
    public function studentRequestRename(Request $req): void
    {
        if (!Auth::check() || Auth::role() !== 'student') {
            if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
                Response::json(['success' => false, 'message' => 'Access restricted to active students only.'], 403);
                return;
            }
            Session::flash('error', 'Access restricted to active students only.');
            Response::redirect('/login');
        }

        $studentId = (int)Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
                Response::json(['success' => false, 'message' => 'Invalid security token. Please refresh.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token. Please try again.');
            Response::redirect('/student/dashboard');
        }

        $groupId = (int)$req->input('group_id', 0);
        if ($groupId <= 0) {
            // Find active group where student is leader
            $membership = Database::fetchOne(
                "SELECT gm.`group_id` 
                 FROM `group_members` gm 
                 JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id` 
                 WHERE gm.`student_id` = ? AND gm.`is_active` = 1 AND fg.`leader_student_id` = ?",
                [$studentId, $studentId]
            );
            if ($membership) {
                $groupId = (int)$membership['group_id'];
            }
        }

        if ($groupId <= 0) {
            if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
                Response::json(['success' => false, 'message' => 'No active FYP group found where you are designated as Group Leader or Solo Project Owner.'], 400);
                return;
            }
            Session::flash('error', 'No active FYP group found where you are designated as Group Leader or Solo Project Owner.');
            Response::redirect('/student/dashboard');
        }

        $newName = trim((string)$req->input('new_name', ''));
        $reason = trim((string)$req->input('reason', ''));

        $result = GroupNameService::requestRename($groupId, $studentId, $newName, $reason);

        if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 400);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/student/dashboard');
    }

    /**
     * Supervisor reviews (approves or rejects) a group rename request.
     * Route: POST /supervisor/group-rename-requests/{id}/review
     */
    public function supervisorReviewRename(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $requestId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
                Response::json(['success' => false, 'message' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect($req->input('redirect', '/supervisor/group-changes?tab=rename'));
        }

        $decision = trim((string)$req->input('decision', ''));
        $feedback = trim((string)$req->input('feedback', $req->input('reviewer_feedback', $req->input('rejection_reason', ''))));

        $result = GroupNameService::reviewRenameRequest($requestId, $supervisorId, $decision, $feedback);

        if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 400);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        $redirect = $req->input('redirect', '/supervisor/group-changes?tab=rename');
        Response::redirect($redirect);
    }

    /**
     * Primary Supervisor directly renames an active FYP Group.
     * Route: POST /supervisor/groups/{id}/rename
     */
    public function supervisorDirectRename(Request $req, string $id): void
    {
        $this->requireSupervisor();
        $groupId = (int)$id;
        $supervisorId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
                Response::json(['success' => false, 'message' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/groups/{$groupId}");
        }

        $newName = trim((string)$req->input('new_name', ''));
        $reason = trim((string)$req->input('reason', ''));

        $result = GroupNameService::supervisorDirectRename($groupId, $supervisorId, $newName, $reason);

        if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 400);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/supervisor/groups/{$groupId}");
    }

    /**
     * Admin directly renames an FYP Group (active or completed).
     * Route: POST /admin/groups/{id}/rename
     */
    public function adminDirectRename(Request $req, string $id): void
    {
        if (!Auth::check() || Auth::role() !== 'admin') {
            if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
                Response::json(['success' => false, 'message' => 'Restricted to administrators only.'], 403);
                return;
            }
            Session::flash('error', 'Restricted to administrators only.');
            Response::redirect('/login');
        }

        $groupId = (int)$id;
        $adminId = Auth::id();

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
                Response::json(['success' => false, 'message' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect("/supervisor/groups/{$groupId}");
        }

        $newName = trim((string)$req->input('new_name', ''));
        $reason = trim((string)$req->input('reason', ''));

        $result = GroupNameService::adminDirectRename($groupId, $adminId, $newName, $reason);

        if ($req->isJson() || $req->header('Accept') === 'application/json' || $req->header('X-Requested-With') === 'XMLHttpRequest') {
            Response::json($result, $result['success'] ? 200 : 400);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect("/supervisor/groups/{$groupId}");
    }

    /**
     * Get JSON rename history for an FYP Group.
     * Route: GET /api/groups/{id}/rename-history
     */
    public function groupRenameHistory(Request $req, string $id): void
    {
        if (!Auth::check()) {
            Response::json(['success' => false, 'message' => 'Unauthorized'], 401);
            return;
        }

        $groupId = (int)$id;
        $userId = Auth::id();
        $role = Auth::role();

        $group = GroupService::getGroupDetail($groupId, $userId, $role);
        if (!$group) {
            Response::json(['success' => false, 'message' => 'Group not found or access denied.'], 403);
            return;
        }

        $history = GroupNameService::getGroupRenameHistory($groupId);
        Response::json([
            'success' => true,
            'group_id' => $groupId,
            'current_name' => $group['title'],
            'history' => $history
        ]);
    }

    /**
     * Delete only the student group.
     * All students remain registered and are released for new group / solo assignments.
     */
    public function deleteGroup(Request $req, string $id): void
    {
        if (!Auth::check()) {
            if ($req->isJson() || $req->isAjax()) {
                Response::json(['success' => false, 'message' => 'Unauthorized'], 401);
                return;
            }
            Response::redirect('/login');
        }

        $groupId = (int)$id;
        $userId = Auth::id();
        $role = Auth::role();
        $confirmation = $req->input('confirmation', '');

        $result = GroupService::deleteGroup($groupId, $userId, $role, $confirmation);

        if ($req->isJson() || $req->isAjax() || str_contains($req->header('Accept') ?? '', 'application/json')) {
            Response::json($result, $result['success'] ? 200 : 422);
            return;
        }

        if ($result['success']) {
            Session::flash('success', $result['message']);
            $redirectUrl = !empty($result['class_id']) ? "/supervisor/classes/{$result['class_id']}" : '/supervisor/classes';
            Response::redirect($redirectUrl);
        } else {
            Session::flash('error', $result['message']);
            Response::redirect("/supervisor/groups/{$groupId}");
        }
    }
}