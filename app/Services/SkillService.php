<?php

namespace App\Services;

use App\Core\Database;
use RuntimeException;

/**
 * SkillService
 *
 * Provides dynamic Technical Skills catalog management, student custom skill requests,
 * supervisor skill recommendations, and administrative review/approval workflows.
 * Includes self-healing database schema initialization.
 */
class SkillService
{
    private static bool $tablesChecked = false;

    public const STANDARD_CATEGORIES = [
        'Programming Languages',
        'Web & Full Stack',
        'Mobile Development',
        'AI, ML & Data Science',
        'Database & Cloud',
        'Cyber Security & Networking',
        'UI/UX & Design',
        'DevOps & Tools',
        'Other',
    ];

    /**
     * Self-healing table check.
     */
    public static function ensureTablesExist(): void
    {
        if (self::$tablesChecked) {
            return;
        }

        try {
            // 1. custom_skill_requests table
            Database::execute("
                CREATE TABLE IF NOT EXISTS `custom_skill_requests` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `student_id` BIGINT UNSIGNED NOT NULL,
                    `skill_name` VARCHAR(100) NOT NULL,
                    `category` VARCHAR(64) NOT NULL DEFAULT 'Other',
                    `proficiency` ENUM('beginner', 'intermediate', 'advanced') NOT NULL DEFAULT 'intermediate',
                    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
                    `admin_notes` TEXT NULL,
                    `reviewed_by` INT UNSIGNED NULL,
                    `reviewed_at` DATETIME NULL,
                    `created_at` DATETIME NOT NULL,
                    `updated_at` DATETIME NOT NULL,
                    INDEX `idx_csr_student` (`student_id`, `status`),
                    INDEX `idx_csr_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // 2. skill_recommendations table
            Database::execute("
                CREATE TABLE IF NOT EXISTS `skill_recommendations` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `supervisor_id` INT UNSIGNED NOT NULL,
                    `student_id` BIGINT UNSIGNED NULL,
                    `skill_name` VARCHAR(100) NOT NULL,
                    `category` VARCHAR(64) NOT NULL DEFAULT 'Other',
                    `recommendation_note` TEXT NULL,
                    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
                    `admin_notes` TEXT NULL,
                    `reviewed_by` INT UNSIGNED NULL,
                    `reviewed_at` DATETIME NULL,
                    `created_at` DATETIME NOT NULL,
                    `updated_at` DATETIME NOT NULL,
                    INDEX `idx_sr_supervisor` (`supervisor_id`, `status`),
                    INDEX `idx_sr_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (\Throwable $e) {}

        self::$tablesChecked = true;
    }

    /**
     * Get all catalog skills from skills table.
     */
    public static function getAllCatalogSkills(bool $activeOnly = false): array
    {
        self::ensureTablesExist();

        $where = $activeOnly ? "WHERE `is_active` = 1" : "";
        return Database::fetchAll(
            "SELECT `id`, `name`, `category`, `is_active`, `created_at`
             FROM `skills`
             {$where}
             ORDER BY `category` ASC, `name` ASC"
        );
    }

    /**
     * Get distinct skill categories currently in use.
     */
    public static function getCategories(): array
    {
        self::ensureTablesExist();

        $rows = Database::fetchAll("SELECT DISTINCT `category` FROM `skills` WHERE `category` IS NOT NULL AND `category` != '' ORDER BY `category` ASC");
        $categories = array_column($rows, 'category');
        return array_values(array_unique(array_merge(self::STANDARD_CATEGORIES, $categories)));
    }

    /**
     * Add a new skill directly to the global registration catalog (Admin).
     */
    public static function addSkillToCatalog(string $name, string $category): int
    {
        self::ensureTablesExist();

        $name = trim($name);
        $category = trim($category) ?: 'Other';
        if (empty($name)) {
            throw new RuntimeException("Skill name cannot be empty.");
        }

        $existing = Database::fetchOne("SELECT `id`, `is_active` FROM `skills` WHERE LOWER(`name`) = LOWER(?)", [$name]);
        if ($existing) {
            if ((int)$existing['is_active'] === 0) {
                Database::execute("UPDATE `skills` SET `is_active` = 1, `category` = ? WHERE `id` = ?", [$category, $existing['id']]);
            }
            return (int)$existing['id'];
        }

        Database::execute(
            "INSERT INTO `skills` (`name`, `category`, `is_active`, `created_at`) VALUES (?, ?, 1, UTC_TIMESTAMP())",
            [$name, $category]
        );
        return (int)Database::lastInsertId();
    }

    /**
     * Toggle catalog skill active status.
     */
    public static function toggleSkillActive(int $skillId): bool
    {
        self::ensureTablesExist();

        $skill = Database::fetchOne("SELECT `id`, `is_active` FROM `skills` WHERE `id` = ?", [$skillId]);
        if (!$skill) {
            return false;
        }

        $newActive = ((int)$skill['is_active'] === 1) ? 0 : 1;
        Database::execute("UPDATE `skills` SET `is_active` = ? WHERE `id` = ?", [$newActive, $skillId]);
        return true;
    }

    /**
     * Delete skill from catalog if not bound to past assessments or tasks.
     */
    public static function deleteSkillFromCatalog(int $skillId): bool
    {
        self::ensureTablesExist();

        try {
            Database::execute("DELETE FROM `student_skills` WHERE `skill_id` = ?", [$skillId]);
            Database::execute("DELETE FROM `skills` WHERE `id` = ?", [$skillId]);
            return true;
        } catch (\Throwable $e) {
            // Fallback to deactivating if foreign keys prevent hard delete
            Database::execute("UPDATE `skills` SET `is_active` = 0 WHERE `id` = ?", [$skillId]);
            return true;
        }
    }

    /**
     * Submit a custom skill request on registration or from student profile.
     */
    public static function submitCustomSkillRequest(int $studentId, string $skillName, string $category, string $proficiency): int
    {
        self::ensureTablesExist();

        $skillName = trim($skillName);
        $category = trim($category) ?: 'Other';
        $proficiency = strtolower(trim($proficiency));
        if (!in_array($proficiency, ['beginner', 'intermediate', 'advanced'], true)) {
            $proficiency = 'intermediate';
        }

        if (empty($skillName)) {
            throw new RuntimeException("Skill name is required.");
        }

        // Check if an identical request is already pending
        $existing = Database::fetchOne(
            "SELECT `id` FROM `custom_skill_requests` 
             WHERE `student_id` = ? AND LOWER(`skill_name`) = LOWER(?) AND `status` = 'pending'",
            [$studentId, $skillName]
        );
        if ($existing) {
            return (int)$existing['id'];
        }

        Database::execute(
            "INSERT INTO `custom_skill_requests` 
                (`student_id`, `skill_name`, `category`, `proficiency`, `status`, `created_at`, `updated_at`)
             VALUES (?, ?, ?, ?, 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [$studentId, $skillName, $category, $proficiency]
        );

        return (int)Database::lastInsertId();
    }

    /**
     * Get all pending custom skill requests for Admin review.
     */
    public static function getPendingCustomSkillRequests(): array
    {
        self::ensureTablesExist();

        return Database::fetchAll("
            SELECT 
                csr.`id`, csr.`student_id`, csr.`skill_name`, csr.`category`, csr.`proficiency`,
                csr.`status`, csr.`created_at`,
                u.`name` AS `student_name`, u.`email` AS `student_email`,
                sp.`roll_no`,
                fc.`name` AS `class_name`, fc.`class_code`
            FROM `custom_skill_requests` csr
            JOIN `users` u ON csr.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `class_enrollments` ce ON ce.`student_id` = u.`id` AND ce.`status` = 'enrolled'
            LEFT JOIN `fyp_classes` fc ON ce.`class_id` = fc.`id`
            WHERE csr.`status` = 'pending'
            ORDER BY csr.`created_at` DESC
        ");
    }

    /**
     * Get full list of custom skill requests (pending, approved, rejected) for Admin.
     */
    public static function getAllCustomSkillRequests(): array
    {
        self::ensureTablesExist();

        return Database::fetchAll("
            SELECT 
                csr.`id`, csr.`student_id`, csr.`skill_name`, csr.`category`, csr.`proficiency`,
                csr.`status`, csr.`admin_notes`, csr.`reviewed_at`, csr.`created_at`,
                u.`name` AS `student_name`, u.`email` AS `student_email`,
                sp.`roll_no`,
                rev.`name` AS `reviewer_name`
            FROM `custom_skill_requests` csr
            JOIN `users` u ON csr.`student_id` = u.`id`
            LEFT JOIN `student_profiles` sp ON u.`id` = sp.`user_id`
            LEFT JOIN `users` rev ON csr.`reviewed_by` = rev.`id`
            ORDER BY csr.`created_at` DESC
        ");
    }

    /**
     * Get custom skill requests for a particular student.
     */
    public static function getStudentCustomSkillRequests(int $studentId): array
    {
        self::ensureTablesExist();

        return Database::fetchAll("
            SELECT `id`, `skill_name`, `category`, `proficiency`, `status`, `admin_notes`, `created_at`, `reviewed_at`
            FROM `custom_skill_requests`
            WHERE `student_id` = ?
            ORDER BY `created_at` DESC
        ", [$studentId]);
    }

    /**
     * Admin approves a student's custom skill request.
     * Automatically adds or activates the skill in the catalog and assigns it to the student.
     */
    public static function approveCustomSkillRequest(int $requestId, int $adminId, ?string $assignedCategory = null): array
    {
        self::ensureTablesExist();

        $req = Database::fetchOne("SELECT * FROM `custom_skill_requests` WHERE `id` = ?", [$requestId]);
        if (!$req) {
            throw new RuntimeException("Custom skill request not found.");
        }

        $studentId = (int)$req['student_id'];
        $skillName = trim((string)$req['skill_name']);
        $category = trim((string)($assignedCategory ?: $req['category'])) ?: 'Other';
        $proficiency = (string)$req['proficiency'];

        Database::beginTransaction();
        try {
            // 1. Add to global catalog or ensure active
            $skillId = self::addSkillToCatalog($skillName, $category);

            // 2. Add to student_skills
            Database::execute(
                "INSERT INTO `student_skills` (`student_id`, `skill_id`, `proficiency`, `updated_at`)
                 VALUES (?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE `proficiency` = VALUES(`proficiency`), `updated_at` = VALUES(`updated_at`)",
                [$studentId, $skillId, $proficiency]
            );

            // 3. Update request status
            Database::execute(
                "UPDATE `custom_skill_requests`
                 SET `status` = 'approved', `category` = ?, `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$category, $adminId, $requestId]
            );

            Database::commit();

            return [
                'success' => true,
                'skill_id' => $skillId,
                'skill_name' => $skillName,
                'category' => $category,
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Admin rejects a student's custom skill request with optional reason.
     */
    public static function rejectCustomSkillRequest(int $requestId, int $adminId, ?string $reason = null): bool
    {
        self::ensureTablesExist();

        $req = Database::fetchOne("SELECT `id` FROM `custom_skill_requests` WHERE `id` = ?", [$requestId]);
        if (!$req) {
            throw new RuntimeException("Custom skill request not found.");
        }

        $reason = trim((string)$reason);

        Database::execute(
            "UPDATE `custom_skill_requests`
             SET `status` = 'rejected', `admin_notes` = ?, `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `updated_at` = UTC_TIMESTAMP()
             WHERE `id` = ?",
            [$reason ?: 'Skill did not meet academic catalog criteria.', $adminId, $requestId]
        );

        return true;
    }

    /**
     * Supervisor submits a skill recommendation to Admin for catalog inclusion.
     */
    public static function submitSupervisorRecommendation(
        int $supervisorId,
        string $skillName,
        string $category = 'Other',
        ?int $studentId = null,
        ?string $note = null
    ): int {
        self::ensureTablesExist();

        $skillName = trim($skillName);
        $category = trim($category) ?: 'Other';
        if (empty($skillName)) {
            throw new RuntimeException("Skill name is required for recommendation.");
        }

        // Avoid duplicate pending recommendation from same supervisor
        $existing = Database::fetchOne(
            "SELECT `id` FROM `skill_recommendations`
             WHERE `supervisor_id` = ? AND LOWER(`skill_name`) = LOWER(?) AND `status` = 'pending'",
            [$supervisorId, $skillName]
        );
        if ($existing) {
            return (int)$existing['id'];
        }

        Database::execute(
            "INSERT INTO `skill_recommendations`
                (`supervisor_id`, `student_id`, `skill_name`, `category`, `recommendation_note`, `status`, `created_at`, `updated_at`)
             VALUES (?, ?, ?, ?, ?, 'pending', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [$supervisorId, $studentId, $skillName, $category, trim((string)$note)]
        );

        return (int)Database::lastInsertId();
    }

    /**
     * Get all supervisor skill recommendations for Admin.
     */
    public static function getSkillRecommendations(): array
    {
        self::ensureTablesExist();

        return Database::fetchAll("
            SELECT 
                sr.`id`, sr.`supervisor_id`, sr.`student_id`, sr.`skill_name`, sr.`category`,
                sr.`recommendation_note`, sr.`status`, sr.`admin_notes`, sr.`created_at`, sr.`reviewed_at`,
                sup.`name` AS `supervisor_name`, sup.`email` AS `supervisor_email`,
                stu.`name` AS `student_name`,
                rev.`name` AS `reviewer_name`
            FROM `skill_recommendations` sr
            JOIN `users` sup ON sr.`supervisor_id` = sup.`id`
            LEFT JOIN `users` stu ON sr.`student_id` = stu.`id`
            LEFT JOIN `users` rev ON sr.`reviewed_by` = rev.`id`
            ORDER BY sr.`created_at` DESC
        ");
    }

    /**
     * Admin approves a supervisor skill recommendation, making it globally available.
     */
    public static function approveRecommendation(int $recId, int $adminId, ?string $assignedCategory = null): array
    {
        self::ensureTablesExist();

        $rec = Database::fetchOne("SELECT * FROM `skill_recommendations` WHERE `id` = ?", [$recId]);
        if (!$rec) {
            throw new RuntimeException("Skill recommendation not found.");
        }

        $skillName = trim((string)$rec['skill_name']);
        $category = trim((string)($assignedCategory ?: $rec['category'])) ?: 'Other';

        Database::beginTransaction();
        try {
            $skillId = self::addSkillToCatalog($skillName, $category);

            Database::execute(
                "UPDATE `skill_recommendations`
                 SET `status` = 'approved', `category` = ?, `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `updated_at` = UTC_TIMESTAMP()
                 WHERE `id` = ?",
                [$category, $adminId, $recId]
            );

            Database::commit();

            return [
                'success' => true,
                'skill_id' => $skillId,
                'skill_name' => $skillName,
                'category' => $category,
            ];
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }
    }

    /**
     * Admin rejects a supervisor skill recommendation.
     */
    public static function rejectRecommendation(int $recId, int $adminId, ?string $reason = null): bool
    {
        self::ensureTablesExist();

        $rec = Database::fetchOne("SELECT `id` FROM `skill_recommendations` WHERE `id` = ?", [$recId]);
        if (!$rec) {
            throw new RuntimeException("Skill recommendation not found.");
        }

        $reason = trim((string)$reason);

        Database::execute(
            "UPDATE `skill_recommendations`
             SET `status` = 'rejected', `admin_notes` = ?, `reviewed_by` = ?, `reviewed_at` = UTC_TIMESTAMP(), `updated_at` = UTC_TIMESTAMP()
             WHERE `id` = ?",
            [$reason ?: 'Recommendation rejected by administrator.', $adminId, $recId]
        );

        return true;
    }
}
