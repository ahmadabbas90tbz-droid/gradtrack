<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\ClassService;
use App\Services\ProposalDeadlineService;
use App\Services\ProposalService;
use RuntimeException;

class ProposalController
{
    /**
     * Supervisor Proposal Management directory and review queue.
     */
    public function index(Request $req): void
    {
        $user = Auth::user();
        $classId = (int)$req->get('class_id', 0);
        $status = $req->get('status', 'all');
        $search = trim($req->get('search', ''));

        // Fetch supervisor classes for filter
        $classes = ClassService::getSupervisorClasses($user['id']);

        // Fetch proposals
        $proposals = ProposalService::getSupervisorProposals($user['id'], [
            'class_id' => $classId ?: null,
            'status' => $status,
            'search' => $search,
        ]);

        // Calculate KPI summary counts
        $allProposals = ProposalService::getSupervisorProposals($user['id']);
        $metrics = [
            'total_groups' => count($allProposals),
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0,
            'not_submitted' => 0,
        ];
        foreach ($allProposals as $p) {
            $st = $p['proposal_status'] ?? 'not_submitted';
            if (isset($metrics[$st])) {
                $metrics[$st]++;
            } else {
                $metrics['not_submitted']++;
            }
        }

        // Fetch pending change requests for supervisor review queue
        $pendingChangeRequests = ProposalService::getPendingChangeRequests($user['id']);

        // Fetch common initial proposal deadline and covered counts
        $proposalDeadline = ProposalDeadlineService::getSupervisorCommonDeadline((int)$user['id']);

        View::render('supervisor/proposals/index', [
            'user' => $user,
            'classes' => $classes,
            'proposals' => $proposals,
            'metrics' => $metrics,
            'pendingChangeRequests' => $pendingChangeRequests,
            'proposalDeadline' => $proposalDeadline,
            'selectedClassId' => $classId,
            'selectedStatus' => $status,
            'search' => $search,
        ]);
    }

    /**
     * Supervisor sets, updates, or extends the common initial proposal submission deadline.
     */
    public function setDeadline(Request $req): void
    {
        $isAjax = $req->isJson() || $req->isAjax() || $req->header('X-Requested-With') === 'XMLHttpRequest';
        $token = $req->post('csrf_token') ?? $req->post('_csrf_token') ?? $req->header('X-CSRF-TOKEN');
        if (!Csrf::validate($token)) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token. Please refresh and try again.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token. Please refresh and try again.');
            Response::redirect('/supervisor/proposals');
            return;
        }

        $deadlineAt = trim((string)$req->post('deadline_at', ''));
        $notes = trim((string)$req->post('notes', ''));
        $redirect = $req->post('redirect') ?: '/supervisor/proposals';

        try {
            $result = ProposalDeadlineService::setSupervisorCommonDeadline(
                Auth::id(),
                $deadlineAt,
                $notes ?: null
            );

            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'deadline_formatted' => $result['deadline_formatted'],
                    'affected_count' => $result['affected_count'],
                ]);
                return;
            }

            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirect);
    }

    /**
     * Detailed project view of a submitted FYP proposal.
     * Displays all project submission details (title, summary, objectives, team members, submission metadata)
     * and embeds the submitted PDF document directly on the page for inline viewing without downloading.
     */
    public function show(Request $req, array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $versionId = (int)$req->get('version_id', 0);
        $user = Auth::user();

        try {
            $data = ProposalService::getProposalDetail($id, $user['id'], $versionId ?: null);
            if (!$data) {
                Session::flash('error', 'Proposal not found or you are not authorized to view it.');
                Response::redirect('/supervisor/proposals');
            }

            $proposalId = (int)($data['proposal']['proposal_id'] ?? $id);
            $deadlineHistory = ProposalDeadlineService::getProposalDeadlineHistory($proposalId);
            $supervisorDeadline = ProposalDeadlineService::getSupervisorCommonDeadline((int)$user['id']);

            View::render('supervisor/proposals/show', array_merge($data, [
                'user' => $user,
                'deadlineHistory' => $deadlineHistory,
                'supervisorDeadline' => $supervisorDeadline,
            ]));
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/proposals');
        }
    }

    /**
     * Supervisor reviews a proposal version (Approve or Reject).
     */
    public function review(Request $req, array $params): void
    {
        $isAjax = $req->isJson() || $req->header('X-Requested-With') === 'XMLHttpRequest' || str_contains($req->header('Accept') ?? '', 'application/json');

        $token = $req->post('csrf_token') ?? $req->post('_csrf_token') ?? $req->header('X-CSRF-TOKEN');
        if (!Csrf::validate($token)) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token. Please try again.');
            Response::redirect('/supervisor/proposals');
            return;
        }

        $versionId = (int)($params['id'] ?? 0);
        $decision = trim((string)$req->post('decision', ''));
        $feedback = trim((string)$req->post('feedback_text', ''));
        $resubmissionDeadline = trim((string)$req->post('resubmission_deadline', ''));
        $redirect = $req->post('redirect') ?: '/supervisor/proposals';

        if ($decision === 'rejected' && empty($resubmissionDeadline)) {
            $err = 'A mandatory resubmission deadline (future date and time) is required when rejecting a proposal.';
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $err], 422);
                return;
            }
            Session::flash('error', $err);
            Response::redirect($redirect);
            return;
        }

        try {
            $result = ProposalService::reviewProposal(
                Auth::id(),
                $versionId,
                $decision,
                $feedback,
                $resubmissionDeadline ?: null
            );

            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'message' => $result['message'],
                    'decision' => $decision,
                    'group_id' => $result['group_id'] ?? null,
                    'resubmission_deadline' => $result['resubmission_deadline'] ?? null,
                ]);
                return;
            }

            Session::flash('success', $result['message'] . ($decision === 'approved' ? " (The project proposal is now approved. You can separately review and approve or request revisions on the proposed weekly project plan.)" : ""));
        } catch (\Throwable $e) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirect);
    }

    /**
     * Download a single group's latest proposal PDF.
     * Enforces group-based naming (e.g. group1.pdf).
     */
    public function downloadSingle(Request $req, array $params): void
    {
        $groupId = (int)($params['id'] ?? 0);
        $user = Auth::user();

        try {
            $file = ProposalService::getLatestGroupProposalFile(
                $user['id'],
                $user['role'],
                $groupId
            );

            $this->streamPdf($file['file_path'], $file['download_filename'], true);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/proposals');
        }
    }

    /**
     * Download a specific proposal version PDF (by version ID).
     */
    public function downloadVersion(Request $req, array $params): void
    {
        $versionId = (int)($params['id'] ?? 0);
        $user = Auth::user();

        try {
            $file = ProposalService::getProposalFile(
                $user['id'],
                $user['role'],
                $versionId,
                true
            );

            $this->streamPdf($file['file_path'], $file['download_filename'], true);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'PDF not available') !== false) {
                Response::error('PDF not available for this proposal version. No uploaded PDF file is attached or the stored file could not be found.', 404);
                return;
            }
            if (stripos($msg, 'Forbidden') !== false) {
                Response::error($msg, 403);
                return;
            }
            Session::flash('error', $msg);
            $redirect = ($user['role'] === 'supervisor') ? '/supervisor/proposals' : '/student/dashboard';
            Response::redirect($redirect);
        }
    }

    /**
     * Preview proposal PDF inline in browser.
     */
    public function preview(Request $req, array $params): void
    {
        $versionId = (int)($params['id'] ?? 0);
        $user = Auth::user();

        try {
            $file = ProposalService::getProposalFile(
                $user['id'],
                $user['role'],
                $versionId,
                false
            );

            $this->streamPdf($file['file_path'], $file['download_filename'], false);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, 'PDF not available') !== false) {
                Response::error('PDF not available for this proposal version. No uploaded PDF file is attached or the stored file could not be found.', 404);
                return;
            }
            if (stripos($msg, 'Forbidden') !== false) {
                Response::error($msg, 403);
                return;
            }
            Session::flash('error', $msg);
            $redirect = ($user['role'] === 'supervisor') ? '/supervisor/proposals' : '/student/dashboard';
            Response::redirect($redirect);
        }
    }

    /**
     * Bulk ZIP download for selected or all groups under supervisor.
     */
    public function bulkDownload(Request $req): void
    {
        $user = Auth::user();

        // Support both POST (form submission with checkboxes) and GET (download all)
        if ($req->isPost()) {
            $token = $req->post('csrf_token') ?? $req->post('_csrf_token');
            if (!Csrf::validate($token)) {
                Session::flash('error', 'Invalid security token.');
                Response::redirect('/supervisor/proposals');
            }
            $action = $req->post('bulk_action', 'selected');
            $groupIds = $req->post('group_ids', []);
            if (!is_array($groupIds)) {
                $groupIds = [];
            }
            $groupIds = array_map('intval', array_filter($groupIds));

            if ($action === 'selected' && empty($groupIds)) {
                Session::flash('error', 'Please select at least one group using the checkboxes to download proposals.');
                Response::redirect('/supervisor/proposals');
            }

            if ($action === 'all') {
                $groupIds = []; // Empty means all authorized groups
            }
        } else {
            // GET /supervisor/proposals/download-all
            $groupIds = [];
        }

        try {
            $result = ProposalService::generateProposalsZip($user['id'], $groupIds);

            if (!$result['success']) {
                $msg = $result['message'];
                if (!empty($result['skipped_groups'])) {
                    $msg .= ' (e.g. ' . implode(', ', array_slice($result['skipped_groups'], 0, 3)) . ')';
                }
                Session::flash('error', $msg);
                Response::redirect('/supervisor/proposals');
            }

            $zipPath = $result['zip_path'];
            $zipFilename = $result['zip_filename'];

            if (!file_exists($zipPath)) {
                Session::flash('error', 'Generated ZIP archive could not be located.');
                Response::redirect('/supervisor/proposals');
            }

            // Clean output buffer before streaming ZIP binary
            if (ob_get_level()) {
                ob_end_clean();
            }

            // Stream ZIP archive to client
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
            header('Content-Length: ' . filesize($zipPath));
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');

            readfile($zipPath);

            // Clean up temporary ZIP file securely
            @unlink($zipPath);
            exit;
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/proposals');
        }
    }

    /**
     * Group Leader submits or resubmits FYP proposal (or saves draft).
     */
    public function submit(Request $req): void
    {
        $isAjax = $req->isJson() || $req->isAjax();
        $token = $req->post('csrf_token') ?? $req->post('_csrf_token') ?? $req->header('X-CSRF-TOKEN');
        if (!Csrf::validate($token)) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => 'Invalid security token. Please try again.'], 403);
                return;
            }
            Session::flash('error', 'Invalid security token. Please try again.');
            Response::redirect('/student/dashboard');
            return;
        }

        $isDraft = ($req->post('is_draft') == 1 || $req->post('action') === 'draft');
        $title = trim($req->post('title', '') ?: $req->post('project_title', ''));
        $introduction = trim($req->post('introduction', '') ?: ($req->post('description', '') ?: $req->post('summary', '')));
        $problemStatement = trim($req->post('problem_statement', ''));
        $objective = trim($req->post('objective', '') ?: $req->post('objectives', ''));
        $scope = trim($req->post('scope', ''));
        $methodology = trim($req->post('methodology', ''));
        $resources = trim($req->post('resources', ''));
        $projectTimeline = trim($req->post('project_timeline', ''));
        $estimatedBudget = trim($req->post('estimated_budget', ''));
        $conclusion = trim($req->post('conclusion', ''));

        // Optional legacy fields
        $technologies = trim($req->post('technologies', ''));
        $expectedOutcomes = trim($req->post('expected_outcomes', ''));
        $additionalNotes = trim($req->post('additional_notes', ''));

        $file = $_FILES['proposal_pdf'] ?? [];

        try {
            $result = ProposalService::submitProposal(
                Auth::id(),
                [
                    'title' => $title,
                    'project_title' => $title,
                    'introduction' => $introduction,
                    'summary' => $introduction,
                    'description' => $introduction,
                    'problem_statement' => $problemStatement,
                    'objective' => $objective,
                    'objectives' => $objective,
                    'scope' => $scope,
                    'methodology' => $methodology,
                    'resources' => $resources,
                    'project_timeline' => $projectTimeline,
                    'estimated_budget' => $estimatedBudget,
                    'conclusion' => $conclusion,
                    'technologies' => $technologies,
                    'expected_outcomes' => $expectedOutcomes,
                    'additional_notes' => $additionalNotes,
                ],
                $file,
                $isDraft
            );

            if ($isAjax) {
                Response::json([
                    'success' => true,
                    'is_draft' => $isDraft,
                    'message' => $result['message'],
                    'proposal_id' => $result['proposal_id'],
                    'version_id' => $result['version_id'],
                    'version_no' => $result['version_no'],
                ]);
                return;
            }

            Session::flash('success', $result['message']);
            Response::redirect('/student/proposal');
            return;
        } catch (\Throwable $e) {
            if ($isAjax) {
                Response::json(['success' => false, 'error' => $e->getMessage()], 422);
                return;
            }

            Session::flashOldInput($req->all());
            Session::flashErrors(['general' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/proposal');
            return;
        }
    }

    /**
     * Group Leader displays proposal change request form for approved proposal.
     */
    public function showChangeRequestForm(Request $req): void
    {
        $user = Auth::user();

        try {
            $data = ProposalService::getStudentProposalData((int)$user['id']);
            if (empty($data['group'])) {
                Session::flash('error', 'You must belong to an FYP group to access this page.');
                Response::redirect('/student/dashboard');
                return;
            }

            if (empty($data['is_leader']) && empty($data['is_solo'])) {
                Session::flash('error', 'Only the designated Group Leader can request changes to an approved proposal.');
                Response::redirect('/student/dashboard');
                return;
            }

            if (empty($data['proposal']) || ($data['proposal']['status'] ?? '') !== 'approved') {
                Session::flash('error', 'You can only request changes for an officially approved proposal.');
                Response::redirect('/student/dashboard');
                return;
            }

            if (!empty($data['pending_change_request'])) {
                Session::flash('info', 'A proposal change request is already awaiting supervisor review. You cannot submit another until it is resolved.');
                Response::redirect('/student/dashboard');
                return;
            }

            View::render('student/proposal/change_request', [
                'user' => $user,
                'data' => $data,
                'currentVersion' => $data['current_version'],
                'group' => $data['group'],
            ]);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/dashboard');
        }
    }

    /**
     * Group Leader submits proposal change request.
     */
    public function submitChangeRequest(Request $req): void
    {
        $token = $req->post('csrf_token') ?? $req->post('_csrf_token');
        if (!Csrf::validate($token)) {
            Session::flash('error', 'Invalid security token. Please try again.');
            Response::redirect('/student/dashboard');
            return;
        }

        $changeReason = trim($req->post('change_reason', ''));
        if (empty($changeReason) || strlen($changeReason) < 10) {
            Session::flashOldInput($req->all());
            Session::flashErrors(['change_reason' => 'Please provide a clear reason for the requested changes (minimum 10 characters).']);
            Session::flash('error', 'Please provide a clear reason for the requested changes (minimum 10 characters).');
            Response::redirect('/student/proposals/change-request');
            return;
        }

        $title = trim($req->post('title', '') ?: $req->post('project_title', ''));
        $introduction = trim($req->post('introduction', '') ?: ($req->post('description', '') ?: $req->post('summary', '')));
        $problemStatement = trim($req->post('problem_statement', ''));
        $objective = trim($req->post('objective', '') ?: $req->post('objectives', ''));
        $scope = trim($req->post('scope', ''));
        $methodology = trim($req->post('methodology', ''));
        $resources = trim($req->post('resources', ''));
        $projectTimeline = trim($req->post('project_timeline', ''));
        $estimatedBudget = trim($req->post('estimated_budget', ''));
        $conclusion = trim($req->post('conclusion', ''));

        // Optional legacy fields
        $technologies = trim($req->post('technologies', ''));
        $expectedOutcomes = trim($req->post('expected_outcomes', ''));
        $additionalNotes = trim($req->post('additional_notes', ''));

        $file = $_FILES['proposal_pdf'] ?? [];

        try {
            $result = ProposalService::submitChangeRequest(
                Auth::id(),
                [
                    'title' => $title,
                    'project_title' => $title,
                    'introduction' => $introduction,
                    'summary' => $introduction,
                    'description' => $introduction,
                    'problem_statement' => $problemStatement,
                    'objective' => $objective,
                    'objectives' => $objective,
                    'scope' => $scope,
                    'methodology' => $methodology,
                    'resources' => $resources,
                    'project_timeline' => $projectTimeline,
                    'estimated_budget' => $estimatedBudget,
                    'conclusion' => $conclusion,
                    'technologies' => $technologies,
                    'expected_outcomes' => $expectedOutcomes,
                    'additional_notes' => $additionalNotes,
                    'change_reason' => $changeReason,
                ],
                $file
            );

            Session::flash('success', $result['message']);
            Response::redirect('/student/dashboard');
            return;
        } catch (\Throwable $e) {
            Session::flashOldInput($req->all());
            Session::flashErrors(['general' => $e->getMessage()]);
            Session::flash('error', $e->getMessage());
            Response::redirect('/student/proposals/change-request');
            return;
        }
    }

    /**
     * Supervisor views list of pending proposal change requests.
     */
    public function showChangeRequests(Request $req): void
    {
        $user = Auth::user();
        $changeRequests = ProposalService::getPendingChangeRequests($user['id']);

        View::render('supervisor/proposals/change_requests', [
            'user' => $user,
            'changeRequests' => $changeRequests,
        ]);
    }

    /**
     * Supervisor views side-by-side comparison screen for a change request.
     */
    public function showChangeRequest(Request $req, array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $user = Auth::user();

        try {
            $data = ProposalService::getChangeRequestDetail($user['id'], $id);
            View::render('supervisor/proposals/review_change', [
                'user' => $user,
                'data' => $data,
            ]);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/supervisor/proposals');
        }
    }

    /**
     * Supervisor processes review (Accept or Decline) for a proposal change request.
     */
    public function processChangeRequestReview(Request $req, array $params): void
    {
        $token = $req->post('csrf_token') ?? $req->post('_csrf_token');
        if (!Csrf::validate($token)) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/supervisor/proposals');
        }

        $id = (int)($params['id'] ?? 0);
        $decision = trim($req->post('decision', ''));
        $feedback = trim($req->post('feedback_text', ''));

        try {
            $result = ProposalService::reviewChangeRequest(Auth::id(), $id, $decision, $feedback);
            Session::flash('success', $result['message']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/supervisor/proposals');
    }

    /**
     * Download the official fillable GradTrack Proposal Template PDF.
     */
    public function downloadTemplate(Request $req): void
    {
        $templatePath = dirname(__DIR__, 2) . '/storage/templates/GradTrack_Proposal_Template.pdf';
        if (!is_file($templatePath)) {
            $fallbackPath = dirname(__DIR__, 2) . '/GradTrack_Proposal_Template.pdf';
            if (is_file($fallbackPath)) {
                $templatePath = $fallbackPath;
            } else {
                Session::flash('error', 'Proposal template file could not be found.');
                Response::redirect('/student/proposal');
                return;
            }
        }

        $this->streamPdf($templatePath, 'GradTrack_Proposal_Template.pdf', true);
    }

    /**
     * Helper to securely stream PDF file to browser with correct headers.
     */
    private function streamPdf(string $filePath, string $filename, bool $asAttachment): void
    {
        $realPath = realpath($filePath);
        if (!$realPath || !file_exists($realPath)) {
            Response::error('Requested document not found on storage.', 404);
        }

        $safeFilename = str_replace(['"', "\r", "\n", '/', '\\'], '', $filename);
        if (empty($safeFilename)) {
            $safeFilename = 'document.pdf';
        }

        $disposition = $asAttachment ? 'attachment' : 'inline';

        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
        header('Content-Length: ' . filesize($realPath));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        header('X-Content-Type-Options: nosniff');

        readfile($realPath);
        exit;
    }
}
