<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ReportService;

class ReportController
{
    /**
     * Reports index directory listing available reports based on user role.
     */
    public function index(Request $req): void
    {
        $role = Auth::role();
        $reports = ReportService::getAvailableReports($role);

        // Group by category
        $categorized = [];
        foreach ($reports as $key => $rep) {
            $cat = $rep['category'] ?? 'General Reports';
            $categorized[$cat][$key] = $rep;
        }

        View::render('reports/index', [
            'role' => $role,
            'categorized' => $categorized,
            'title' => 'Reports Management',
        ]);
    }

    /**
     * Interactive HTML report view.
     */
    public function view(Request $req): void
    {
        $role = Auth::role();
        $userId = Auth::id();
        $reportKey = $req->query('key', '');

        $available = ReportService::getAvailableReports($role);
        if (!isset($available[$reportKey])) {
            Session::flash('error', 'Selected report is not available or you are not authorized to view it.');
            Response::redirect('/reports');
        }

        $filters = [
            'department_id' => $req->query('department_id', ''),
            'academic_session' => $req->query('academic_session', ''),
            'cohort_id' => $req->query('cohort_id', ''),
            'class_id' => $req->query('class_id', ''),
            'supervisor_id' => $req->query('supervisor_id', ''),
            'group_id' => $req->query('group_id', ''),
            'date_from' => $req->query('date_from', ''),
            'date_to' => $req->query('date_to', ''),
        ];

        try {
            $report = ReportService::generateReport($reportKey, $role, $userId, $filters);
        } catch (\Throwable $e) {
            Session::flash('error', 'Error generating report: ' . $e->getMessage());
            Response::redirect('/reports');
        }

        // Available filter options based on role
        $departments = ($role === 'admin') ? Database::fetchAll("SELECT `id`, `name`, `code` FROM `departments` ORDER BY `name` ASC") : [];
        $sessions = Database::fetchAll("SELECT DISTINCT `academic_session` FROM `fyp_classes` WHERE `academic_session` IS NOT NULL ORDER BY `academic_session` DESC");

        View::render('reports/view', [
            'report' => $report,
            'filters' => $filters,
            'departments' => $departments,
            'sessions' => $sessions,
            'role' => $role,
            'title' => $report['title'],
        ]);
    }

    /**
     * Export report data as CSV file with UTF-8 BOM and formula injection protection.
     */
    public function exportCsv(Request $req): void
    {
        $role = Auth::role();
        $userId = Auth::id();
        $reportKey = $req->query('key', '');

        $available = ReportService::getAvailableReports($role);
        if (!isset($available[$reportKey])) {
            Response::error('Unauthorized report export request.', 403);
        }

        $filters = [
            'department_id' => $req->query('department_id', ''),
            'academic_session' => $req->query('academic_session', ''),
            'cohort_id' => $req->query('cohort_id', ''),
            'class_id' => $req->query('class_id', ''),
            'supervisor_id' => $req->query('supervisor_id', ''),
            'date_from' => $req->query('date_from', ''),
            'date_to' => $req->query('date_to', ''),
        ];

        try {
            $report = ReportService::generateReport($reportKey, $role, $userId, $filters);
            $csv = ReportService::exportToCsv($report);

            $filename = 'GradTrack_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $reportKey) . '_' . date('Ymd_His') . '.csv';

            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: max-age=0, no-cache, no-store, must-revalidate');
            header('Pragma: no-cache');
            echo $csv;
            exit;
        } catch (\Throwable $e) {
            Response::error('Failed to export CSV: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Clean print-friendly report view suitable for browser print-to-PDF.
     */
    public function printReport(Request $req): void
    {
        $role = Auth::role();
        $userId = Auth::id();
        $reportKey = $req->query('key', '');

        $available = ReportService::getAvailableReports($role);
        if (!isset($available[$reportKey])) {
            Response::error('Unauthorized report print request.', 403);
        }

        $filters = [
            'department_id' => $req->query('department_id', ''),
            'academic_session' => $req->query('academic_session', ''),
            'cohort_id' => $req->query('cohort_id', ''),
            'class_id' => $req->query('class_id', ''),
            'supervisor_id' => $req->query('supervisor_id', ''),
            'date_from' => $req->query('date_from', ''),
            'date_to' => $req->query('date_to', ''),
        ];

        try {
            $report = ReportService::generateReport($reportKey, $role, $userId, $filters);
            $settings = \App\Services\SettingsService::getAllSettings();

            // Render with null layout for raw printable page
            View::render('reports/print', [
                'report' => $report,
                'settings' => $settings,
                'title' => $report['title'],
            ], null);
        } catch (\Throwable $e) {
            Response::error('Failed to prepare printable report: ' . $e->getMessage(), 500);
        }
    }
}
