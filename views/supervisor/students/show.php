<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
?>

<div class="mb-4">
    <?php echo smart_back_button($baseUrl . '/supervisor/students', ['class' => 'mb-3']); ?>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8'); ?></h2>
                <?php if (($student['account_status'] ?? '') === 'suspended' || !empty($student['active_suspension_id'])): ?>
                    <span class="badge bg-danger px-2 py-1"><i class="bi bi-shield-x me-1"></i>Suspended</span>
                <?php else: ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><?php echo htmlspecialchars(ucfirst($student['account_status'] ?? 'Active'), ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
                <?php if (!empty($student['is_group_leader'])): ?>
                    <span class="badge bg-warning text-dark"><i class="bi bi-star-fill me-1"></i> Group Leader</span>
                <?php endif; ?>
            </div>
            <p class="text-secondary small mb-0 mt-1">
                Roll Number: <strong class="text-dark"><?php echo htmlspecialchars($student['roll_no'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></strong> · Class: <strong><?php echo htmlspecialchars($student['class_code'] . ' — ' . $student['class_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
            </p>
        </div>

        <!-- Action Controls -->
        <div class="d-flex gap-2">
            <?php if (($student['enrollment_status'] ?? '') === 'pending' && !empty($student['enrollment_id'])): ?>
                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . (int)$student['class_id'] . '/enrollments/' . (int)$student['enrollment_id'] . '/approve', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="<?php echo htmlspecialchars('Approve and accept ' . ($student['name'] ?? '') . ' into this class?', ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="redirect" value="/supervisor/students/<?php echo (int)$student['id']; ?>">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-lg me-1"></i> Accept &amp; Enroll
                    </button>
                </form>
                <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/classes/' . (int)$student['class_id'] . '/enrollments/' . (int)$student['enrollment_id'] . '/reject', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="d-inline" data-confirm="Are you sure you want to reject this student enrollment request?">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="redirect" value="/supervisor/students/<?php echo (int)$student['id']; ?>">
                    <input type="hidden" name="reason" value="Class enrollment rejected by supervisor.">
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-x-lg me-1"></i> Reject
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!empty($student['active_suspension_id']) || ($student['account_status'] ?? '') === 'suspended'): ?>
    <div class="alert alert-danger shadow-sm mb-4">
        <h5 class="alert-heading fw-bold mb-1"><i class="bi bi-exclamation-octagon-fill me-1"></i> Student Account Suspended</h5>
        <p class="mb-1"><strong>Reason:</strong> <?php echo htmlspecialchars($student['suspension_reason'] ?? 'Account suspended by FYP Administration.'); ?></p>
        <div class="small text-muted">Suspended by: <?php echo htmlspecialchars($student['suspended_by_name'] ?? 'FYP Administrator'); ?><?php echo !empty($student['suspended_at']) ? ' on ' . htmlspecialchars($student['suspended_at']) : ''; ?></div>
    </div>
<?php endif; ?>

<?php if (!empty($student['request_note'])): ?>
    <div class="alert alert-info border-start border-4 border-info shadow-sm mb-4">
        <h6 class="alert-heading fw-bold mb-1"><i class="bi bi-chat-left-text-fill me-1"></i> Student's Request Note / Submitted Statement</h6>
        <p class="mb-0 small text-dark"><?php echo nl2br(htmlspecialchars($student['request_note'], ENT_QUOTES, 'UTF-8')); ?></p>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="gt-card h-100 shadow-sm">
            <div class="gt-card-header fw-bold">
                <i class="bi bi-person-badge me-1 text-primary"></i> Academic Profile
            </div>
            <div class="p-4">
                <table class="table table-sm table-borderless mb-0">
                    <tr><td class="text-secondary" style="width: 40%;">Full Name:</td><td><strong><?php echo htmlspecialchars($student['name']); ?></strong></td></tr>
                    <tr><td class="text-secondary">Roll Number:</td><td><code><?php echo htmlspecialchars($student['roll_no'] ?? 'N/A'); ?></code></td></tr>
                    <tr><td class="text-secondary">Email Address:</td><td><a href="mailto:<?php echo htmlspecialchars($student['email']); ?>"><?php echo htmlspecialchars($student['email']); ?></a></td></tr>
                    <tr><td class="text-secondary">Department:</td><td><?php echo htmlspecialchars($student['department_name'] ?? '—'); ?></td></tr>
                    <tr><td class="text-secondary">Enrolled Date:</td><td class="font-monospace small"><?php echo htmlspecialchars($student['enrolled_at'] ?? '—'); ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="gt-card h-100 shadow-sm">
            <div class="gt-card-header fw-bold">
                <i class="bi bi-collection me-1 text-primary"></i> FYP Class &amp; Group
            </div>
            <div class="p-4">
                <table class="table table-sm table-borderless mb-0">
                    <tr><td class="text-secondary" style="width: 40%;">Class Code:</td><td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($student['class_code']); ?></span></td></tr>
                    <tr><td class="text-secondary">Class Name:</td><td><?php echo htmlspecialchars($student['class_name']); ?></td></tr>
                    <tr><td class="text-secondary">FYP Group:</td><td><?php echo !empty($student['group_name']) ? htmlspecialchars($student['group_code'] . ' — ' . $student['group_name']) : '<span class="text-muted">Not assigned to a group</span>'; ?></td></tr>
                    <tr><td class="text-secondary">Group Role:</td><td><?php echo !empty($student['is_group_leader']) ? '<span class="badge bg-warning text-dark"><i class="bi bi-star-fill me-1"></i> Leader</span>' : 'Member'; ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="gt-card shadow-sm">
            <div class="gt-card-header fw-bold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-code-slash me-1 text-primary"></i> Technical Skills &amp; Proficiencies</span>
                <?php if (!empty($canViewSkills)): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm py-1 px-3 d-inline-flex align-items-center gap-1 shadow-xs" data-bs-toggle="modal" data-bs-target="#recommendSkillModal">
                        <i class="bi bi-lightbulb-fill text-warning"></i>
                        <span>Recommend as Permanent Skill Option</span>
                    </button>
                <?php endif; ?>
            </div>
            <div class="p-4">
                <?php if (empty($canViewSkills)): ?>
                    <div class="alert alert-light border small text-muted mb-0">
                        <i class="bi bi-shield-lock me-1"></i> Technical skills viewing is restricted for Co-Supervisors on this class by the Primary Supervisor.
                    </div>
                <?php elseif (empty($student['skills'])): ?>
                    <p class="text-muted mb-0 small">No technical skills recorded for this student.</p>
                <?php else: ?>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($student['skills'] as $sk): ?>
                            <?php
                            $badgeClass = match ($sk['proficiency']) {
                                'advanced' => 'bg-success-subtle text-success border border-success-subtle',
                                'intermediate' => 'bg-primary-subtle text-primary border border-primary-subtle',
                                default => 'bg-secondary-subtle text-secondary'
                            };
                            ?>
                            <span class="badge <?php echo $badgeClass; ?> px-3 py-2 fs-6 d-inline-flex align-items-center gap-2">
                                <span><?php echo htmlspecialchars($sk['name']); ?></span>
                                <span class="badge bg-white text-dark"><?php echo htmlspecialchars(ucfirst($sk['proficiency'])); ?></span>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Recommend Skill to Admin -->
<div class="modal fade" id="recommendSkillModal" tabindex="-1" aria-labelledby="recommendSkillModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?php echo htmlspecialchars($baseUrl . '/supervisor/skills/recommend', ENT_QUOTES, 'UTF-8'); ?>" method="POST" class="modal-content border-0 shadow">
            <?php echo Csrf::field(); ?>
            <input type="hidden" name="student_id" value="<?php echo (int)$student['id']; ?>">
            <input type="hidden" name="redirect" value="/supervisor/students/<?php echo (int)$student['id']; ?>">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2" id="recommendSkillModalLabel">
                    <i class="bi bi-lightbulb-fill text-warning"></i>
                    <span>Recommend Skill as Permanent Option</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-secondary mb-3">
                    Recommend a technical skill observed during student supervision for permanent inclusion into the global FYP registration catalog. Admin approval is required.
                </p>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Skill Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" name="skill_name" placeholder="e.g. FastAPI, Tailwind, Swift, GraphQL, OpenCV" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Domain Category</label>
                    <select class="form-select form-select-sm" name="category">
                        <?php foreach (($categories ?? ['Programming Languages', 'Web & Full Stack', 'Mobile Development', 'AI, ML & Data Science', 'Database & Cloud', 'Other']) as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-dark">Supervisor Note / Justification <span class="text-muted fw-normal">(Optional)</span></label>
                    <textarea class="form-control form-control-sm" name="note" rows="3" placeholder="Explain why this skill is valuable for student FYP projects..."></textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light btn-sm border" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-3 fw-medium">
                    <i class="bi bi-send-check me-1"></i> Submit Recommendation
                </button>
            </div>
        </form>
    </div>
</div>





