<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');

$old = $old ?? [];
$errors = $errors ?? [];

$oldScope = $old['scope_type'] ?? 'all_classes';
$oldClassId = (int)($old['class_id'] ?? 0);
$oldTargetGroups = array_map('intval', is_array($old['target_group_ids'] ?? null) ? $old['target_group_ids'] : []);
$oldTargetSolos = is_array($old['target_solo_keys'] ?? null) ? array_map('strval', $old['target_solo_keys']) : [];
$oldSubject = $old['subject'] ?? '';
$oldMessage = $old['message'] ?? '';
$initialTargets = $initial_targets ?? ['groups' => [], 'solo_projects' => []];
?>

<div class="row justify-content-center py-3">
    <div class="col-12 col-xl-10">
        <!-- Top Navigation -->
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/broadcasts'); ?>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-0">Compose Supervisor Announcement</h3>
                <p class="text-secondary small mb-0">Publish an official one-way announcement to Group Leaders, Group Members, and Solo Students in your authorized classes.</p>
            </div>
            <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/meetings/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-calendar-plus me-1"></i> Schedule FYP Meeting Instead
            </a>
        </div>

        <!-- Advisory Banner -->
        <div class="alert alert-info border-0 shadow-sm d-flex align-items-center gap-3 mb-4">
            <i class="bi bi-info-circle-fill fs-3 text-info"></i>
            <div>
                <strong>All-Student One-Way Announcement Rules:</strong>
                Announcements are delivered directly (in-app inbox, notifications, and email) to <strong>all eligible Group Leaders, ordinary Group Members, and Solo Students</strong> within your chosen authorized scope.
                Recipients can read the announcement and acknowledge receipt, while <strong>announcement replies remain disabled</strong> and Supervisor Private Chat remains limited to Group Leaders and Solo Students.
            </div>
        </div>

        <!-- Broadcast Composer Form Card -->
        <div class="gt-card bg-white border rounded-3 shadow-sm overflow-hidden">
            <div class="gt-card-header py-3 px-4 bg-light border-bottom">
                <span class="fw-bold text-dark">
                    <i class="bi bi-pen-fill text-primary me-2"></i> Announcement Composer
                </span>
            </div>

            <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="broadcastForm" class="p-4">
                <?php echo Csrf::field(); ?>

                <!-- 1. Recipient Scope Selection -->
                <div class="mb-4">
                    <label class="form-label fw-bold text-dark mb-2">
                        1. Select Target Audience Scope <span class="text-danger">*</span>
                    </label>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="card h-100 p-3 border cursor-pointer scope-card <?php echo $oldScope === 'all_classes' ? 'border-primary bg-primary-subtle' : 'bg-light'; ?>" id="cardScopeAll" onclick="selectScope('all_classes')">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="scope_type" id="scopeAllClasses" value="all_classes" <?php echo $oldScope === 'all_classes' ? 'checked' : ''; ?> onchange="handleScopeChange()">
                                    <label class="form-check-label fw-bold text-dark" for="scopeAllClasses">
                                        <i class="bi bi-globe text-primary me-1"></i> All Authorized Classes
                                    </label>
                                </div>
                                <div class="small text-muted ps-4 mt-1">
                                    Deliver to all active Group Leaders, Group Members, and Solo Students across your authorized classes.
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card h-100 p-3 border cursor-pointer scope-card <?php echo $oldScope === 'specific_class' ? 'border-primary bg-primary-subtle' : 'bg-light'; ?>" id="cardScopeSpecific" onclick="selectScope('specific_class')">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="scope_type" id="scopeSpecificClass" value="specific_class" <?php echo $oldScope === 'specific_class' ? 'checked' : ''; ?> onchange="handleScopeChange()">
                                    <label class="form-check-label fw-bold text-dark" for="scopeSpecificClass">
                                        <i class="bi bi-mortarboard-fill text-success me-1"></i> Specific Authorized Class
                                    </label>
                                </div>
                                <div class="small text-muted ps-4 mt-1">
                                    Deliver to all groups and Solo Students enrolled in one chosen class.
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card h-100 p-3 border cursor-pointer scope-card <?php echo $oldScope === 'selected_groups' ? 'border-primary bg-primary-subtle' : 'bg-light'; ?>" id="cardScopeGroups" onclick="selectScope('selected_groups')">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="scope_type" id="scopeSelectedGroups" value="selected_groups" <?php echo $oldScope === 'selected_groups' ? 'checked' : ''; ?> onchange="handleScopeChange()">
                                    <label class="form-check-label fw-bold text-dark" for="scopeSelectedGroups">
                                        <i class="bi bi-people-fill text-indigo me-1"></i> Specific FYP Groups
                                    </label>
                                </div>
                                <div class="small text-muted ps-4 mt-1">
                                    Choose one or more FYP groups. Automatically targets each selected group's Leader and all Group Members.
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card h-100 p-3 border cursor-pointer scope-card <?php echo $oldScope === 'selected_solo' ? 'border-primary bg-primary-subtle' : 'bg-light'; ?>" id="cardScopeSolo" onclick="selectScope('selected_solo')">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="scope_type" id="scopeSelectedSolo" value="selected_solo" <?php echo $oldScope === 'selected_solo' ? 'checked' : ''; ?> onchange="handleScopeChange()">
                                    <label class="form-check-label fw-bold text-dark" for="scopeSelectedSolo">
                                        <i class="bi bi-person-fill text-warning me-1"></i> Specific Solo Students
                                    </label>
                                </div>
                                <div class="small text-muted ps-4 mt-1">
                                    Target specific Solo Students assigned to your authorized classes.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Class Filter Selector -->
                <div class="mb-4" id="classSelectorWrapper" style="<?php echo $oldScope === 'all_classes' ? 'display: none;' : ''; ?>">
                    <label for="class_id" class="form-label fw-bold text-dark">
                        Academic Class <span class="text-danger" id="classRequiredStar">*</span>
                    </label>
                    <select name="class_id" id="class_id" class="form-select" onchange="fetchEligibleRecipients()">
                        <option value="">-- <?php echo $oldScope === 'specific_class' ? 'Select an Authorized Class' : 'All Authorized Classes'; ?> --</option>
                        <?php foreach ($classes as $cl): ?>
                            <?php $clId = (int)$cl['id']; ?>
                            <option value="<?php echo $clId; ?>" <?php echo $oldClassId === $clId ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cl['name'] . ' (' . $cl['class_code'] . ') — ' . $cl['department_name'] . ' [' . ($cl['eligible_students_count'] ?? 0) . ' Students]', ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text text-muted small">
                        Only active classes where you are Primary Supervisor or hold delegated announcement permission are listed.
                    </div>
                </div>

                <!-- Target Groups Picker -->
                <div class="mb-4" id="groupsPickerWrapper" style="<?php echo $oldScope === 'selected_groups' ? '' : 'display: none;'; ?>">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label fw-bold text-dark mb-0">Select FYP Groups <span class="text-danger">*</span></label>
                        <div class="small">
                            <button type="button" class="btn btn-link btn-sm p-0 me-3 text-decoration-none" onclick="toggleTargetCheckboxes('.target-group-cb', true)"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Select All Groups</button>
                            <button type="button" class="btn btn-link btn-sm p-0 text-danger text-decoration-none" onclick="toggleTargetCheckboxes('.target-group-cb', false)"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Clear</button>
                        </div>
                    </div>
                    <div class="border rounded-3 p-3 bg-light row g-2 m-0" style="max-height: 220px; overflow-y: auto;" id="targetGroupsList"></div>
                </div>

                <!-- Target Solo Students Picker -->
                <div class="mb-4" id="soloPickerWrapper" style="<?php echo $oldScope === 'selected_solo' ? '' : 'display: none;'; ?>">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label fw-bold text-dark mb-0">Select Solo Students <span class="text-danger">*</span></label>
                        <div class="small">
                            <button type="button" class="btn btn-link btn-sm p-0 me-3 text-decoration-none" onclick="toggleTargetCheckboxes('.target-solo-cb', true)"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Select All Solo</button>
                            <button type="button" class="btn btn-link btn-sm p-0 text-danger text-decoration-none" onclick="toggleTargetCheckboxes('.target-solo-cb', false)"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Clear</button>
                        </div>
                    </div>
                    <div class="border rounded-3 p-3 bg-light row g-2 m-0" style="max-height: 220px; overflow-y: auto;" id="targetSoloList"></div>
                </div>

                <!-- 2. Recipient Preview & Confirmation -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label fw-bold text-dark mb-0">
                            Resolved Student Recipients (<span id="recipientCountBadge">0</span> Selected)
                        </label>
                        <div class="small">
                            <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 me-3" onclick="toggleAllLeaders(true)"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Select All</button>
                            <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-danger" onclick="toggleAllLeaders(false)"><i class="bi bi-dash-square me-1" aria-hidden="true"></i>Deselect All</button>
                        </div>
                    </div>

                    <div class="border rounded-3 p-3 bg-light" style="max-height: 270px; overflow-y: auto;" id="leadersContainer">
                        <div id="leadersLoading" class="text-center py-3 text-muted" style="display: none;">
                            <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                            Resolving eligible students...
                        </div>
                        <div id="leadersList" class="row g-2">
                            <!-- Populated dynamically via JS -->
                        </div>
                        <div id="leadersEmpty" class="text-center py-3 text-muted" style="display: none;">
                            <i class="bi bi-exclamation-circle text-warning fs-5 d-block mb-1"></i>
                            No eligible active students match the selected scope.
                        </div>
                    </div>
                    <div class="form-text text-muted small mt-1">
                        <i class="bi bi-shield-check text-success me-1"></i> Includes Group Leaders, ordinary Group Members, and Solo Students resolved from actual group membership and class enrollment. Suspended accounts are automatically excluded and deduplicated.
                    </div>
                </div>

                <!-- 3. Broadcast Subject -->
                <div class="mb-4">
                    <label for="subject" class="form-label fw-bold text-dark">
                        2. Announcement Subject <span class="text-danger">*</span>
                    </label>
                    <input type="text" name="subject" id="subject" class="form-control form-control-lg" placeholder="e.g. Weekly Progress Report Deadline &amp; Evaluation Criteria" maxlength="255" required value="<?php echo htmlspecialchars($oldSubject, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="form-text text-muted small">
                        Clear, single-line announcement title shown in student notifications, emails, and announcement inbox.
                    </div>
                </div>

                <!-- 4. Broadcast Message -->
                <div class="mb-4">
                    <label for="message" class="form-label fw-bold text-dark">
                        3. Announcement Message <span class="text-danger">*</span>
                    </label>
                    <textarea name="message" id="message" rows="8" class="form-control" placeholder="Dear Students,&#10;&#10;Please ensure all groups and solo projects submit their deliverables before Friday..." required><?php echo htmlspecialchars($oldMessage, ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <div class="form-text text-muted small">
                        Announcement body. Line breaks are preserved cleanly.
                    </div>
                </div>

                <!-- Submission Buttons -->
                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/broadcasts', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary px-4">
                        <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel
                    </a>
                    <button type="submit" class="btn btn-primary px-4 py-2 fw-bold shadow-sm" id="btnSubmitBroadcast">
                        <i class="bi bi-send-fill me-1"></i> Publish Announcement
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const appBaseUrl = <?php echo json_encode($baseUrl); ?>;
const initialRecipientsData = <?php echo json_encode($initial_leaders ?? []); ?>;
const initialTargetsData = <?php echo json_encode($initialTargets); ?>;
const oldTargetGroups = <?php echo json_encode($oldTargetGroups); ?>;
const oldTargetSolos = <?php echo json_encode($oldTargetSolos); ?>;

function selectScope(scope) {
    const map = {
        all_classes: 'scopeAllClasses',
        specific_class: 'scopeSpecificClass',
        selected_groups: 'scopeSelectedGroups',
        selected_solo: 'scopeSelectedSolo'
    };
    const radio = document.getElementById(map[scope] || 'scopeAllClasses');
    if (radio) {
        radio.checked = true;
    }
    handleScopeChange();
}

function getSelectedScope() {
    const checked = document.querySelector('input[name="scope_type"]:checked');
    return checked ? checked.value : 'all_classes';
}

function handleScopeChange() {
    const scope = getSelectedScope();
    const cards = {
        all_classes: 'cardScopeAll',
        specific_class: 'cardScopeSpecific',
        selected_groups: 'cardScopeGroups',
        selected_solo: 'cardScopeSolo'
    };

    Object.entries(cards).forEach(([key, cardId]) => {
        const el = document.getElementById(cardId);
        if (!el) return;
        if (key === scope) {
            el.classList.add('border-primary', 'bg-primary-subtle');
            el.classList.remove('bg-light');
        } else {
            el.classList.remove('border-primary', 'bg-primary-subtle');
            el.classList.add('bg-light');
        }
    });

    const classWrap = document.getElementById('classSelectorWrapper');
    const classStar = document.getElementById('classRequiredStar');
    const groupsWrap = document.getElementById('groupsPickerWrapper');
    const soloWrap = document.getElementById('soloPickerWrapper');

    classWrap.style.display = (scope === 'all_classes') ? 'none' : 'block';
    classStar.style.display = (scope === 'specific_class') ? 'inline' : 'none';
    groupsWrap.style.display = (scope === 'selected_groups') ? 'block' : 'none';
    soloWrap.style.display = (scope === 'selected_solo') ? 'block' : 'none';

    if (scope === 'all_classes') {
        renderRecipients(initialRecipientsData);
    } else {
        fetchEligibleRecipients();
    }
}

function renderTargetPickers(targets) {
    const groupsList = document.getElementById('targetGroupsList');
    const soloList = document.getElementById('targetSoloList');
    const prevCheckedGroups = Array.from(document.querySelectorAll('.target-group-cb:checked')).map(c => parseInt(c.value, 10));
    const prevCheckedSolos = Array.from(document.querySelectorAll('.target-solo-cb:checked')).map(c => c.value);

    const activeGroupSel = prevCheckedGroups.length ? prevCheckedGroups : oldTargetGroups;
    const activeSoloSel = prevCheckedSolos.length ? prevCheckedSolos : oldTargetSolos;

    const groups = Array.isArray(targets.groups) ? targets.groups : [];
    const solos = Array.isArray(targets.solo_projects) ? targets.solo_projects : [];

    groupsList.innerHTML = groups.length ? '' : '<div class="col-12 text-muted small text-center py-2">No authorized multi-member FYP groups found in this class scope.</div>';
    groups.forEach(g => {
        const gid = parseInt(g.group_id, 10);
        const isChecked = activeGroupSel.includes(gid);
        const col = document.createElement('div');
        col.className = 'col-sm-6 col-md-4';
        col.innerHTML = `
            <div class="card p-2 h-100 bg-white border">
                <div class="form-check mb-0">
                    <input class="form-check-input target-group-cb" type="checkbox" name="target_group_ids[]" value="${gid}" id="tg_${gid}" ${isChecked ? 'checked' : ''} onchange="fetchEligibleRecipients(true)">
                    <label class="form-check-label d-block small" for="tg_${gid}" style="cursor:pointer;">
                        <strong class="text-dark d-block text-truncate">${escapeHtml(g.group_code)} &bull; ${escapeHtml(g.group_title)}</strong>
                        <span class="text-muted d-block text-truncate">${escapeHtml(g.class_name)} &bull; ${parseInt(g.active_members_count || 0, 10)} members</span>
                    </label>
                </div>
            </div>`;
        groupsList.appendChild(col);
    });

    soloList.innerHTML = solos.length ? '' : '<div class="col-12 text-muted small text-center py-2">No authorized Solo Students found in this class scope.</div>';
    solos.forEach((s, idx) => {
        const key = String(s.target_key || '');
        const isChecked = activeSoloSel.includes(key);
        const col = document.createElement('div');
        col.className = 'col-sm-6 col-md-4';
        col.innerHTML = `
            <div class="card p-2 h-100 bg-white border">
                <div class="form-check mb-0">
                    <input class="form-check-input target-solo-cb" type="checkbox" name="target_solo_keys[]" value="${escapeHtml(key)}" id="ts_${idx}" ${isChecked ? 'checked' : ''} onchange="fetchEligibleRecipients(true)">
                    <label class="form-check-label d-block small" for="ts_${idx}" style="cursor:pointer;">
                        <strong class="text-dark d-block text-truncate">${escapeHtml(s.student_name)}</strong>
                        <span class="text-muted d-block text-truncate">${escapeHtml(s.roll_no || s.group_code)} &bull; ${escapeHtml(s.class_name)}</span>
                    </label>
                </div>
            </div>`;
        soloList.appendChild(col);
    });
}

function toggleTargetCheckboxes(selector, checked) {
    document.querySelectorAll(selector).forEach(cb => { cb.checked = checked; });
    fetchEligibleRecipients(true);
}

async function fetchEligibleRecipients(skipRepopulatePickers = false) {
    const scope = getSelectedScope();
    const classId = document.getElementById('class_id').value;

    if (scope === 'specific_class' && (!classId || classId <= 0)) {
        renderRecipients([]);
        return;
    }

    const groupIds = Array.from(document.querySelectorAll('.target-group-cb:checked')).map(cb => cb.value).join(',');
    const soloKeys = Array.from(document.querySelectorAll('.target-solo-cb:checked')).map(cb => cb.value).join(',');

    const loadingEl = document.getElementById('leadersLoading');
    const emptyEl = document.getElementById('leadersEmpty');
    const listEl = document.getElementById('leadersList');

    loadingEl.style.display = 'block';
    emptyEl.style.display = 'none';
    listEl.innerHTML = '';

    try {
        const url = `${appBaseUrl}/api/supervisor/broadcasts/recipients-preview?scope_type=${encodeURIComponent(scope)}&class_id=${encodeURIComponent(classId)}&group_ids=${encodeURIComponent(groupIds)}&solo_keys=${encodeURIComponent(soloKeys)}`;
        const res = await fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        const data = await res.json();
        loadingEl.style.display = 'none';
        if (!skipRepopulatePickers && data.targets) {
            renderTargetPickers(data.targets);
        }
        if (data.success && Array.isArray(data.recipients)) {
            renderRecipients(data.recipients);
        } else {
            renderRecipients([]);
        }
    } catch (e) {
        loadingEl.style.display = 'none';
        renderRecipients([]);
    }
}

function renderRecipients(recipients) {
    const listEl = document.getElementById('leadersList');
    const emptyEl = document.getElementById('leadersEmpty');
    listEl.innerHTML = '';

    if (!recipients || recipients.length === 0) {
        emptyEl.style.display = 'block';
        updateRecipientBadge();
        return;
    }

    emptyEl.style.display = 'none';

    recipients.forEach(rec => {
        const roleLabel = rec.role_label || (rec.is_solo ? 'Solo Student' : (rec.is_leader ? 'Group Leader' : 'Group Member'));
        const roleBadgeClass = rec.is_solo
            ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle'
            : (rec.is_leader ? 'bg-primary-subtle text-primary border-primary-subtle' : 'bg-secondary-subtle text-secondary border-secondary-subtle');
        const col = document.createElement('div');
        col.className = 'col-sm-6 col-md-4';
        col.innerHTML = `
            <div class="card p-2 h-100 bg-white border shadow-xs">
                <div class="form-check mb-0">
                    <input class="form-check-input leader-checkbox" type="checkbox" name="selected_leaders[]" value="${rec.student_id}" id="leader_${rec.student_id}" checked onchange="updateRecipientBadge()">
                    <label class="form-check-label d-block text-truncate" for="leader_${rec.student_id}" style="cursor: pointer;">
                        <span class="fw-bold text-dark d-block text-truncate">${escapeHtml(rec.student_name)}</span>
                        <span class="small text-muted d-block text-truncate">${escapeHtml(rec.roll_no || rec.student_username || 'Student')} &bull; ${escapeHtml(rec.group_code || 'SOLO')}</span>
                        <span class="badge ${roleBadgeClass} border mt-1" style="font-size: 0.65rem;">${escapeHtml(roleLabel)}</span>
                        <span class="badge bg-light text-secondary border mt-1 font-monospace" style="font-size: 0.65rem;">${escapeHtml(rec.class_name)}</span>
                    </label>
                </div>
            </div>
        `;
        listEl.appendChild(col);
    });

    updateRecipientBadge();
}

function toggleAllLeaders(select) {
    document.querySelectorAll('.leader-checkbox').forEach(cb => {
        cb.checked = select;
    });
    updateRecipientBadge();
}

function updateRecipientBadge() {
    const checked = document.querySelectorAll('.leader-checkbox:checked').length;
    const badge = document.getElementById('recipientCountBadge');
    if (badge) {
        badge.textContent = checked;
    }
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, function(m) {
        return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[m];
    });
}

document.getElementById('broadcastForm').addEventListener('submit', function(e) {
    const subject = document.getElementById('subject').value.trim();
    const message = document.getElementById('message').value.trim();
    const scope = getSelectedScope();
    const classId = document.getElementById('class_id').value;
    const selectedCount = document.querySelectorAll('.leader-checkbox:checked').length;

    if (!subject) {
        e.preventDefault();
        window.showGradTrackToast('Please provide an announcement subject.', 'warning');
        return;
    }
    if (!message) {
        e.preventDefault();
        window.showGradTrackToast('Please provide an announcement message.', 'warning');
        return;
    }
    if (scope === 'specific_class' && (!classId || classId <= 0)) {
        e.preventDefault();
        window.showGradTrackToast('Please select an authorized academic class.', 'warning');
        return;
    }
    if (scope === 'selected_groups' && document.querySelectorAll('.target-group-cb:checked').length === 0) {
        e.preventDefault();
        window.showGradTrackToast('Please select at least one authorized FYP group.', 'warning');
        return;
    }
    if (scope === 'selected_solo' && document.querySelectorAll('.target-solo-cb:checked').length === 0) {
        e.preventDefault();
        window.showGradTrackToast('Please select at least one authorized Solo Student.', 'warning');
        return;
    }
    if (selectedCount === 0) {
        e.preventDefault();
        window.showGradTrackToast('At least one eligible student recipient must be selected.', 'warning');
        return;
    }
});

document.addEventListener('DOMContentLoaded', function() {
    renderTargetPickers(initialTargetsData);
    handleScopeChange();
});
</script>
