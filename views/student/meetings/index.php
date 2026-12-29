<?php
use App\Core\Config;

$baseUrl = rtrim(Config::get('app.url'), '/');
$meetings = $meetings ?? ['upcoming' => [], 'completed' => [], 'cancelled' => [], 'all' => []];
$upcoming = $meetings['upcoming'] ?? [];
$completed = $meetings['completed'] ?? [];
$cancelled = $meetings['cancelled'] ?? [];
$tablesReady = $tables_ready ?? true;
$canContactSupervisor = !empty($can_contact_supervisor);
$isSolo = !empty($is_solo);
?>

<div class="row justify-content-center py-3 gt-comm-shell">
    <div class="col-12 col-xl-10 gt-comm-col">
        <!-- Mobile Back Button (Desktop/Tablet Back button is in the top header beside "Meetings") -->
        <div class="d-md-none mb-2">
            <?php echo smart_back_button($baseUrl . '/student/messages'); ?>
        </div>

        <!-- Unified Role-Aware Communication Tabs (Mobile Only — Desktop/Tablet tabs are in the top header) -->
        <div class="d-md-none">
            <?php
            $activeTab = 'meetings';
            require dirname(__DIR__, 2) . '/partials/student_communication_tabs.php';
            ?>
        </div>

        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden gt-comm-scroll-card" id="stuMeetingsCard">
            <div class="gt-card-header d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 bg-white border-bottom">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/messages', ENT_QUOTES, 'UTF-8'); ?>"
                       class="btn btn-sm btn-light border rounded-circle d-none d-md-inline-flex align-items-center justify-content-center text-dark flex-shrink-0"
                       style="width: 34px; height: 34px;"
                       title="Back to Communication"
                       aria-label="Back to Communication">
                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    </a>
                    <h5 class="fw-bold text-dark mb-0 text-truncate">Meetings</h5>
                </div>
                <ul class="nav nav-pills gap-1 mb-0" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active btn-sm py-1 px-3 fw-semibold rounded-pill" id="stuTabUpcomingBtn" data-bs-toggle="tab" data-bs-target="#stuUpcomingTab" type="button" role="tab">
                            <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>Upcoming<?php if (count($upcoming) > 0): ?> <span class="badge bg-white text-primary rounded-pill ms-1"><?php echo count($upcoming); ?></span><?php endif; ?>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link btn-sm py-1 px-3 fw-semibold rounded-pill" id="stuTabCompletedBtn" data-bs-toggle="tab" data-bs-target="#stuCompletedTab" type="button" role="tab">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>Completed<?php if (count($completed) > 0): ?> <span class="badge bg-success-subtle text-success rounded-pill ms-1"><?php echo count($completed); ?></span><?php endif; ?>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link btn-sm py-1 px-3 fw-semibold rounded-pill" id="stuTabCancelledBtn" data-bs-toggle="tab" data-bs-target="#stuCancelledTab" type="button" role="tab">
                            <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancelled<?php if (count($cancelled) > 0): ?> <span class="badge bg-danger-subtle text-danger rounded-pill ms-1"><?php echo count($cancelled); ?></span><?php endif; ?>
                        </button>
                    </li>
                </ul>
            </div>

            <div class="tab-content p-3 p-md-4 gt-comm-scroll-body">
                <?php
                $renderStudentMeetings = static function (array $items, string $emptyText) use ($baseUrl): void {
                    if (empty($items)) {
                        echo '<div class="text-center py-5 text-muted">';
                        echo '<i class="bi bi-calendar2-event fs-1 d-block mb-2 opacity-50"></i>';
                        echo '<div class="fw-semibold text-dark">' . htmlspecialchars($emptyText, ENT_QUOTES, 'UTF-8') . '</div>';
                        echo '</div>';
                        return;
                    }
                    echo '<div class="d-flex flex-column gap-3">';
                    foreach ($items as $m) {
                        $mId = (int)$m['id'];
                        $isCancelled = ($m['status'] === 'cancelled');
                        $statusBadge = match ($m['status']) {
                            'cancelled' => 'bg-danger-subtle text-danger border-danger-subtle',
                            'completed' => 'bg-success-subtle text-success border-success-subtle',
                            default => (!empty($m['is_past_unclosed']) ? 'bg-secondary-subtle text-secondary border-secondary-subtle' : 'bg-primary-subtle text-primary border-primary-subtle'),
                        };
                        ?>
                        <div class="border rounded-3 p-3 bg-white shadow-xs">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <span class="badge border <?php echo $statusBadge; ?>"><?php echo htmlspecialchars(ucfirst((string)$m['status']), ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><?php echo htmlspecialchars(ucfirst((string)$m['meeting_type']), ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if (!empty($m['department_name'])): ?>
                                            <span class="badge bg-light text-secondary border"><?php echo htmlspecialchars($m['department_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                        <span class="badge bg-light text-dark border"><?php echo htmlspecialchars($m['classes_display'] ?? $m['class_name'] ?? 'Class', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="badge bg-light text-secondary border font-monospace"><?php echo htmlspecialchars($m['group_code'] ?: 'SOLO', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if ((int)($m['reschedule_count'] ?? 0) > 0): ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Rescheduled</span>
                                        <?php endif; ?>
                                    </div>

                                    <h5 class="fw-bold text-dark mb-1">
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings/' . $mId, ENT_QUOTES, 'UTF-8'); ?>" class="text-dark text-decoration-none">
                                            <?php echo htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </h5>

                                    <div class="small text-secondary d-flex flex-wrap gap-3 mb-2">
                                        <span><i class="bi bi-person me-1 text-primary"></i>Supervisor: <strong><?php echo htmlspecialchars($m['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></strong></span>
                                        <span><i class="bi bi-calendar3 me-1 text-primary"></i><?php echo htmlspecialchars($m['day_date_formatted'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span>
                                            <i class="bi bi-clock me-1 text-primary"></i>
                                            <?php echo htmlspecialchars($m['start_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if (!empty($m['end_time_formatted'])): ?>
                                                &ndash; <?php echo htmlspecialchars($m['end_time_formatted'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php endif; ?>
                                            &middot; <?php echo htmlspecialchars($m['timezone_label'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </div>

                                    <?php if (!empty($m['physical_venue'])): ?>
                                        <div class="small text-dark mb-1"><i class="bi bi-geo-alt-fill text-warning me-1"></i>Venue: <strong><?php echo htmlspecialchars($m['physical_venue'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                    <?php endif; ?>
                                    <?php if (!empty($m['agenda'])): ?>
                                        <div class="small text-muted text-truncate" style="max-width: 680px;"><?php echo htmlspecialchars($m['agenda'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <?php if (!$isCancelled && !empty($m['has_safe_url'])): ?>
                                        <a href="<?php echo htmlspecialchars($m['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm fw-semibold">
                                            <i class="bi bi-box-arrow-up-right me-1"></i> Join Meeting
                                        </a>
                                        <button type="button" class="btn btn-outline-secondary btn-sm gt-copy-link-btn gt-icon-util-btn" data-copy-url="<?php echo htmlspecialchars($m['meeting_url'], ENT_QUOTES, 'UTF-8'); ?>" title="Copy Meeting Link" aria-label="Copy Meeting Link">
                                            <i class="bi bi-clipboard" aria-hidden="true"></i>
                                        </button>
                                    <?php endif; ?>
                                    <a href="<?php echo htmlspecialchars($baseUrl . '/student/meetings/' . $mId, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>View Details &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php
                    }
                    echo '</div>';
                };
                ?>

                <div class="tab-pane fade show active" id="stuUpcomingTab" role="tabpanel">
                    <?php $renderStudentMeetings($upcoming, 'No upcoming meetings scheduled for your group or project.'); ?>
                </div>
                <div class="tab-pane fade" id="stuCompletedTab" role="tabpanel">
                    <?php $renderStudentMeetings($completed, 'No completed or past meetings recorded yet.'); ?>
                </div>
                <div class="tab-pane fade" id="stuCancelledTab" role="tabpanel">
                    <?php $renderStudentMeetings($cancelled, 'No cancelled meetings recorded.'); ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('click', function(e) {
    const btn = e.target.closest('.gt-copy-link-btn');
    if (!btn) return;
    const url = btn.getAttribute('data-copy-url') || '';
    if (!url) return;
    navigator.clipboard.writeText(url).then(function() {
        if (window.showGradTrackToast) window.showGradTrackToast('Meeting link copied to clipboard.', 'success');
    }).catch(function() {
        if (window.showGradTrackToast) window.showGradTrackToast('Copy failed. Please copy from meeting details.', 'warning');
    });
});
</script>
