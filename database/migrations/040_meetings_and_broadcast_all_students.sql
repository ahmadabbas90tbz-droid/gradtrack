-- ============================================================================
-- GradTrack Migration 040: Meetings Management Module & All-Student Announcements
-- Safe, idempotent incremental upgrade script for existing MySQL 8.0 / MariaDB databases.
-- Preserves all existing records. Do NOT drop existing announcement/student data.
-- Execute once manually after backing up the database.
-- ============================================================================

SET NAMES utf8mb4;
SET @OLD_FOREIGN_KEY_CHECKS = @@FOREIGN_KEY_CHECKS;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Extend `supervisor_broadcasts` for meeting-linked announcements & granular scopes
-- ----------------------------------------------------------------------------
ALTER TABLE `supervisor_broadcasts`
    MODIFY COLUMN `scope_type` enum('all_classes','specific_class','selected_groups','selected_solo') NOT NULL DEFAULT 'specific_class';

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'supervisor_broadcasts'
      AND column_name = 'announcement_type'
);
SET @sql := IF(
    @col_exists = 0,
    "ALTER TABLE `supervisor_broadcasts` ADD COLUMN `announcement_type` enum('normal','meeting') NOT NULL DEFAULT 'normal' AFTER `message`",
    "SELECT 'supervisor_broadcasts.announcement_type already exists' AS info"
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'supervisor_broadcasts'
      AND column_name = 'meeting_id'
);
SET @sql := IF(
    @col_exists = 0,
    "ALTER TABLE `supervisor_broadcasts` ADD COLUMN `meeting_id` bigint(20) unsigned DEFAULT NULL AFTER `announcement_type`, ADD KEY `idx_sb_meeting` (`meeting_id`)",
    "SELECT 'supervisor_broadcasts.meeting_id already exists' AS info"
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ----------------------------------------------------------------------------
-- 2. Extend `supervisor_broadcast_recipients` so Solo Projects (without fyp_groups)
--    and all group members (Leaders + Members + Solo Students) are cleanly supported
-- ----------------------------------------------------------------------------
ALTER TABLE `supervisor_broadcast_recipients`
    MODIFY COLUMN `group_id` bigint(20) unsigned DEFAULT NULL;

SET @col_exists := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'supervisor_broadcast_recipients'
      AND column_name = 'solo_project_id'
);
SET @sql := IF(
    @col_exists = 0,
    "ALTER TABLE `supervisor_broadcast_recipients` ADD COLUMN `solo_project_id` bigint(20) unsigned DEFAULT NULL AFTER `group_id`, ADD KEY `idx_sbr_solo_project` (`solo_project_id`), ADD CONSTRAINT `fk_sbr_solo_project` FOREIGN KEY (`solo_project_id`) REFERENCES `solo_projects` (`id`) ON DELETE CASCADE",
    "SELECT 'supervisor_broadcast_recipients.solo_project_id already exists' AS info"
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ----------------------------------------------------------------------------
-- 3. Create `supervisor_meetings`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `supervisor_meetings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `class_id` bigint(20) unsigned NOT NULL,
  `supervisor_id` bigint(20) unsigned NOT NULL,
  `broadcast_id` bigint(20) unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `meeting_type` enum('online','physical','hybrid') NOT NULL DEFAULT 'online',
  `meeting_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time DEFAULT NULL,
  `duration_minutes` int(10) unsigned DEFAULT NULL,
  `timezone` varchar(64) NOT NULL DEFAULT 'Asia/Karachi',
  `agenda` text DEFAULT NULL,
  `meeting_url` varchar(500) DEFAULT NULL,
  `physical_venue` varchar(255) DEFAULT NULL,
  `instructions` text DEFAULT NULL,
  `target_mode` enum('all_authorized','selected_groups','selected_solo') NOT NULL DEFAULT 'all_authorized',
  `status` enum('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  `reschedule_count` int(10) unsigned NOT NULL DEFAULT 0,
  `last_rescheduled_at` datetime DEFAULT NULL,
  `cancellation_reason` text DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancelled_by` bigint(20) unsigned DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `reminder_hours_before` int(10) unsigned DEFAULT 24,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sm_class_status_date` (`class_id`,`status`,`meeting_date`,`start_time`),
  KEY `idx_sm_supervisor_status` (`supervisor_id`,`status`,`meeting_date`),
  KEY `idx_sm_broadcast` (`broadcast_id`),
  CONSTRAINT `fk_sm_broadcast` FOREIGN KEY (`broadcast_id`) REFERENCES `supervisor_broadcasts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sm_cancelled_by` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sm_class` FOREIGN KEY (`class_id`) REFERENCES `fyp_classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sm_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Create `meeting_targets` (Stores selected groups or solo projects for a meeting)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meeting_targets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint(20) unsigned NOT NULL,
  `target_type` enum('group','solo_project') NOT NULL DEFAULT 'group',
  `group_id` bigint(20) unsigned DEFAULT NULL,
  `solo_project_id` bigint(20) unsigned DEFAULT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mt_meeting` (`meeting_id`),
  KEY `idx_mt_group` (`group_id`),
  KEY `idx_mt_solo` (`solo_project_id`),
  KEY `idx_mt_class` (`class_id`),
  CONSTRAINT `fk_mt_class` FOREIGN KEY (`class_id`) REFERENCES `fyp_classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mt_group` FOREIGN KEY (`group_id`) REFERENCES `fyp_groups` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mt_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `supervisor_meetings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mt_solo` FOREIGN KEY (`solo_project_id`) REFERENCES `solo_projects` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Create `meeting_participants` (Direct delivery tracking for every student)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meeting_participants` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `group_id` bigint(20) unsigned DEFAULT NULL,
  `solo_project_id` bigint(20) unsigned DEFAULT NULL,
  `class_id` bigint(20) unsigned NOT NULL,
  `is_leader` tinyint(1) NOT NULL DEFAULT 0,
  `is_solo` tinyint(1) NOT NULL DEFAULT 0,
  `notified_at` datetime DEFAULT NULL,
  `reminder_sent_at` datetime DEFAULT NULL,
  `reminder_for_datetime` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_mp_meeting_student` (`meeting_id`,`student_id`),
  KEY `idx_mp_student` (`student_id`),
  KEY `idx_mp_group` (`group_id`),
  KEY `idx_mp_solo` (`solo_project_id`),
  KEY `idx_mp_class` (`class_id`),
  CONSTRAINT `fk_mp_class` FOREIGN KEY (`class_id`) REFERENCES `fyp_classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mp_group` FOREIGN KEY (`group_id`) REFERENCES `fyp_groups` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mp_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `supervisor_meetings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mp_solo` FOREIGN KEY (`solo_project_id`) REFERENCES `solo_projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mp_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Create `meeting_history` (Audit trail of schedule, reschedule, cancel, notes)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meeting_history` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint(20) unsigned NOT NULL,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `event_type` enum('created','rescheduled','updated','cancelled','completed','notes_saved','reminder_sent') NOT NULL,
  `summary` varchar(500) NOT NULL,
  `previous_values_json` longtext DEFAULT NULL,
  `new_values_json` longtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mh_meeting` (`meeting_id`,`created_at`),
  KEY `idx_mh_actor` (`actor_user_id`),
  CONSTRAINT `fk_mh_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mh_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `supervisor_meetings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Create `meeting_notes` (Follow-up notes & private supervisor-only notes)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meeting_notes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `meeting_id` bigint(20) unsigned NOT NULL,
  `supervisor_id` bigint(20) unsigned DEFAULT NULL,
  `discussion_summary` text DEFAULT NULL,
  `progress_observations` text DEFAULT NULL,
  `next_steps` text DEFAULT NULL,
  `followup_instructions` text DEFAULT NULL,
  `private_notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_mn_meeting` (`meeting_id`),
  KEY `idx_mn_supervisor` (`supervisor_id`),
  CONSTRAINT `fk_mn_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `supervisor_meetings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_mn_supervisor` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key from supervisor_broadcasts.meeting_id -> supervisor_meetings.id safely
SET @fk_exists := (
    SELECT COUNT(*) FROM information_schema.table_constraints
    WHERE constraint_schema = DATABASE()
      AND table_name = 'supervisor_broadcasts'
      AND constraint_name = 'fk_sb_meeting'
      AND constraint_type = 'FOREIGN KEY'
);
SET @sql := IF(
    @fk_exists = 0,
    "ALTER TABLE `supervisor_broadcasts` ADD CONSTRAINT `fk_sb_meeting` FOREIGN KEY (`meeting_id`) REFERENCES `supervisor_meetings` (`id`) ON DELETE SET NULL",
    "SELECT 'fk_sb_meeting already exists' AS info"
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET FOREIGN_KEY_CHECKS = @OLD_FOREIGN_KEY_CHECKS;
