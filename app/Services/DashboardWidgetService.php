<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;

/**
 * Central Customizable Dashboard Widget Registry, Permission Gate, and Payload Helper.
 *
 * Manages authorized widgets, charts, quick actions, default layouts, and
 * scoped storage namespaces across Student, Supervisor/Co-Supervisor, and Admin portals.
 */
class DashboardWidgetService
{
    public const SCHEMA_VERSION = 1;

    /**
     * Compute a short deterministic environment namespace hash from app.url.
     * Ensures Localhost and ALC dashboard layouts remain isolated in shared browsers.
     */
    public static function envNamespace(): string
    {
        $appUrl = (string)Config::get('app.url', 'gradtrack');
        return substr(hash('sha256', $appUrl), 0, 8);
    }

    /**
     * Resolve current authenticated scope for dashboard preference storage.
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
     * Resolve per-class and capability flags for the active Supervisor / Co-Supervisor.
     *
     * @param int $supervisorId
     * @param array<int, array<string, mixed>> $classes
     * @param array<string, mixed>|null $roleSummary
     * @return array<string, bool|int|string>
     */
    public static function resolveSupervisorCapabilities(
        int $supervisorId,
        array $classes = [],
        ?array $roleSummary = null
    ): array {
        if ($supervisorId <= 0) {
            return [
                'primary_count' => 0,
                'co_supervisor_count' => 0,
                'is_primary_any' => false,
                'is_co_supervisor_any' => false,
                'can_manage_co_supervisors' => false,
                'can_publish_announcements' => false,
                'can_manage_classes' => false,
                'can_add_students' => false,
                'can_review_proposals' => false,
                'can_monitor_projects' => false,
                'can_manage_groups' => false,
            ];
        }

        if ($roleSummary === null) {
            if (method_exists(ClassService::class, 'getSupervisorRoleSummary')) {
                $roleSummary = ClassService::getSupervisorRoleSummary($supervisorId);
            } else {
                $primCnt = (int)Database::fetchColumn(
                    "SELECT COUNT(*) FROM `fyp_classes` WHERE `primary_supervisor_id` = ?",
                    [$supervisorId]
                );
                $coCnt = (int)Database::fetchColumn(
                    "SELECT COUNT(DISTINCT cs.`class_id`)
                     FROM `class_supervisors` cs
                     JOIN `fyp_classes` fc ON cs.`class_id` = fc.`id`
                     WHERE cs.`supervisor_id` = ? AND cs.`role` = 'co_supervisor' AND cs.`status` = 'active'
                       AND fc.`primary_supervisor_id` != ?",
                    [$supervisorId, $supervisorId]
                );
                $roleSummary = [
                    'primary_count' => $primCnt,
                    'co_supervisor_count' => $coCnt,
                ];
            }
        }

        $primaryCount = (int)($roleSummary['primary_count'] ?? 0);
        $coSupCount = (int)($roleSummary['co_supervisor_count'] ?? 0);
        $isPrimaryAny = $primaryCount > 0;
        $isCoSupAny = $coSupCount > 0;

        $canManageClasses = $isPrimaryAny || empty($classes);
        $canAddStudents = $isPrimaryAny || empty($classes);
        $canReviewProposals = $isPrimaryAny || empty($classes);
        $canMonitorProjects = $isPrimaryAny || empty($classes);
        $canManageGroups = $isPrimaryAny || empty($classes);

        if (!$isPrimaryAny && !empty($classes)) {
            $canManageClasses = false;
            $canAddStudents = false;
            $canReviewProposals = false;
            $canMonitorProjects = false;
            $canManageGroups = false;

            foreach ($classes as $cls) {
                $cid = (int)($cls['id'] ?? $cls['class_id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                try {
                    if (CoSupervisorPermissionService::isPermissionGranted($supervisorId, $cid, 'can_manage_classes')) {
                        $canManageClasses = true;
                    }
                    if (CoSupervisorPermissionService::isPermissionGranted($supervisorId, $cid, 'can_add_students')) {
                        $canAddStudents = true;
                    }
                    if (CoSupervisorPermissionService::isPermissionGranted($supervisorId, $cid, 'can_review_proposals')) {
                        $canReviewProposals = true;
                    }
                    if (CoSupervisorPermissionService::isPermissionGranted($supervisorId, $cid, 'can_monitor_projects')) {
                        $canMonitorProjects = true;
                    }
                    if (CoSupervisorPermissionService::isPermissionGranted($supervisorId, $cid, 'can_manage_groups')) {
                        $canManageGroups = true;
                    }
                } catch (\Throwable $e) {
                    // Fail safely without escalating permissions
                }
            }
        }

        $canPublishAnnouncements = class_exists(BroadcastService::class)
            ? BroadcastService::isPrimarySupervisor($supervisorId)
            : $isPrimaryAny;
        $canScheduleMeetings = class_exists(MeetingService::class)
            ? MeetingService::canScheduleMeetings($supervisorId)
            : $canPublishAnnouncements;

        return [
            'primary_count' => $primaryCount,
            'co_supervisor_count' => $coSupCount,
            'is_primary_any' => $isPrimaryAny,
            'is_co_supervisor_any' => $isCoSupAny,
            'can_manage_co_supervisors' => $isPrimaryAny,
            'can_publish_announcements' => $canPublishAnnouncements,
            'can_schedule_meetings' => $canScheduleMeetings,
            'can_manage_classes' => $canManageClasses,
            'can_add_students' => $canAddStudents,
            'can_review_proposals' => $canReviewProposals,
            'can_monitor_projects' => $canMonitorProjects,
            'can_manage_groups' => $canManageGroups,
        ];
    }

    /**
     * Resolve authorized catalog items for the requested dashboard.
     *
     * @param string $dashboardId 'supervisor_dashboard'|'admin_dashboard'|'student_dashboard'
     * @param array<string, mixed> $context
     * @return array<int, array<string, mixed>>
     */
    public static function getAuthorizedCatalog(string $dashboardId, array $context = []): array
    {
        if (!Auth::check()) {
            return [];
        }

        $role = strtolower((string)(Auth::role() ?? ''));
        $rawCatalog = match ($dashboardId) {
            'supervisor_dashboard' => $role === 'supervisor' ? self::supervisorCatalog($context) : [],
            'admin_dashboard' => $role === 'admin' ? self::adminCatalog($context) : [],
            'student_dashboard' => $role === 'student' ? self::studentCatalog($context) : [],
            default => [],
        };

        $normalized = [];
        foreach ($rawCatalog as $idx => $item) {
            if (isset($item['authorized']) && !$item['authorized']) {
                continue;
            }
            $id = preg_replace('/[^a-z0-9_-]/i', '', (string)($item['id'] ?? ''));
            if ($id === '') {
                continue;
            }

            $mandatory = !empty($item['mandatory']);
            $defaultSpan = (int)($item['defaultSpan'] ?? 12);
            $allowedSpans = array_values(array_unique(array_map('intval', $item['allowedSpans'] ?? [$defaultSpan])));
            if (!in_array($defaultSpan, $allowedSpans, true)) {
                array_unshift($allowedSpans, $defaultSpan);
            }

            $supportsChartType = !empty($item['supportsChartType']);
            $chartTypes = $supportsChartType ? (array)($item['chartTypes'] ?? []) : [];
            $defaultChartType = $supportsChartType
                ? (string)($item['defaultChartType'] ?? (array_key_first($chartTypes) ?: 'bar'))
                : null;

            $normalized[] = [
                'id' => $id,
                'title' => (string)($item['title'] ?? $id),
                'description' => (string)($item['description'] ?? ''),
                'category' => (string)($item['category'] ?? 'General'),
                'icon' => (string)($item['icon'] ?? 'bi-grid'),
                'kind' => (string)($item['kind'] ?? 'panel'),
                'mandatory' => $mandatory,
                'removable' => !$mandatory && ($item['removable'] ?? true),
                'defaultVisible' => $mandatory ? true : (bool)($item['defaultVisible'] ?? true),
                'defaultOrder' => (int)($item['defaultOrder'] ?? (($idx + 1) * 10)),
                'defaultSpan' => $defaultSpan,
                'allowedSpans' => $allowedSpans,
                'supportsChartType' => $supportsChartType,
                'defaultChartType' => $defaultChartType,
                'chartTypes' => $chartTypes,
                'badgeText' => isset($item['badgeText']) ? (string)$item['badgeText'] : null,
            ];
        }

        usort($normalized, static fn(array $a, array $b): int => $a['defaultOrder'] <=> $b['defaultOrder']);
        return $normalized;
    }

    /**
     * Render the "Customize Dashboard" action button and serialized authorized catalog JSON.
     *
     * @param string $dashboardId
     * @param array<string, mixed> $context
     * @param array<string, mixed> $options Optional keys: button_class, label
     */
    public static function button(string $dashboardId, array $context = [], array $options = []): string
    {
        if (!Auth::check()) {
            return '';
        }

        $catalog = self::getAuthorizedCatalog($dashboardId, $context);
        if (empty($catalog)) {
            return '';
        }

        $scope = self::userScope();
        $btnClass = trim((string)($options['button_class'] ?? 'btn btn-outline-primary btn-sm gt-dash-customize-btn'));
        $label = trim((string)($options['label'] ?? 'Customize Dashboard'));

        $payload = [
            'version' => self::SCHEMA_VERSION,
            'dashboardId' => $dashboardId,
            'envHash' => $scope['envHash'],
            'userId' => $scope['userId'],
            'userRole' => $scope['role'],
            'catalog' => $catalog,
        ];

        $json = json_encode(
            $payload,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );

        return sprintf(
            '<button type="button" id="gtCustomizeDashBtn" class="%s" data-gt-dash-trigger="%s" aria-expanded="false">'
            . '<i class="bi bi-sliders2 me-1" aria-hidden="true"></i><span>%s</span>'
            . '<span class="gt-dash-custom-dot d-none ms-1" id="gtDashCustomDot" title="Customized layout active"></span>'
            . '</button>'
            . '<script type="application/json" class="gt-dash-config" data-gt-dash-id="%s">%s</script>',
            htmlspecialchars($btnClass, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($dashboardId, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($label, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($dashboardId, ENT_QUOTES, 'UTF-8'),
            $json ?: '{}'
        );
    }

    /**
     * Render the responsive Edit Mode toolbar banner shown when customizing a dashboard.
     */
    public static function editToolbar(string $dashboardId, string $portalTitle = 'Dashboard'): string
    {
        $safeDashId = htmlspecialchars($dashboardId, ENT_QUOTES, 'UTF-8');
        $safePortal = htmlspecialchars($portalTitle, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div id="gtDashEditBar" class="gt-dash-edit-bar d-none mb-3" data-gt-dash-bar="{$safeDashId}" role="region" aria-label="Dashboard Customization Controls">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-2">
        <div class="d-flex align-items-start align-items-sm-center gap-2">
            <span class="gt-dash-edit-icon flex-shrink-0" aria-hidden="true">
                <i class="bi bi-grid-1x2-fill"></i>
            </span>
            <div>
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <strong class="text-dark gt-dash-edit-heading">Edit Mode: {$safePortal}</strong>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle d-none" id="gtDashUnsavedBadge">Unsaved Changes</span>
                </div>
                <p class="small text-secondary mb-0">
                    Reorder widgets (drag or use arrows), resize cards, switch graph styles, add catalog widgets, or remove optional sections.
                </p>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 gt-dash-edit-actions">
            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="gtDashAddWidgetBtn">
                <i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Add Widget
            </button>
            <button type="button" class="btn btn-primary btn-sm fw-semibold shadow-sm" id="gtDashSaveBtn">
                <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Save Layout
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold" id="gtDashCancelBtn">
                <i class="bi bi-x-lg me-1" aria-hidden="true"></i> Cancel
            </button>
            <button type="button" class="btn btn-outline-danger btn-sm fw-semibold" id="gtDashResetBtn">
                <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Restore Default
            </button>
        </div>
    </div>
</div>
HTML;
    }

    /**
     * Supervisor & Co-Supervisor widget catalog.
     *
     * @param array<string, mixed> $ctx
     * @return array<int, array<string, mixed>>
     */
    private static function supervisorCatalog(array $ctx): array
    {
        $isPrimaryAny = !empty($ctx['is_primary_any']);
        $canManageCoSup = !empty($ctx['can_manage_co_supervisors']);
        $canBroadcast = !empty($ctx['can_publish_announcements']);
        $canScheduleMeetings = !empty($ctx['can_schedule_meetings']);
        $canManageClasses = $ctx['can_manage_classes'] ?? true;
        $canAddStudents = $ctx['can_add_students'] ?? true;
        $canReviewProposals = $ctx['can_review_proposals'] ?? true;
        $canMonitorProjects = $ctx['can_monitor_projects'] ?? true;

        return [
            [
                'id' => 'sup_priority_alerts',
                'title' => 'High-Priority Review Alerts',
                'description' => 'Pending documentation evaluations and group member/rename requests requiring immediate attention.',
                'category' => 'Academic Management',
                'icon' => 'bi-exclamation-diamond-fill',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 10,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
            ],
            [
                'id' => 'sup_proposal_deadline',
                'title' => 'Common Proposal Submission Deadline',
                'description' => 'Submission window status and proposal deadline coverage across assigned classes.',
                'category' => 'Academic Management',
                'icon' => 'bi-calendar2-event-fill',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 20,
                'defaultSpan' => 12,
                'allowedSpans' => [6, 12],
            ],
            [
                'id' => 'sup_kpi_classes',
                'title' => 'Assigned Classes KPI',
                'description' => 'Total FYP classes assigned to your supervisory portfolio.',
                'category' => 'Statistics',
                'icon' => 'bi-collection-fill',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 30,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_kpi_students',
                'title' => 'Enrolled Students KPI',
                'description' => 'Active enrolled FYP candidates and pending enrollment request count.',
                'category' => 'Statistics',
                'icon' => 'bi-mortarboard-fill',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 40,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_kpi_projects',
                'title' => 'Supervised Projects KPI',
                'description' => 'Combined count of FYP groups and authorized solo projects.',
                'category' => 'Statistics',
                'icon' => 'bi-diagram-3-fill',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 50,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_kpi_proposals',
                'title' => 'Pending Proposals KPI',
                'description' => 'Proposals waiting for supervisory review and feedback.',
                'category' => 'Statistics',
                'icon' => 'bi-file-earmark-medical-fill',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 60,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_metric_approved_proposals',
                'title' => 'Approved Proposals Card',
                'description' => 'Summary count of approved proposals cleared for active project execution.',
                'category' => 'Statistics',
                'icon' => 'bi-file-earmark-check-fill',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 70,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_metric_tasks_review',
                'title' => 'Tasks To Review Card',
                'description' => 'Weekly project deliverables submitted by groups and awaiting evaluation.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-list-check',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 80,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_metric_thesis',
                'title' => 'Documentation Submissions Card',
                'description' => 'Final documentation reports awaiting review or evaluated.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-journal-check',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 90,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_metric_unread_messages',
                'title' => 'Unread FYP Messages Card',
                'description' => 'Unread messages in supervised group and student consultation channels.',
                'category' => 'Communication',
                'icon' => 'bi-chat-dots-fill',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 100,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_quick_actions_hub',
                'title' => 'Quick Supervisory Actions Bar',
                'description' => 'Multi-link quick launch pad for classes, students, proposals, tasks, messages, and analytics.',
                'category' => 'Quick Actions',
                'icon' => 'bi-lightning-charge-fill',
                'kind' => 'action',
                'defaultVisible' => true,
                'defaultOrder' => 110,
                'defaultSpan' => 12,
                'allowedSpans' => [6, 12],
            ],
            [
                'id' => 'sup_chart_group_progress',
                'title' => 'Group Progress Comparison Chart',
                'description' => 'Task completion percentage across each supervised FYP group.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-bar-chart-fill',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 120,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'bar',
                'chartTypes' => ['bar' => 'Vertical Bar', 'horizontalBar' => 'Horizontal Bar', 'line' => 'Line Trend'],
            ],
            [
                'id' => 'sup_chart_class_completion',
                'title' => 'Class Completion Comparison Chart',
                'description' => 'Overall completion rate across each assigned FYP class.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-bar-chart-line-fill',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 130,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'bar',
                'chartTypes' => ['bar' => 'Vertical Bar', 'horizontalBar' => 'Horizontal Bar'],
            ],
            [
                'id' => 'sup_chart_student_contrib',
                'title' => 'Student Contribution Distribution Chart',
                'description' => 'Approved task deliveries per student candidate under supervision.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-people-fill',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 140,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'bar',
                'chartTypes' => ['bar' => 'Vertical Bar', 'horizontalBar' => 'Horizontal Bar'],
            ],
            [
                'id' => 'sup_chart_weekly_subs',
                'title' => 'Weekly Submission Activity Chart',
                'description' => 'Weekly progress report volume trend across supervised groups.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-graph-up-arrow',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 150,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'line',
                'chartTypes' => ['line' => 'Line Chart', 'bar' => 'Bar Chart'],
            ],
            [
                'id' => 'sup_chart_proposal_stats',
                'title' => 'Proposal Status Breakdown Chart',
                'description' => 'Distribution of Approved, Pending Review, Rejected, and Draft proposals.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-pie-chart-fill',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 160,
                'defaultSpan' => 4,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'pie',
                'chartTypes' => ['pie' => 'Pie Chart', 'doughnut' => 'Doughnut', 'bar' => 'Bar Chart'],
            ],
            [
                'id' => 'sup_chart_work_breakdown',
                'title' => 'Project Work Breakdown Chart',
                'description' => 'Approved vs In-Progress vs Pending vs Overdue work distribution.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-pie-chart',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 170,
                'defaultSpan' => 4,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'doughnut',
                'chartTypes' => ['doughnut' => 'Doughnut', 'pie' => 'Pie Chart', 'bar' => 'Bar Chart'],
            ],
            [
                'id' => 'sup_chart_skills',
                'title' => 'Project Skills Distribution Chart',
                'description' => 'Technical skill coverage across students in supervised classes.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-code-slash',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 180,
                'defaultSpan' => 4,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'bar',
                'chartTypes' => ['bar' => 'Vertical Bar', 'horizontalBar' => 'Horizontal Bar'],
            ],
            [
                'id' => 'sup_table_pending_requests',
                'title' => 'Students\' Pending Requests Table',
                'description' => 'Pending class enrollment requests with one-click Approve/Reject controls.',
                'category' => 'Academic Management',
                'icon' => 'bi-person-plus-fill',
                'kind' => 'table',
                'defaultVisible' => true,
                'defaultOrder' => 190,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => (bool)$canAddStudents,
            ],
            [
                'id' => 'sup_table_class_overview',
                'title' => 'Class Performance Overview Table',
                'description' => 'Assigned FYP classes with enrollment counts, proposals, and task completion.',
                'category' => 'Academic Management',
                'icon' => 'bi-table',
                'kind' => 'table',
                'defaultVisible' => true,
                'defaultOrder' => 200,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => (bool)$canManageClasses,
            ],
            [
                'id' => 'sup_table_group_overview',
                'title' => 'FYP Group Performance Overview Table',
                'description' => 'Progress, proposal status, overdue task flags, and management links per group.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-kanban',
                'kind' => 'table',
                'defaultVisible' => true,
                'defaultOrder' => 210,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => (bool)$canMonitorProjects,
            ],
            [
                'id' => 'sup_table_solo_projects',
                'title' => 'Authorized Solo Student Projects Table',
                'description' => 'Independent student projects overseen across assigned academic classes.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-person-workspace',
                'kind' => 'table',
                'defaultVisible' => true,
                'defaultOrder' => 220,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => (bool)$canMonitorProjects,
            ],
            [
                'id' => 'sup_recent_notifications',
                'title' => 'Recent System Notifications',
                'description' => 'Latest GradTrack alerts and quick link to Profile & Verification settings.',
                'category' => 'Communication',
                'icon' => 'bi-bell-fill',
                'kind' => 'list',
                'defaultVisible' => true,
                'defaultOrder' => 230,
                'defaultSpan' => 12,
                'allowedSpans' => [6, 12],
            ],

            // Optional Additional Catalog Widgets (Available in "Add Widget" Library)
            [
                'id' => 'sup_chart_task_completion',
                'title' => 'Task Completion Chart',
                'description' => 'Dedicated interactive visualization of approved, submitted, active, pending, and overdue deliverables.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-check2-square',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 240,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'doughnut',
                'chartTypes' => ['doughnut' => 'Doughnut Chart', 'bar' => 'Bar Chart', 'pie' => 'Pie Chart'],
                'authorized' => (bool)$canMonitorProjects,
                'badgeText' => 'Optional Graph',
            ],
            [
                'id' => 'sup_widget_pending_reviews_queue',
                'title' => 'Pending Reviews Summary Widget',
                'description' => 'Focused action queue aggregating Proposals, Tasks, Documentation Reviews, Enrollments, and Group Requests.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-clipboard2-check-fill',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 250,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
                'badgeText' => 'Action Queue',
            ],
            [
                'id' => 'sup_widget_recent_messages',
                'title' => 'Recent Messages',
                'description' => 'Latest supervised group consultation threads and unread message indicators.',
                'category' => 'Communication',
                'icon' => 'bi-chat-left-dots-fill',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 260,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
            ],
            [
                'id' => 'sup_widget_task_progress_summary',
                'title' => 'Task Progress Summary Widget',
                'description' => 'Real-time task velocity, overall completion percentage, and on-time delivery breakdown.',
                'category' => 'Statistics',
                'icon' => 'bi-speedometer2',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 270,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
                'authorized' => (bool)$canMonitorProjects,
            ],
            [
                'id' => 'sup_widget_announcements_feed',
                'title' => 'Published Class Announcements',
                'description' => 'Recent official broadcasts sent to your Primary classes with recipient read progress.',
                'category' => 'Communication',
                'icon' => 'bi-megaphone-fill',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 280,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
                'authorized' => (bool)$canBroadcast,
                'badgeText' => 'Primary Supervisor',
            ],
            [
                'id' => 'sup_qa_review_tasks',
                'title' => 'Review Tasks Quick Action',
                'description' => 'Direct shortcut to Group Progress & Tasks Evaluation Workspace.',
                'category' => 'Quick Actions',
                'icon' => 'bi-list-check',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 290,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => (bool)$canMonitorProjects,
            ],
            [
                'id' => 'sup_qa_review_proposals',
                'title' => 'Review Proposals Quick Action',
                'description' => 'Direct shortcut to inspect and approve student FYP proposals.',
                'category' => 'Quick Actions',
                'icon' => 'bi-file-earmark-check',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 300,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => (bool)$canReviewProposals,
            ],
            [
                'id' => 'sup_qa_my_classes',
                'title' => 'My Classes Quick Action',
                'description' => 'Direct shortcut to open assigned FYP academic classes.',
                'category' => 'Quick Actions',
                'icon' => 'bi-collection',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 310,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => (bool)$canManageClasses,
            ],
            [
                'id' => 'sup_qa_thesis_reviews',
                'title' => 'Documentation Submissions Quick Action',
                'description' => 'Direct shortcut to review uploaded Final Documentation PDFs.',
                'category' => 'Quick Actions',
                'icon' => 'bi-mortarboard',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 320,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => (bool)$canMonitorProjects,
            ],
            [
                'id' => 'sup_qa_messages',
                'title' => 'Open Messages Quick Action',
                'description' => 'Direct shortcut to active supervised student consultations.',
                'category' => 'Quick Actions',
                'icon' => 'bi-chat-dots',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 330,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'sup_qa_co_supervisors',
                'title' => 'Manage Co-Supervisors Quick Action',
                'description' => 'Direct shortcut to appoint Co-Supervisors and configure per-class access permissions.',
                'category' => 'Quick Actions',
                'icon' => 'bi-person-gear',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 340,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $isPrimaryAny && $canManageCoSup,
                'badgeText' => 'Primary Supervisor Only',
            ],
            [
                'id' => 'sup_qa_broadcasts',
                'title' => 'Send Announcement Quick Action',
                'description' => 'Direct shortcut to publish official one-way announcements to authorized classes.',
                'category' => 'Quick Actions',
                'icon' => 'bi-megaphone',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 350,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $canBroadcast,
            ],
            [
                'id' => 'sup_widget_upcoming_meetings',
                'title' => 'Upcoming FYP Meetings',
                'description' => 'Next scheduled online, physical, and hybrid supervision meetings with quick join/details links.',
                'category' => 'Communication',
                'icon' => 'bi-camera-video-fill',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 285,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
            ],
            [
                'id' => 'sup_qa_meetings',
                'title' => 'Schedule Meeting Quick Action',
                'description' => 'Direct shortcut to schedule FYP meetings and notify participants.',
                'category' => 'Quick Actions',
                'icon' => 'bi-calendar-plus',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 355,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $canScheduleMeetings,
            ],
        ];
    }

    /**
     * Admin Dashboard widget catalog.
     *
     * @param array<string, mixed> $ctx
     * @return array<int, array<string, mixed>>
     */
    private static function adminCatalog(array $ctx): array
    {
        return [
            [
                'id' => 'adm_quick_ops',
                'title' => 'Quick Management Operations',
                'description' => 'Institutional shortcuts to directories, approvals, classes, enrollments, reports, and resets.',
                'category' => 'Quick Actions',
                'icon' => 'bi-lightning-charge-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 275,
                'defaultSpan' => 12,
                'allowedSpans' => [6, 12],
            ],
            [
                'id' => 'adm_kpi_students',
                'title' => 'Total Students',
                'description' => 'University-wide student count across filtered academic scope.',
                'category' => 'Statistics',
                'icon' => 'bi-mortarboard',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 10,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_active_students',
                'title' => 'Active vs Suspended Students Stat',
                'description' => 'Count of active and suspended student accounts.',
                'category' => 'Statistics',
                'icon' => 'bi-person-check',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 130,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_pending_students',
                'title' => 'Pending Student Approvals Stat',
                'description' => 'Student registrations waiting for verification or approval.',
                'category' => 'Statistics',
                'icon' => 'bi-hourglass-split',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 140,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_supervisors',
                'title' => 'Total Supervisors',
                'description' => 'Distinct supervisor accounts across filtered scope.',
                'category' => 'Statistics',
                'icon' => 'bi-person-workspace',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 20,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_departments',
                'title' => 'Academic Departments Stat',
                'description' => 'Configured institutional FYP departments.',
                'category' => 'Academic Management',
                'icon' => 'bi-building',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 150,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_classes',
                'title' => 'Active Classes',
                'description' => 'Currently running classes across departments.',
                'category' => 'Academic Management',
                'icon' => 'bi-collection',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 30,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_groups',
                'title' => 'FYP Groups',
                'description' => 'Registered project groups within selected scope.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-people-fill',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 40,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_widget_needs_attention',
                'title' => 'Needs Attention',
                'description' => 'Compact queue for Student approvals, Supervisor verification, and Password reset requests.',
                'category' => 'Academic Management',
                'icon' => 'bi-bell',
                'kind' => 'list',
                'defaultVisible' => true,
                'defaultOrder' => 50,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
            ],
            [
                'id' => 'adm_kpi_proposals',
                'title' => 'Submitted Proposals Stat',
                'description' => 'Total FYP proposals submitted across active classes.',
                'category' => 'Academic Management',
                'icon' => 'bi-file-earmark-text',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 160,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_approved_proposals',
                'title' => 'Approved Proposals Stat',
                'description' => 'Proposals officially approved by faculty supervisors.',
                'category' => 'Statistics',
                'icon' => 'bi-file-earmark-check',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 170,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_rejected_proposals',
                'title' => 'Rejected / Revision Proposals Stat',
                'description' => 'Proposals returned to students for revisions.',
                'category' => 'Statistics',
                'icon' => 'bi-file-earmark-x',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 180,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_total_tasks',
                'title' => 'Total Assigned Tasks Stat',
                'description' => 'Cumulative project deliverables assigned across FYP groups.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-list-task',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 190,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_submitted_tasks',
                'title' => 'Tasks Submitted / In Review Stat',
                'description' => 'Task deliverables waiting for supervisor review.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-clock-history',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 200,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_approved_tasks',
                'title' => 'Approved Tasks & Rate Stat',
                'description' => 'Approved project deliverables and institutional completion ratio.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-check-all',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 210,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_overdue_tasks',
                'title' => 'Overdue Tasks Alert Stat',
                'description' => 'Project deliverables past deadline across filtered scope.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-alarm',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 220,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_active_sup',
                'title' => 'Active Verified Supervisors Stat',
                'description' => 'Currently verified faculty supervisors.',
                'category' => 'Statistics',
                'icon' => 'bi-patch-check',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 230,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_kpi_pending_sup',
                'title' => 'Pending Faculty Verifications Stat',
                'description' => 'Supervisor applications awaiting admin verification.',
                'category' => 'Academic Management',
                'icon' => 'bi-person-exclamation',
                'kind' => 'stat',
                'defaultVisible' => false,
                'defaultOrder' => 240,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_chart_students_dept',
                'title' => 'Students by Department',
                'description' => 'Student population breakdown across university departments.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-bar-chart',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 60,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'horizontalBar',
                'chartTypes' => ['horizontalBar' => 'Horizontal Bar', 'bar' => 'Vertical Bar', 'doughnut' => 'Doughnut'],
            ],
            [
                'id' => 'adm_chart_sup_dept',
                'title' => 'Supervisors by Department Chart',
                'description' => 'Faculty supervisor distribution across academic departments.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-pie-chart-fill',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 190,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'doughnut',
                'chartTypes' => ['doughnut' => 'Doughnut Chart', 'pie' => 'Pie Chart', 'bar' => 'Bar Chart'],
            ],
            [
                'id' => 'adm_chart_groups_dept',
                'title' => 'FYP Groups by Department Chart',
                'description' => 'Formed FYP groups across academic departments.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-diagram-3',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 200,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'bar',
                'chartTypes' => ['bar' => 'Vertical Bar', 'horizontalBar' => 'Horizontal Bar', 'doughnut' => 'Doughnut'],
            ],
            [
                'id' => 'adm_chart_proposal_status',
                'title' => 'Proposal Status',
                'description' => 'University-wide proposal review outcomes.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-pie-chart-fill',
                'kind' => 'chart',
                'defaultVisible' => true,
                'defaultOrder' => 70,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'horizontalBar',
                'chartTypes' => ['horizontalBar' => 'Horizontal Bar', 'pie' => 'Pie Chart', 'doughnut' => 'Doughnut Chart', 'bar' => 'Bar Chart'],
            ],
            [
                'id' => 'adm_chart_weekly_trends',
                'title' => 'Weekly Progress Activity Trend Chart',
                'description' => 'Weekly report submission velocity across recent academic weeks.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-graph-up',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 220,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'line',
                'chartTypes' => ['line' => 'Line Trend', 'bar' => 'Bar Chart'],
            ],
            [
                'id' => 'adm_chart_ontime_late',
                'title' => 'On-Time vs Late Submission Chart',
                'description' => 'Punctuality analysis comparing on-time vs late report submissions.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-clock-fill',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 230,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'doughnut',
                'chartTypes' => ['doughnut' => 'Doughnut Chart', 'pie' => 'Pie Chart', 'bar' => 'Bar Chart'],
            ],
            [
                'id' => 'adm_chart_class_status',
                'title' => 'Active vs Archived Classes Chart',
                'description' => 'Academic lifecycle status of university FYP classes.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-archive',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 240,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'bar',
                'chartTypes' => ['bar' => 'Bar Chart', 'doughnut' => 'Doughnut Chart', 'pie' => 'Pie Chart'],
            ],
            [
                'id' => 'adm_chart_enrollment_trends',
                'title' => 'Cohort Enrollment Trends Chart',
                'description' => 'Approved vs pending class enrollments across cohorts.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-bar-chart-line',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 250,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'bar',
                'chartTypes' => ['bar' => 'Bar Chart', 'line' => 'Line Chart'],
            ],
            [
                'id' => 'adm_table_pending_verifications',
                'title' => 'Pending Faculty Verifications Table',
                'description' => 'Recent supervisor verification queue with profile inspection links.',
                'category' => 'Academic Management',
                'icon' => 'bi-person-check-fill',
                'kind' => 'table',
                'defaultVisible' => false,
                'defaultOrder' => 260,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
            ],

            // Optional Additional Admin Catalog Widgets
            [
                'id' => 'adm_widget_pending_approvals_hub',
                'title' => 'Pending Account & Reset Queue',
                'description' => 'Consolidated action queue of Pending Students, Supervisors, Email Verifications, and Password Resets.',
                'category' => 'Academic Management',
                'icon' => 'bi-shield-exclamation',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 270,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
            ],
            [
                'id' => 'adm_chart_account_health',
                'title' => 'Account Lifecycle & Status Chart',
                'description' => 'Overview of Active, Pending, and Suspended accounts across Students and Supervisors.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-shield-check',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 280,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'doughnut',
                'chartTypes' => ['doughnut' => 'Doughnut Chart', 'bar' => 'Bar Chart', 'pie' => 'Pie Chart'],
            ],
            [
                'id' => 'adm_widget_email_outbox',
                'title' => 'Notification & Email Outbox Health',
                'description' => 'Live monitor for queued and failed system notification emails.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-envelope-check-fill',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 290,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
            ],
            [
                'id' => 'adm_qa_students',
                'title' => 'Students Directory Quick Action',
                'description' => 'Direct shortcut to student roster & account moderation.',
                'category' => 'Quick Actions',
                'icon' => 'bi-mortarboard-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 300,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_qa_supervisors',
                'title' => 'Faculty Verifications Quick Action',
                'description' => 'Direct shortcut to pending supervisor approvals.',
                'category' => 'Quick Actions',
                'icon' => 'bi-person-badge-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 310,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_qa_audit_logs',
                'title' => 'System Audit Logs Quick Action',
                'description' => 'Direct shortcut to institutional security & governance logs.',
                'category' => 'Quick Actions',
                'icon' => 'bi-shield-lock',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 320,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'adm_qa_reports',
                'title' => 'University Reports Quick Action',
                'description' => 'Direct shortcut to exportable university reports.',
                'category' => 'Quick Actions',
                'icon' => 'bi-file-earmark-spreadsheet',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 330,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
        ];
    }

    /**
     * Student Portal widget catalog (Leader, Member, Solo, and Ungrouped aware).
     *
     * @param array<string, mixed> $ctx
     * @return array<int, array<string, mixed>>
     */
    private static function studentCatalog(array $ctx): array
    {
        $isLeader = !empty($ctx['is_leader']) && empty($ctx['is_solo']);
        $isSolo = !empty($ctx['is_solo']);
        $canManage = $isLeader || $isSolo;
        $hasGroup = !empty($ctx['has_group']);
        $isProposalApproved = !empty($ctx['is_proposal_approved']);
        $hasFinalThesis = !empty($ctx['has_final_thesis']);

        return [
            [
                'id' => 'stu_card_dept',
                'title' => 'Department & Cohort Card',
                'description' => 'Your enrolled university department and academic intake cohort.',
                'category' => 'Statistics',
                'icon' => 'bi-building',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 10,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'stu_card_class',
                'title' => 'Active Class & Term Card',
                'description' => 'Assigned FYP academic class, section, and primary faculty supervisor.',
                'category' => 'Academic Management',
                'icon' => 'bi-mortarboard',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 20,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'stu_card_group',
                'title' => 'FYP Group / Project Card',
                'description' => 'Your team group code, member roster size, or solo project designation.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-people',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 30,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'stu_card_status',
                'title' => 'Project Stage & Proposal Status Card',
                'description' => 'Proposal evaluation status and current FYP workflow phase.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-clipboard2-check',
                'kind' => 'stat',
                'defaultVisible' => true,
                'defaultOrder' => 40,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'stu_workflow_tracker',
                'title' => 'Project Workflow Stage Tracker',
                'description' => 'Interactive 3-stage FYP milestone progress tracker from Proposal to Active Tasks.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-signpost-split',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 50,
                'defaultSpan' => 12,
                'allowedSpans' => [6, 12],
            ],
            [
                'id' => 'stu_quick_actions_bar',
                'title' => 'Quick Actions Hub',
                'description' => 'Fast launch links to Proposal Workspace, My Group, Tasks, and Progress Analytics.',
                'category' => 'Quick Actions',
                'icon' => 'bi-lightning-charge',
                'kind' => 'action',
                'defaultVisible' => true,
                'defaultOrder' => 60,
                'defaultSpan' => 12,
                'allowedSpans' => [6, 12],
            ],
            [
                'id' => 'stu_skills_card',
                'title' => 'Technical Skills & Proficiencies',
                'description' => 'Verified technical skill tags and custom skill approval requests.',
                'category' => 'Academic Management',
                'icon' => 'bi-code-slash',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 70,
                'defaultSpan' => 12,
                'allowedSpans' => [6, 12],
            ],
            [
                'id' => 'stu_leader_tasks_overview',
                'title' => 'Project Task Management & Metrics',
                'description' => 'Group or Solo project deliverable counters, weekly reports inbox, and task board status.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-kanban',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 80,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => $canManage,
            ],
            [
                'id' => 'stu_member_deliverables',
                'title' => 'Personal Deliverables & FYP Performance',
                'description' => 'Your assigned, pending, submitted, approved, overdue, and on-time deliverable KPIs.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-list-task',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 90,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => !$canManage,
            ],
            [
                'id' => 'stu_comm_hub',
                'title' => 'FYP Communication & Contact Hub',
                'description' => 'Group Chat, Supervisor Channel, Announcements, and FYP Meetings.',
                'category' => 'Communication',
                'icon' => 'bi-chat-dots',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 100,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => $hasGroup || $isSolo,
            ],
            [
                'id' => 'stu_group_project_card',
                'title' => 'Active Group / Solo Project Details',
                'description' => 'Academic class, assigned supervisors, leadership role, and member roster.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-diagram-3',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 110,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
            ],
            [
                'id' => 'stu_final_thesis_card',
                'title' => 'Final Documentation Submission Card',
                'description' => 'Final documentation upload deadline, milestone eligibility, and latest submitted version.',
                'category' => 'Academic Management',
                'icon' => 'bi-mortarboard-fill',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 120,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => $hasFinalThesis,
            ],
            [
                'id' => 'stu_proposal_workspace',
                'title' => 'Proposal Submission & Review Workspace',
                'description' => 'Deadline countdown, proposal submission form, version history, and authorized review status.',
                'category' => 'Academic Management',
                'icon' => 'bi-file-earmark-richtext',
                'kind' => 'panel',
                'defaultVisible' => true,
                'defaultOrder' => 130,
                'defaultSpan' => 12,
                'allowedSpans' => [12],
                'authorized' => ($hasGroup || $isSolo),
            ],

            // Optional Catalog-Only Student Widgets (Real DB-Driven)
            [
                'id' => 'stu_chart_weekly_progress',
                'title' => 'Weekly Progress Chart',
                'description' => 'Real database-driven chart of your weekly task progress percentage across active project weeks.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-graph-up-arrow',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 140,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'line',
                'chartTypes' => ['line' => 'Line Progress', 'bar' => 'Bar Chart'],
                'authorized' => ($hasGroup || $isSolo),
            ],
            [
                'id' => 'stu_chart_task_breakdown',
                'title' => 'Project Task Status Chart',
                'description' => 'Visual breakdown of Completed/Approved, Submitted, In Progress, Pending, and Overdue tasks.',
                'category' => 'Charts & Analytics',
                'icon' => 'bi-pie-chart-fill',
                'kind' => 'chart',
                'defaultVisible' => false,
                'defaultOrder' => 150,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 8, 12],
                'supportsChartType' => true,
                'defaultChartType' => 'doughnut',
                'chartTypes' => ['doughnut' => 'Doughnut Chart', 'pie' => 'Pie Chart', 'bar' => 'Bar Chart'],
                'authorized' => ($hasGroup || $isSolo),
            ],
            [
                'id' => 'stu_widget_deadlines',
                'title' => 'Upcoming Task Deadlines',
                'description' => 'Next scheduled deliverable due dates and remaining submission targets.',
                'category' => 'Project & Task Monitoring',
                'icon' => 'bi-calendar-check',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 160,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
                'authorized' => ($hasGroup || $isSolo),
            ],
            [
                'id' => 'stu_widget_recent_feedback',
                'title' => 'Recent Supervisor Feedback',
                'description' => 'Authorized latest evaluation comments and review notes.',
                'category' => 'Communication',
                'icon' => 'bi-chat-square-quote',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 170,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
                'authorized' => ($hasGroup || $isSolo),
            ],
            [
                'id' => 'stu_widget_notifications',
                'title' => 'Recent Portal Notifications',
                'description' => 'Latest GradTrack system alerts and timeline updates for your account.',
                'category' => 'Communication',
                'icon' => 'bi-bell-fill',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 180,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
            ],
            [
                'id' => 'stu_qa_my_tasks',
                'title' => 'My Tasks Quick Action',
                'description' => 'Direct shortcut to view and submit your assigned deliverables.',
                'category' => 'Quick Actions',
                'icon' => 'bi-check2-circle',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 190,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $isProposalApproved && ($hasGroup || $isSolo),
            ],
            [
                'id' => 'stu_qa_task_board',
                'title' => 'Manage Task Board Quick Action',
                'description' => 'Leader/Solo shortcut to configure tasks, milestones, and timelines.',
                'category' => 'Quick Actions',
                'icon' => 'bi-kanban-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 200,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $canManage && $isProposalApproved,
                'badgeText' => $isSolo ? 'Solo Control' : 'Group Leader',
            ],
            [
                'id' => 'stu_qa_weekly_reports',
                'title' => 'Weekly Reports Quick Action',
                'description' => 'Direct shortcut to submit or inspect weekly progress updates.',
                'category' => 'Quick Actions',
                'icon' => 'bi-journal-text',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 210,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $isProposalApproved && ($hasGroup || $isSolo),
            ],
            [
                'id' => 'stu_qa_group_chat',
                'title' => 'Group Chat Quick Action',
                'description' => 'Direct shortcut to collaborate with your FYP group team members.',
                'category' => 'Quick Actions',
                'icon' => 'bi-chat-dots-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 220,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $hasGroup && !$isSolo,
            ],
            [
                'id' => 'stu_qa_supervisor_messages',
                'title' => 'Supervisor Messages Quick Action',
                'description' => 'Direct consultation channel with your assigned Primary Supervisor.',
                'category' => 'Quick Actions',
                'icon' => 'bi-chat-left-text-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 230,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
                'authorized' => $canManage && ($hasGroup || $isSolo),
                'badgeText' => $isSolo ? 'Solo Channel' : 'Leader Only',
            ],
            [
                'id' => 'stu_widget_upcoming_meetings',
                'title' => 'Upcoming FYP Meetings',
                'description' => 'Scheduled online, physical, and hybrid supervision sessions assigned to your group or project.',
                'category' => 'Communication',
                'icon' => 'bi-camera-video-fill',
                'kind' => 'list',
                'defaultVisible' => false,
                'defaultOrder' => 232,
                'defaultSpan' => 6,
                'allowedSpans' => [4, 6, 12],
            ],
            [
                'id' => 'stu_qa_meetings',
                'title' => 'FYP Meetings Quick Action',
                'description' => 'View upcoming meetings, meeting agendas, and external join links.',
                'category' => 'Quick Actions',
                'icon' => 'bi-camera-video-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 234,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'stu_qa_announcements',
                'title' => 'Announcements Quick Action',
                'description' => 'Open Supervisor Announcements and unread notices.',
                'category' => 'Quick Actions',
                'icon' => 'bi-megaphone-fill',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 236,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
            [
                'id' => 'stu_qa_view_progress',
                'title' => 'Progress Analytics Quick Action',
                'description' => 'Direct shortcut to open your full FYP analytics and velocity summary.',
                'category' => 'Quick Actions',
                'icon' => 'bi-graph-up',
                'kind' => 'action',
                'defaultVisible' => false,
                'defaultOrder' => 240,
                'defaultSpan' => 3,
                'allowedSpans' => [3, 4, 6],
            ],
        ];
    }
}
