<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ChatService;
use App\Services\SuspensionService;
use RuntimeException;

class ChatController
{
    /**
     * Mobile Student Messages Hub (Screen 7).
     * Route: GET /student/messages
     */
    public function studentMessagesIndex(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $userId = (int)$user['id'];
        $groupContext = null;
        $supContext = null;
        $groupLastMessage = null;
        $supLastMessage = null;
        $unreadCounts = ['group_chat' => 0, 'supervisor_messages' => 0, 'total' => 0];
        $isSolo = false;
        $isLeader = false;
        $canContactSupervisor = false;

        try {
            $stGroup = ChatService::resolveStudentGroup($userId);
            if ($stGroup) {
                $groupId = (int)($stGroup['id'] ?? ($stGroup['group_id'] ?? 0));
                $activeMemberCount = (int)\App\Core\Database::fetchColumn(
                    "SELECT COUNT(*) FROM `group_members` WHERE `group_id` = ? AND `is_active` = 1",
                    [$groupId]
                );
                $isSolo = !empty($stGroup['is_solo']) || ($activeMemberCount === 1);
                $isLeader = !$isSolo && !empty($stGroup['is_leader']);
            } else {
                $isSolo = \App\Services\SoloProjectService::isSoloStudent($userId);
            }
            $canContactSupervisor = ($isLeader || $isSolo);
            $unreadCounts = ChatService::getUserUnreadCounts($userId, 'student');
        } catch (\Throwable $e) {}

        if (!$isLeader && !$isSolo) {
            // Ordinary group member: Strictly disable supervisor channel access & counts
            $unreadCounts['supervisor_messages'] = 0;
            $canContactSupervisor = false;
        }

        // Announcements are visible to ALL students (Group Leaders, ordinary Group Members, and Solo Students)
        $unreadBroadcasts = 0;
        try {
            $unreadBroadcasts = \App\Services\BroadcastService::getStudentUnreadBroadcastsCount($userId);
        } catch (\Throwable $e) {}

        if ($isSolo) {
            // Solo student: Strictly disable group chat access & counts
            $unreadCounts['group_chat'] = 0;
            $isLeader = false;
        }

        if (!$isSolo) {
            try {
                $groupContext = ChatService::getGroupChatContext($userId);
                if (!empty($groupContext['conversation']['id'])) {
                    $convId = (int)$groupContext['conversation']['id'];
                    $groupLastMessage = \App\Core\Database::fetchOne(
                        "SELECT m.*, u.name as sender_name 
                         FROM chat_messages m 
                         JOIN users u ON m.sender_user_id = u.id 
                         WHERE m.conversation_id = ? 
                         ORDER BY m.id DESC LIMIT 1",
                        [$convId]
                    );
                }
            } catch (\Throwable $e) {}
        }

        if ($canContactSupervisor) {
            try {
                $supContext = ChatService::getLeaderSupervisorContext($userId);
                if (!empty($supContext['conversation']['id'])) {
                    $convId = (int)$supContext['conversation']['id'];
                    $supLastMessage = \App\Core\Database::fetchOne(
                        "SELECT m.*, u.name as sender_name 
                         FROM chat_messages m 
                         JOIN users u ON m.sender_user_id = u.id 
                         WHERE m.conversation_id = ? 
                         ORDER BY m.id DESC LIMIT 1",
                        [$convId]
                    );
                }
            } catch (\Throwable $e) {}
        }

        View::render('student/messages/index', [
            'title' => 'Messages — GradTrack',
            'user' => $user,
            'isSolo' => $isSolo,
            'isLeader' => $isLeader,
            'canContactSupervisor' => $canContactSupervisor,
            'groupContext' => $groupContext,
            'supContext' => $supContext,
            'groupLastMessage' => $groupLastMessage,
            'supLastMessage' => $supLastMessage,
            'unreadCounts' => $unreadCounts,
            'unreadBroadcasts' => $unreadBroadcasts,
        ]);
    }

    /**
     * Shared Student Group Chat Page.
     * Route: GET /student/group/chat
     */
    public function studentGroupChat(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        try {
            $context = ChatService::getGroupChatContext((int)$user['id']);
            $conversationId = (int)$context['conversation']['id'];

            // Fetch initial recent messages
            $msgData = ChatService::getMessages($conversationId, (int)$user['id'], null, null, 35);

            // Automatically mark conversation read up to newest message
            if ($msgData['newest_message_id'] > 0) {
                ChatService::markConversationRead($conversationId, (int)$user['id'], $msgData['newest_message_id']);
            }

            View::render('student/group/chat', [
                'title' => 'Group Chat — ' . $context['group']['group_code'],
                'user' => $user,
                'group' => $context['group'],
                'conversation' => $context['conversation'],
                'members' => $context['members'],
                'is_leader' => $context['is_leader'],
                'messages' => $msgData['messages'],
                'has_more' => $msgData['has_more'],
                'oldest_message_id' => $msgData['oldest_message_id'],
                'newest_message_id' => $msgData['newest_message_id'],
                'effective_max_file_size' => ChatService::getEffectiveMaxFileSize(),
                'max_file_size_formatted' => ChatService::formatBytes(ChatService::getEffectiveMaxFileSize()),
                'max_attachments' => ChatService::MAX_ATTACHMENTS_PER_MESSAGE,
            ]);
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/messages');
        }
    }

    /**
     * Group Leader <-> Assigned Supervisor Dedicated Channel.
     * Route: GET /student/supervisor/messages
     */
    public function studentSupervisorMessages(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        try {
            $context = ChatService::getLeaderSupervisorContext((int)$user['id']);
            $conversationId = (int)$context['conversation']['id'];
            $supervisorList = ChatService::getStudentSupervisorDirectory((int)$user['id'], $context);

            // Fetch initial recent messages
            $msgData = ChatService::getMessages($conversationId, (int)$user['id'], null, null, 35);

            // Automatically mark read up to newest message
            if ($msgData['newest_message_id'] > 0) {
                ChatService::markConversationRead($conversationId, (int)$user['id'], $msgData['newest_message_id']);
            }

            View::render('student/supervisor/messages', [
                'title' => 'Contact Supervisor — ' . ($context['supervisor']['name'] ?? 'Supervisor'),
                'user' => $user,
                'group' => $context['group'],
                'supervisor' => $context['supervisor'],
                'supervisor_list' => $supervisorList,
                'is_solo' => !empty($context['is_solo']),
                'conversation' => $context['conversation'],
                'messages' => $msgData['messages'],
                'has_more' => $msgData['has_more'],
                'oldest_message_id' => $msgData['oldest_message_id'],
                'newest_message_id' => $msgData['newest_message_id'],
                'effective_max_file_size' => ChatService::getEffectiveMaxFileSize(),
                'max_file_size_formatted' => ChatService::formatBytes(ChatService::getEffectiveMaxFileSize()),
                'max_attachments' => ChatService::MAX_ATTACHMENTS_PER_MESSAGE,
            ]);
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/messages');
        }
    }

    /**
     * Supervisor Messages Dashboard (List of supervised group leader conversations).
     * Route: GET /supervisor/messages
     */
    public function supervisorIndex(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        // Suspension check
        if (SuspensionService::isUserSuspended((int)$user['id'])) {
            Session::flash('error', 'Your supervisor account is suspended. Communication access is restricted.');
            Response::redirect('/supervisor/dashboard');
            return;
        }

        try {
            $conversations = ChatService::getSupervisorConversations((int)$user['id']);

            View::render('supervisor/messages/index', [
                'title' => 'FYP Group Messages — Supervisor Dashboard',
                'user' => $user,
                'conversations' => $conversations,
            ]);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/dashboard');
        }
    }

    /**
     * Supervisor Conversation with a specific Group Leader.
     * Route: GET /supervisor/messages/{groupId}
     */
    public function supervisorGroupConversation(Request $req, string|int $groupId): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $groupId = (int)$groupId;

        try {
            $context = ChatService::getSupervisorGroupConversationContext((int)$user['id'], $groupId);
            $conversationId = (int)$context['conversation']['id'];

            // Fetch initial recent messages
            $msgData = ChatService::getMessages($conversationId, (int)$user['id'], null, null, 35);

            // Automatically mark read
            if ($msgData['newest_message_id'] > 0) {
                ChatService::markConversationRead($conversationId, (int)$user['id'], $msgData['newest_message_id']);
            }

            $isSolo = !empty($context['is_solo']);
            $titlePrefix = $isSolo ? 'Solo Student' : 'Leader';
            View::render('supervisor/messages/conversation', [
                'title' => 'Messages — ' . $context['group']['group_code'] . ' (' . $titlePrefix . ': ' . $context['leader']['name'] . ')',
                'user' => $user,
                'group' => $context['group'],
                'leader' => $context['leader'],
                'is_solo' => $isSolo,
                'conversation' => $context['conversation'],
                'messages' => $msgData['messages'],
                'has_more' => $msgData['has_more'],
                'oldest_message_id' => $msgData['oldest_message_id'],
                'newest_message_id' => $msgData['newest_message_id'],
                'effective_max_file_size' => ChatService::getEffectiveMaxFileSize(),
                'max_file_size_formatted' => ChatService::formatBytes(ChatService::getEffectiveMaxFileSize()),
                'max_attachments' => ChatService::MAX_ATTACHMENTS_PER_MESSAGE,
            ]);
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/messages');
        }
    }

    /**
     * AJAX API: Fetch messages (supports polling via after_id and history pagination via before_id).
     * Route: GET /api/chat/messages
     */
    public function apiGetMessages(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['success' => false, 'error' => 'Unauthenticated'], 401);
            return;
        }

        $conversationId = (int)$req->get('conversation_id', 0);
        $afterId = $req->get('after_id') !== null ? (int)$req->get('after_id') : null;
        $beforeId = $req->get('before_id') !== null ? (int)$req->get('before_id') : null;
        $limit = (int)$req->get('limit', 30);

        try {
            $data = ChatService::getMessages($conversationId, (int)$user['id'], $afterId, $beforeId, $limit);
            Response::json(['success' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 403);
        }
    }

    /**
     * AJAX API: Send message with optional file attachments.
     * Route: POST /api/chat/send
     */
    public function apiSendMessage(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['success' => false, 'error' => 'Unauthenticated'], 401);
            return;
        }

        // Validate CSRF token
        $token = $req->header('X-CSRF-TOKEN') ?? $req->post('csrf_token') ?? $req->post('_csrf_token');
        if (!Csrf::validate($token)) {
            Response::json(['success' => false, 'error' => 'CSRF security token expired. Please refresh the page.'], 419);
            return;
        }

        $conversationId = (int)$req->post('conversation_id', 0);
        $body = (string)$req->post('body', '');
        $replyToId = (int)($req->post('reply_to_id') ?? 0);
        $files = $_FILES['attachments'] ?? [];

        try {
            $result = ChatService::sendMessage(
                $conversationId,
                (int)$user['id'],
                $body,
                $files,
                $replyToId > 0 ? $replyToId : null
            );
            Response::json([
                'success' => true,
                'message' => $result,
            ]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * AJAX API: Mark conversation read up to given message ID.
     * Route: POST /api/chat/read
     */
    public function apiMarkRead(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['success' => false, 'error' => 'Unauthenticated'], 401);
            return;
        }

        $token = $req->header('X-CSRF-TOKEN') ?? $req->post('csrf_token') ?? $req->post('_csrf_token');
        if (!Csrf::validate($token)) {
            Response::json(['success' => false, 'error' => 'Invalid CSRF token.'], 419);
            return;
        }

        $conversationId = (int)$req->post('conversation_id', 0);
        $lastMessageId = (int)$req->post('last_message_id', 0);

        try {
            ChatService::markConversationRead($conversationId, (int)$user['id'], $lastMessageId);
            Response::json(['success' => true]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    /**
     * AJAX API: Acknowledge delivery of messages up to last_message_id (Double Grey Tick).
     * Route: POST /api/chat/delivery
     */
    public function apiMarkDelivered(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['success' => false, 'error' => 'Unauthenticated'], 401);
            return;
        }

        $conversationId = (int)($req->post('conversation_id') ?? $req->get('conversation_id') ?? 0);
        $lastMessageId = (int)($req->post('last_message_id') ?? $req->get('last_message_id') ?? 0);

        if ($conversationId > 0 && $lastMessageId > 0) {
            try {
                ChatService::markMessagesDelivered($conversationId, (int)$user['id'], $lastMessageId);
                Response::json(['success' => true]);
                return;
            } catch (\Throwable $e) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 400);
                return;
            }
        }

        Response::json(['success' => false, 'error' => 'Missing conversation_id or last_message_id'], 400);
    }

    /**
     * AJAX API: WhatsApp-style Message Info (Per-member delivery and seen status).
     * Route: GET /api/chat/message-info
     */
    public function apiMessageInfo(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['success' => false, 'error' => 'Unauthenticated'], 401);
            return;
        }

        $messageId = (int)$req->get('message_id', 0);
        if ($messageId <= 0) {
            Response::json(['success' => false, 'error' => 'Invalid message ID.'], 400);
            return;
        }

        try {
            $info = ChatService::getMessageInfo($messageId, (int)$user['id']);
            Response::json(['success' => true, 'data' => $info]);
        } catch (\Throwable $e) {
            Response::json(['success' => false, 'error' => $e->getMessage()], 403);
        }
    }

    /**
     * AJAX API: Unread count polling for navbar/badges.
     * Route: GET /api/chat/unread-counts
     */
    public function apiUnreadCounts(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['success' => false, 'counts' => ['total' => 0]]);
            return;
        }

        $counts = ChatService::getUserUnreadCounts((int)$user['id'], (string)$user['role']);
        Response::json(['success' => true, 'counts' => $counts]);
    }

    /**
     * Download authorized chat attachment.
     * Route: GET /chat/files/{id}/download
     */
    public function downloadAttachment(Request $req, string|int $id): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $attId = (int)$id;

        try {
            $file = ChatService::getAttachmentFileStream($attId, (int)$user['id']);

            if (ob_get_level()) {
                ob_end_clean();
            }

            // Sanitize filename for download header
            $safeName = preg_replace('/[^\w\.\-\s]/', '_', $file['download_filename']);

            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $safeName . '"');
            header('Content-Length: ' . $file['size_bytes']);
            header('Cache-Control: private, no-transform, no-store, must-revalidate');
            header('X-Content-Type-Options: nosniff');
            header('Pragma: no-cache');

            readfile($file['file_path']);
            exit;
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            $redirect = ($user['role'] === 'supervisor') ? '/supervisor/messages' : '/student/group/chat';
            Response::redirect($redirect);
        }
    }

    /**
     * Preview authorized image/PDF attachment inline in browser.
     * Route: GET /chat/files/{id}/preview
     */
    public function previewAttachment(Request $req, string|int $id): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
            return;
        }

        $attId = (int)$id;

        try {
            $file = ChatService::getAttachmentFileStream($attId, (int)$user['id']);

            $ext = strtolower(pathinfo($file['download_filename'], PATHINFO_EXTENSION));
            $isImageOrPdf = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true);

            if (ob_get_level()) {
                ob_end_clean();
            }

            $safeName = preg_replace('/[^\w\.\-\s]/', '_', $file['download_filename']);
            $disposition = $isImageOrPdf ? 'inline' : 'attachment';

            header('Content-Type: ' . $file['mime_type']);
            header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
            header('Content-Length: ' . $file['size_bytes']);
            header('Cache-Control: private, max-age=3600');
            header('X-Content-Type-Options: nosniff');

            readfile($file['file_path']);
            exit;
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            $redirect = ($user['role'] === 'supervisor') ? '/supervisor/messages' : '/student/group/chat';
            Response::redirect($redirect);
        }
    }
}
