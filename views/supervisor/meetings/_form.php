<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$isEdit = (($formMode ?? 'create') === 'edit');
$meeting = $meeting ?? [];
$departments = $departments ?? [];
$classesByDepartment = $classes_by_department ?? [];
$multiClassReady = !empty($multi_class_ready);
$noDepartmentsAvailable = empty($departments);

$pktTz = new \DateTimeZone('Asia/Karachi');
$todayPkt = (new \DateTime('now', $pktTz))->format('Y-m-d');

$wasSubmitted = old('title', '__gt_none__') !== '__gt_none__'
    || old('department_id', '__gt_none__') !== '__gt_none__'
    || old('meeting_date', '__gt_none__') !== '__gt_none__'
    || has_error('department_id')
    || has_error('class_ids')
    || has_error('title')
    || has_error('meeting_date')
    || has_error('start_time')
    || has_error('end_time')
    || has_error('duration_minutes')
    || has_error('meeting_type')
    || has_error('meeting_url')
    || has_error('physical_venue')
    || has_error('agenda');

if ($isEdit) {
    $backUrl = $baseUrl . '/supervisor/meetings/' . (int)($meeting['id'] ?? 0);
    $formAction = $baseUrl . '/supervisor/meetings/' . (int)($meeting['id'] ?? 0);
    $pageHeading = 'Edit / Reschedule FYP Meeting';
    $submitButtonText = 'Save Changes & Notify Students';

    $defaultDeptId = (int)($selected_department_id ?? ($meeting['department_id'] ?? 0));
    $defaultClassIds = array_values(array_unique(array_filter(array_map('intval', $selected_class_ids ?? []), fn($v) => $v > 0)));
    if ($defaultDeptId <= 0 && count($departments) === 1) {
        $defaultDeptId = (int)$departments[0]['id'];
    }

    $defaultTitle = (string)($meeting['title'] ?? '');
    $defaultDate = (string)($meeting['meeting_date'] ?? $todayPkt);
    $defaultStart = !empty($meeting['start_time']) ? substr((string)$meeting['start_time'], 0, 5) : '';
    $defaultEnd = !empty($meeting['end_time']) ? substr((string)$meeting['end_time'], 0, 5) : '';
    $defaultDuration = (string)($meeting['duration_minutes'] ?? '');
    $defaultType = strtolower((string)($meeting['meeting_type'] ?? 'online'));
    $defaultUrl = (string)($meeting['meeting_url'] ?? '');
    $defaultVenue = (string)($meeting['physical_venue'] ?? '');
    $defaultAgenda = (string)($meeting['agenda'] ?? '');
    $defaultInstructions = (string)($meeting['instructions'] ?? '');
    $defaultReminder = (string)($meeting['reminder_hours_before'] ?? '24');
} else {
    $backUrl = $baseUrl . '/supervisor/meetings';
    $formAction = $baseUrl . '/supervisor/meetings';
    $pageHeading = 'Schedule FYP Meeting';
    $submitButtonText = 'Schedule Meeting & Notify Students';

    $defaultDeptId = count($departments) === 1 ? (int)$departments[0]['id'] : 0;
    $defaultClassIds = [];

    $defaultTitle = '';
    $defaultDate = $todayPkt;
    $defaultStart = '';
    $defaultEnd = '';
    $defaultDuration = '';
    $defaultType = 'online';
    $defaultUrl = '';
    $defaultVenue = '';
    $defaultAgenda = '';
    $defaultInstructions = '';
    $defaultReminder = '24';
}

$valDeptId = $wasSubmitted ? (int)old('department_id', $defaultDeptId) : $defaultDeptId;
if ($wasSubmitted) {
    $rawOldClassIds = old('class_ids', []);
    if (!is_array($rawOldClassIds)) {
        $rawOldClassIds = is_string($rawOldClassIds) && trim($rawOldClassIds) !== ''
            ? explode(',', $rawOldClassIds)
            : (old('class_id', '') !== '' ? [(int)old('class_id', 0)] : []);
    }
    $valClassIds = array_values(array_unique(array_filter(array_map('intval', $rawOldClassIds), fn($v) => $v > 0)));
} else {
    $valClassIds = $defaultClassIds;
}

$valTitle = (string)old('title', $defaultTitle);
$valDate = (string)old('meeting_date', $defaultDate);
$valStart = substr((string)old('start_time', $defaultStart), 0, 5);
$valEnd = substr((string)old('end_time', $defaultEnd), 0, 5);
$valDuration = (string)old('duration_minutes', $defaultDuration);
$valType = strtolower((string)old('meeting_type', $defaultType));
if (!in_array($valType, ['online', 'physical', 'hybrid'], true)) {
    $valType = 'online';
}
$valUrl = (string)old('meeting_url', $defaultUrl);
$valVenue = (string)old('physical_venue', $defaultVenue);
$valAgenda = (string)old('agenda', $defaultAgenda);
$valInstructions = (string)old('instructions', $defaultInstructions);
$valReminder = (string)old('reminder_hours_before', $defaultReminder);

$minDateAttr = ($isEdit && $defaultDate !== '' && $defaultDate < $todayPkt) ? $defaultDate : $todayPkt;
$origEditDate = $isEdit ? $defaultDate : '';
$origEditStart = $isEdit ? $defaultStart : '';
$hasInitialDept = $valDeptId > 0 && isset($classesByDepartment[$valDeptId]);
?>

<style>
    .gt-meeting-class-picker {
        border: 1px solid #dee2e6;
        border-radius: 0.75rem;
        background-color: #f8fafc;
    }
    .gt-meeting-class-picker.is-invalid-box {
        border-color: #dc3545;
    }
    .gt-meeting-class-list {
        max-height: 250px;
        overflow-y: auto;
    }
    .gt-class-option-card {
        transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
        cursor: pointer;
    }
    .gt-class-option-card:hover {
        border-color: #93c5fd !important;
        background-color: #ffffff !important;
    }
    .gt-class-option-card.is-selected {
        border-color: #2563eb !important;
        background-color: #eff6ff !important;
    }
    .gt-type-card {
        transition: border-color 0.15s ease, background-color 0.15s ease;
        cursor: pointer;
    }
    .gt-type-card.is-active {
        border-color: #2563eb !important;
        background-color: #eff6ff !important;
    }
    .gt-notify-stat-box {
        background-color: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 0.5rem;
        padding: 0.55rem 0.75rem;
    }
</style>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="mb-2">
            <?php echo smart_back_button($backUrl); ?>
        </div>
        <div class="mb-4">
            <h2 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8'); ?></h2>
        </div>

        <?php if ($isEdit): ?>
            <div class="alert alert-light border small text-secondary mb-4">
                <i class="bi bi-info-circle-fill text-primary me-1" aria-hidden="true"></i>
                Updating schedule, scope, or location automatically synchronizes the linked meeting announcement and notifies affected Group Leaders, Group Members, and Solo Students.
            </div>
        <?php endif; ?>

        <div class="gt-card p-4 p-md-5 shadow-sm">
            <form action="<?php echo htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="gtMeetingForm" novalidate>
                <?php echo Csrf::field(); ?>

                <!-- Section 1: Academic Meeting Scope -->
                <div class="mb-4">
                    <h5 class="fw-bold text-dark border-bottom pb-2">
                        <i class="bi bi-building text-primary me-2" aria-hidden="true"></i>Academic Meeting Scope
                    </h5>
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <label for="department_id" class="form-label">Academic Department <span class="text-danger">*</span></label>
                            <select
                                class="form-select <?php echo has_error('department_id') ? 'is-invalid' : ''; ?>"
                                id="department_id"
                                name="department_id"
                                <?php echo $noDepartmentsAvailable ? 'disabled' : 'required'; ?>
                            >
                                <?php if ($noDepartmentsAvailable): ?>
                                    <option value="">-- No authorized departments / active classes yet --</option>
                                <?php elseif (count($departments) !== 1): ?>
                                    <option value="">-- Select Academic Department --</option>
                                <?php endif; ?>
                                <?php foreach ($departments as $dept): ?>
                                    <?php $dId = (int)$dept['id']; ?>
                                    <option value="<?php echo $dId; ?>" <?php echo $valDeptId === $dId ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept['name'] . (!empty($dept['code']) ? ' (' . $dept['code'] . ')' : '') . ' — ' . (int)$dept['class_count'] . ' authorized ' . ((int)$dept['class_count'] === 1 ? 'class' : 'classes'), ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (has_error('department_id')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('department_id')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                            <div class="form-text small">Only departments containing classes where you hold meeting-scheduling authority are shown.</div>
                        </div>

                        <div class="col-12">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                                <label for="classSearchInput" class="form-label mb-0">
                                    Academic Classes <span class="text-danger">*</span>
                                </label>
                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="selectedClassesBadge">
                                    0 selected
                                </span>
                            </div>

                            <?php if (!$multiClassReady): ?>
                                <div class="alert alert-warning py-2 px-3 small mb-2" id="multiClassMigrationNotice">
                                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                                    Single-class mode is currently active until database migration <code>041_multi_class_meetings.sql</code> is applied. Selecting multiple classes requires applying that migration first.
                                </div>
                            <?php endif; ?>

                            <div class="gt-meeting-class-picker p-3 <?php echo has_error('class_ids') ? 'is-invalid-box' : ''; ?>" id="academicClassesPicker">
                                <?php if ($noDepartmentsAvailable): ?>
                                    <div id="noDepartmentsEmptyState" class="alert alert-light border text-center py-4 mb-0 small text-secondary">
                                        <i class="bi bi-folder-x fs-3 d-block mb-2 text-warning" aria-hidden="true"></i>
                                        <div class="fw-bold text-dark mb-1">No Active Academic Classes Found</div>
                                        <div class="mb-3">Create at least one Academic Class first so departments, classes, and eligible students can be loaded dynamically. Scheduling is disabled until an active class exists.</div>
                                        <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/create', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Create Academic Class
                                        </a>
                                    </div>
                                <?php endif; ?>

                                <div id="deptPromptState" class="text-center py-4 text-muted small" style="<?php echo ($noDepartmentsAvailable || $hasInitialDept) ? 'display:none;' : ''; ?>">
                                    <i class="bi bi-diagram-3 fs-4 d-block mb-1 text-primary opacity-75" aria-hidden="true"></i>
                                    Select an Academic Department above to load your authorized classes.
                                </div>

                                <div id="deptEmptyClassesState" class="alert alert-light border text-center py-3 mb-0 small text-secondary" style="display:none;">
                                    <i class="bi bi-folder-x fs-4 d-block mb-1 text-warning" aria-hidden="true"></i>
                                    No active authorized classes were found in the selected department. Meeting scheduling is disabled until an eligible class exists.
                                </div>

                                <div id="classesSelectorBody" style="<?php echo $hasInitialDept ? '' : 'display:none;'; ?>">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <div class="input-group input-group-sm" style="max-width: 340px;">
                                            <span class="input-group-text bg-white"><i class="bi bi-search text-secondary" aria-hidden="true"></i></span>
                                            <input
                                                type="search"
                                                id="classSearchInput"
                                                class="form-control"
                                                placeholder="Search classes by name, code, section..."
                                                aria-label="Filter authorized classes in selected department"
                                            >
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <button type="button" class="btn btn-outline-primary btn-sm" id="btnSelectAllClasses">
                                                <i class="bi bi-check2-all me-1" aria-hidden="true"></i>Select All Authorized Classes
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnClearClasses"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Clear Selection</button>
                                        </div>
                                    </div>

                                    <div id="selectedClassChips" class="d-flex flex-wrap gap-1 mb-2"></div>
                                    <div id="selectedClassHiddenInputs"></div>

                                    <div id="classChecklistContainer" class="gt-meeting-class-list row g-2"></div>
                                </div>
                            </div>
                            <?php if (has_error('class_ids')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('class_ids')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                            <div class="form-text small">All authorized classes in the selected department are shown together so you can schedule across one or multiple classes at once.</div>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Meeting Information -->
                <div class="mb-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-2">
                        <h5 class="fw-bold text-dark mb-0">
                            <i class="bi bi-calendar-event text-primary me-2" aria-hidden="true"></i>Meeting Information
                        </h5>
                        <span class="badge bg-light text-secondary border mt-1 mt-sm-0">
                            <i class="bi bi-clock me-1" aria-hidden="true"></i>Asia/Karachi (PKT)
                        </span>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <label for="title" class="form-label">Meeting Title <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                class="form-control <?php echo has_error('title') ? 'is-invalid' : ''; ?>"
                                id="title"
                                name="title"
                                maxlength="255"
                                placeholder="e.g. Week 6 FYP Architecture &amp; Milestone Review"
                                value="<?php echo htmlspecialchars($valTitle, ENT_QUOTES, 'UTF-8', false); ?>"
                                required
                            >
                            <?php if (has_error('title')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('title')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label for="meeting_date" class="form-label">Meeting Date <span class="text-danger">*</span></label>
                            <input
                                type="date"
                                class="form-control <?php echo has_error('meeting_date') ? 'is-invalid' : ''; ?>"
                                id="meeting_date"
                                name="meeting_date"
                                min="<?php echo htmlspecialchars($minDateAttr, ENT_QUOTES, 'UTF-8'); ?>"
                                value="<?php echo htmlspecialchars($valDate, ENT_QUOTES, 'UTF-8', false); ?>"
                                required
                            >
                            <?php if (has_error('meeting_date')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('meeting_date')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label for="start_time" class="form-label">Meeting Time (PKT) <span class="text-danger">*</span></label>
                            <input
                                type="time"
                                class="form-control <?php echo has_error('start_time') ? 'is-invalid' : ''; ?>"
                                id="start_time"
                                name="start_time"
                                value="<?php echo htmlspecialchars($valStart, ENT_QUOTES, 'UTF-8', false); ?>"
                                required
                            >
                            <?php if (has_error('start_time')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('start_time')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                            <div class="form-text small" id="startTimePreview">Select time in PKT (12-hour AM/PM preview will appear here).</div>
                        </div>

                        <div class="col-12" id="pastDateTimeWarningWrap" style="display:none;">
                            <div class="alert alert-danger py-2 px-3 small mb-0">
                                <i class="bi bi-exclamation-circle-fill me-1" aria-hidden="true"></i>
                                <span id="pastDateTimeWarningText">Meeting date and time cannot be in the past (Asia/Karachi · PKT).</span>
                            </div>
                        </div>

                        <div class="col-sm-6 col-md-4">
                            <label for="end_time" class="form-label">End Time (Optional)</label>
                            <input
                                type="time"
                                class="form-control <?php echo has_error('end_time') ? 'is-invalid' : ''; ?>"
                                id="end_time"
                                name="end_time"
                                value="<?php echo htmlspecialchars($valEnd, ENT_QUOTES, 'UTF-8', false); ?>"
                            >
                            <?php if (has_error('end_time')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('end_time')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-sm-6 col-md-4">
                            <label for="duration_minutes" class="form-label">Duration (Mins, Optional)</label>
                            <input
                                type="number"
                                class="form-control <?php echo has_error('duration_minutes') ? 'is-invalid' : ''; ?>"
                                id="duration_minutes"
                                name="duration_minutes"
                                min="5"
                                max="480"
                                placeholder="e.g. 45"
                                value="<?php echo htmlspecialchars($valDuration, ENT_QUOTES, 'UTF-8', false); ?>"
                            >
                            <?php if (has_error('duration_minutes')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('duration_minutes')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-4">
                            <label for="reminder_hours_before" class="form-label">Reminder Alert</label>
                            <select class="form-select" id="reminder_hours_before" name="reminder_hours_before">
                                <option value="24" <?php echo $valReminder === '24' ? 'selected' : ''; ?>>24 hours before</option>
                                <option value="12" <?php echo $valReminder === '12' ? 'selected' : ''; ?>>12 hours before</option>
                                <option value="6" <?php echo $valReminder === '6' ? 'selected' : ''; ?>>6 hours before</option>
                                <option value="2" <?php echo $valReminder === '2' ? 'selected' : ''; ?>>2 hours before</option>
                                <option value="1" <?php echo $valReminder === '1' ? 'selected' : ''; ?>>1 hour before</option>
                                <option value="48" <?php echo $valReminder === '48' ? 'selected' : ''; ?>>48 hours before</option>
                                <option value="0" <?php echo $valReminder === '0' ? 'selected' : ''; ?>>No automatic reminder</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label for="agenda" class="form-label">Meeting Agenda (Optional)</label>
                            <textarea
                                class="form-control <?php echo has_error('agenda') ? 'is-invalid' : ''; ?>"
                                id="agenda"
                                name="agenda"
                                rows="3"
                                maxlength="4000"
                                placeholder="1. Progress check &amp; repository review&#10;2. Technical blockers&#10;3. Action items for next milestone"
                            ><?php echo htmlspecialchars($valAgenda, ENT_QUOTES, 'UTF-8', false); ?></textarea>
                            <?php if (has_error('agenda')): ?>
                                <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('agenda')), ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12">
                            <label for="instructions" class="form-label">Additional Instructions (Optional)</label>
                            <textarea
                                class="form-control"
                                id="instructions"
                                name="instructions"
                                rows="2"
                                placeholder="Optional preparation notes (e.g. join 5 minutes early, bring demo slides)."
                            ><?php echo htmlspecialchars($valInstructions, ENT_QUOTES, 'UTF-8', false); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Section 3: Meeting Mode & Location -->
                <div class="mb-4">
                    <h5 class="fw-bold text-dark border-bottom pb-2">
                        <i class="bi bi-camera-video text-primary me-2" aria-hidden="true"></i>Meeting Mode &amp; Location
                    </h5>

                    <div class="mt-2">
                        <label class="form-label">Meeting Type <span class="text-danger">*</span></label>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="card p-3 border h-100 gt-type-card <?php echo $valType === 'online' ? 'is-active' : ''; ?>" for="typeOnline">
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="radio" name="meeting_type" id="typeOnline" value="online" <?php echo $valType === 'online' ? 'checked' : ''; ?>>
                                        <span class="form-check-label fw-bold text-dark"><i class="bi bi-camera-video text-info me-1" aria-hidden="true"></i>Online</span>
                                    </div>
                                    <div class="small text-muted">External HTTPS video link (Google Meet, Zoom, Teams)</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card p-3 border h-100 gt-type-card <?php echo $valType === 'physical' ? 'is-active' : ''; ?>" for="typePhysical">
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="radio" name="meeting_type" id="typePhysical" value="physical" <?php echo $valType === 'physical' ? 'checked' : ''; ?>>
                                        <span class="form-check-label fw-bold text-dark"><i class="bi bi-building text-warning me-1" aria-hidden="true"></i>Physical</span>
                                    </div>
                                    <div class="small text-muted">In-person campus room, lab, or faculty office</div>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="card p-3 border h-100 gt-type-card <?php echo $valType === 'hybrid' ? 'is-active' : ''; ?>" for="typeHybrid">
                                    <div class="form-check mb-1">
                                        <input class="form-check-input" type="radio" name="meeting_type" id="typeHybrid" value="hybrid" <?php echo $valType === 'hybrid' ? 'checked' : ''; ?>>
                                        <span class="form-check-label fw-bold text-dark"><i class="bi bi-diagram-3 text-primary me-1" aria-hidden="true"></i>Hybrid</span>
                                    </div>
                                    <div class="small text-muted">Both campus venue and external HTTPS link</div>
                                </label>
                            </div>
                        </div>
                        <?php if (has_error('meeting_type')): ?>
                            <div class="invalid-feedback d-block mb-2"><?php echo htmlspecialchars(strip_tags((string)form_error('meeting_type')), ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endif; ?>

                        <div class="row g-3">
                            <div class="col-md-6" id="urlFieldWrap">
                                <label for="meeting_url" class="form-label">Meeting Link <span class="text-danger">*</span></label>
                                <input
                                    type="url"
                                    class="form-control <?php echo has_error('meeting_url') ? 'is-invalid' : ''; ?>"
                                    id="meeting_url"
                                    name="meeting_url"
                                    maxlength="500"
                                    placeholder="https://meet.google.com/abc-defg-hij"
                                    value="<?php echo htmlspecialchars($valUrl, ENT_QUOTES, 'UTF-8', false); ?>"
                                >
                                <?php if (has_error('meeting_url')): ?>
                                    <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('meeting_url')), ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <div class="form-text small">HTTPS URLs only (e.g. Google Meet, Zoom, or Microsoft Teams).</div>
                            </div>

                            <div class="col-md-6" id="venueFieldWrap">
                                <label for="physical_venue" class="form-label">Meeting Venue <span class="text-danger">*</span></label>
                                <input
                                    type="text"
                                    class="form-control <?php echo has_error('physical_venue') ? 'is-invalid' : ''; ?>"
                                    id="physical_venue"
                                    name="physical_venue"
                                    maxlength="255"
                                    placeholder="e.g. Academic Block 2, Faculty Room 204 / FYP Lab"
                                    value="<?php echo htmlspecialchars($valVenue, ENT_QUOTES, 'UTF-8', false); ?>"
                                >
                                <?php if (has_error('physical_venue')): ?>
                                    <div class="invalid-feedback d-block"><?php echo htmlspecialchars(strip_tags((string)form_error('physical_venue')), ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                                <div class="form-text small">Campus building, room, or office location for attendees.</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 4: Notification Summary -->
                <div class="mb-4">
                    <h5 class="fw-bold text-dark border-bottom pb-2">
                        <i class="bi bi-bell text-primary me-2" aria-hidden="true"></i>Notification Summary
                    </h5>

                    <div class="alert alert-light border small text-secondary mt-3 mb-0">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <span class="fw-bold text-dark">
                                <i class="bi bi-megaphone-fill text-primary me-1" aria-hidden="true"></i>Automatic Student Notifications
                            </span>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="notifySummaryStatus">
                                Select classes above
                            </span>
                        </div>
                        <p class="mb-3">
                            Submitting this form automatically publishes a meeting announcement and delivers in-app and email notifications to every <strong>Group Leader</strong>, <strong>Group Member</strong>, and <strong>Solo Student</strong> enrolled in the selected classes. Supervisor Private Chat permissions remain restricted for ordinary Group Members.
                        </p>

                        <div class="row g-2 text-center" id="notifyMetricsGrid">
                            <div class="col-6 col-md-4 col-lg">
                                <div class="gt-notify-stat-box">
                                    <div class="fw-bold text-dark fs-6" id="statSelectedClasses">0</div>
                                    <div class="text-muted" style="font-size: 0.75rem;">Selected Classes</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-lg">
                                <div class="gt-notify-stat-box">
                                    <div class="fw-bold text-dark fs-6" id="statGroupLeaders">0</div>
                                    <div class="text-muted" style="font-size: 0.75rem;">Group Leaders</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-4 col-lg">
                                <div class="gt-notify-stat-box">
                                    <div class="fw-bold text-dark fs-6" id="statGroupMembers">0</div>
                                    <div class="text-muted" style="font-size: 0.75rem;">Group Members</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-6 col-lg">
                                <div class="gt-notify-stat-box">
                                    <div class="fw-bold text-dark fs-6" id="statSoloStudents">0</div>
                                    <div class="text-muted" style="font-size: 0.75rem;">Solo Students</div>
                                </div>
                            </div>
                            <div class="col-12 col-md-6 col-lg">
                                <div class="gt-notify-stat-box border-primary-subtle bg-primary-subtle">
                                    <div class="fw-bold text-primary fs-6" id="statUniqueStudents">0</div>
                                    <div class="text-primary fw-semibold" style="font-size: 0.75rem;">Total Unique Students</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Action Footer -->
                <div class="d-flex justify-content-between pt-2">
                    <a href="<?php echo htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-light border px-4"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</a>
                    <button type="submit" class="btn btn-primary px-4" id="submitMeetingBtn">
                        <i class="bi bi-calendar-check me-2" aria-hidden="true"></i><?php echo htmlspecialchars($submitButtonText, ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const appBase = <?php echo json_encode($baseUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const classesByDept = <?php echo json_encode($classesByDepartment, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const noDepartmentsAvailable = <?php echo $noDepartmentsAvailable ? 'true' : 'false'; ?>;
    const multiClassReady = <?php echo $multiClassReady ? 'true' : 'false'; ?>;
    const isEditMode = <?php echo $isEdit ? 'true' : 'false'; ?>;
    const origEditDate = <?php echo json_encode($origEditDate, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const origEditStart = <?php echo json_encode($origEditStart, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

    let selectedClassIds = new Set(<?php echo json_encode($valClassIds, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>.map(Number));
    let summaryAbortController = null;
    let isSubmitting = false;

    const formEl = document.getElementById('gtMeetingForm');
    const deptSelect = document.getElementById('department_id');
    const deptPromptState = document.getElementById('deptPromptState');
    const deptEmptyState = document.getElementById('deptEmptyClassesState');
    const classesSelectorBody = document.getElementById('classesSelectorBody');
    const classSearchInput = document.getElementById('classSearchInput');
    const checklistContainer = document.getElementById('classChecklistContainer');
    const chipsContainer = document.getElementById('selectedClassChips');
    const hiddenInputsContainer = document.getElementById('selectedClassHiddenInputs');
    const selectedBadge = document.getElementById('selectedClassesBadge');
    const btnSelectAll = document.getElementById('btnSelectAllClasses');
    const btnClearAll = document.getElementById('btnClearClasses');
    const submitBtn = document.getElementById('submitMeetingBtn');

    const dateInput = document.getElementById('meeting_date');
    const timeInput = document.getElementById('start_time');
    const timePreviewEl = document.getElementById('startTimePreview');
    const pastWarningWrap = document.getElementById('pastDateTimeWarningWrap');
    const pastWarningText = document.getElementById('pastDateTimeWarningText');

    const urlWrap = document.getElementById('urlFieldWrap');
    const venueWrap = document.getElementById('venueFieldWrap');
    const urlInput = document.getElementById('meeting_url');
    const venueInput = document.getElementById('physical_venue');

    const statClasses = document.getElementById('statSelectedClasses');
    const statLeaders = document.getElementById('statGroupLeaders');
    const statMembers = document.getElementById('statGroupMembers');
    const statSolo = document.getElementById('statSoloStudents');
    const statTotal = document.getElementById('statUniqueStudents');
    const notifyStatusBadge = document.getElementById('notifySummaryStatus');

    function escapeHtml(value) {
        const str = String(value == null ? '' : value);
        return str
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getDeptClasses(deptId) {
        if (!deptId) {
            return [];
        }
        return classesByDept[String(deptId)] || classesByDept[deptId] || [];
    }

    function getNowPktParts() {
        try {
            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Karachi',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false
            }).formatToParts(new Date());
            const map = {};
            parts.forEach(function (p) { map[p.type] = p.value; });
            return {
                date: map.year + '-' + map.month + '-' + map.day,
                time: map.hour + ':' + map.minute
            };
        } catch (e) {
            return null;
        }
    }

    function format12HourTime(hhmm) {
        if (!hhmm || hhmm.indexOf(':') === -1) {
            return '';
        }
        const pieces = hhmm.split(':');
        const h = parseInt(pieces[0], 10);
        const m = pieces[1];
        if (isNaN(h)) {
            return '';
        }
        const suffix = h >= 12 ? 'PM' : 'AM';
        const hour12 = (h % 12) === 0 ? 12 : (h % 12);
        return String(hour12).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ' ' + suffix;
    }

    function updateTimePreviewAndPastGuard() {
        const d = dateInput ? dateInput.value : '';
        const t = timeInput ? timeInput.value : '';

        if (timePreviewEl) {
            const formatted = format12HourTime(t);
            timePreviewEl.textContent = formatted
                ? ('Selected time: ' + formatted + ' (Asia/Karachi · PKT)')
                : 'Select time in PKT (12-hour AM/PM preview will appear here).';
        }

        if (!pastWarningWrap || !d || !t) {
            if (pastWarningWrap) {
                pastWarningWrap.style.display = 'none';
            }
            return;
        }

        const dateOrTimeChanged = !isEditMode || (d !== origEditDate) || (t.slice(0, 5) !== origEditStart.slice(0, 5));
        const nowPkt = getNowPktParts();
        if (dateOrTimeChanged && nowPkt && (d < nowPkt.date || (d === nowPkt.date && t.slice(0, 5) < nowPkt.time))) {
            pastWarningWrap.style.display = 'block';
            pastWarningText.textContent = 'Selected date/time (' + d + ' ' + format12HourTime(t) + ' PKT) is in the past. Please choose a current or upcoming PKT slot.';
        } else {
            pastWarningWrap.style.display = 'none';
        }
    }

    function syncMeetingTypeFields(shouldClearIrrelevant) {
        const checked = document.querySelector('input[name="meeting_type"]:checked');
        const mode = checked ? checked.value : 'online';

        document.querySelectorAll('.gt-type-card').forEach(function (card) {
            card.classList.remove('is-active');
        });
        if (checked) {
            const parentCard = checked.closest('.gt-type-card');
            if (parentCard) {
                parentCard.classList.add('is-active');
            }
        }

        if (mode === 'online') {
            urlWrap.style.display = 'block';
            venueWrap.style.display = 'none';
            urlInput.required = true;
            venueInput.required = false;
            if (shouldClearIrrelevant) {
                venueInput.value = '';
            }
        } else if (mode === 'physical') {
            urlWrap.style.display = 'none';
            venueWrap.style.display = 'block';
            urlInput.required = false;
            venueInput.required = true;
            if (shouldClearIrrelevant) {
                urlInput.value = '';
            }
        } else {
            urlWrap.style.display = 'block';
            venueWrap.style.display = 'block';
            urlInput.required = true;
            venueInput.required = true;
        }
    }

    function renderSelectedChips(deptClasses) {
        if (hiddenInputsContainer) {
            hiddenInputsContainer.innerHTML = Array.from(selectedClassIds).map(function (cid) {
                return '<input type="hidden" name="class_ids[]" value="' + Number(cid) + '">';
            }).join('');
        }
        if (!chipsContainer) {
            return;
        }
        const selectedItems = deptClasses.filter(function (c) {
            return selectedClassIds.has(Number(c.id));
        });

        selectedBadge.textContent = selectedItems.length + ' selected';
        statClasses.textContent = String(selectedItems.length);

        if (selectedItems.length === 0) {
            chipsContainer.innerHTML = '';
            return;
        }

        chipsContainer.innerHTML = selectedItems.map(function (c) {
            const label = c.has_duplicate_name && c.distinguishing_meta
                ? (c.name + ' (' + c.distinguishing_meta + ')')
                : c.name;
            return '<span class="badge bg-primary-subtle text-primary border border-primary-subtle d-inline-flex align-items-center gap-1 py-1 px-2">'
                + '<span>' + escapeHtml(label) + '</span>'
                + '<button type="button" class="btn-close" style="font-size:0.55rem;" aria-label="Remove ' + escapeHtml(label) + '" data-remove-class="' + Number(c.id) + '"></button>'
                + '</span>';
        }).join('');
    }

    function renderClassChecklist() {
        if (noDepartmentsAvailable) {
            deptPromptState.style.display = 'none';
            deptEmptyState.style.display = 'none';
            classesSelectorBody.style.display = 'none';
            submitBtn.disabled = true;
            selectedBadge.textContent = '0 selected';
            chipsContainer.innerHTML = '';
            if (hiddenInputsContainer) {
                hiddenInputsContainer.innerHTML = '';
            }
            resetSummaryCounts('Create an Academic Class first');
            return;
        }

        const deptId = Number(deptSelect.value || 0);
        const deptClasses = getDeptClasses(deptId);
        const query = (classSearchInput ? classSearchInput.value : '').trim().toLowerCase();

        // Keep only selected IDs belonging to the currently selected department
        const validIdsInDept = new Set(deptClasses.map(function (c) { return Number(c.id); }));
        Array.from(selectedClassIds).forEach(function (id) {
            if (!validIdsInDept.has(id)) {
                selectedClassIds.delete(id);
            }
        });

        if (deptId <= 0) {
            deptPromptState.style.display = 'block';
            deptEmptyState.style.display = 'none';
            classesSelectorBody.style.display = 'none';
            submitBtn.disabled = true;
            selectedBadge.textContent = '0 selected';
            chipsContainer.innerHTML = '';
            if (hiddenInputsContainer) {
                hiddenInputsContainer.innerHTML = '';
            }
            resetSummaryCounts('Select an academic department');
            return;
        }

        deptPromptState.style.display = 'none';

        if (deptClasses.length === 0) {
            deptEmptyState.style.display = 'block';
            classesSelectorBody.style.display = 'none';
            submitBtn.disabled = true;
            selectedBadge.textContent = '0 selected';
            chipsContainer.innerHTML = '';
            if (hiddenInputsContainer) {
                hiddenInputsContainer.innerHTML = '';
            }
            resetSummaryCounts('No authorized classes available');
            return;
        }

        deptEmptyState.style.display = 'none';
        classesSelectorBody.style.display = 'block';
        submitBtn.disabled = false;

        const filtered = deptClasses.filter(function (c) {
            if (!query) {
                return true;
            }
            const haystack = [c.name, c.class_code, c.section, c.academic_session, c.semester, c.distinguishing_meta]
                .filter(Boolean)
                .join(' ')
                .toLowerCase();
            return haystack.indexOf(query) !== -1;
        });

        if (filtered.length === 0) {
            checklistContainer.innerHTML = '<div class="col-12 text-center py-3 small text-muted">No classes match your filter.</div>';
        } else {
            checklistContainer.innerHTML = filtered.map(function (c) {
                const cid = Number(c.id);
                const checked = selectedClassIds.has(cid);
                const metaParts = [c.class_code, c.section, c.academic_session, c.semester].filter(Boolean);
                const metaLine = metaParts.join(' · ');
                const countLabel = Number(c.eligible_students_count || 0) + ' student' + (Number(c.eligible_students_count || 0) === 1 ? '' : 's');
                const roleTag = c.supervisor_class_role === 'co_supervisor' ? 'Co-Supervisor' : 'Primary';

                return '<div class="col-md-6">'
                    + '<label class="card p-2 border h-100 gt-class-option-card ' + (checked ? 'is-selected' : 'bg-white') + '" for="gt_class_cb_' + cid + '">'
                    + '<div class="form-check mb-0">'
                    + '<input class="form-check-input gt-class-checkbox" type="checkbox" value="' + cid + '" id="gt_class_cb_' + cid + '" ' + (checked ? 'checked' : '') + '>'
                    + '<span class="d-block">'
                    + '<span class="fw-semibold text-dark d-block">' + escapeHtml(c.name) + '</span>'
                    + '<span class="small text-muted d-block">' + escapeHtml(metaLine) + '</span>'
                    + '<span class="d-flex flex-wrap gap-1 mt-1">'
                    + '<span class="badge bg-light text-secondary border" style="font-size:0.7rem;">' + escapeHtml(countLabel) + '</span>'
                    + '<span class="badge bg-light text-secondary border" style="font-size:0.7rem;">' + escapeHtml(roleTag) + '</span>'
                    + '</span>'
                    + '</span>'
                    + '</div>'
                    + '</label>'
                    + '</div>';
            }).join('');
        }

        renderSelectedChips(deptClasses);
        fetchNotificationSummary(deptId);
    }

    function resetSummaryCounts(statusLabel) {
        statClasses.textContent = String(selectedClassIds.size);
        statLeaders.textContent = '0';
        statMembers.textContent = '0';
        statSolo.textContent = '0';
        statTotal.textContent = '0';
        if (notifyStatusBadge) {
            notifyStatusBadge.textContent = statusLabel || 'Select classes above';
        }
    }

    function fetchNotificationSummary(deptId) {
        if (summaryAbortController) {
            summaryAbortController.abort();
            summaryAbortController = null;
        }

        const ids = Array.from(selectedClassIds);
        if (!deptId || ids.length === 0) {
            resetSummaryCounts('Select at least one class');
            return;
        }

        if (notifyStatusBadge) {
            notifyStatusBadge.textContent = 'Calculating recipients...';
        }

        summaryAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const url = appBase + '/api/supervisor/meetings/targets?department_id='
            + encodeURIComponent(String(deptId))
            + '&class_ids=' + encodeURIComponent(ids.join(','));

        fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            signal: summaryAbortController ? summaryAbortController.signal : undefined
        })
            .then(function (resp) { return resp.json(); })
            .then(function (data) {
                if (!data || !data.success || !data.summary) {
                    resetSummaryCounts((data && data.error) ? data.error : 'Unable to preview recipients');
                    return;
                }
                const s = data.summary;
                statClasses.textContent = String(s.selected_classes_count || 0);
                statLeaders.textContent = String(s.group_leaders_count || 0);
                statMembers.textContent = String(s.group_members_count || 0);
                statSolo.textContent = String(s.solo_students_count || 0);
                statTotal.textContent = String(s.total_unique_students || 0);
                notifyStatusBadge.textContent = String(s.total_unique_students || 0)
                    + ' unique student' + (Number(s.total_unique_students) === 1 ? '' : 's') + ' ready';
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') {
                    return;
                }
                resetSummaryCounts('Preview unavailable');
            });
    }

    deptSelect.addEventListener('change', function () {
        selectedClassIds.clear();
        if (classSearchInput) {
            classSearchInput.value = '';
        }
        renderClassChecklist();
    });

    if (classSearchInput) {
        classSearchInput.addEventListener('input', function () {
            renderClassChecklist();
        });
        classSearchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });
    }

    checklistContainer.addEventListener('change', function (e) {
        const cb = e.target.closest('.gt-class-checkbox');
        if (!cb) {
            return;
        }
        const cid = Number(cb.value);
        if (cb.checked) {
            selectedClassIds.add(cid);
        } else {
            selectedClassIds.delete(cid);
        }
        renderClassChecklist();
    });

    chipsContainer.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-remove-class]');
        if (!btn) {
            return;
        }
        const cid = Number(btn.getAttribute('data-remove-class'));
        selectedClassIds.delete(cid);
        renderClassChecklist();
    });

    btnSelectAll.addEventListener('click', function () {
        const deptClasses = getDeptClasses(Number(deptSelect.value || 0));
        deptClasses.forEach(function (c) {
            selectedClassIds.add(Number(c.id));
        });
        renderClassChecklist();
    });

    btnClearAll.addEventListener('click', function () {
        selectedClassIds.clear();
        renderClassChecklist();
    });

    document.querySelectorAll('input[name="meeting_type"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            syncMeetingTypeFields(true);
        });
    });

    if (dateInput) {
        dateInput.addEventListener('change', updateTimePreviewAndPastGuard);
    }
    if (timeInput) {
        timeInput.addEventListener('change', updateTimePreviewAndPastGuard);
        timeInput.addEventListener('input', updateTimePreviewAndPastGuard);
    }

    formEl.addEventListener('submit', function (e) {
        if (isSubmitting) {
            e.preventDefault();
            return;
        }
        if (selectedClassIds.size > 1 && !multiClassReady) {
            // Allow server feedback OR alert clearly before submit
            // Keep server-side enforcement authoritative while warning visually
        }
        isSubmitting = true;
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Processing...';
        }
    });

    window.addEventListener('pageshow', function () {
        isSubmitting = false;
        if (submitBtn) {
            submitBtn.innerHTML = '<i class="bi bi-calendar-check me-2" aria-hidden="true"></i>' + escapeHtml(<?php echo json_encode($submitButtonText, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>);
        }
        renderClassChecklist();
    });

    // Initial render
    syncMeetingTypeFields(false);
    updateTimePreviewAndPastGuard();
    renderClassChecklist();
})();
</script>
