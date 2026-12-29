<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$meetings = $meetings ?? ['upcoming' => [], 'completed' => [], 'cancelled' => [], 'all' => []];
$upcoming = $meetings['upcoming'] ?? [];
$completed = $meetings['completed'] ?? [];
$cancelled = $meetings['cancelled'] ?? [];
$tablesReady = $tables_ready ?? true;
$canSchedule = !empty($can_schedule);
$hasActiveClasses = !empty($has_active_classes);
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-11">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/communication'); ?>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-0">FYP Meeting Management</h3>
                <p class="text-secondary small mb-0">Schedule online, physical, or hybrid supervision meetings, share links, track history, and auto-notify all participants (Asia/Karachi &middot; PKT).</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3">
                    <i class="bi bi-megaphone me-1"></i> Announcements
                </a>
                <?php if ($canSchedule && $tablesReady): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 fw-semibold shadow-sm">
                        <i class="bi bi-calendar-plus-fill me-1"></i> Schedule Meeting
                    </a>
                <?php elseif ($tablesReady && !$hasActiveClasses): ?>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" title="Create your first academic class so students can be targeted">
                        <i class="bi bi-plus-circle me-1"></i> Create Academic Class
                    </a>
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary btn-sm px-3 fw-semibold shadow-sm" title="Open Schedule FYP Meeting form">
                        <i class="bi bi-calendar-plus-fill me-1"></i> Schedule Meeting
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$tablesReady): ?>
            <div class="alert alert-warning border-0 shadow-sm mb-4">
                <i class="bi bi-database-exclamation me-2"></i>
                <strong>Migration Required:</strong> Meeting management tables have not been applied yet. Run database migration <code>040_meetings_and_broadcast_all_students.sql</code> to enable scheduling.
            </div>
        <?php elseif (!$canSchedule && !$hasActiveClasses): ?>
            <div class="alert alert-info border-0 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <i class="bi bi-info-circle-fill me-2"></i>
                    <strong>No Active Academic Class Found:</strong> Create your first class under <strong>Academic Management &rarr; My Classes</strong> before submitting a meeting so eligible departments, classes, and students can be selected.
                </div>
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-primary fw-semibold">
                    <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Create Academic Class &rarr;
                </a>
            </div>
        <?php elseif (!$canSchedule): ?>
            <div class="alert alert-info border-0 shadow-sm mb-4">
                <i class="bi bi-shield-lock me-2"></i>
                Meeting creation is limited to Primary Supervisors and Co-Supervisors explicitly granted meeting scheduling permission on their active classes.
            </div>
        <?php endif; ?>

        <!-- Clickable KPI Strip (switches meeting tabs on click) -->
        <div class="row g-3 mb-4" id="meetingKpiStrip">
            <div class="col-6 col-md-3">
                <button type="button"
                        class="metric-card gt-card-clickable border border-primary shadow-sm h-100 w-100 text-start gt-meeting-kpi-btn"
                        data-tab-target="#tab-upcoming-btn"
                        title="View Upcoming Meetings">
                    <div class="metric-icon blue flex-shrink-0"><i class="bi bi-calendar-event-fill fs-4"></i></div>
                    <div>
                        <div class="metric-value text-primary"><?php echo count($upcoming); ?></div>
                        <div class="metric-label">Upcoming</div>
                    </div>
                </button>
            </div>
            <div class="col-6 col-md-3">
                <button type="button"
                        class="metric-card gt-card-clickable border shadow-sm h-100 w-100 text-start gt-meeting-kpi-btn"
                        data-tab-target="#tab-completed-btn"
                        title="View Completed / Past Meetings">
                    <div class="metric-icon green flex-shrink-0"><i class="bi bi-check-circle-fill fs-4"></i></div>
                    <div>
                        <div class="metric-value text-success"><?php echo count($completed); ?></div>
                        <div class="metric-label">Completed / Past</div>
                    </div>
                </button>
            </div>
            <div class="col-6 col-md-3">
                <button type="button"
                        class="metric-card gt-card-clickable border shadow-sm h-100 w-100 text-start gt-meeting-kpi-btn"
                        data-tab-target="#tab-cancelled-btn"
                        title="View Cancelled Meetings">
                    <div class="metric-icon amber flex-shrink-0"><i class="bi bi-x-circle-fill fs-4"></i></div>
                    <div>
                        <div class="metric-value text-danger"><?php echo count($cancelled); ?></div>
                        <div class="metric-label">Cancelled</div>
                    </div>
                </button>
            </div>
            <div class="col-6 col-md-3">
                <button type="button"
                        class="metric-card gt-card-clickable border shadow-sm h-100 w-100 text-start gt-meeting-kpi-btn"
                        data-tab-target="#tab-upcoming-btn"
                        data-show-history="1"
                        title="Jump to Full Meeting History">
                    <div class="metric-icon purple flex-shrink-0"><i class="bi bi-clock-history fs-4"></i></div>
                    <div>
                        <div class="metric-value"><?php echo count($meetings['all'] ?? []); ?></div>
                        <div class="metric-label">Total History</div>
                    </div>
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden" id="meetingsDirectoryCard">
            <div class="gt-card-header px-3 pt-3 pb-0 bg-light border-bottom">
                <ul class="nav nav-tabs border-bottom-0" id="supMeetingTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold" id="tab-upcoming-btn" data-bs-toggle="tab" data-bs-target="#tabUpcoming" type="button" role="tab">
                            <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Upcoming Meetings <span class="badge bg-primary rounded-pill ms-1"><?php echo count($upcoming); ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="tab-completed-btn" data-bs-toggle="tab" data-bs-target="#tabCompleted" type="button" role="tab">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Completed / Past <span class="badge bg-success-subtle text-success rounded-pill ms-1"><?php echo count($completed); ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="tab-cancelled-btn" data-bs-toggle="tab" data-bs-target="#tabCancelled" type="button" role="tab">
                            <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancelled <span class="badge bg-danger-subtle text-danger rounded-pill ms-1"><?php echo count($cancelled); ?></span>
                        </button>
                    </li>
                </ul>
            </div>

            <div class="tab-content p-3 p-md-4">
                <?php
                $renderSection = static function (array $items, string $emptyMsg) use ($baseUrl, $canSchedule, $hasActiveClasses, $tablesReady): void {
                    if (empty($items)) {
                        echo '<div class="text-center py-5 text-muted">';
                        echo '<i class="bi bi-calendar2-x fs-1 d-block mb-2 opacity-50"></i>';
                        echo '<div class="fw-semibold text-dark mb-2">' . htmlspecialchars($emptyMsg, ENT_QUOTES, 'UTF-8') . '</div>';
                        if ($tablesReady && ($canSchedule || !$hasActiveClasses)) {
                            echo '<a href="' . htmlspecialchars($baseUrl . '/supervisor/meetings/create', ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary btn-sm mt-1">';
                            echo '<i class="bi bi-calendar-plus-fill me-1"></i> Schedule Meeting</a>';
                        }
                        echo '</div>';
                        return;
                    }
                    echo '<div class="d-flex flex-column gap-3">';
                    foreach ($items as $m) {
                        $mId = (int)$m['id'];
                        $typeBadge = match ($m['meeting_type']) {
                            'online' => 'bg-info-subtle text-info-emphasis border-info-subtle',
                            'physical' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                            default => 'bg-primary-subtle text-primary border-primary-subtle',
                        };
                        $statusBadge = match ($m['status']) {
                            'cancelled' => 'bg-danger-subtle text-danger border-danger-subtle',
                            'completed' => 'bg-success-subtle text-success border-success-subtle',
                            default => (!empty($m['is_past_unclosed']) ? 'bg-secondary-subtle text-secondary border-secondary-subtle' : 'bg-primary-subtle text-primary border-primary-subtle'),
                        };
                        $statusText = $m['status'] === 'scheduled' && !empty($m['is_past_unclosed'])
                            ? 'Past (Unclosed)'
                            : ucfirst((string)$m['status']);
                        ?>
                        <div class="border rounded-3 p-3 bg-white shadow-xs">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <span class="badge border <?php echo $statusBadge; ?>"><?php echo htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="badge border <?php echo $typeBadge; ?>"><?php echo htmlspecialchars(ucfirst((string)$m['meeting_type']), ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if (!empty($m['department_name'])): ?>
                                            <span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($m['department_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                        <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($m['classes_display'] ?? $m['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if ((int)($m['reschedule_count'] ?? 0) > 0): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Rescheduled &times;<?php echo (int)$m['reschedule_count']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h5 class="fw-bold text-dark mb-1">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . $mId, ENT_QUOTES, 'UTF-8'); ?>" class="text-dark text-decoration-none">
                                            <?php echo htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </h5>
                                    <div class="small text-secondary d-flex flex-wrap gap-3 mb-2">
                                        <span><i class="bi bi-calendar3 me-1 text-primary"></i><?php echo htmlspecialchars($m['day_date_formatted'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span>
                                            <i class="bi bi-clock me-1 text-primary"></i>
                                            <?php echo htmlspecialchars($m['start_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if (!empty($m['end_time_formatted'])): ?>
                                                &ndash; <?php echo htmlspecialchars($m['end_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php elseif (!empty($m['duration_minutes'])): ?>
                                                (<?php echo (int)$m['duration_minutes']; ?> mins)
                                            <?php endif; ?>
                                            &middot; <?php echo htmlspecialchars($m['timezone_label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                        <span><i class="bi bi-people me-1 text-primary"></i><?php echo (int)($m['participants_count'] ?? 0); ?> Participants (<?php echo htmlspecialchars($m['target_summary'] ?? '', ENT_QUOTES, 'UTF-8'); ?>)</span>
                                    </div>
                                    <?php if (!empty($m['physical_venue'])): ?>
                                        <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i>Venue: <strong><?php echo htmlspecialchars($m['physical_venue'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <?php if ($m['status'] !== 'cancelled' && !empty($m['has_safe_url'])): ?>
                                        <a href="<?php echo htmlspecialchars($m['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm">
                                            <i class="bi bi-box-arrow-up-right me-1"></i> Open Link
                                        </a>
                                        <button type="button" class="btn btn-outline-secondary btn-sm gt-copy-link-btn" data-copy-url="<?php echo htmlspecialchars($m['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="bi bi-clipboard"></i> Copy
                                        </button>
                                    <?php endif; ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . $mId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>Details &rarr;
                                    </a>
                                    <?php if (!empty($m['can_modify']) && $m['status'] === 'scheduled'): ?>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/' . $mId . '/edit', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-dark btn-sm">
                                            <i class="bi bi-pencil-square"></i> Reschedule
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php
                    }
                    echo '</div>';
                };
                ?>

                <div class="tab-pane fade show active" id="tabUpcoming" role="tabpanel">
                    <?php $renderSection($upcoming, 'No upcoming meetings scheduled.'); ?>
                </div>
                <div class="tab-pane fade" id="tabCompleted" role="tabpanel">
                    <?php $renderSection($completed, 'No completed or past meetings recorded yet.'); ?>
                </div>
                <div class="tab-pane fade" id="tabCancelled" role="tabpanel">
                    <?php $renderSection($cancelled, 'No cancelled meetings recorded.'); ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('click', function(e) {
    const kpiBtn = e.target.closest('.gt-meeting-kpi-btn');
    if (kpiBtn) {
        const targetSelector = kpiBtn.getAttribute('data-tab-target');
        const tabBtn = targetSelector ? document.querySelector(targetSelector) : null;
        if (tabBtn && window.bootstrap && bootstrap.Tab) {
            bootstrap.Tab.getOrCreateInstance(tabBtn).show();
        } else if (tabBtn) {
            tabBtn.click();
        }
        document.querySelectorAll('.gt-meeting-kpi-btn').forEach(b => b.classList.remove('border-primary'));
        kpiBtn.classList.add('border-primary');
        const dir = document.getElementById('meetingsDirectoryCard');
        if (dir) {
            dir.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        return;
    }

    const btn = e.target.closest('.gt-copy-link-btn');
    if (!btn) return;
    const url = btn.getAttribute('data-copy-url') || '';
    if (!url) return;
    navigator.clipboard.writeText(url).then(function() {
        if (window.showGradTrackToast) window.showGradTrackToast('Meeting link copied to clipboard.', 'success');
    }).catch(function() {
        if (window.showGradTrackToast) window.showGradTrackToast('Copy failed. Please copy link from meeting details.', 'warning');
    });
});
</script>
