<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

class NotificationController
{
    /**
     * User Notifications Inbox.
     */
    public function index(Request $req): void
    {
        $user = Auth::user();
        $filter = $req->get('filter', 'all');

        $where = "WHERE `user_id` = ?";
        $params = [$user['id']];

        if ($filter === 'unread') {
            $where .= " AND `read_at` IS NULL";
        }

        $sql = "SELECT * FROM `notifications` 
                {$where} 
                ORDER BY `created_at` DESC 
                LIMIT 50";
        $notifications = Database::fetchAll($sql, $params);

        $unreadCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `notifications` WHERE `user_id` = ? AND `read_at` IS NULL",
            [$user['id']]
        );

        View::render('notifications/index', [
            'user' => $user,
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'selectedFilter' => $filter,
        ]);
    }

    /**
     * Mark a single notification as read.
     */
    public function markRead(Request $req, string $id): void
    {
        $isAjax = $req->isAjax();

        if (!Csrf::validate($req->input('csrf_token') ?? $req->header('X-CSRF-TOKEN'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/notifications');
            return;
        }

        $notifId = (int)$id;
        $user = Auth::user();

        Database::execute(
            "UPDATE `notifications` SET `read_at` = UTC_TIMESTAMP() WHERE `id` = ? AND `user_id` = ?",
            [$notifId, $user['id']]
        );

        $unreadCount = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `notifications` WHERE `user_id` = ? AND `read_at` IS NULL",
            [$user['id']]
        );

        if ($isAjax) {
            Response::json([
                'success' => true,
                'message' => 'Notification marked as read.',
                'id' => $notifId,
                'unread_count' => $unreadCount,
            ]);
            return;
        }

        Session::flash('success', 'Notification marked as read.');
        $redirect = $req->input('redirect_url');
        if (empty($redirect)) {
            $referer = $req->header('Referer');
            $redirect = !empty($referer) ? $referer : '/notifications';
        }
        Response::redirect($redirect);
    }

    /**
     * Mark all notifications as read for current user.
     */
    public function markAllRead(Request $req): void
    {
        $isAjax = $req->isAjax();

        if (!Csrf::validate($req->input('csrf_token') ?? $req->header('X-CSRF-TOKEN'))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/notifications');
            return;
        }

        $user = Auth::user();

        Database::execute(
            "UPDATE `notifications` SET `read_at` = UTC_TIMESTAMP() WHERE `user_id` = ? AND `read_at` IS NULL",
            [$user['id']]
        );

        if ($isAjax) {
            Response::json([
                'success' => true,
                'message' => 'All notifications marked as read.',
                'unread_count' => 0,
            ]);
            return;
        }

        Session::flash('success', 'All notifications marked as read.');
        $redirect = $req->input('redirect_url');
        if (empty($redirect)) {
            $referer = $req->header('Referer');
            $redirect = !empty($referer) ? $referer : '/notifications';
        }
        Response::redirect($redirect);
    }

    /**
     * JSON API for navbar notification badge polling.
     */
    public function unreadCount(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::json(['unread_count' => 0]);
        }

        $count = (int)Database::fetchColumn(
            "SELECT COUNT(*) FROM `notifications` WHERE `user_id` = ? AND `read_at` IS NULL",
            [$user['id']]
        );

        Response::json(['unread_count' => $count]);
    }
}
