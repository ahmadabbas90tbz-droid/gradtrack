-- Migration 042: Enable independent private chat conversations for Co-Supervisors
-- Preserves all existing group_chat and Primary Supervisor (leader_supervisor) rows with supervisor_scope_id = 0.

ALTER TABLE `chat_conversations`
    ADD COLUMN `supervisor_scope_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER `type`;

ALTER TABLE `chat_conversations`
    DROP INDEX `uk_conv_group_type`,
    ADD UNIQUE KEY `uk_conv_group_type_sup` (`group_id`, `type`, `supervisor_scope_id`);
