<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

class AuditService
{
    /**
     * Fetch paginated audit logs with search, user, role, action, and date range filters.
     */
    public static function getLogs(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];

        // Keyword Search
        if (!empty($filters['search'])) {
            $searchTerm = '%' . trim($filters['search']) . '%';
            $where[] = "(al.`action` LIKE ? OR al.`subject_type` LIKE ? OR al.`change_summary_json` LIKE ? OR u.`name` LIKE ? OR u.`email` LIKE ?)";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        // Action Filter
        if (!empty($filters['action'])) {
            $where[] = "al.`action` = ?";
            $params[] = $filters['action'];
        }

        // Role Filter
        if (!empty($filters['role'])) {
            $where[] = "u.`role` = ?";
            $params[] = $filters['role'];
        }

        // Actor User ID Filter
        if (!empty($filters['actor_id'])) {
            $where[] = "al.`actor_user_id` = ?";
            $params[] = (int)$filters['actor_id'];
        }

        // Date Range
        if (!empty($filters['date_from'])) {
            $where[] = "al.`created_at` >= ?";
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $where[] = "al.`created_at` <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        $whereClause = implode(' AND ', $where);

        // Count Total Records
        $countSql = "
            SELECT COUNT(al.`id`)
            FROM `audit_logs` al
            LEFT JOIN `users` u ON al.`actor_user_id` = u.`id`
            WHERE {$whereClause}
        ";
        $total = (int)Database::fetchColumn($countSql, $params);

        // Fetch Page Records
        $sql = "
            SELECT 
                al.`id`, al.`actor_user_id`, al.`action`, al.`subject_type`,
                al.`subject_id`, al.`change_summary_json`, al.`ip_address`, al.`created_at`,
                u.`name` AS `actor_name`, u.`email` AS `actor_email`, u.`role` AS `actor_role`
            FROM `audit_logs` al
            LEFT JOIN `users` u ON al.`actor_user_id` = u.`id`
            WHERE {$whereClause}
            ORDER BY al.`created_at` DESC, al.`id` DESC
            LIMIT {$perPage} OFFSET {$offset}
        ";

        $logs = Database::fetchAll($sql, $params);

        // Sanitize and format log summaries
        foreach ($logs as &$log) {
            $log['safe_summary'] = self::maskSensitiveData($log['change_summary_json']);
        }

        $totalPages = (int)ceil($total / $perPage);

        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'logs' => $logs,
        ];
    }

    /**
     * Get unique activity action types recorded in audit logs.
     */
    public static function getActivityTypes(): array
    {
        return Database::fetchAll("
            SELECT DISTINCT `action`
            FROM `audit_logs`
            ORDER BY `action` ASC
        ");
    }

    /**
     * Get actors who have recorded audit logs.
     */
    public static function getActors(): array
    {
        return Database::fetchAll("
            SELECT DISTINCT u.`id`, u.`name`, u.`email`, u.`role`
            FROM `audit_logs` al
            JOIN `users` u ON al.`actor_user_id` = u.`id`
            ORDER BY u.`name` ASC
        ");
    }

    /**
     * Mask sensitive fields in JSON audit payload (passwords, tokens, credentials, secret keys).
     */
    public static function maskSensitiveData(string $jsonString): array
    {
        $data = json_decode($jsonString, true);
        if (!is_array($data)) {
            return ['raw' => $jsonString];
        }

        $sensitiveKeys = ['password', 'password_hash', 'token', 'token_hash', 'secret', 'smtp_password', 'key', 'auth_token'];

        $masker = function (&$arr) use (&$masker, $sensitiveKeys) {
            foreach ($arr as $k => &$v) {
                if (is_array($v)) {
                    $masker($v);
                } elseif (is_string($k) && in_array(strtolower($k), $sensitiveKeys, true)) {
                    $v = '******** [PROTECTED]';
                }
            }
        };

        $masker($data);
        return $data;
    }
}
