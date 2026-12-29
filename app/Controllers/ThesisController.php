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
use App\Services\ChatService;
use App\Services\ClassService;
use App\Services\ThesisService;
use RuntimeException;
use Throwable;

/**
 * ThesisController
 *
 * Handles student documentation submission, supervisor review workflows,
 * PDF downloads and secure inline previews.
 */
class ThesisController
{
    /**
     * Student view of the Final Documentation submission dashboard.
     */
    public function showStudentThesis(Request $req): void
    {
        $user = Auth::user();
        if (!$user || $user['role'] !== 'student') {
            Response::redirect('/login');
        }

        $studentId = (int)$user['id'];
        $stGroup = ChatService::resolveStudentGroup($studentId);

        if (!$stGroup || empty($stGroup['id'])) {
            Session::flash('error', 'You must be an active member of an approved FYP group to access the Final Documentation dashboard.');
            Response::redirect('/student/dashboard');
        }

        $groupId = (int)$stGroup['id'];

        try {
            $data = ThesisService::getThesisDetails($groupId, $studentId, 'student');
            if (!$data) {
                Session::flash('error', 'Unable to retrieve documentation information for your group.');
                Response::redirect('/student/dashboard');
            }

            View::render('student/thesis/index', array_merge($data, [
                'user' => $user,
                'title' => 'Final Documentation Submission — GradTrack',
            ]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/dashboard');
        }
    }

    /**
     * Group Leader submits or resubmits the Final Documentation PDF.
     */
    public function submitStudentThesis(Request $req): void
    {
        $user = Auth::user();
        if (!$user || $user['role'] !== 'student') {
            Response::redirect('/login');
        }

        if (!Csrf::validate($req->post('csrf_token', ''))) {
            Session::flash('error', 'Security validation (CSRF) failed. Please refresh the page and try again.');
            Response::redirect('/student/thesis');
        }

        $studentId = (int)$user['id'];
        $stGroup = ChatService::resolveStudentGroup($studentId);

        if (!$stGroup || empty($stGroup['id'])) {
            Session::flash('error', 'You are not assigned to an active FYP group.');
            Response::redirect('/student/dashboard');
        }

        $groupId = (int)$stGroup['id'];
        $file = $_FILES['thesis_pdf'] ?? [];

        try {
            $result = ThesisService::submitThesis($groupId, $studentId, $req->all(), $file);
            Session::flash('success', $result['message']);
            Response::redirect('/student/thesis');
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/thesis');
        }
    }

    /**
     * Supervisor documentation review directory / queue.
     */
    public function indexSupervisorReviews(Request $req): void
    {
        $user = Auth::user();
        if (!$user || ($user['role'] !== 'supervisor' && $user['role'] !== 'admin')) {
            Response::redirect('/login');
        }

        $supervisorId = (int)$user['id'];
        $status = $req->get('status', 'all');
        $classId = (int)$req->get('class_id', 0);
        $search = trim($req->get('search', ''));

        // Fetch classes for filter
        $classes = ClassService::getSupervisorClasses($supervisorId);

        $queue = ThesisService::getSupervisorThesisQueue($supervisorId, [
            'status' => $status,
            'class_id' => $classId,
            'search' => $search,
        ]);

        // KPI Counts
        $allQueue = ThesisService::getSupervisorThesisQueue($supervisorId);
        $metrics = [
            'total' => count($allQueue),
            'total_groups' => count($allQueue),
            'pending_review' => 0,
            'revision_required' => 0,
            'rejected' => 0,
            'approved' => 0,
            'not_submitted' => 0,
        ];

        foreach ($allQueue as $item) {
            $st = $item['thesis_status'] ?? 'not_submitted';
            if ($st === 'rejected' || $st === 'revision_required') {
                $metrics['revision_required']++;
                $metrics['rejected']++;
            } elseif (isset($metrics[$st])) {
                $metrics[$st]++;
            } else {
                $metrics['not_submitted']++;
            }
        }

        View::render('supervisor/thesis/index', [
            'user' => $user,
            'classes' => $classes,
            'queue' => $queue,
            'groups' => $queue,
            'metrics' => $metrics,
            'filters' => [
                'status' => $status,
                'class_id' => $classId,
                'search' => $search,
            ],
            'selectedStatus' => $status,
            'selectedClassId' => $classId,
            'search' => $search,
            'title' => 'Final Documentation Reviews — Faculty Directory',
        ]);
    }

    /**
     * Detailed documentation review page for a specific group.
     */
    public function showSupervisorReview(Request $req, array $params): void
    {
        $user = Auth::user();
        if (!$user || ($user['role'] !== 'supervisor' && $user['role'] !== 'admin')) {
            Response::redirect('/login');
        }

        $groupId = (int)($params['groupId'] ?? 0);
        if ($groupId <= 0) {
            Session::flash('error', 'Invalid FYP group specified.');
            Response::redirect('/supervisor/thesis-reviews');
        }

        try {
            $data = ThesisService::getThesisDetails($groupId, (int)$user['id'], $user['role']);
            if (!$data) {
                Session::flash('error', 'FYP group or documentation record not found.');
                Response::redirect('/supervisor/thesis-reviews');
            }

            if (!$data['is_supervisor'] && $user['role'] !== 'admin') {
                Session::flash('error', 'Forbidden: You are not authorized to review the documentation for this class.');
                Response::redirect('/supervisor/thesis-reviews');
            }

            View::render('supervisor/thesis/review', array_merge($data, [
                'user' => $user,
                'title' => "Review Documentation — {$data['group']['group_code']}",
            ]));
        } catch (Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/thesis-reviews');
        }
    }

    /**
     * Supervisor records a formal review decision (Approve or Reject with mandatory written feedback).
     */
    public function processSupervisorReview(Request $req, array $params): void
    {
        $user = Auth::user();
        if (!$user || ($user['role'] !== 'supervisor' && $user['role'] !== 'admin')) {
            Response::redirect('/login');
            return;
        }

        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');
        $groupId = (int)($params['groupId'] ?? 0);

        if (!Csrf::validate($req->post('csrf_token', '') ?: ($req->header('X-CSRF-TOKEN') ?? ''))) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Security validation (CSRF) failed.'], 403);
                return;
            }
            Session::flash('error', 'Security validation (CSRF) failed. Please refresh and try again.');
            Response::redirect("/supervisor/thesis-reviews/{$groupId}");
            return;
        }

        $submissionId = (int)$req->post('submission_id', 0);
        $versionId = (int)$req->post('version_id', 0);
        $decision = trim((string)$req->post('decision', ''));
        $feedbackText = trim((string)$req->post('feedback_text', ''));

        try {
            $result = ThesisService::reviewThesis(
                $submissionId,
                $versionId,
                (int)$user['id'],
                $decision,
                $feedbackText
            );

            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'decision' => $decision,
                    'status' => ($decision === 'approved') ? 'approved' : 'rejected',
                ]);
                return;
            }

            Session::flash('success', $result['message']);
            Response::redirect("/supervisor/thesis-reviews/{$groupId}");
        } catch (Throwable $e) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
            Response::redirect("/supervisor/thesis-reviews/{$groupId}");
        }
    }

    /**
     * Download authorized documentation PDF file attachment.
     */
    public function downloadThesisFile(Request $req, array $params): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
        }

        $versionId = (int)($params['versionId'] ?? 0);
        if ($versionId <= 0) {
            http_response_code(400);
            echo "Invalid documentation version ID.";
            exit;
        }

        try {
            $stream = ThesisService::getThesisFileStream($versionId, (int)$user['id'], $user['role']);
            $this->streamPdf($stream['file_path'], $stream['original_name'], true);
        } catch (Throwable $e) {
            http_response_code(403);
            echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            exit;
        }
    }

    /**
     * Inline preview of authorized documentation PDF.
     */
    public function previewThesisFile(Request $req, array $params): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
        }

        $versionId = (int)($params['versionId'] ?? 0);
        if ($versionId <= 0) {
            http_response_code(400);
            echo "Invalid documentation version ID.";
            exit;
        }

        try {
            $stream = ThesisService::getThesisFileStream($versionId, (int)$user['id'], $user['role']);
            $this->streamPdf($stream['file_path'], $stream['original_name'], false);
        } catch (Throwable $e) {
            http_response_code(403);
            echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            exit;
        }
    }

    /**
     * Helper to stream PDF files with security headers.
     */
    private function streamPdf(string $filePath, string $filename, bool $asAttachment): void
    {
        if (!file_exists($filePath)) {
            http_response_code(404);
            echo "File not found on server.";
            exit;
        }

        // Clean output buffers
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $disposition = $asAttachment ? 'attachment' : 'inline';
        $safeName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
        if (!str_ends_with(strtolower($safeName), '.pdf')) {
            $safeName .= '.pdf';
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: private, no-transform, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');

        readfile($filePath);
        exit;
    }
}
