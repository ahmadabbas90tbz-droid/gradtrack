<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\SkillService;
use RuntimeException;

/**
 * SkillController
 *
 * Handles Admin skill catalog management, custom skill request approvals,
 * and supervisor skill recommendations.
 */
class SkillController
{
    /**
     * Admin Skills Management Dashboard.
     * Route: GET /admin/skills
     */
    public function index(Request $req): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        $catalogSkills = SkillService::getAllCatalogSkills(false);
        $pendingRequests = SkillService::getPendingCustomSkillRequests();
        $allRequests = SkillService::getAllCustomSkillRequests();
        $recommendations = SkillService::getSkillRecommendations();
        $categories = SkillService::getCategories();

        View::render('admin/skills/index', [
            'title' => 'Technical Skills & Catalog Management',
            'user' => Auth::user(),
            'catalogSkills' => $catalogSkills,
            'pendingRequests' => $pendingRequests,
            'allRequests' => $allRequests,
            'recommendations' => $recommendations,
            'categories' => $categories,
        ]);
    }

    /**
     * Admin: Add new skill to catalog.
     * Route: POST /admin/skills/add
     */
    public function addSkill(Request $req): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        $name = trim((string)$req->post('name', ''));
        $category = trim((string)$req->post('category', 'Other'));

        try {
            SkillService::addSkillToCatalog($name, $category);
            Session::flash('success', "Skill '{$name}' successfully added to global catalog.");
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/skills');
    }

    /**
     * Admin: Toggle skill active status.
     * Route: POST /admin/skills/{id}/toggle
     */
    public function toggleSkill(Request $req, string $id): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        SkillService::toggleSkillActive((int)$id);
        Session::flash('success', 'Skill status updated successfully.');
        Response::redirect('/admin/skills');
    }

    /**
     * Admin: Delete or deactivate skill from catalog.
     * Route: POST /admin/skills/{id}/delete
     */
    public function deleteSkill(Request $req, string $id): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        SkillService::deleteSkillFromCatalog((int)$id);
        Session::flash('success', 'Skill removed from registration catalog.');
        Response::redirect('/admin/skills');
    }

    /**
     * Admin: Approve student's custom skill request.
     * Route: POST /admin/skills/requests/{id}/approve
     */
    public function approveRequest(Request $req, string $id): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        $category = trim((string)$req->post('category', ''));
        $adminId = (int)Auth::id();

        try {
            $result = SkillService::approveCustomSkillRequest((int)$id, $adminId, $category ?: null);
            Session::flash('success', "Custom skill '{$result['skill_name']}' approved, cataloged under '{$result['category']}', and assigned to student.");
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/skills#requestsTab');
    }

    /**
     * Admin: Reject student's custom skill request.
     * Route: POST /admin/skills/requests/{id}/reject
     */
    public function rejectRequest(Request $req, string $id): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        $reason = trim((string)$req->post('reason', ''));
        $adminId = (int)Auth::id();

        try {
            SkillService::rejectCustomSkillRequest((int)$id, $adminId, $reason);
            Session::flash('success', 'Custom skill request rejected.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/skills#requestsTab');
    }

    /**
     * Admin: Approve supervisor skill recommendation.
     * Route: POST /admin/skills/recommendations/{id}/approve
     */
    public function approveRecommendation(Request $req, string $id): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        $category = trim((string)$req->post('category', ''));
        $adminId = (int)Auth::id();

        try {
            $result = SkillService::approveRecommendation((int)$id, $adminId, $category ?: null);
            Session::flash('success', "Supervisor skill recommendation '{$result['skill_name']}' approved and added to global registration catalog.");
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/skills#recommendationsTab');
    }

    /**
     * Admin: Reject supervisor skill recommendation.
     * Route: POST /admin/skills/recommendations/{id}/reject
     */
    public function rejectRecommendation(Request $req, string $id): void
    {
        if (!Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        $reason = trim((string)$req->post('reason', ''));
        $adminId = (int)Auth::id();

        try {
            SkillService::rejectRecommendation((int)$id, $adminId, $reason);
            Session::flash('success', 'Skill recommendation rejected.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/skills#recommendationsTab');
    }

    /**
     * Supervisor: Recommend a skill as permanent catalog option.
     * Route: POST /supervisor/skills/recommend
     */
    public function recommendSkill(Request $req): void
    {
        if (!Auth::isSupervisor() && !Auth::isAdmin()) {
            Response::redirect('/login');
            return;
        }

        $supervisorId = (int)Auth::id();
        $skillName = trim((string)$req->post('skill_name', ''));
        $category = trim((string)$req->post('category', 'Other'));
        $studentId = $req->post('student_id') ? (int)$req->post('student_id') : null;
        $note = trim((string)$req->post('note', ''));
        $redirect = $req->post('redirect') ?: '/supervisor/dashboard';

        try {
            SkillService::submitSupervisorRecommendation($supervisorId, $skillName, $category, $studentId, $note);
            Session::flash('success', "Recommendation for '{$skillName}' submitted to Administrator for review and permanent catalog inclusion.");
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect($redirect);
    }

    /**
     * Student: Request a new custom skill.
     * Route: POST /student/skills/custom
     */
    public function studentSubmitCustom(Request $req): void
    {
        if (!Auth::isStudent()) {
            Response::redirect('/login');
            return;
        }

        $studentId = (int)Auth::id();
        $skillName = trim((string)$req->post('skill_name', ''));
        $category = trim((string)$req->post('category', 'Other'));
        $proficiency = trim((string)$req->post('proficiency', 'intermediate'));

        try {
            SkillService::submitCustomSkillRequest($studentId, $skillName, $category, $proficiency);
            Session::flash('success', "Custom skill '{$skillName}' submitted for Admin approval. It will appear on your profile once approved.");
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/student/dashboard');
    }
}
