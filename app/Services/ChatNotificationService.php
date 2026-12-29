<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use DateTime;
use DateTimeZone;
use RuntimeException;

/**
 * ChatNotificationService
 *
 * Handles automatic, transactional, and deduplicated email notifications for:
 * 1. FYP Group Chat Messages (all other active group members)
 * 2. FYP Group Chat Replies (all other active group members)
 * 3. Group Leader Messages to Supervisor (authorized faculty supervisor)
 * 4. Supervisor Replies to Group Leader (designated group leader ONLY)
 *
 * Enforces strict recipient isolation, privacy preservation (no raw sensitive chat text
 * or private file paths in email bodies), dynamic base URLs, and deterministic idempotency keys.
 */
class ChatNotificationService
{
    private const TIMEZONE = 'Asia/Karachi';

    /**
     * Dispatch email notifications for an FYP Group Chat message or reply.
     * Recipients: Every other active, non-suspended member of that group (excluding sender).
     *
     * @param int $conversationId
     * @param int $messageId
     * @param array $sender User record of sender
     * @param int $attachmentCount Number of files attached to this message
     * @return array Summary of notifications queued
     */
    public static function notifyGroupChatMessage(
        int $conversationId,
        int $messageId,
        array $sender,
        int $attachmentCount = 0,
        ?int $replyToId = null,
        ?string $body = null
    ): array {
        // 1. Fetch conversation and group context
        $sql = "SELECT cc.`id` AS `conversation_id`, cc.`group_id`,
                       fg.`group_code`, COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                       fc.`name` AS `class_name`, fc.`class_code`
                FROM `chat_conversations` cc
                JOIN `fyp_groups` fg ON cc.`group_id` = fg.`id`
                LEFT JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                WHERE cc.`id` = ? AND cc.`type` = 'group_chat'
                LIMIT 1";

        $conv = Database::fetchOne($sql, [$conversationId]);
        if (!$conv) {
            Logger::error("[ChatNotificationService] Group chat conversation {$conversationId} not found.");
            return ['success' => false, 'message' => 'Conversation not found.'];
        }

        $groupId = (int)$conv['group_id'];
        $senderId = (int)$sender['id'];
        $senderName = trim((string)$sender['name']);

        // 2. Determine whether this message is a Genuine Reply or an Ordinary New Message
        // Distinguish genuine replies using explicit reply metadata, quote prefix, and active thread context
        $isReply = false;

        // A. Explicit Reply Metadata (e.g. reply_to_id passed from UI)
        if ($replyToId !== null && $replyToId > 0) {
            $referenced = Database::fetchOne(
                "SELECT `id`, `sender_user_id` FROM `chat_messages` WHERE `id` = ? AND `conversation_id` = ?",
                [$replyToId, $conversationId]
            );
            if ($referenced) {
                $isReply = true;
            }
        }

        // B. Body Quote / Mention syntax (e.g. starts with quote character > or Re:)
        if (!$isReply && !empty($body)) {
            $trimmedBody = ltrim($body);
            if (str_starts_with($trimmedBody, '>') || preg_match('/^(re:|reply:)/i', $trimmedBody)) {
                $isReply = true;
            }
        }

        // C. Temporal & Author Context from prior message in conversation
        if (!$isReply) {
            $priorMessage = Database::fetchOne(
                "SELECT `id`, `sender_user_id`, `created_at`
                 FROM `chat_messages`
                 WHERE `conversation_id` = ? AND `id` < ?
                 ORDER BY `id` DESC LIMIT 1",
                [$conversationId, $messageId]
            );

            if ($priorMessage !== null) {
                $priorSenderId = (int)$priorMessage['sender_user_id'];
                $priorTime = strtotime($priorMessage['created_at'] . ' UTC');
                $elapsedSeconds = time() - $priorTime;

                // Distinguish:
                // 1) If prior message was from a DIFFERENT user AND within active conversation window (<= 12 hours):
                //    This is a genuine conversational reply to that member's post.
                // 2) If prior message was from the SAME user:
                //    The user is continuing their own message (not replying to someone else). Ordinary new message.
                // 3) If elapsed time is greater than 12 hours:
                //    The active conversation has gone idle; starting a new discussion. Ordinary new message.
                if ($priorSenderId !== $senderId && $elapsedSeconds <= (12 * 3600)) {
                    $isReply = true;
                }
            }
        }

        $eventType = $isReply ? 'group_message_replied' : 'group_message_created';
        $subject = $isReply
            ? "GradTrack — New Reply in Your FYP Group"
            : "GradTrack — New Message in Your FYP Group";

        // 3. Fetch eligible recipients: all other active group members (excluding sender)
        // Strictly excludes inactive members and suspended user accounts (Admin-only suspension rule)
        $sqlRecipients = "SELECT u.`id`, u.`name`, u.`email`, u.`status`
                          FROM `group_members` gm
                          JOIN `users` u ON gm.`student_id` = u.`id`
                          WHERE gm.`group_id` = ?
                            AND gm.`is_active` = 1
                            AND u.`id` != ?
                            AND u.`status` = 'active'
                          ORDER BY u.`name` ASC";

        $recipients = Database::fetchAll($sqlRecipients, [$groupId, $senderId]);
        if (empty($recipients)) {
            return ['success' => true, 'recipients_count' => 0, 'queued' => 0, 'event' => $eventType];
        }

        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $chatUrl = "{$baseUrl}/student/group/chat";

        $tz = new DateTimeZone(self::TIMEZONE);
        $now = new DateTime('now', $tz);
        $messageTimeFormatted = $now->format('M d, Y · h:i A');

        $queuedCount = 0;
        $seenEmails = [];

        foreach ($recipients as $recipient) {
            $recipientId = (int)$recipient['id'];
            $recipientEmail = trim((string)$recipient['email']);
            $recipientName = trim((string)$recipient['name']);

            if (empty($recipientEmail) || in_array(strtolower($recipientEmail), $seenEmails, true)) {
                continue;
            }
            $seenEmails[] = strtolower($recipientEmail);

            // Deterministic idempotency key
            $idempotencyKey = $isReply
                ? "group-reply:{$messageId}:recipient:{$recipientId}"
                : "group-message:{$messageId}:recipient:{$recipientId}";

            // Build privacy-conscious HTML and Plaintext content (no raw message text or private links exposed)
            $bodyHtml = self::buildGroupChatHtml([
                'is_reply' => $isReply,
                'recipient_name' => $recipientName,
                'sender_name' => $senderName,
                'group_code' => $conv['group_code'],
                'project_title' => $conv['project_title'],
                'message_time' => $messageTimeFormatted,
                'attachment_count' => $attachmentCount,
                'chat_url' => $chatUrl,
            ]);

            $bodyPlain = self::buildGroupChatPlain([
                'is_reply' => $isReply,
                'recipient_name' => $recipientName,
                'sender_name' => $senderName,
                'group_code' => $conv['group_code'],
                'project_title' => $conv['project_title'],
                'message_time' => $messageTimeFormatted,
                'attachment_count' => $attachmentCount,
                'chat_url' => $chatUrl,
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
            } catch (\Throwable $err) {
                Logger::error("[ChatNotificationService] Failed to queue group chat email for recipient {$recipientId}: " . $err->getMessage());
            }
        }

        return [
            'success' => true,
            'recipients_count' => count($recipients),
            'queued' => $queuedCount,
            'event' => $eventType,
        ];
    }

    /**
     * Dispatch email notifications for Group Leader <-> Supervisor direct communication.
     * - Group Leader sends message -> notify authorized Supervisor
     * - Supervisor replies -> notify current live Group Leader ONLY
     *
     * @param int $conversationId
     * @param int $messageId
     * @param array $sender User record of sender
     * @param int $attachmentCount
     * @return array
     */
    public static function notifyLeaderSupervisorMessage(
        int $conversationId,
        int $messageId,
        array $sender,
        int $attachmentCount = 0
    ): array {
        // 1. Fetch conversation, group, and assigned supervisors
        $sql = "SELECT cc.`id` AS `conversation_id`, cc.`group_id`,
                       fg.`group_code`, COALESCE(fg.`title`, fg.`group_code`) AS `project_title`,
                       fg.`leader_student_id`,
                       COALESCE(NULLIF(fg.`supervisor_id`, 0), NULLIF(fc.`primary_supervisor_id`, 0)) AS `supervisor_id`,
                       fc.`id` AS `class_id`, fc.`name` AS `class_name`, fc.`primary_supervisor_id`
                FROM `chat_conversations` cc
                JOIN `fyp_groups` fg ON cc.`group_id` = fg.`id`
                LEFT JOIN `fyp_classes` fc ON fg.`class_id` = fc.`id`
                WHERE cc.`id` = ? AND cc.`type` = 'leader_supervisor'
                LIMIT 1";

        $conv = Database::fetchOne($sql, [$conversationId]);
        if (!$conv) {
            Logger::error("[ChatNotificationService] Leader-supervisor conversation {$conversationId} not found.");
            return ['success' => false, 'message' => 'Conversation not found.'];
        }

        $groupId = (int)$conv['group_id'];
        $senderId = (int)$sender['id'];
        $senderRole = (string)($sender['role'] ?? '');
        $senderName = !empty($sender['name']) ? trim((string)$sender['name']) : 'Supervisor';
        $baseUrl = rtrim((string)(Config::get('app.url') ?: getenv('APP_URL') ?: ''), '/');
        if (empty($baseUrl)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseUrl = $scheme . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        }
        $tz = new DateTimeZone(self::TIMEZONE);
        $now = new DateTime('now', $tz);
        $messageTimeFormatted = $now->format('M d, Y · h:i A');

        // Determine communication direction
        $isLeaderSender = ($senderRole === 'student' || $senderId === (int)$conv['leader_student_id']);

        if ($isLeaderSender) {
            // =========================================================================
            // CASE A: Group Leader sends message to Supervisor
            // =========================================================================
            $eventType = 'leader_message_to_supervisor';
            $subject = "GradTrack — New Message From Your FYP Group Leader";

            // Resolve assigned supervisor(s)
            $supervisorId = (int)$conv['supervisor_id'];
            $supervisor = Database::fetchOne(
                "SELECT `id`, `name`, `email`, `status` FROM `users` WHERE `id` = ? AND `role` = 'supervisor'",
                [$supervisorId]
            );

            if (!$supervisor || $supervisor['status'] !== 'active') {
                Logger::warning("[ChatNotificationService] Supervisor {$supervisorId} is not active or not found.");
                return ['success' => false, 'message' => 'Supervisor account is inactive or not found.'];
            }

            $recipId = (int)$supervisor['id'];
            $recipEmail = trim((string)$supervisor['email']);
            $recipName = trim((string)$supervisor['name']);

            $conversationUrl = "{$baseUrl}/supervisor/messages/{$groupId}";
            $idempotencyKey = "leader-supervisor-message:{$messageId}:recipient:{$recipId}";

            $bodyHtml = self::buildLeaderToSupervisorHtml([
                'supervisor_name' => $recipName,
                'leader_name' => $senderName,
                'group_code' => $conv['group_code'],
                'project_title' => $conv['project_title'],
                'message_time' => $messageTimeFormatted,
                'attachment_count' => $attachmentCount,
                'conversation_url' => $conversationUrl,
            ]);

            $bodyPlain = self::buildLeaderToSupervisorPlain([
                'supervisor_name' => $recipName,
                'leader_name' => $senderName,
                'group_code' => $conv['group_code'],
                'project_title' => $conv['project_title'],
                'message_time' => $messageTimeFormatted,
                'attachment_count' => $attachmentCount,
                'conversation_url' => $conversationUrl,
            ]);

            $jobId = EmailQueueService::enqueue(
                $eventType,
                $recipId,
                $recipEmail,
                $subject,
                $bodyHtml,
                $bodyPlain,
                $idempotencyKey
            );

            return [
                'success' => true,
                'queued' => (bool)$jobId,
                'job_id' => $jobId,
                'recipient_id' => $recipId,
                'event' => $eventType,
            ];
        } else {
            // =========================================================================
            // CASE B: Supervisor replies to Group Leader
            // =========================================================================
            $eventType = 'supervisor_reply_to_leader';
            $subject = "GradTrack — New Message From Your Supervisor";

            // Always dynamically retrieve the CURRENT authorized Group Leader from fyp_groups
            $leader = null;
            if ($groupId > 0) {
                $leader = Database::fetchOne(
                    "SELECT u.`id`, u.`name`, u.`email`, u.`status`, u.`role`
                     FROM `fyp_groups` fg
                     JOIN `users` u ON fg.`leader_student_id` = u.`id`
                     WHERE fg.`id` = ?",
                    [$groupId]
                );
            }

            // Fallback to conversation snapshot if group query didn't resolve
            if (!$leader && !empty($conv['leader_student_id'])) {
                $leader = Database::fetchOne(
                    "SELECT `id`, `name`, `email`, `status`, `role`
                     FROM `users`
                     WHERE `id` = ?",
                    [(int)$conv['leader_student_id']]
                );
            }

            if (!$leader || $leader['status'] !== 'active') {
                Logger::warning("[ChatNotificationService] Group Leader for group {$groupId} is not active or not found.");
                return ['success' => false, 'message' => 'Group Leader account is inactive or not found.'];
            }

            $leaderId = (int)$leader['id'];
            $leaderEmail = trim((string)$leader['email']);
            $leaderName = trim((string)$leader['name']);

            // Validate email address format
            if (empty($leaderEmail) || !filter_var($leaderEmail, FILTER_VALIDATE_EMAIL)) {
                Logger::warning("[ChatNotificationService] Group Leader {$leaderId} does not have a valid email address ({$leaderEmail}).");
                return ['success' => false, 'message' => 'Group Leader does not have a valid email address.'];
            }

            // Safety check: Never send notification back to the sender
            if ($leaderId === $senderId) {
                Logger::info("[ChatNotificationService] Skipping supervisor message email: sender {$senderId} is the recipient.");
                return ['success' => true, 'message' => 'Sender is recipient; notification skipped.'];
            }

            $conversationUrl = "{$baseUrl}/student/supervisor/messages";
            $idempotencyKey = "supervisor-leader-reply:{$messageId}:recipient:{$leaderId}";

            $bodyHtml = self::buildSupervisorToLeaderHtml([
                'leader_name' => $leaderName,
                'supervisor_name' => $senderName,
                'group_code' => $conv['group_code'],
                'project_title' => $conv['project_title'],
                'message_time' => $messageTimeFormatted,
                'attachment_count' => $attachmentCount,
                'conversation_url' => $conversationUrl,
            ]);

            $bodyPlain = self::buildSupervisorToLeaderPlain([
                'leader_name' => $leaderName,
                'supervisor_name' => $senderName,
                'group_code' => $conv['group_code'],
                'project_title' => $conv['project_title'],
                'message_time' => $messageTimeFormatted,
                'attachment_count' => $attachmentCount,
                'conversation_url' => $conversationUrl,
            ]);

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
                'event' => $eventType,
            ];
        }
    }

    /**
     * Build HTML template for Group Chat message or reply.
     */
    private static function buildGroupChatHtml(array $p): string
    {
        $isReply = !empty($p['is_reply']);
        $bannerBg = $isReply ? '#f5f3ff' : '#eff6ff';
        $bannerBorder = $isReply ? '#7c3aed' : '#1a56db';
        $bannerTitleColor = $isReply ? '#6d28d9' : '#1e40af';

        $bannerTitle = $isReply ? 'New Reply in Your FYP Group Chat' : 'New Message in Your FYP Group Chat';
        $bannerDesc = $isReply
            ? 'A group member has posted a reply in your FYP group conversation thread.'
            : 'A group member has sent a new message in your FYP group conversation.';

        $escRecipient = htmlspecialchars($p['recipient_name'], ENT_QUOTES, 'UTF-8');
        $escSender = htmlspecialchars($p['sender_name'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($p['group_code'], ENT_QUOTES, 'UTF-8');
        $escTitle = htmlspecialchars($p['project_title'], ENT_QUOTES, 'UTF-8');
        $escTime = htmlspecialchars($p['message_time'], ENT_QUOTES, 'UTF-8');
        $escUrl = htmlspecialchars($p['chat_url'], ENT_QUOTES, 'UTF-8');

        $attachmentRow = '';
        if (!empty($p['attachment_count']) && (int)$p['attachment_count'] > 0) {
            $attCount = (int)$p['attachment_count'];
            $attLabel = $attCount === 1 ? '1 file attached' : "{$attCount} files attached";
            $attachmentRow = "
                <tr>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Attachments:</td>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; color: #475569;'>
                        <span style='background-color: #f1f5f9; padding: 3px 8px; border-radius: 4px; font-weight: 600;'>📎 {$attLabel}</span>
                    </td>
                </tr>
            ";
        }

        return "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management Portal</span>
                </div>
                
                <div style='background-color: {$bannerBg}; border-left: 4px solid {$bannerBorder}; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <h3 style='margin: 0 0 4px 0; color: {$bannerTitleColor}; font-size: 1.1rem;'>{$bannerTitle}</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #334155;'>{$bannerDesc}</p>
                </div>

                <p style='margin-bottom: 16px;'>Hello <strong>{$escRecipient}</strong>,</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    <strong>{$escSender}</strong> has posted " . ($isReply ? 'a reply' : 'a new message') . " in your FYP group conversation:
                </p>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>FYP Group:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #0f172a;'>{$escGroup}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Project Title:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escTitle}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>" . ($isReply ? 'Replied By:' : 'Sent By:') . "</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'><strong>{$escSender}</strong></td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Time:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escTime}</td>
                    </tr>
                    {$attachmentRow}
                </table>

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$escUrl}' style='background-color: " . ($isReply ? '#7c3aed' : '#1a56db') . "; color: #ffffff; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(26, 86, 219, 0.2);'>View Group Chat</a>
                </div>

                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 20px; line-height: 1.5;'>
                    <em>Security &amp; Privacy Notice: For project confidentiality, conversation contents and attachments are not transmitted directly via email. Please sign in to your GradTrack account to view the full discussion.</em>
                </p>

                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP System &middot; Official University Academic Administration Portal
                </p>
            </div>
        ";
    }

    /**
     * Build Plain Text template for Group Chat message or reply.
     */
    private static function buildGroupChatPlain(array $p): string
    {
        $action = !empty($p['is_reply']) ? 'New Reply in Your FYP Group' : 'New Message in Your FYP Group';
        $attText = !empty($p['attachment_count']) ? "Attachments: {$p['attachment_count']} file(s)\n" : "";

        return "GradTrack — {$action}\n\n"
             . "Hello {$p['recipient_name']},\n\n"
             . "{$p['sender_name']} posted a message in your FYP group conversation:\n\n"
             . "FYP Group: {$p['group_code']}\n"
             . "Project: {$p['project_title']}\n"
             . "Sender: {$p['sender_name']}\n"
             . "Time: {$p['message_time']}\n"
             . "{$attText}\n"
             . "To read and reply, please log in to GradTrack:\n"
             . "{$p['chat_url']}\n\n"
             . "GradTrack FYP Management System";
    }

    /**
     * Build HTML template for Group Leader message to Supervisor.
     */
    private static function buildLeaderToSupervisorHtml(array $p): string
    {
        $escSupervisor = htmlspecialchars($p['supervisor_name'], ENT_QUOTES, 'UTF-8');
        $escLeader = htmlspecialchars($p['leader_name'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($p['group_code'], ENT_QUOTES, 'UTF-8');
        $escTitle = htmlspecialchars($p['project_title'], ENT_QUOTES, 'UTF-8');
        $escTime = htmlspecialchars($p['message_time'], ENT_QUOTES, 'UTF-8');
        $escUrl = htmlspecialchars($p['conversation_url'], ENT_QUOTES, 'UTF-8');

        $attachmentRow = '';
        if (!empty($p['attachment_count']) && (int)$p['attachment_count'] > 0) {
            $attCount = (int)$p['attachment_count'];
            $attLabel = $attCount === 1 ? '1 file attached' : "{$attCount} files attached";
            $attachmentRow = "
                <tr>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Attachments:</td>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; color: #475569;'>
                        <span style='background-color: #f1f5f9; padding: 3px 8px; border-radius: 4px; font-weight: 600;'>📎 {$attLabel}</span>
                    </td>
                </tr>
            ";
        }

        return "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management Portal</span>
                </div>
                
                <div style='background-color: #eff6ff; border-left: 4px solid #1a56db; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <h3 style='margin: 0 0 4px 0; color: #1e40af; font-size: 1.1rem;'>New Message From FYP Group Leader</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #334155;'>The appointed Group Leader has sent you a direct message in your dedicated supervisor channel.</p>
                </div>

                <p style='margin-bottom: 16px;'>Hello <strong>{$escSupervisor}</strong>,</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    You have received a new communication regarding FYP Group <strong>{$escGroup}</strong>:
                </p>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>FYP Group:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #0f172a;'>{$escGroup}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Project Title:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escTitle}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Group Leader:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'><strong>{$escLeader}</strong></td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Date &amp; Time:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escTime}</td>
                    </tr>
                    {$attachmentRow}
                </table>

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$escUrl}' style='background-color: #1a56db; color: #ffffff; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(26, 86, 219, 0.2);'>View Conversation</a>
                </div>

                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 20px; line-height: 1.5;'>
                    Please sign in to the supervisor portal to view the message history, download any attached materials, and respond to the Group Leader.
                </p>

                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP System &middot; Faculty Supervision Communication Channel
                </p>
            </div>
        ";
    }

    /**
     * Build Plain Text template for Group Leader message to Supervisor.
     */
    private static function buildLeaderToSupervisorPlain(array $p): string
    {
        $attText = !empty($p['attachment_count']) ? "Attachments: {$p['attachment_count']} file(s)\n" : "";
        return "GradTrack — New Message From Your FYP Group Leader\n\n"
             . "Hello {$p['supervisor_name']},\n\n"
             . "The appointed Group Leader for FYP Group {$p['group_code']} has sent you a message:\n\n"
             . "Group: {$p['group_code']}\n"
             . "Project: {$p['project_title']}\n"
             . "Leader: {$p['leader_name']}\n"
             . "Time: {$p['message_time']}\n"
             . "{$attText}\n"
             . "Please log in to GradTrack to read and reply:\n"
             . "{$p['conversation_url']}\n\n"
             . "GradTrack FYP Management System";
    }

    /**
     * Build HTML template for Supervisor reply to Group Leader.
     */
    private static function buildSupervisorToLeaderHtml(array $p): string
    {
        $escLeader = htmlspecialchars($p['leader_name'], ENT_QUOTES, 'UTF-8');
        $escSupervisor = htmlspecialchars($p['supervisor_name'], ENT_QUOTES, 'UTF-8');
        $escGroup = htmlspecialchars($p['group_code'], ENT_QUOTES, 'UTF-8');
        $escTitle = htmlspecialchars($p['project_title'], ENT_QUOTES, 'UTF-8');
        $escTime = htmlspecialchars($p['message_time'], ENT_QUOTES, 'UTF-8');
        $escUrl = htmlspecialchars($p['conversation_url'], ENT_QUOTES, 'UTF-8');

        $attachmentRow = '';
        if (!empty($p['attachment_count']) && (int)$p['attachment_count'] > 0) {
            $attCount = (int)$p['attachment_count'];
            $attLabel = $attCount === 1 ? '1 file attached' : "{$attCount} files attached";
            $attachmentRow = "
                <tr>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Attachments:</td>
                    <td style='padding: 10px 14px; border: 1px solid #e2e8f0; color: #475569;'>
                        <span style='background-color: #f1f5f9; padding: 3px 8px; border-radius: 4px; font-weight: 600;'>📎 {$attLabel}</span>
                    </td>
                </tr>
            ";
        }

        return "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #1e293b; max-width: 620px; margin: auto; padding: 25px; border: 1px solid #e2e8f0; border-radius: 12px; background-color: #ffffff;'>
                <div style='text-align: center; margin-bottom: 25px;'>
                    <h2 style='color: #1a56db; margin: 0 0 6px 0; font-size: 1.6rem;'>GradTrack FYP System</h2>
                    <span style='font-size: 0.9rem; color: #64748b;'>University Final Year Project Management Portal</span>
                </div>
                
                <div style='background-color: #f0fdf4; border-left: 4px solid #16a34a; padding: 14px 16px; border-radius: 6px; margin-bottom: 22px;'>
                    <h3 style='margin: 0 0 4px 0; color: #15803d; font-size: 1.1rem;'>New Message From Your Supervisor</h3>
                    <p style='margin: 0; font-size: 0.92rem; color: #334155;'>Your faculty supervisor has replied in your dedicated FYP communication channel.</p>
                </div>

                <p style='margin-bottom: 16px;'>Dear <strong>{$escLeader}</strong>,</p>
                <p style='margin-bottom: 20px; font-size: 0.95rem; color: #334155;'>
                    Your faculty supervisor, <strong>{$escSupervisor}</strong>, has sent a new message regarding your group's project:
                </p>

                <table style='width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 0.92rem;'>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold; width: 35%;'>FYP Group:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; font-weight: bold; color: #0f172a;'>{$escGroup}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Project Title:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escTitle}</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Supervisor:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'><strong>{$escSupervisor}</strong></td>
                    </tr>
                    <tr>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0; background-color: #f8fafc; font-weight: bold;'>Date &amp; Time:</td>
                        <td style='padding: 10px 14px; border: 1px solid #e2e8f0;'>{$escTime}</td>
                    </tr>
                    {$attachmentRow}
                </table>

                <div style='text-align: center; margin: 30px 0;'>
                    <a href='{$escUrl}' style='background-color: #16a34a; color: #ffffff; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 1rem; display: inline-block; box-shadow: 0 2px 4px rgba(22, 163, 74, 0.2);'>View Supervisor Message</a>
                </div>

                <p style='font-size: 0.85rem; color: #64748b; margin-bottom: 20px; line-height: 1.5;'>
                    <em>Note: As the designated Group Leader, this notification was delivered exclusively to you. Please log in to read the supervisor's instructions and coordinate with your group members.</em>
                </p>

                <hr style='border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 0.8rem; color: #94a3b8; text-align: center; margin: 0;'>
                    GradTrack FYP System &middot; Official University Academic Administration Portal
                </p>
            </div>
        ";
    }

    /**
     * Build Plain Text template for Supervisor reply to Group Leader.
     */
    private static function buildSupervisorToLeaderPlain(array $p): string
    {
        $attText = !empty($p['attachment_count']) ? "Attachments: {$p['attachment_count']} file(s)\n" : "";
        return "GradTrack — New Message From Your Supervisor\n\n"
             . "Dear {$p['leader_name']},\n\n"
             . "Your faculty supervisor, {$p['supervisor_name']}, has sent a new message regarding {$p['group_code']}:\n\n"
             . "Group: {$p['group_code']}\n"
             . "Project: {$p['project_title']}\n"
             . "Supervisor: {$p['supervisor_name']}\n"
             . "Time: {$p['message_time']}\n"
             . "{$attText}\n"
             . "Please log in to GradTrack to read and reply:\n"
             . "{$p['conversation_url']}\n\n"
             . "GradTrack FYP Management System";
    }
}
