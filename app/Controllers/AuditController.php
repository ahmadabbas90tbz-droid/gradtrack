<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Services\AuditService;

class AuditController
{
    /**
     * Institutional Audit Log Dashboard.
     */
    public function index(Request $req): void
    {
        $filters = [
            'search' => $req->query('search', ''),
            'action' => $req->query('action', ''),
            'role' => $req->query('role', ''),
            'actor_id' => $req->query('actor_id', ''),
            'date_from' => $req->query('date_from', ''),
            'date_to' => $req->query('date_to', ''),
        ];

        $page = (int)$req->query('page', 1);
        $perPage = 25;

        $auditData = AuditService::getLogs($filters, $page, $perPage);
        $activityTypes = AuditService::getActivityTypes();
        $actors = AuditService::getActors();

        View::render('admin/audit_logs', [
            'logs' => $auditData['logs'],
            'total' => $auditData['total'],
            'page' => $auditData['page'],
            'totalPages' => $auditData['total_pages'],
            'perPage' => $auditData['per_page'],
            'filters' => $filters,
            'activityTypes' => $activityTypes,
            'actors' => $actors,
            'title' => 'Admin Audit Logs',
            'adminUser' => Auth::user(),
        ]);
    }
}
