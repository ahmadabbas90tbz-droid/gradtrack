-- ============================================================================
-- GradTrack Migration 041: Department Scope & Multi-Class Meeting Scheduling
-- Safe, idempotent incremental upgrade script for MySQL 8.0 / MariaDB.
-- Preserves all existing meeting, class, and announcement records.
-- Do NOT drop existing data. Apply after Migration 040.
-- ============================================================================

SET NAMES utf8mb4;
SET @OLD_FOREIGN_KEY_CHECKS = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Add `department_id` to `supervisor_meetings` (keeps `class_id` as primary/fallback FK)
-- ----------------------------------------------------------------------------
SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'supervisor_meetings'
      AND column_name = 'department_id'
);
SET @sql := IF(
    @col_exists = 0,
    "ALTER TABLE `supervisor_meetings` ADD COLUMN `department_id` bigint(20) unsigned DEFAULT NULL AFTER `id`, ADD KEY `idx_sm_department` (`department_id`)",
    "SELECT 'supervisor_meetings.department_id already exists' AS info"
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @fk_exists := (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'supervisor_meetings'
      AND constraint_name = 'fk_sm_department'
      AND constraint_type = 'FOREIGN KEY'
);
SET @sql := IF(
    @fk_exists = 0,
    "ALTER TABLE `supervisor_meetings` ADD CONSTRAINT `fk_sm_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL",
    "SELECT 'fk_sm_department already exists' AS info"
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Backfill department_id from associated primary class on any existing meetings
UPDATE `supervisor_meetings` sm
JOIN `fyp_classes` fc ON sm.`class_id` = fc.`id`
SET sm.`department_id` = fc.`department_id`
WHERE sm.`department_id` IS NULL;

-- ----------------------------------------------------------------------------
-- 2. Create `meeting_classes` relational join table (1 or multiple classes per meeting)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meeting_classes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint(20) unsigned NOT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_mc_meeting_class` (`meeting_id`,`class_id`),
  KEY `idx_mc_meeting` (`meeting_id`),
  KEY `idx_mc_class` (`class_id`),
  CONSTRAINT `fk_mc_class` FOREIGN KEY (`class_id`) REFERENCES `fyp_classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mc_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `supervisor_meetings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill `meeting_classes` for any existing single-class meetings
INSERT IGNORE INTO `meeting_classes` (`meeting_id`, `class_id`, `created_at`)
SELECT `id`, `class_id`, `created_at`
FROM `supervisor_meetings`
WHERE `class_id` IS NOT NULL;

SET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS;
