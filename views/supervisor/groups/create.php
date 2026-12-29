<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="mb-2">
            <?php echo smart_back_button($baseUrl . '/supervisor/classes/' . (int)$class['id']); ?>
        </div>
        <div class="mb-4">
            <h2 class="fw-bold text-dark mb-0">Form FYP Group</h2>
            <p class="text-secondary small mb-0">Class: <strong><?php echo htmlspecialchars($class['name'], ENT_QUOTES, 'UTF-8'); ?></strong> (<?php echo htmlspecialchars($class['class_code'], ENT_QUOTES, 'UTF-8'); ?>)</p>
        </div>

        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'] . '/groups', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="groupCreationForm">
            <?php echo Csrf::field(); ?>

<?php
$oldStudentIds = old('student_ids', []);
if (!is_array($oldStudentIds)) {
    $oldStudentIds = [$oldStudentIds];
}
$oldStudentIds = array_map('intval', $oldStudentIds);
$oldLeaderId = (int)old('leader_student_id', 0);
?>

            <!-- Group Information Card -->
            <div class="gt-card p-4 mb-4 shadow-sm">
                <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">1. Group Identification</h5>
                
                <div class="row g-3">
                    <div class="col-md-8">
                        <label for="name" class="form-label">Group Name / Working Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control <?= has_error('name') ? 'is-invalid' : '' ?>" id="name" name="name" value="<?php echo htmlspecialchars(old('name', ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., AI Automated Health Diagnosis System" required>
                        <div class="form-text">A unique institutional Group Code (e.g., GRP-BSIT-01) will be generated automatically.</div>
                        <?= form_error('name') ?>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Assigned Supervisor</label>
                        <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
                        <div class="form-text">Primary supervisor for this class.</div>
                    </div>
                </div>
            </div>

            <!-- Student Selection with Skills Preview -->
            <div class="gt-card p-4 mb-4 shadow-sm">
                <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
                    <div>
                        <h5 class="fw-bold text-dark mb-0">2. Select Group Members</h5>
                        <div class="text-secondary small">
                            <strong>Rule:</strong> Minimum 1 student. No maximum limit. Each student can belong to only one active FYP group in this cohort.
                        </div>
                    </div>
                    <div>
                        <span class="badge bg-primary fs-6" id="selectedCountBadge">0 Selected</span>
                    </div>
                </div>

                <?php if (has_error('student_ids')): ?>
                    <div class="alert alert-danger py-2 small mb-3"><?= form_error('student_ids') ?></div>
                <?php endif; ?>

                <?php 
                $eligibleCount = 0;
                foreach ($students as $s) {
                    if (empty($s['active_group_id']) && empty($s['is_suspended'])) $eligibleCount++;
                }
                ?>

                <?php if (empty($students)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="bi bi-people fs-2 d-block mb-2 text-secondary"></i>
                        No approved students are currently enrolled in this class.
                    </div>
                <?php elseif ($eligibleCount === 0): ?>
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-info-circle me-1"></i> All enrolled students in this class have already been assigned to active FYP groups or are currently suspended.
                    </div>
                <?php else: ?>
                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="width: 40px;"></th>
                                    <th>Roll No</th>
                                    <th>Student Name</th>
                                    <th>Technical Skills & Proficiency</th>
                                    <th>Eligibility</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students as $stu): ?>
                                    <?php 
                                    $isAssigned = !empty($stu['active_group_id']);
                                    $isSuspended = !empty($stu['is_suspended']);
                                    $canSelect = !$isAssigned && !$isSuspended;
                                    $isChecked = in_array((int)$stu['student_id'], $oldStudentIds, true) && $canSelect;
                                    $rowClass = ($isAssigned || $isSuspended) ? 'table-light text-muted opacity-75' : '';
                                    ?>
                                    <tr class="<?php echo $rowClass; ?>" data-student-id="<?php echo (int)$stu['student_id']; ?>">
                                        <td>
                                            <?php if ($canSelect): ?>
                                                <input class="form-check-input student-checkbox" type="checkbox" name="student_ids[]" value="<?php echo (int)$stu['student_id']; ?>" id="chk_<?php echo (int)$stu['student_id']; ?>" data-name="<?php echo htmlspecialchars($stu['student_name'] . ' (' . $stu['roll_no'] . ')', ENT_QUOTES, 'UTF-8'); ?>" data-assigned="0" onchange="updateMemberSelection()" <?php echo $isChecked ? 'checked' : ''; ?>>
                                            <?php elseif ($isSuspended): ?>
                                                <input class="form-check-input" type="checkbox" disabled title="Student account suspended by Admin &mdash; Cannot Assign" data-assigned="0">
                                            <?php else: ?>
                                                <input class="form-check-input" type="checkbox" disabled title="Already assigned to an active FYP group" data-assigned="1">
                                            <?php endif; ?>
                                        </td>
                                        <td class="font-monospace fw-bold"><?php echo htmlspecialchars($stu['roll_no'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <label for="chk_<?php echo (int)$stu['student_id']; ?>" class="fw-semibold text-dark mb-0 student-name-label <?php echo $canSelect ? 'cursor-pointer' : ''; ?>">
                                                <?php echo htmlspecialchars($stu['student_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </label>
                                            <span class="badge bg-danger text-white ms-1 suspended-name-badge" style="font-size: 0.72rem; <?php echo $isSuspended ? '' : 'display:none;'; ?>" title="Admin Suspended &mdash; Cannot Assign"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                                            <div class="small text-muted"><?php echo htmlspecialchars($stu['student_email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td>
                                            <?php if (!empty($stu['skills'])): ?>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($stu['skills'] as $sk): ?>
                                                        <?php 
                                                            $badgeClass = 'bg-secondary-subtle text-secondary';
                                                            if ($sk['proficiency'] === 'advanced') $badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                                                            elseif ($sk['proficiency'] === 'intermediate') $badgeClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                                                        ?>
                                                        <span class="badge <?php echo $badgeClass; ?> small">
                                                            <?php echo htmlspecialchars($sk['name'] . ' (' . ucfirst($sk['proficiency']) . ')', ENT_QUOTES, 'UTF-8'); ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">No skills specified</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="eligibility-cell">
                                            <?php if ($isSuspended): ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle badge-suspended"><i class="bi bi-shield-x me-1"></i>Suspended &mdash; Cannot Assign</span>
                                            <?php elseif ($isAssigned): ?>
                                                <?php
                                                    $assignedName = trim((string)($stu['active_group_title'] ?? ''));
                                                    $assignedCode = trim((string)($stu['active_group_code'] ?? ''));
                                                    $assignedLabel = $assignedName !== '' && $assignedCode !== ''
                                                        ? "{$assignedName} ({$assignedCode})"
                                                        : ($assignedName !== '' ? $assignedName : $assignedCode);
                                                ?>
                                                <span class="badge bg-secondary-subtle text-secondary">Assigned to <?php echo htmlspecialchars($assignedLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-success-subtle text-success">Available</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Group Leader Designation -->
            <div class="gt-card p-4 mb-4 shadow-sm">
                <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">3. Designate Group Leader</h5>
                <p class="text-secondary small mb-3">
                    Every FYP group must have exactly one Group Leader. If you select a single student, that student will be automatically designated as the leader. For multi-student groups, select the leader from the chosen members below.
                </p>

                <div class="row">
                    <div class="col-md-6">
                        <label for="leader_student_id" class="form-label">Group Leader <span class="text-danger">*</span></label>
                        <select class="form-select <?= has_error('leader_student_id') ? 'is-invalid' : '' ?>" id="leader_student_id" name="leader_student_id" required>
                            <option value="">-- Select group members first --</option>
                        </select>
                        <div id="leaderHelpText" class="form-text">Designate which member serves as the Group Leader.</div>
                        <?= form_error('leader_student_id') ?>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mb-5">
                <a href="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . $class['id'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</a>
                <button type="submit" class="btn btn-primary px-4 shadow-sm" id="submitGroupBtn" disabled>
                    <i class="bi bi-check-circle me-1"></i> Create FYP Group
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const savedLeaderId = <?php echo json_encode($oldLeaderId); ?>;

function updateMemberSelection() {
    const checkboxes = document.querySelectorAll('.student-checkbox:checked');
    const badge = document.getElementById('selectedCountBadge');
    const leaderSelect = document.getElementById('leader_student_id');
    const leaderHelp = document.getElementById('leaderHelpText');
    const submitBtn = document.getElementById('submitGroupBtn');

    const count = checkboxes.length;
    badge.textContent = `${count} Selected`;

    // Reset leader select
    const previousSelectedLeader = leaderSelect.value;
    leaderSelect.innerHTML = '';

    if (count === 0) {
        leaderSelect.innerHTML = '<option value="">-- Select group members first --</option>';
        leaderSelect.disabled = true;
        leaderHelp.textContent = 'Select at least 1 student above.';
        submitBtn.disabled = true;
    } else if (count === 1) {
        // Automatic leader for 1 student
        const stu = checkboxes[0];
        const opt = document.createElement('option');
        opt.value = stu.value;
        opt.textContent = `${stu.getAttribute('data-name')} (Auto-assigned)`;
        opt.selected = true;
        leaderSelect.appendChild(opt);
        leaderSelect.disabled = false;
        leaderHelp.textContent = 'Single member automatically designated as Group Leader.';
        submitBtn.disabled = false;
    } else {
        // Multi-member group
        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = '-- Choose Group Leader --';
        leaderSelect.appendChild(defaultOpt);

        checkboxes.forEach(stu => {
            const opt = document.createElement('option');
            opt.value = stu.value;
            opt.textContent = stu.getAttribute('data-name');
            if (stu.value === previousSelectedLeader || (!previousSelectedLeader && parseInt(stu.value) === savedLeaderId)) {
                opt.selected = true;
            }
            leaderSelect.appendChild(opt);
        });

        leaderSelect.disabled = false;
        leaderHelp.textContent = 'Please choose one of the selected students to be the Group Leader.';
        submitBtn.disabled = false;
    }
}

document.addEventListener('DOMContentLoaded', function() {
    updateMemberSelection();
});
</script>
