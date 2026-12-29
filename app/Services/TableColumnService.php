<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Config;

/**
 * Central Column Customization Registry and Authorization Helper.
 *
 * Defines table schemas, default visibility, mandatory columns, role-based
 * access restrictions, and renders the reusable "Manage Columns" toolbar trigger.
 */
class TableColumnService
{
    public const SCHEMA_VERSION = 1;

    /**
     * Compute a short deterministic environment namespace hash from app.url.
     * Ensures Localhost and ALC preferences remain isolated in shared browsers.
     */
    public static function envNamespace(): string
    {
        $appUrl = (string)Config::get('app.url', 'gradtrack');
        return substr(hash('sha256', $appUrl), 0, 8);
    }

    /**
     * Resolve the current authenticated scope for preference storage.
     *
     * @return array{userId: int, role: string, envHash: string}
     */
    public static function userScope(): array
    {
        $envHash = self::envNamespace();
        if (!Auth::check()) {
            return [
                'userId' => 0,
                'role' => 'guest',
                'envHash' => $envHash,
            ];
        }

        return [
            'userId' => (int)(Auth::id() ?? 0),
            'role' => strtolower((string)(Auth::role() ?? 'guest')),
            'envHash' => $envHash,
        ];
    }

    /**
     * Retrieve the authorized column configuration for a specific table ID.
     *
     * @param string $tableId Unique semantic table identifier
     * @param array<int, array<string, mixed>> $dynamicColumns Optional dynamic columns (e.g. report_*)
     * @param array<string, mixed> $context Contextual permission flags (e.g. is_primary_supervisor)
     * @return array<string, mixed>|null
     */
    public static function getTable(string $tableId, array $dynamicColumns = [], array $context = []): ?array
    {
        if (!Auth::check()) {
            return null;
        }

        $role = strtolower((string)(Auth::role() ?? ''));
        $registry = self::registry($context);

        if (isset($registry[$tableId])) {
            $def = $registry[$tableId];
            $allowedRoles = $def['roles'] ?? [];
            if (!in_array($role, $allowedRoles, true)) {
                return null;
            }
            $columns = !empty($dynamicColumns) ? $dynamicColumns : ($def['columns'] ?? []);
            $title = (string)($def['title'] ?? 'Table Columns');
            $version = (int)($def['version'] ?? self::SCHEMA_VERSION);
        } elseif (str_starts_with($tableId, 'report_') && !empty($dynamicColumns)) {
            if (!in_array($role, ['admin', 'supervisor', 'student'], true)) {
                return null;
            }
            $columns = $dynamicColumns;
            $title = (string)($context['title'] ?? 'Report Columns');
            $version = self::SCHEMA_VERSION;
        } else {
            return null;
        }

        $normalized = self::normalizeColumns($columns, $role);
        if (count($normalized) < 2) {
            return null;
        }

        return [
            'id' => $tableId,
            'title' => $title,
            'version' => $version,
            'columns' => $normalized,
        ];
    }

    /**
     * Build dynamic column definitions from tabular report headers.
     *
     * @param array<int, string> $headers
     * @return array<int, array<string, mixed>>
     */
    public static function dynamicReportColumns(array $headers): array
    {
        $columns = [];
        $usedKeys = [];

        foreach (array_values($headers) as $index => $header) {
            $label = trim((string)$header);
            if ($label === '') {
                $label = 'Column ' . ($index + 1);
            }

            $slug = strtolower((string)preg_replace('/[^a-z0-9]+/i', '_', $label));
            $slug = trim($slug, '_');
            if ($slug === '') {
                $slug = 'col_' . $index;
            }

            $baseKey = $slug;
            $suffix = 2;
            while (isset($usedKeys[$baseKey])) {
                $baseKey = $slug . '_' . $suffix;
                $suffix++;
            }
            $usedKeys[$baseKey] = true;

            $columns[] = [
                'key' => $baseKey,
                'label' => $label,
                'defaultVisible' => true,
                'mandatory' => ($index === 0),
            ];
        }

        return $columns;
    }

    /**
     * Render the standardized "Manage Columns" button and table JSON configuration.
     *
     * @param string $tableId Unique table identifier
     * @param array<int, array<string, mixed>> $dynamicColumns Optional dynamic columns
     * @param array<string, mixed> $options Keys: button_class, context, compact
     */
    public static function button(string $tableId, array $dynamicColumns = [], array $options = []): string
    {
        $context = is_array($options['context'] ?? null) ? $options['context'] : [];
        $config = self::getTable($tableId, $dynamicColumns, $context);
        if ($config === null) {
            return '';
        }

        $optionalCount = 0;
        foreach ($config['columns'] as $col) {
            if (empty($col['mandatory'])) {
                $optionalCount++;
            }
        }
        if ($optionalCount === 0) {
            return '';
        }

        $scope = self::userScope();
        $extraClass = trim((string)($options['button_class'] ?? ''));
        $isCompact = !empty($options['compact']);
        $btnClasses = trim('btn btn-sm gt-manage-cols-btn ' . ($isCompact ? 'gt-manage-cols-btn-compact ' : '') . $extraClass);

        $escId = htmlspecialchars($config['id'], ENT_QUOTES, 'UTF-8');
        $escEnv = htmlspecialchars($scope['envHash'], ENT_QUOTES, 'UTF-8');
        $escRole = htmlspecialchars($scope['role'], ENT_QUOTES, 'UTF-8');
        $escBtnClass = htmlspecialchars($btnClasses, ENT_QUOTES, 'UTF-8');

        $payload = json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            return '';
        }

        $html = '<button type="button"'
            . ' class="' . $escBtnClass . '"'
            . ' data-gt-manage-columns="' . $escId . '"'
            . ' aria-haspopup="dialog"'
            . ' aria-controls="gtManageColumnsModal"'
            . ' title="Show or hide table columns">'
            . '<i class="bi bi-layout-three-columns" aria-hidden="true"></i>'
            . '<span>Manage Columns</span>'
            . '<span class="gt-manage-cols-count d-none" data-gt-cols-badge="' . $escId . '"></span>'
            . '</button>';

        $html .= '<script type="application/json"'
            . ' data-gt-table-config="' . $escId . '"'
            . ' data-gt-env="' . $escEnv . '"'
            . ' data-gt-user-id="' . (int)$scope['userId'] . '"'
            . ' data-gt-user-role="' . $escRole . '">'
            . $payload
            . '</script>';

        return $html;
    }

    /**
     * Normalize column definitions and filter by role restrictions.
     *
     * @param array<int, array<string, mixed>> $columns
     * @return array<int, array{key: string, label: string, defaultVisible: bool, mandatory: bool}>
     */
    private static function normalizeColumns(array $columns, string $role): array
    {
        $normalized = [];

        foreach ($columns as $col) {
            if (!is_array($col)) {
                continue;
            }
            if (array_key_exists('condition', $col) && !$col['condition']) {
                continue;
            }
            if (!empty($col['roles']) && is_array($col['roles']) && !in_array($role, $col['roles'], true)) {
                continue;
            }

            $key = trim((string)($col['key'] ?? ''));
            $label = trim((string)($col['label'] ?? ''));
            if ($key === '' || $label === '') {
                continue;
            }

            $mandatory = !empty($col['mandatory']);
            $defaultVisible = $mandatory ? true : (bool)($col['defaultVisible'] ?? true);

            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'defaultVisible' => $defaultVisible,
                'mandatory' => $mandatory,
            ];
        }

        return $normalized;
    }

    /**
     * Shorthand helper for defining one column entry cleanly.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function col(string $key, string $label, bool $mandatory = false, bool $defaultVisible = true, array $extra = []): array
    {
        return array_merge([
            'key' => $key,
            'label' => $label,
            'mandatory' => $mandatory,
            'defaultVisible' => $mandatory ? true : $defaultVisible,
        ], $extra);
    }

    /**
     * Central authoritative table registry across all authorized GradTrack portals.
     *
     * @param array<string, mixed> $context
     * @return array<string, array<string, mixed>>
     */
    private static function registry(array $context = []): array
    {
        $isPrimarySupervisor = !empty($context['is_primary_supervisor']);

        return [
            // =========================================================
            // SUPERVISOR & CO-SUPERVISOR PORTAL TABLES
            // =========================================================
            'supervisor_group_progress' => [
                'title' => 'FYP Group Task Progress Overview',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('group_name', 'Group Name & Code', true),
                    self::col('project_title', 'Project Title'),
                    self::col('group_leader', 'Group Leader / Solo Student'),
                    self::col('total_tasks', 'Total Tasks'),
                    self::col('completed', 'Completed'),
                    self::col('pending', 'Pending'),
                    self::col('in_progress', 'In Progress'),
                    self::col('task_completion', 'Task Completion %'),
                    self::col('latest_report', 'Latest Weekly Report'),
                    self::col('report_status', 'Weekly Report Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_task_directory' => [
                'title' => 'Student & Group Leader-Created Tasks',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('task_priority', 'Task & Priority', true),
                    self::col('week', 'Week'),
                    self::col('group_class', 'Group & Class'),
                    self::col('assignees', 'Assigned Members'),
                    self::col('due_date', 'Due Date'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_students' => [
                'title' => 'Enrolled Students Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('student_name', 'Student Name', true),
                    self::col('roll_no', 'Roll Number'),
                    self::col('email', 'Email'),
                    self::col('department', 'Department'),
                    self::col('class_name', 'Class Name'),
                    self::col('fyp_group', 'FYP Group'),
                    self::col('group_leader', 'Group Leader'),
                    self::col('registration_date', 'Registration Date'),
                    self::col('enrollment_status', 'Enrollment Status'),
                    self::col('account_status', 'Account Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_secondary_supervisors' => [
                'title' => 'Co-Supervisors Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('supervisor_name', 'Supervisor Full Name', true),
                    self::col('staff_code', 'Staff Code'),
                    self::col('email', 'Email Address'),
                    self::col('department', 'Department'),
                    self::col('assigned_class', 'Assigned Class'),
                    self::col('primary_supervisor', 'Primary Supervisor'),
                    self::col('assignment_status', 'Assignment Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_proposal_change_requests' => [
                'title' => 'Pending Proposal Change Requests',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('class_group', 'Class & Group', true),
                    self::col('leader', 'Leader / Submitter'),
                    self::col('version_transition', 'Version Transition'),
                    self::col('reason', 'Reason for Changes'),
                    self::col('submitted_at', 'Submitted At'),
                    self::col('actions', 'Action', true),
                ],
            ],
            'supervisor_proposals_queue' => [
                'title' => 'Student FYP Proposals Queue',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('select', 'Selection Checkbox', true),
                    self::col('class_group', 'Class & Group / Project', true),
                    self::col('leader', 'Leader / Submitter'),
                    self::col('project_title', 'Project Title & Version'),
                    self::col('submitted_at', 'Submission Date'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_thesis_reviews' => [
                'title' => 'Final Documentation Reviews Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('project_group', 'Project & Group', true),
                    self::col('class_leader', 'Class & Leader'),
                    self::col('dev_progress', 'Dev Progress'),
                    self::col('version', 'Version'),
                    self::col('submitted_at', 'Submission Date'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Action', true),
                ],
            ],
            'supervisor_class_students' => [
                'title' => 'Approved Enrolled Students',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('roll_no', 'Roll Number'),
                    self::col('student_name', 'Student Name', true),
                    self::col('email', 'Email'),
                    self::col('account_status', 'Account Status'),
                    self::col('skills', 'Technical Skills & Proficiencies'),
                    self::col('group_status', 'Group Status'),
                ],
            ],
            'supervisor_class_supervisors' => [
                'title' => 'Class Co-Supervisors Roster',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('supervisor_name', 'Co-Supervisor Name', true),
                    self::col('email', 'Email Address'),
                    self::col('department', 'Department'),
                    self::col('role_in_class', 'Role in Class'),
                    self::col('approval_status', 'Approval Status'),
                    self::col('assignment_status', 'Assignment Status'),
                    self::col('date_added', 'Date Added'),
                    self::col('actions', 'Actions', true, true, ['condition' => $isPrimarySupervisor]),
                ],
            ],
            'supervisor_class_supervisor_removals' => [
                'title' => 'Removed Co-Supervisors History',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('removed_supervisor', 'Removed Co-Supervisor', true),
                    self::col('removed_by', 'Removed By'),
                    self::col('removal_reason', 'Removal Reason'),
                    self::col('status', 'Status'),
                    self::col('removal_date', 'Removal Date'),
                ],
            ],
            'supervisor_class_pending_enrollments' => [
                'title' => 'Pending Class Enrollment Approvals',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('roll_no', 'Roll Number'),
                    self::col('student_name', 'Student Name', true),
                    self::col('email', 'Email Address'),
                    self::col('joined_at', 'Joined Via Link At'),
                    self::col('current_status', 'Current Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_group_tasks' => [
                'title' => 'Group Active Tasks Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('task_details', 'Task Details', true),
                    self::col('week', 'Week'),
                    self::col('assignees', 'Assignee(s)'),
                    self::col('priority', 'Priority'),
                    self::col('timeline', 'Timeline'),
                    self::col('completion_status', 'Completion Status'),
                    self::col('actions', 'Proof / Details', true),
                ],
            ],
            'supervisor_group_weekly_reports' => [
                'title' => 'Group Weekly Progress Reports',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('week', 'Week', true),
                    self::col('student', 'Student'),
                    self::col('period', 'Reporting Period'),
                    self::col('submitted_at', 'Submitted At'),
                    self::col('work_summary', 'Work Summary'),
                    self::col('evidence', 'Evidence'),
                    self::col('leader_review', 'Leader Review'),
                ],
            ],
            'supervisor_group_archived_tasks' => [
                'title' => 'Group Archived Tasks',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('task', 'Task', true),
                    self::col('week', 'Week'),
                    self::col('reason', 'Reason'),
                    self::col('archived_by', 'Archived By'),
                ],
            ],
            'supervisor_group_members' => [
                'title' => 'Group Members Roster',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('role', 'Role'),
                    self::col('roll_no', 'Roll Number'),
                    self::col('student_name', 'Student Name', true),
                    self::col('email', 'Email Address'),
                    self::col('skills', 'Programming Languages & Skills'),
                    self::col('joined_at', 'Joined At'),
                ],
            ],
            'supervisor_group_rename_requests' => [
                'title' => 'Group Name Change Requests',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('fyp_group', 'FYP Group', true),
                    self::col('class', 'Class'),
                    self::col('leader', 'Group Leader'),
                    self::col('current_name', 'Current Name'),
                    self::col('requested_name', 'Requested New Name'),
                    self::col('reason', 'Reason'),
                    self::col('request_date', 'Request Date'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_group_change_requests' => [
                'title' => 'Group Membership Change Requests',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('fyp_group', 'FYP Group', true),
                    self::col('class', 'Class'),
                    self::col('requester', 'Requester'),
                    self::col('action_type', 'Action Type'),
                    self::col('target_student', 'Target Student'),
                    self::col('justification', 'Justification'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_broadcasts' => [
                'title' => 'Broadcast Announcements History',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('subject', 'Announcement Subject', true),
                    self::col('scope', 'Academic Scope'),
                    self::col('sent_at', 'Sent Date & Time'),
                    self::col('recipients', 'Recipients'),
                    self::col('delivery_status', 'Delivery Status'),
                    self::col('read_seen', 'Read / Seen'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'supervisor_broadcast_recipients' => [
                'title' => 'Broadcast Recipient Acknowledgements',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['supervisor', 'admin'],
                'columns' => [
                    self::col('leader', 'Group Leader', true),
                    self::col('fyp_group', 'FYP Group'),
                    self::col('class', 'Class'),
                    self::col('status', 'Status'),
                    self::col('delivered_at', 'Delivered At'),
                    self::col('read_at', 'Read / Seen At'),
                ],
            ],

            // =========================================================
            // ADMIN PORTAL TABLES
            // =========================================================
            'admin_students' => [
                'title' => 'Students Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('roll_no', 'Roll Number'),
                    self::col('student_name', 'Student Name', true),
                    self::col('department_cohort', 'Department & Cohort'),
                    self::col('email', 'Email Address'),
                    self::col('status', 'Status'),
                    self::col('registered', 'Registered'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'admin_supervisors' => [
                'title' => 'Supervisor Management Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('staff_id', 'Staff / Employee ID'),
                    self::col('supervisor_name', 'Supervisor Name', true),
                    self::col('department', 'Academic Department'),
                    self::col('email', 'University Email'),
                    self::col('status', 'Account Status'),
                    self::col('registered', 'Registered'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'admin_classes' => [
                'title' => 'Academic Classes Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('class_code', 'Class Code'),
                    self::col('class_name', 'Class Name', true),
                    self::col('department_cohort', 'Department & Cohort'),
                    self::col('primary_supervisor', 'Primary Supervisor'),
                    self::col('session_section', 'Session & Section'),
                    self::col('students', 'Students'),
                    self::col('groups', 'Groups'),
                    self::col('status', 'Status'),
                ],
            ],
            'admin_enrollments' => [
                'title' => 'Class Enrollments Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('student', 'Student', true),
                    self::col('target_class', 'Target Class'),
                    self::col('supervisor', 'Supervisor'),
                    self::col('department_cohort', 'Dept & Cohort'),
                    self::col('status', 'Status'),
                    self::col('requested_at', 'Requested At'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'admin_group_changes' => [
                'title' => 'Group Membership Change Requests',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('fyp_group', 'FYP Group', true),
                    self::col('class', 'Class'),
                    self::col('requester', 'Requester'),
                    self::col('action_type', 'Action Type'),
                    self::col('target_student', 'Target Student'),
                    self::col('justification', 'Supervisor Justification'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'admin_password_resets' => [
                'title' => 'Password Reset Requests',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('id', 'ID'),
                    self::col('user_name', 'User Name', true),
                    self::col('registered_email', 'Registered Email'),
                    self::col('account_role', 'Account Role'),
                    self::col('request_date', 'Request Date'),
                    self::col('reason', 'Reason'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'admin_audit_logs' => [
                'title' => 'Security & System Audit Logs',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('event_id', 'Event ID', true),
                    self::col('timestamp', 'Timestamp'),
                    self::col('actor', 'Actor / User'),
                    self::col('role', 'Role'),
                    self::col('action', 'Action'),
                    self::col('subject', 'Subject'),
                    self::col('ip_address', 'IP Address'),
                    self::col('details', 'Details', true),
                ],
            ],
            'admin_skills_catalog' => [
                'title' => 'Global Skills Catalog',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('id', 'ID'),
                    self::col('skill_name', 'Skill Name', true),
                    self::col('category', 'Category'),
                    self::col('status', 'Status'),
                    self::col('created_date', 'Created Date'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'admin_skill_requests' => [
                'title' => 'Student Custom Skill Requests',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('student', 'Student', true),
                    self::col('roll_class', 'Roll / Class'),
                    self::col('requested_skill', 'Requested Skill'),
                    self::col('category', 'Category'),
                    self::col('proficiency', 'Proficiency'),
                    self::col('status', 'Status'),
                    self::col('submitted', 'Submitted'),
                    self::col('actions', 'Review Actions', true),
                ],
            ],
            'admin_skill_recommendations' => [
                'title' => 'Supervisor Skill Recommendations',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('supervisor', 'Supervisor', true),
                    self::col('recommended_skill', 'Recommended Skill'),
                    self::col('category', 'Category'),
                    self::col('student_reference', 'Student Reference'),
                    self::col('note', 'Supervisor Note'),
                    self::col('status', 'Status'),
                    self::col('submitted', 'Submitted'),
                    self::col('actions', 'Review Actions', true),
                ],
            ],
            'admin_broadcasts' => [
                'title' => 'Institutional Broadcasts Audit Log',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('sender', 'Sender Supervisor'),
                    self::col('subject', 'Announcement Subject', true),
                    self::col('scope', 'Class Scope'),
                    self::col('sent_at', 'Date & Time'),
                    self::col('recipients', 'Recipients'),
                    self::col('delivery_rate', 'Delivery Rate'),
                    self::col('read_rate', 'Read Rate'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'admin_broadcast_recipients' => [
                'title' => 'Broadcast Recipient Audit Roster',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['admin'],
                'columns' => [
                    self::col('leader', 'Group Leader', true),
                    self::col('fyp_group', 'FYP Group'),
                    self::col('class', 'Class'),
                    self::col('status', 'Status'),
                    self::col('delivered_at', 'Delivered At'),
                    self::col('read_at', 'Read / Seen At'),
                ],
            ],

            // =========================================================
            // STUDENT & GROUP LEADER PORTAL TABLES
            // =========================================================
            'student_tasks' => [
                'title' => 'My & Group Weekly Tasks',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['student'],
                'columns' => [
                    self::col('task_title', 'Task Title & Deliverable', true),
                    self::col('week', 'Week'),
                    self::col('assignees', 'Assignee(s)'),
                    self::col('priority', 'Priority'),
                    self::col('timeline', 'Timeline'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'student_progress_milestones' => [
                'title' => 'Weekly Progress Milestones',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['student'],
                'columns' => [
                    self::col('week', 'Week', true),
                    self::col('cycle_dates', 'Cycle Dates'),
                    self::col('group_tasks', 'Group Tasks'),
                    self::col('assigned_tasks', 'My Assigned Tasks'),
                    self::col('approved_tasks', 'My Approved Tasks'),
                    self::col('milestone_status', 'Milestone Status'),
                ],
            ],
            'student_weekly_reports' => [
                'title' => 'My Submitted Weekly Reports',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['student'],
                'columns' => [
                    self::col('week', 'Week', true),
                    self::col('work_summary', 'Work Summary'),
                    self::col('related_tasks', 'Related Task(s)'),
                    self::col('submitted_on', 'Submitted On'),
                    self::col('evidence', 'Evidence'),
                    self::col('status_feedback', 'Status & Feedback'),
                    self::col('actions', 'Details', true),
                ],
            ],
            'student_leader_tasks' => [
                'title' => 'Group Active Tasks Directory',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['student'],
                'columns' => [
                    self::col('task_details', 'Task Details', true),
                    self::col('week', 'Week'),
                    self::col('assignees', 'Assignee(s)'),
                    self::col('priority', 'Priority'),
                    self::col('timeline', 'Timeline'),
                    self::col('completion_status', 'Completion Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
            'student_leader_archived_tasks' => [
                'title' => 'Archived Group Tasks',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['student'],
                'columns' => [
                    self::col('task', 'Task', true),
                    self::col('week', 'Week'),
                    self::col('priority', 'Priority'),
                    self::col('archive_reason', 'Archive Reason'),
                    self::col('archived_by', 'Archived By'),
                ],
            ],
            'student_leader_reports' => [
                'title' => 'Team Weekly Reports Review',
                'version' => self::SCHEMA_VERSION,
                'roles' => ['student'],
                'columns' => [
                    self::col('student_contributor', 'Student Contributor', true),
                    self::col('week', 'Week'),
                    self::col('work_summary', 'Work Summary'),
                    self::col('related_tasks', 'Related Task(s)'),
                    self::col('submitted_on', 'Submitted On'),
                    self::col('evidence', 'Evidence'),
                    self::col('status', 'Status'),
                    self::col('actions', 'Actions', true),
                ],
            ],
        ];
    }
}

