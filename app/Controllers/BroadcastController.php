<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\BroadcastService;
use App\Services\ChatService;
use App\Services\SoloProjectService;
use InvalidArgumentException;
use RuntimeException;

class BroadcastController
{
    /**
     * Supervisor Broadcasts Management Dashboard.
     * Route: GET /supervisor/broadcasts
     */
    public function index(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $isPrimary = BroadcastService::isPrimarySupervisor($userId);
        $broadcasts = $isPrimary ? BroadcastService::getSupervisorBroadcasts($userId) : [];

        View::render('supervisor/broadcasts/index', [
            'title' => 'Supervisor Broadcasts & Announcements',
            'user' => $user,
            'is_primary_supervisor' => $isPrimary,
            'broadcasts' => $broadcasts,
        ]);
    }

    /**
     * Compose New Broadcast Page.
     * Route: GET /supervisor/broadcasts/create
     */
    public function create(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $isAuthorized = BroadcastService::isPrimarySupervisor($userId);
        if (!$isAuthorized) {
            Session::flash('error', 'Only active Primary Supervisors and authorized Co-Supervisors can create and send announcements.');
            Response::redirect('/supervisor/broadcasts');
            return;
        }

        $classes = BroadcastService::getEligibleClassesForSupervisor($userId);
        if (empty($classes)) {
            Session::flash('warning', 'You do not have any active supervised classes available for announcements.');
            Response::redirect('/supervisor/broadcasts');
            return;
        }

        $initialTargets = BroadcastService::getEligibleTargetsForScope($userId);
        $initialRecipients = BroadcastService::getEligibleRecipients($userId, 'all_classes');

        View::render('supervisor/broadcasts/create', [
            'title' => 'Compose Supervisor Announcement',
            'user' => $user,
            'classes' => $classes,
            'initial_targets' => $initialTargets,
            'initial_leaders' => $initialRecipients,
        ]);
    }

    /**
     * Dispatch Broadcast.
     * Route: POST /supervisor/broadcasts
     */
    public function store(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        if (!BroadcastService::isPrimarySupervisor($userId)) {
            Session::flash('error', 'Unauthorized. Only active Primary Supervisors and authorized Co-Supervisors can send announcements.');
            Response::redirect('/supervisor/broadcasts');
            return;
        }

        $post = $req->post();
        $subject = trim((string)($post['subject'] ?? ''));
        $message = trim((string)($post['message'] ?? ''));
        $scopeType = (string)($post['scope_type'] ?? 'specific_class');
        $classId = isset($post['class_id']) && (int)$post['class_id'] > 0 ? (int)$post['class_id'] : null;
        $targetGroupIds = isset($post['target_group_ids']) && is_array($post['target_group_ids']) ? $post['target_group_ids'] : [];
        $targetSoloKeys = isset($post['target_solo_keys']) && is_array($post['target_solo_keys']) ? $post['target_solo_keys'] : [];
        $selectedRecipients = isset($post['selected_leaders']) && is_array($post['selected_leaders']) ? $post['selected_leaders'] : [];

        Session::flash('_old_input', [
            'subject' => $subject,
            'message' => $message,
            'scope_type' => $scopeType,
            'class_id' => $classId,
            'target_group_ids' => $targetGroupIds,
            'target_solo_keys' => $targetSoloKeys,
        ]);

        try {
            $result = BroadcastService::sendBroadcast($userId, [
                'subject' => $subject,
                'message' => $message,
                'scope_type' => $scopeType,
                'class_id' => $classId,
                'target_group_ids' => $targetGroupIds,
                'target_solo_keys' => $targetSoloKeys,
                'selected_leaders' => $selectedRecipients,
            ]);

            Session::remove('_old_input');
            $recipCount = (int)($result['total_recipients'] ?? 0);
            Session::flash('success', "Announcement published successfully to {$recipCount} eligible student recipient" . ($recipCount === 1 ? '' : 's') . ".");
            Response::redirect('/supervisor/broadcasts/' . (int)$result['broadcast_id']);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/broadcasts/create');
        } catch (\Throwable $e) {
            Session::flash('error', 'An unexpected error occurred while publishing the announcement: ' . $e->getMessage());
            Response::redirect('/supervisor/broadcasts/create');
        }
    }

    /**
     * View Broadcast Details & Delivery/Seen Status.
     * Route: GET /supervisor/broadcasts/{id}
     */
    public function show(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $broadcastId = (int)$id;
        $userId = (int)$user['id'];

        $broadcast = BroadcastService::getBroadcastDetailForSupervisor($broadcastId, $userId);
        if (!$broadcast) {
            Session::flash('error', 'The requested announcement record was not found or is not associated with your account.');
            Response::redirect('/supervisor/broadcasts');
            return;
        }

        View::render('supervisor/broadcasts/show', [
            'title' => 'Announcement Details — ' . $broadcast['subject'],
            'user' => $user,
            'broadcast' => $broadcast,
        ]);
    }

    /**
     * AJAX Endpoint to preview eligible recipients and targets dynamically.
     * Route: GET /api/supervisor/broadcasts/recipients-preview
     */
    public function apiRecipientsPreview(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isSupervisor()) {
            Response::json(['success' => false, 'error' => 'Unauthorized'], 401);
            return;
        }

        $userId = (int)$user['id'];
        $scopeType = (string)$req->query('scope_type', 'specific_class');
        $classId = (int)$req->query('class_id', 0);

        $rawGroupIds = $req->query('group_ids', '');
        $targetGroupIds = is_array($rawGroupIds)
            ? $rawGroupIds
            : array_filter(explode(',', (string)$rawGroupIds));

        $rawSoloKeys = $req->query('solo_keys', '');
        $targetSoloKeys = is_array($rawSoloKeys)
            ? $rawSoloKeys
            : array_filter(explode(',', (string)$rawSoloKeys));

        try {
            $classFilter = $classId > 0 ? $classId : null;
            $targets = BroadcastService::getEligibleTargetsForScope($userId, $classFilter);
            $recipients = BroadcastService::getEligibleRecipients(
                $userId,
                $scopeType,
                $classFilter,
                $targetGroupIds,
                $targetSoloKeys
            );
            Response::json([
                'success' => true,
                'count' => count($recipients),
                'leaders' => $recipients,
                'recipients' => $recipients,
                'targets' => $targets,
            ]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * Student Announcements Inbox (Group Leaders, ordinary Group Members, and Solo Students).
     * Route: GET /student/broadcasts
     * STRICT: Read-only for all students; private supervisor chat links stay restricted to Leader/Solo.
     */
    public function studentInbox(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];

        $stGroup = ChatService::resolveStudentGroup($userId);
        $isSolo = false;
        $isLeader = false;

        if ($stGroup) {
            $groupId = (int)($stGroup['id'] ?? ($stGroup['group_id'] ?? 0));
            $activeMemberCount = (int)Database::fetchColumn(
                "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                [$groupId]
            );
            $isSolo = !empty($stGroup['is_solo']) || ($activeMemberCount === 1);
            $isLeader = !$isSolo && !empty($stGroup['is_leader']);
        } else {
            $isSolo = SoloProjectService::isSoloStudent($userId);
        }

        $canContactSupervisor = ($isLeader || $isSolo);

        // Resolve student's current group or solo project info
        $leadershipInfo = Database::fetchOne(
            "SELECT fg.`id` AS `group_id`, fg.`group_code`, fg.`title`, fg.`class_id`,
                    fg.`is_solo`,
                    fc.`name` AS `class_name`, sup.`name` AS `supervisor_name`,
                    (fg.`leader_student_id` = ?) AS `is_leader`
             FROM `group_members` gm
             JOIN `fyp_groups` fg ON gm.`group_id` = fg.`id`
             JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
             LEFT JOIN `users` sup ON fc.`primary_supervisor_id` = sup.`id`
             WHERE gm.`student_id` = ? AND gm.`is_active` = 1
             LIMIT 1",
            [$userId, $userId]
        );

        if (!$leadershipInfo && $isSolo) {
            $soloClass = SoloProjectService::getSoloStudentClass($userId);
            if ($soloClass) {
                $leadershipInfo = [
                    'group_id' => 0,
                    'group_code' => 'SOLO',
                    'title' => 'Solo Project',
                    'class_id' => $soloClass['class_id'] ?? 0,
                    'is_solo' => 1,
                    'class_name' => $soloClass['class_name'] ?? 'Class',
                    'supervisor_name' => $soloClass['supervisor_name'] ?? 'Supervisor',
                    'is_leader' => 0,
                ];
            }
        }

        // Fetch all announcements delivered to this student (Leaders, Group Members, Solo Students)
        $announcements = BroadcastService::getStudentBroadcasts($userId);

        $unreadCounts = ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];
        try {
            $unreadCounts = ChatService::getUserUnreadCounts($userId, 'student');
            if (!$canContactSupervisor) {
                $unreadCounts['supervisor_messages'] = 0;
            }
            if ($isSolo) {
                $unreadCounts['group_chat'] = 0;
            }
        } catch (\Throwable $e) {}

        $unreadBroadcasts = 0;
        foreach ($announcements as $ann) {
            if (($ann['status'] ?? '') !== 'read') {
                $unreadBroadcasts++;
            }
        }

        $groupMemberCount = 0;
        if (!empty($stGroup['id'])) {
            try {
                $groupMemberCount = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                    [(int)$stGroup['id']]
                );
            } catch (\Throwable $e) {}
        }

        View::render('student/broadcasts/index', [
            'title' => 'Supervisor Announcements',
            'user' => $user,
            'is_current_leader' => $isLeader,
            'is_leader' => $isLeader,
            'is_solo' => $isSolo,
            'can_contact_supervisor' => $canContactSupervisor,
            'group_info' => $leadershipInfo,
            'announcements' => $announcements,
            'unreadCounts' => $unreadCounts,
            'unreadBroadcasts' => $unreadBroadcasts,
            'groupMemberCount' => $groupMemberCount,
        ]);
    }

    /**
     * Mark an announcement as read for the logged-in student.
     * Route: POST /student/broadcasts/{id}/read
     */
    public function studentMarkRead(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isStudent()) {
            if ($req->isAjax()) {
                Response::json(['success' => false, 'error' => 'Unauthorized'], 401);
                return;
            }
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $broadcastId = (int)$id;
        $updated = BroadcastService::markBroadcastAsRead($broadcastId, $userId);

        $acceptHeader = method_exists($req, 'header')
            ? (string)($req->header('Accept', '') ?? '')
            : (string)($_SERVER['HTTP_ACCEPT'] ?? '');

        if ($req->isAjax() || str_contains($acceptHeader, 'application/json')) {
            Response::json(['success' => $updated]);
            return;
        }

        Session::flash($updated ? 'success' : 'error', $updated ? 'Announcement marked as read.' : 'Announcement record not found.');
        Response::redirect('/student/broadcasts');
    }

    /**
     * API Delivery Acknowledgment for any student recipient.
     * Route: POST /api/broadcasts/delivered
     */
    public function apiAcknowledgeDelivery(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isStudent()) {
            Response::json(['success' => false, 'error' => 'Unauthorized'], 401);
            return;
        }

        $userId = (int)$user['id'];
        $count = BroadcastService::markAllBroadcastsDeliveredForStudent($userId);

        Response::json([
            'success' => true,
            'delivered_count' => $count,
        ]);
    }

    /**
     * Admin Institution-Wide Broadcast History.
     * Route: GET /admin/broadcasts
     */
    public function adminIndex(Request $req): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isAdmin()) {
            Response::error('Access forbidden: Administrator privileges required.', 403);
            return;
        }

        $broadcasts = BroadcastService::getAdminBroadcasts();

        View::render('admin/broadcasts/index', [
            'title' => 'Institutional Broadcast History — Administration',
            'user' => $user,
            'broadcasts' => $broadcasts,
        ]);
    }

    /**
     * Admin Broadcast Detail & Audit View.
     * Route: GET /admin/broadcasts/{id}
     */
    public function adminShow(Request $req, int|string $id): void
    {
        $user = Auth::user();
        if (!$user || !Auth::isAdmin()) {
            Response::error('Access forbidden: Administrator privileges required.', 403);
            return;
        }

        $broadcastId = (int)$id;
        $broadcast = BroadcastService::getBroadcastDetailForAdmin($broadcastId);
        if (!$broadcast) {
            Session::flash('error', 'The requested broadcast record was not found.');
            Response::redirect('/admin/broadcasts');
            return;
        }

        View::render('admin/broadcasts/show', [
            'title' => 'Broadcast Oversight — ' . $broadcast['subject'],
            'user' => $user,
            'broadcast' => $broadcast,
        ]);
    }
}
