<?php
/**
 * Student-Proposed Week-by-Week Project Planning Widget Partial
 * 
 * Expected Variables:
 * - $widgetId (string): Unique identifier for this widget instance (e.g., 'initial_planning', 'resubmit_planning', 'revision_planning')
 * - $fieldName (string): Name of the hidden input, defaults to 'project_timeline'
 * - $initialData (string|array|null): JSON string or parsed array with initial timeline data
 * - $formId (string|null): Parent form ID for submit interception
 */

use App\Services\PlanningService;

$widgetId = $widgetId ?? 'gt_plan_widget_' . uniqid();
$fieldName = $fieldName ?? 'project_timeline';
$formId = $formId ?? '';

// Parse initial data
$durationWeeks = 8;
$weeksData = [];

if (!empty($initialData)) {
    if (is_array($initialData)) {
        if (isset($initialData['duration_weeks'])) {
            $durationWeeks = max(1, min(52, (int)$initialData['duration_weeks']));
            $weeksData = $initialData['weeks'] ?? [];
        } elseif (isset($initialData['plan'])) {
            $durationWeeks = max(1, min(52, (int)($initialData['plan']['duration_weeks'] ?? 8)));
            // Group tasks by week_number
            $grouped = [];
            foreach (($initialData['tasks'] ?? []) as $t) {
                $w = (int)($t['week_number'] ?? 1);
                $grouped[$w][] = [
                    'title' => $t['title'] ?? '',
                    'description' => $t['description'] ?? '',
                    'expected_deliverable' => $t['expected_deliverable'] ?? '',
                    'is_final_thesis' => (bool)($t['is_final_thesis'] ?? false),
                ];
            }
            foreach ($grouped as $wNum => $tasks) {
                $weeksData[] = [
                    'week_number' => $wNum,
                    'tasks' => $tasks
                ];
            }
        }
    } elseif (is_string($initialData)) {
        $parsed = PlanningService::formatTimelineForDisplay($initialData);
        if ($parsed['is_structured']) {
            $durationWeeks = max(1, min(52, (int)$parsed['duration_weeks']));
            $weeksData = $parsed['weeks'] ?? [];
        }
    }
}

// Ensure default structure if weeksData is empty
if (empty($weeksData)) {
    $weeksData = [];
    for ($w = 1; $w <= $durationWeeks; $w++) {
        if ($w === $durationWeeks) {
            $weeksData[] = [
                'week_number' => $w,
                'tasks' => [
                    [
                        'title' => 'Final Documentation Submission & Supervisor Review',
                        'description' => 'Complete FYP Final Documentation, Plagiarism Check, and Defense Presentation Slides',
                        'expected_deliverable' => 'Approved Final FYP Documentation File',
                        'is_final_thesis' => true,
                    ]
                ]
            ];
        } else {
            $weeksData[] = [
                'week_number' => $w,
                'tasks' => [
                    [
                        'title' => $w === 1 ? 'Project Initiation & Requirements Specification' : "Development Milestone — Week {$w}",
                        'description' => $w === 1 ? 'Define technical scope, use case modeling, and repository setup.' : "Implement core modules and unit tests for milestone {$w}.",
                        'expected_deliverable' => $w === 1 ? 'Software Requirements Document (SRS) & Architecture Plan' : "Working module codebase & test results for Week {$w}",
                        'is_final_thesis' => false,
                    ]
                ]
            ];
        }
    }
}

$initialJson = json_encode([
    'duration_weeks' => $durationWeeks,
    'weeks' => $weeksData,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>

<div class="gt-weekly-planning-widget border rounded-3 p-3 p-md-4 bg-white shadow-sm" id="<?php echo htmlspecialchars($widgetId, ENT_QUOTES, 'UTF-8'); ?>">
    
    <!-- Header & Duration Selector -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 pb-3 mb-3 border-bottom">
        <div>
            <h6 class="fw-bold text-dark mb-1">
                <i class="bi bi-calendar-week text-primary me-2"></i>Proposed Project Schedule &amp; Week-by-Week Deliverables
            </h6>
            <div class="small text-secondary">
                Define the total project duration (1–52 weeks) and schedule weekly tasks with deliverables. Week <span class="fw-bold text-primary target-final-week-label"><?php echo $durationWeeks; ?></span> is locked for Final Documentation Submission.
            </div>
        </div>
        <div class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fs-6 text-nowrap align-self-start align-self-md-center">
            <span class="active-duration-display"><?php echo $durationWeeks; ?></span> Weeks Total
        </div>
    </div>

    <!-- Duration Preset Buttons & Custom Input -->
    <div class="mb-4 p-3 bg-light rounded-3 border">
        <label class="form-label small fw-bold text-secondary text-uppercase mb-2">
            Select Total Project Duration <span class="text-danger">*</span>
        </label>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group duration-presets" role="group" aria-label="Duration Presets">
                <?php foreach ([4, 6, 8, 10, 12] as $preset): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm btn-preset-duration <?php echo ($durationWeeks === $preset) ? 'active' : ''; ?>" data-duration="<?php echo $preset; ?>">
                        <?php echo $preset; ?> Weeks
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="input-group input-group-sm" style="max-width: 220px;">
                <span class="input-group-text bg-white">Custom:</span>
                <input type="number" class="form-control custom-duration-input" min="1" max="52" placeholder="1–52" value="<?php echo (!in_array($durationWeeks, [4, 6, 8, 10, 12])) ? $durationWeeks : ''; ?>">
                <span class="input-group-text bg-white">Weeks</span>
                <button type="button" class="btn btn-primary btn-apply-custom"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Apply</button>
            </div>
        </div>
        <div class="form-text small text-muted mt-2">
            <i class="bi bi-info-circle me-1"></i> Development tasks are distributed across Weeks 1 to <span class="calc-dev-weeks-label"><?php echo max(1, $durationWeeks - 1); ?></span>. The final week (<span class="target-final-week-label"><?php echo $durationWeeks; ?></span>) is reserved exclusively for the Final Documentation Submission milestone.
        </div>
    </div>

    <!-- Orphaned / Redistribution Tasks Container (Shown when duration decreases) -->
    <div class="unallocated-tasks-container alert alert-warning border border-warning-subtle shadow-sm mb-4" style="display: none;">
        <div class="d-flex align-items-center gap-2 mb-2">
            <i class="bi bi-exclamation-triangle-fill text-warning fs-5"></i>
            <h6 class="fw-bold mb-0 text-dark">Tasks Requiring Redistribution</h6>
        </div>
        <p class="small text-secondary mb-3">
            The project duration was decreased. Tasks scheduled in removed weeks have been safely preserved here. Please redistribute them to earlier weeks or delete them before submitting.
        </p>
        <div class="unallocated-tasks-list d-flex flex-column gap-2"></div>
    </div>

    <!-- Week-by-Week Cards Container -->
    <div class="weeks-cards-container d-flex flex-column gap-3 mb-3">
        <!-- Rendered dynamically by JavaScript -->
    </div>

    <!-- Hidden Input for Form Submission -->
    <input type="hidden" name="<?php echo htmlspecialchars($fieldName, ENT_QUOTES, 'UTF-8'); ?>" class="gt-plan-hidden-json" value="<?php echo htmlspecialchars($initialJson, ENT_QUOTES, 'UTF-8'); ?>" required>
</div>

<script>
(function() {
    const widgetId = <?php echo json_encode($widgetId); ?>;
    const rootEl = document.getElementById(widgetId);
    if (!rootEl) return;

    let initialData = <?php echo $initialJson; ?>;
    let state = {
        durationWeeks: parseInt(initialData.duration_weeks, 10) || 8,
        weeks: initialData.weeks || [],
        unallocatedTasks: []
    };

    const hiddenInput = rootEl.querySelector('.gt-plan-hidden-json');
    const weeksContainer = rootEl.querySelector('.weeks-cards-container');
    const unallocatedContainer = rootEl.querySelector('.unallocated-tasks-container');
    const unallocatedList = rootEl.querySelector('.unallocated-tasks-list');
    const durationDisplay = rootEl.querySelector('.active-duration-display');
    const customInput = rootEl.querySelector('.custom-duration-input');
    const presetButtons = rootEl.querySelectorAll('.btn-preset-duration');

    // Helper: Normalize week numbers and lock last week for final documentation
    function normalizeState() {
        if (state.durationWeeks < 1) state.durationWeeks = 1;
        if (state.durationWeeks > 52) state.durationWeeks = 52;

        const maxWeek = state.durationWeeks;

        // Check if weeks need truncating or expanding
        let existingWeeksMap = {};
        state.weeks.forEach(w => {
            existingWeeksMap[w.week_number] = w.tasks || [];
        });

        // Any tasks in weeks > maxWeek become unallocated
        Object.keys(existingWeeksMap).forEach(wNumStr => {
            const wNum = parseInt(wNumStr, 10);
            if (wNum > maxWeek) {
                (existingWeeksMap[wNum] || []).forEach(t => {
                    if (!t.is_final_thesis) {
                        state.unallocatedTasks.push(t);
                    }
                });
                delete existingWeeksMap[wNum];
            }
        });

        // Rebuild weeks 1..maxWeek
        let newWeeks = [];
        for (let w = 1; w <= maxWeek; w++) {
            let tasks = existingWeeksMap[w] || [];
            
            if (w === maxWeek) {
                // If there were regular tasks in the old week that now becomes final week,
                // move non-thesis tasks to unallocated
                let thesisFound = false;
                let regularTasksToMove = [];
                tasks.forEach(t => {
                    if (t.is_final_thesis) {
                        thesisFound = true;
                    } else {
                        regularTasksToMove.push(t);
                    }
                });

                if (regularTasksToMove.length > 0 && maxWeek > 1) {
                    regularTasksToMove.forEach(t => state.unallocatedTasks.push(t));
                }

                // Final Documentation task in last week
                tasks = [{
                    title: 'Final Documentation Submission & Supervisor Review',
                    description: 'Complete FYP Final Documentation, Turnitin Plagiarism Check, and Presentation Slides',
                    expected_deliverable: 'Approved Final FYP Documentation File',
                    is_final_thesis: true
                }];
            } else {
                // Filter out any documentation task accidentally in earlier weeks
                tasks = tasks.filter(t => !t.is_final_thesis);
                if (tasks.length === 0) {
                    tasks.push({
                        title: w === 1 ? 'Project Initiation & Requirements Specification' : `Development Task — Week ${w}`,
                        description: w === 1 ? 'Define technical scope, use case modeling, and repository setup.' : `Implement core features and testing for Week ${w}.`,
                        expected_deliverable: w === 1 ? 'Software Requirements Document (SRS) & Architecture Plan' : `Deliverable for Week ${w}`,
                        is_final_thesis: false
                    });
                }
            }

            newWeeks.push({
                week_number: w,
                tasks: tasks
            });
        }

        state.weeks = newWeeks;
        serialize();
    }

    // Serialize state to hidden input
    function serialize() {
        const payload = {
            duration_weeks: state.durationWeeks,
            weeks: state.weeks
        };
        hiddenInput.value = JSON.stringify(payload);

        // Update labels
        durationDisplay.textContent = state.durationWeeks;
        rootEl.querySelectorAll('.target-final-week-label').forEach(el => el.textContent = state.durationWeeks);
        rootEl.querySelectorAll('.calc-dev-weeks-label').forEach(el => el.textContent = Math.max(1, state.durationWeeks - 1));

        // Preset active state
        presetButtons.forEach(btn => {
            const d = parseInt(btn.dataset.duration, 10);
            if (d === state.durationWeeks) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
    }

    // Render unallocated tasks container
    function renderUnallocated() {
        if (state.unallocatedTasks.length === 0) {
            unallocatedContainer.style.display = 'none';
            unallocatedList.innerHTML = '';
            return;
        }

        unallocatedContainer.style.display = 'block';
        unallocatedList.innerHTML = '';

        state.unallocatedTasks.forEach((task, idx) => {
            const item = document.createElement('div');
            item.className = 'card border bg-white p-2 p-md-3 shadow-none';
            
            // Build options for target weeks 1..maxWeek-1
            let weekOptions = '';
            const maxDev = Math.max(1, state.durationWeeks - 1);
            for (let w = 1; w <= maxDev; w++) {
                weekOptions += `<option value="${w}">Move to Week ${w}</option>`;
            }

            item.innerHTML = `
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div class="flex-grow-1">
                        <div class="fw-bold text-dark small">${escapeHtml(task.title || 'Untitled Task')}</div>
                        <div class="text-secondary small">${escapeHtml(task.expected_deliverable || 'No deliverable')}</div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <select class="form-select form-select-sm select-move-unallocated" style="width: auto;">
                            ${weekOptions}
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-reallocate" data-idx="${idx}">
                            <i class="bi bi-box-arrow-in-down me-1"></i> Move
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-unallocated" data-idx="${idx}" title="Delete task">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            `;

            item.querySelector('.btn-reallocate').addEventListener('click', function() {
                const targetW = parseInt(item.querySelector('.select-move-unallocated').value, 10);
                const t = state.unallocatedTasks.splice(idx, 1)[0];
                const weekObj = state.weeks.find(w => w.week_number === targetW);
                if (weekObj) {
                    weekObj.tasks.push(t);
                }
                normalizeState();
                renderAll();
            });

            item.querySelector('.btn-delete-unallocated').addEventListener('click', function() {
                state.unallocatedTasks.splice(idx, 1);
                renderUnallocated();
                serialize();
            });

            unallocatedList.appendChild(item);
        });
    }

    // Render all week cards
    function renderWeeks() {
        weeksContainer.innerHTML = '';

        state.weeks.forEach(w => {
            const wNum = w.week_number;
            const isLast = (wNum === state.durationWeeks);
            const card = document.createElement('div');
            card.className = `card border rounded-3 overflow-hidden shadow-none ${isLast ? 'border-primary border-2' : 'border-secondary-subtle'}`;

            // Card Header
            const header = document.createElement('div');
            header.className = `card-header py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2 ${isLast ? 'bg-primary text-white' : 'bg-light text-dark'}`;
            header.innerHTML = `
                <div class="d-flex align-items-center gap-2">
                    <span class="badge ${isLast ? 'bg-white text-primary' : 'bg-primary text-white'} fw-bold">Week ${wNum}</span>
                    <span class="fw-semibold small">${isLast ? 'Final Documentation Submission & Defense Milestone' : 'Development Sprint'}</span>
                    ${isLast ? '<span class="badge bg-warning text-dark ms-1"><i class="bi bi-lock-fill me-1"></i>Mandatory Milestone</span>' : ''}
                </div>
                <div>
                    ${!isLast ? `
                        <button type="button" class="btn btn-outline-primary btn-sm bg-white btn-add-task-to-week" data-week="${wNum}">
                            <i class="bi bi-plus-lg me-1"></i> Add Task
                        </button>
                    ` : '<small class="opacity-75">Locked to Final Week</small>'}
                </div>
            `;
            card.appendChild(header);

            // Card Body (Tasks List)
            const body = document.createElement('div');
            body.className = `card-body p-3 ${isLast ? 'bg-primary-subtle bg-opacity-10' : 'bg-white'}`;

            const tasksList = document.createElement('div');
            tasksList.className = 'd-flex flex-column gap-3';

            w.tasks.forEach((task, tIdx) => {
                const taskCard = document.createElement('div');
                taskCard.className = `p-3 rounded-2 border ${task.is_final_thesis ? 'bg-white border-primary-subtle' : 'bg-light'}`;

                if (task.is_final_thesis) {
                    taskCard.innerHTML = `
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-bold text-primary small">
                                <i class="bi bi-mortarboard-fill me-1"></i> Final FYP Deliverable
                            </span>
                            <span class="badge bg-success-subtle text-success border border-success-subtle small">Mandatory Week ${wNum}</span>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small text-secondary fw-semibold mb-1">Milestone Title</label>
                            <input type="text" class="form-control form-control-sm bg-light" value="${escapeHtml(task.title)}" readonly>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small text-secondary fw-semibold mb-1">Expected Deliverable</label>
                            <input type="text" class="form-control form-control-sm bg-light" value="${escapeHtml(task.expected_deliverable)}" readonly>
                        </div>
                        <div>
                            <label class="form-label small text-secondary fw-semibold mb-1">Description & Scope</label>
                            <textarea class="form-control form-control-sm bg-light" rows="2" readonly>${escapeHtml(task.description)}</textarea>
                        </div>
                    `;
                } else {
                    // Options for moving to another week (1..maxWeek-1 except current)
                    let moveOptions = `<option value="">Move to week...</option>`;
                    const maxDev = Math.max(1, state.durationWeeks - 1);
                    for (let destW = 1; destW <= maxDev; destW++) {
                        if (destW !== wNum) {
                            moveOptions += `<option value="${destW}">Week ${destW}</option>`;
                        }
                    }

                    taskCard.innerHTML = `
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small fw-bold text-dark">
                                <i class="bi bi-check2-circle text-primary me-1"></i> Task #${tIdx + 1}
                            </span>
                            <div class="d-flex align-items-center gap-1">
                                <select class="form-select form-select-sm select-move-week" style="width: auto; font-size: 0.75rem;">
                                    ${moveOptions}
                                </select>
                                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-remove-task" title="Remove task" style="font-size: 0.8rem;">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small text-secondary fw-semibold mb-1">Task Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm task-input-title" placeholder="e.g., Database Modeling & Schema Migration" value="${escapeHtml(task.title || '')}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-secondary fw-semibold mb-1">Expected Deliverable <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm task-input-deliverable" placeholder="e.g., ER Diagram & Seed Scripts" value="${escapeHtml(task.expected_deliverable || '')}" required>
                            </div>
                        </div>
                        <div>
                            <label class="form-label small text-secondary fw-semibold mb-1">Task Description &amp; Technical Scope <span class="text-danger">*</span></label>
                            <textarea class="form-control form-control-sm task-input-desc" rows="2" placeholder="Describe the technical implementation, tools, and specific deliverables for this task..." required>${escapeHtml(task.description || '')}</textarea>
                        </div>
                    `;

                    // Event listeners for inputs
                    const titleInput = taskCard.querySelector('.task-input-title');
                    const delivInput = taskCard.querySelector('.task-input-deliverable');
                    const descInput = taskCard.querySelector('.task-input-desc');
                    const moveSelect = taskCard.querySelector('.select-move-week');
                    const removeBtn = taskCard.querySelector('.btn-remove-task');

                    titleInput.addEventListener('input', function() {
                        task.title = this.value;
                        serialize();
                    });
                    delivInput.addEventListener('input', function() {
                        task.expected_deliverable = this.value;
                        serialize();
                    });
                    descInput.addEventListener('input', function() {
                        task.description = this.value;
                        serialize();
                    });

                    moveSelect.addEventListener('change', function() {
                        const targetW = parseInt(this.value, 10);
                        if (!targetW) return;
                        w.tasks.splice(tIdx, 1);
                        const destWeekObj = state.weeks.find(x => x.week_number === targetW);
                        if (destWeekObj) {
                            destWeekObj.tasks.push(task);
                        }
                        normalizeState();
                        renderAll();
                    });

                    removeBtn.addEventListener('click', function() {
                        if (w.tasks.length <= 1 && state.weeks.reduce((sum, curr) => sum + (curr.week_number < state.durationWeeks ? curr.tasks.length : 0), 0) <= 1) {
                            window.showGradTrackToast('A minimum of at least one development task is required in your project schedule.', 'warning');
                            return;
                        }
                        w.tasks.splice(tIdx, 1);
                        normalizeState();
                        renderAll();
                    });
                }

                tasksList.appendChild(taskCard);
            });

            body.appendChild(tasksList);
            card.appendChild(body);

            // Add task listener on header button
            const addBtn = card.querySelector('.btn-add-task-to-week');
            if (addBtn) {
                addBtn.addEventListener('click', function() {
                    w.tasks.push({
                        title: '',
                        description: '',
                        expected_deliverable: '',
                        is_final_thesis: false
                    });
                    normalizeState();
                    renderAll();
                });
            }

            weeksContainer.appendChild(card);
        });
    }

    function renderAll() {
        renderUnallocated();
        renderWeeks();
    }

    function setDuration(newDuration) {
        newDuration = parseInt(newDuration, 10);
        if (isNaN(newDuration) || newDuration < 1 || newDuration > 52) {
            window.showGradTrackToast('Please select a valid duration between 1 and 52 weeks.', 'warning');
            return;
        }
        state.durationWeeks = newDuration;
        normalizeState();
        renderAll();
    }

    // Attach preset button clicks
    presetButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            setDuration(this.dataset.duration);
        });
    });

    // Custom duration apply
    rootEl.querySelector('.btn-apply-custom').addEventListener('click', function() {
        if (customInput && customInput.value) {
            setDuration(customInput.value);
        }
    });

    customInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            setDuration(this.value);
        }
    });

    // Client-side form submission hook for validation
    const parentForm = rootEl.closest('form');
    if (parentForm) {
        parentForm.addEventListener('submit', function(e) {
            // Check unallocated tasks
            if (state.unallocatedTasks.length > 0) {
                e.preventDefault();
                window.showGradTrackToast('Please redistribute or remove all tasks in the "Tasks Requiring Redistribution" box before submitting.', 'warning');
                unallocatedContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            // Check for empty required task fields in development weeks
            let hasEmpty = false;
            let devTaskCount = 0;
            state.weeks.forEach(w => {
                if (w.week_number < state.durationWeeks) {
                    w.tasks.forEach(t => {
                        devTaskCount++;
                        if (!t.title.trim() || !t.description.trim() || !t.expected_deliverable.trim()) {
                            hasEmpty = true;
                        }
                    });
                }
            });

            if (state.durationWeeks >= 2 && devTaskCount === 0) {
                e.preventDefault();
                window.showGradTrackToast('Please add at least one development task to your project schedule.', 'warning');
                return false;
            }

            if (hasEmpty) {
                e.preventDefault();
                window.showGradTrackToast('Please provide a Title, Expected Deliverable, and Description for all weekly planned tasks.', 'warning');
                return false;
            }

            serialize();
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Initial run
    normalizeState();
    renderAll();
})();
</script>
