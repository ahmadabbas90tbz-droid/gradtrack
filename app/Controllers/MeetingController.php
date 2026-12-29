<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\BroadcastService;
use App\Services\ChatService;
use App\Services\ClassService;
use App\Services\MeetingService;
use App\Services\SoloProjectService;
use InvalidArgumentException;
use RuntimeException;

class MeetingController
{
    /**
     * Supervisor Meetings Dashboard (Upcoming, Completed/Past, Cancelled).
     * Route: GET /supervisor/meetings
     */
    public function supervisorIndex(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $tablesReady = MeetingService::tablesExist();
        $multiClassReady = MeetingService::hasMultiClassSupport();
        $canSchedule = MeetingService::canScheduleMeetings($userId);
        $hasActiveClasses = false;
        try {
            $hasActiveClasses = count(ClassService::getSupervisorClasses($userId)) > 0;
        } catch (\Throwable $e) {}

        $grouped = $tablesReady
            ? MeetingService::getSupervisorMeetingsGrouped($userId)
            : ['upcoming' => [], 'completed' => [], 'cancelled' => [], 'all' => []];

        View::render('supervisor/meetings/index', [
            'title' => 'Meetings — Supervisor Portal',
            'user' => $user,
            'tables_ready' => $tablesReady,
            'multi_class_ready' => $multiClassReady,
            'can_schedule' => $canSchedule,
            'has_active_classes' => $hasActiveClasses,
            'meetings' => $grouped,
        ]);
    }

    /**
     * Supervisor Schedule FYP Meeting Form (Create Academic Class design pattern).
     * Route: GET /supervisor/meetings/create
     */
    public function create(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        if (!MeetingService::tablesExist()) {
            Session::flash('warning', 'Meeting database tables are not applied yet. Please apply migrations 040 & 041 before scheduling meetings.');
            Response::redirect('/supervisor/meetings');
            return;
        }

        $hasActiveClasses = false;
        try {
            $hasActiveClasses = count(ClassService::getSupervisorClasses($userId)) > 0;
        } catch (\Throwable $e) {}

        $canSchedule = MeetingService::canScheduleMeetings($userId);
        if ($hasActiveClasses && !$canSchedule) {
            Session::flash('error', 'Only Primary Supervisors and Co-Supervisors granted meeting permission on active classes may schedule meetings.');
            Response::redirect('/supervisor/meetings');
            return;
        }

        $scopeData = $canSchedule
            ? MeetingService::getAuthorizedDepartmentsAndClasses($userId)
            : ['departments' => [], 'classes_by_department' => [], 'all_classes' => []];

        if ($hasActiveClasses && empty($scopeData['departments'])) {
            Session::flash('error', 'Only Primary Supervisors and Co-Supervisors granted meeting permission on active classes may schedule meetings.');
            Response::redirect('/supervisor/meetings');
            return;
        }

        View::render('supervisor/meetings/create', [
            'title' => 'Schedule FYP Meeting — GradTrack',
            'user' => $user,
            'departments' => $scopeData['departments'],
            'classes_by_department' => $scopeData['classes_by_department'],
            'multi_class_ready' => MeetingService::hasMultiClassSupport(),
            'has_active_classes' => $hasActiveClasses,
        ]);
    }

    /**
     * Persist new meeting + auto-publish announcement + notify/email participants.
     * Route: POST /supervisor/meetings
     */
    public function store(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $post = $req->post();
        Session::flash('_old_input', $post);

        $fieldErrors = [];
        try {
            $res = MeetingService::createMeeting($userId, $post, $fieldErrors);
            Session::remove('_old_input');
            Session::remove('_form_errors');
            $pCount = (int)($res['participant_count'] ?? 0);
            Session::flash('success', "Meeting scheduled successfully. Announcement published and {$pCount} unique student" . ($pCount === 1 ? '' : 's') . " notified.");
            Response::redirect('/supervisor/meetings/' . (int)$res['meeting_id']);
        } catch (InvalidArgumentException | RuntimeException $e) {
            if (!empty($fieldErrors)) {
                Session::flash('_form_errors', $fieldErrors);
            }
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/meetings/create');
        } catch (\Throwable $e) {
            Session::flash('error', 'Unexpected error scheduling meeting: ' . $e->getMessage());
            Response::redirect('/supervisor/meetings/create');
        }
    }

    /**
     * Supervisor Meeting Detail + Participant Roster + History + Notes.
     * Route: GET /supervisor/meetings/{id}
     */
    public function supervisorShow(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $meeting = MeetingService::getMeetingDetailForSupervisor((int)$id, (int)$user['id']);
        if (!$meeting) {
            Session::flash('error', 'The requested meeting was not found or you are not authorized to view it.');
            Response::redirect('/supervisor/meetings');
            return;
        }

        View::render('supervisor/meetings/show', [
            'title' => 'Meeting Details — ' . $meeting['title'],
            'user' => $user,
            'meeting' => $meeting,
        ]);
    }

    /**
     * Edit / Reschedule Meeting Form (consistent Department + Multi-Class selection).
     * Route: GET /supervisor/meetings/{id}/edit
     */
    public function edit(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $meeting = MeetingService::getMeetingDetailForSupervisor((int)$id, $userId);
        if (!$meeting || empty($meeting['can_modify'])) {
            Session::flash('error', 'You are not authorized to edit this meeting.');
            Response::redirect('/supervisor/meetings');
            return;
        }
        if (in_array($meeting['status'], ['cancelled', 'completed'], true)) {
            Session::flash('warning', ucfirst($meeting['status']) . ' meetings cannot be rescheduled.');
            Response::redirect('/supervisor/meetings/' . (int)$meeting['id']);
            return;
        }

        $scopeData = MeetingService::getAuthorizedDepartmentsAndClasses($userId);
        $selectedDeptId = (int)($meeting['department_id'] ?? 0);
        $selectedClassIds = array_map(fn($c) => (int)$c['id'], $meeting['classes'] ?? []);
        if (empty($selectedClassIds) && !empty($meeting['class_id'])) {
            $selectedClassIds = [(int)$meeting['class_id']];
        }

        View::render('supervisor/meetings/edit', [
            'title' => 'Edit / Reschedule FYP Meeting — ' . $meeting['title'],
            'user' => $user,
            'meeting' => $meeting,
            'departments' => $scopeData['departments'],
            'classes_by_department' => $scopeData['classes_by_department'],
            'selected_department_id' => $selectedDeptId,
            'selected_class_ids' => $selectedClassIds,
            'multi_class_ready' => MeetingService::hasMultiClassSupport(),
        ]);
    }

    /**
     * Save edits / reschedule meeting.
     * Route: POST /supervisor/meetings/{id}
     */
    public function update(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $meetingId = (int)$id;
        $post = $req->post();
        Session::flash('_old_input', $post);

        $fieldErrors = [];
        try {
            $res = MeetingService::updateMeeting($meetingId, (int)$user['id'], $post, $fieldErrors);
            Session::remove('_old_input');
            Session::remove('_form_errors');
            $msg = !empty($res['rescheduled'])
                ? 'Meeting rescheduled successfully. Announcement updated and affected participants notified.'
                : 'Meeting details updated successfully.';
            Session::flash('success', $msg);
            Response::redirect('/supervisor/meetings/' . $meetingId);
        } catch (InvalidArgumentException | RuntimeException $e) {
            if (!empty($fieldErrors)) {
                Session::flash('_form_errors', $fieldErrors);
            }
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/meetings/' . $meetingId . '/edit');
        } catch (\Throwable $e) {
            Session::flash('error', 'Unexpected error updating meeting: ' . $e->getMessage());
            Response::redirect('/supervisor/meetings/' . $meetingId . '/edit');
        }
    }

    /**
     * Cancel a meeting while keeping record and history intact.
     * Route: POST /supervisor/meetings/{id}/cancel
     */
    public function cancel(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $meetingId = (int)$id;
        $reason = trim((string)($req->post('cancellation_reason') ?? ''));

        try {
            MeetingService::cancelMeeting($meetingId, (int)$user['id'], $reason);
            Session::flash('success', 'Meeting cancelled. The linked announcement was updated and all participants have been notified.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/supervisor/meetings/' . $meetingId);
    }

    /**
     * Mark a meeting completed.
     * Route: POST /supervisor/meetings/{id}/complete
     */
    public function complete(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $meetingId = (int)$id;
        try {
            MeetingService::completeMeeting($meetingId, (int)$user['id']);
            Session::flash('success', 'Meeting marked as completed.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/supervisor/meetings/' . $meetingId);
    }

    /**
     * Save follow-up notes & private supervisor-only notes.
     * Route: POST /supervisor/meetings/{id}/notes
     */
    public function saveNotes(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::redirect('/login');
            return;
        }

        $meetingId = (int)$id;
        try {
            MeetingService::saveMeetingNotes($meetingId, (int)$user['id'], $req->post());
            Session::flash('success', 'Meeting notes saved cleanly.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/supervisor/meetings/' . $meetingId);
    }

    /**
     * AJAX endpoint returning authorized classes for a department and deduplicated recipient summary for selected classes.
     * Route: GET /api/supervisor/meetings/targets
     */
    public function apiTargets(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::json(['success' => false, 'error' => 'Unauthorized'], 401);
            return;
        }

        $userId = (int)$user['id'];
        $departmentId = (int)$req->query('department_id', 0);
        $rawClassIds = $req->query('class_ids', '');
        $classIds = MeetingService::extractSubmittedClassIds([
            'class_ids' => $rawClassIds,
            'class_id' => $req->query('class_id', 0),
        ]);

        // If department_id omitted but class_id supplied (backwards compatible)
        if ($departmentId <= 0 && count($classIds) === 1) {
            $departmentId = (int)\App\Core\Database::fetchColumn("SELECT `department_id` FROM `fyp_classes` WHERE `id` = ?", [$classIds[0]]);
        }

        $scopeData = MeetingService::getAuthorizedDepartmentsAndClasses($userId);
        $deptClasses = $departmentId > 0 ? ($scopeData['classes_by_department'][$departmentId] ?? []) : [];

        if ($departmentId <= 0) {
            Response::json([
                'success' => true,
                'classes' => [],
                'summary' => [
                    'selected_classes_count' => 0,
                    'group_leaders_count' => 0,
                    'group_members_count' => 0,
                    'solo_students_count' => 0,
                    'total_unique_students' => 0,
                ],
                'total_students' => 0,
            ]);
            return;
        }

        if (empty($classIds)) {
            Response::json([
                'success' => true,
                'classes' => $deptClasses,
                'summary' => [
                    'selected_classes_count' => 0,
                    'group_leaders_count' => 0,
                    'group_members_count' => 0,
                    'solo_students_count' => 0,
                    'total_unique_students' => 0,
                ],
                'total_students' => 0,
            ]);
            return;
        }

        try {
            $breakdown = MeetingService::getParticipantBreakdownForClasses($userId, $departmentId, $classIds);
            Response::json([
                'success' => true,
                'classes' => $deptClasses,
                'summary' => $breakdown['summary'],
                'total_students' => $breakdown['summary']['total_unique_students'],
                'students' => $breakdown['recipients'],
            ]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 403);
        }
    }

    /**
     * Student Meetings Dashboard (Upcoming, Completed, Cancelled).
     * Accessible to ALL targeted students: Group Leaders, ordinary Group Members, and Solo Students.
     * Route: GET /student/meetings
     */
    public function studentIndex(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isStudent()) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $roleInfo = $this->resolveStudentCommContext($userId);

        $tablesReady = MeetingService::tablesExist();
        $grouped = $tablesReady
            ? MeetingService::getStudentMeetingsGrouped($userId)
            : ['upcoming' => [], 'completed' => [], 'cancelled' => [], 'all' => []];

        View::render('student/meetings/index', array_merge($roleInfo, [
            'title' => 'FYP Meetings — GradTrack',
            'user' => $user,
            'tables_ready' => $tablesReady,
            'meetings' => $grouped,
        ]));
    }

    /**
     * Student Meeting Detail Page (strict participant authorization; never exposes private supervisor notes).
     * Route: GET /student/meetings/{id}
     */
    public function studentShow(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isStudent()) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $meeting = MeetingService::getMeetingDetailForStudent((int)$id, $userId);
        if (!$meeting) {
            Session::flash('error', 'The requested meeting was not found or is not assigned to your group/project.');
            Response::redirect('/student/meetings');
            return;
        }

        $roleInfo = $this->resolveStudentCommContext($userId);

        View::render('student/meetings/show', array_merge($roleInfo, [
            'title' => 'Meeting Details — ' . $meeting['title'],
            'user' => $user,
            'meeting' => $meeting,
        ]));
    }

    /**
     * Compute student communication tab context preserving strict private supervisor chat limits.
     */
    private function resolveStudentCommContext(int $userId): array
    {
        $stGroup = ChatService::resolveStudentGroup($userId);
        $isSolo = false;
        $isLeader = false;
        $groupMemberCount = 0;

        if ($stGroup) {
            $groupId = (int)($stGroup['id'] ?? ($stGroup['group_id'] ?? 0));
            $groupMemberCount = (int)\App\Core\Database::fetchColumn(
                "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $isSolo = !empty($stGroup['is_solo']) || ($groupMemberCount === 1);
            $isLeader = !$isSolo && !empty($stGroup['is_leader']);
        } else {
            $isSolo = SoloProjectService::isSoloStudent($userId);
        }

        $canContactSupervisor = ($isLeader || $isSolo);
        $unreadCounts = ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];
        $unreadBroadcasts = 0;
        try {
            $unreadCounts = ChatService::getUserUnreadCounts($userId, 'student');
            if (!$canContactSupervisor) {
                $unreadCounts['supervisor_messages'] = 0;
            }
            if ($isSolo) {
                $unreadCounts['group_chat'] = 0;
            }
            $unreadBroadcasts = BroadcastService::getStudentUnreadBroadcastsCount($userId);
        } catch (\Throwable $e) {}

        return [
            'is_solo' => $isSolo,
            'is_leader' => $isLeader,
            'isSolo' => $isSolo,
            'isLeader' => $isLeader,
            'can_contact_supervisor' => $canContactSupervisor,
            'unreadCounts' => $unreadCounts,
            'unreadBroadcasts' => $unreadBroadcasts,
            'groupMemberCount' => $groupMemberCount,
        ];
    }
}
