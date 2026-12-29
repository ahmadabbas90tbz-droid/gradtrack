<?php
use App\Core\Config;
use App\Core\Csrf;

$baseUrl = rtrim(Config::get('app.url'), '/');
$hideNavbar = true;
$hideHeader = true;
$hideFooter = true;
$isFormOnly = true;
?>

<div class="row justify-content-center m-0">
    <div class="col-12 col-lg-9 col-xl-8">
        <?php if (empty($invitation) || empty($invitation['is_valid'])): ?>
            <!-- Invitation Barrier Screen -->
            <div class="gt-auth-card p-4 p-md-4 text-center shadow-sm my-2">
                <?php
                $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
                if ($websiteLogoUrl):
                ?>
                    <div class="mb-3">
                        <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" style="max-height: 55px; max-width: 260px; object-fit: contain;">
                    </div>
                <?php else: ?>
                    <div class="rounded-circle bg-primary-subtle text-primary d-inline-flex align-items-center justify-content-center mb-3" style="width: 72px; height: 72px;">
                        <i class="bi bi-link-45deg fs-1"></i>
                    </div>
                <?php endif; ?>
                <h3 class="fw-bold text-dark mb-2">Class Invitation Link Required</h3>
                <p class="text-secondary mb-4 mx-auto" style="max-width: 540px;">
                    Students must register using the shareable class invitation link provided by their FYP supervisor. When you register through that link, you will automatically be assigned to that supervisor's academic class.
                </p>
                <div class="d-flex flex-wrap justify-content-center gap-3">
                    <a href="<?php echo htmlspecialchars($baseUrl . '/login?role=student', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary px-4">
                        <i class="bi bi-mortarboard me-1"></i> Login as Student
                    </a>
                </div>
            </div>
        <?php else: ?>
            <!-- Valid Invitation Registration Form -->
            <div class="gt-auth-card p-3 p-md-4 my-2 shadow-sm">
                <div class="text-center mb-3">
                    <?php
                    $websiteLogoUrl = \App\Services\SettingsService::getWebsiteLogoUrl();
                    if ($websiteLogoUrl):
                    ?>
                        <div class="mb-2">
                            <img src="<?php echo htmlspecialchars($websiteLogoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Website Logo" style="max-height: 48px; max-width: 240px; object-fit: contain;">
                        </div>
                    <?php endif; ?>
                    <span class="badge badge-role-student text-uppercase px-3 py-1 mb-1">Student Class Registration</span>
                    <h3 class="fw-bold text-dark mb-1">Register for FYP Class</h3>
                    <p class="text-secondary small mb-0">Register through your supervisor's class invitation link to join the FYP class.</p>
                </div>

                <!-- Locked Class & Supervisor Card -->
                <div class="alert alert-primary d-flex align-items-center py-2 px-3 mb-3 shadow-sm" role="alert">
                    <i class="bi bi-mortarboard-fill fs-2 me-3 text-primary"></i>
                    <div>
                        <div class="fw-bold text-primary fs-5"><?php echo htmlspecialchars($invitation['class_name'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($invitation['class_code'], ENT_QUOTES, 'UTF-8'); ?>)</div>
                        <div class="small text-secondary mt-1">
                            <span class="me-3"><strong>Assigned Supervisor:</strong> <?php echo htmlspecialchars($invitation['supervisor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="me-3"><strong>Department:</strong> <?php echo htmlspecialchars($invitation['department_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span><strong>Cohort:</strong> <?php echo htmlspecialchars($invitation['cohort_label'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    </div>
                </div>

                <form action="<?php echo htmlspecialchars($baseUrl . '/register', ENT_QUOTES, 'UTF-8'); ?>" method="POST" id="studentRegisterForm">
                    <?php echo Csrf::field(); ?>
                    <input type="hidden" name="invitation_token" value="<?php echo htmlspecialchars($invitation['token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="department_id" value="<?php echo (int)$invitation['department_id']; ?>">
                    <input type="hidden" name="cohort_id" value="<?php echo (int)$invitation['cohort_id']; ?>">

                    <!-- SECTION 1: Personal & Academic Identity -->
                    <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">1. Student Details</h5>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="name" class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?php echo isset($errors['name']) ? 'is-invalid' : ''; ?>" id="name" name="name" value="<?php echo htmlspecialchars($old['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., Muhammad Ahmad" required>
                            <?php if (isset($errors['name'])): ?>
                                <div class="invalid-feedback"><?php echo htmlspecialchars($errors['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label for="username" class="form-label">Choose Username <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted fw-semibold">@</span>
                                <input type="text" class="form-control <?php echo isset($errors['username']) ? 'is-invalid' : ''; ?>" id="username" name="username" value="<?php echo htmlspecialchars($old['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., ahmad_cs" autocomplete="off" required>
                                <span class="input-group-text bg-white d-none" id="usernameSpinner">
                                    <span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span>
                                </span>
                            </div>
                            <div id="usernameStatusMessage" class="small mt-1 fw-semibold <?php echo isset($errors['username']) ? 'text-danger' : 'd-none'; ?>">
                                <?php echo isset($errors['username']) ? htmlspecialchars($errors['username'], ENT_QUOTES, 'UTF-8') : ''; ?>
                            </div>
                            <div id="usernameHelp" class="form-text small text-muted">4–20 characters. Starts with a letter. Only letters, numbers, and underscores (no spaces).</div>
                        </div>

                        <div class="col-md-6">
                            <label for="roll_no" class="form-label">University Roll Number / Student ID <span class="text-danger">*</span></label>
                            <input type="text" class="form-control <?php echo isset($errors['roll_no']) ? 'is-invalid' : ''; ?>" id="roll_no" name="roll_no" value="<?php echo htmlspecialchars($old['roll_no'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g., 2023-CS-042" required>
                            <?php if (isset($errors['roll_no'])): ?>
                                <div class="invalid-feedback"><?php echo htmlspecialchars($errors['roll_no'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">Enter your Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control <?php echo isset($errors['email']) ? 'is-invalid' : ''; ?>" id="email" name="email" value="<?php echo htmlspecialchars($old['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="example@gmail.com" required>
                            <div class="form-text">A single-use verification link will be sent to this email address.</div>
                            <?php if (isset($errors['email'])): ?>
                                <div class="invalid-feedback"><?php echo htmlspecialchars($errors['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label text-muted">Academic Department (Locked by Invitation)</label>
                            <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($invitation['department_name'] . ' (' . $invitation['department_code'] . ')', ENT_QUOTES, 'UTF-8'); ?>" readonly>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label text-muted">Academic Batch / Cohort (Locked by Invitation)</label>
                            <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($invitation['cohort_label'] . ' [' . $invitation['academic_year'] . ']', ENT_QUOTES, 'UTF-8'); ?>" readonly>
                        </div>
                    </div>

                    <!-- SECTION 2: Security & Credentials -->
                    <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">2. Account Password</h5>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control <?php echo isset($errors['password']) ? 'is-invalid' : ''; ?>" id="password" name="password" placeholder="At least 8 characters" required>
                                <button class="btn btn-outline-secondary toggle-password-btn" type="button" data-target="password" title="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <?php if (isset($errors['password'])): ?>
                                    <div class="invalid-feedback d-block"><?php echo htmlspecialchars($errors['password'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control <?php echo isset($errors['confirm_password']) ? 'is-invalid' : ''; ?>" id="confirm_password" name="confirm_password" placeholder="Repeat password" required>
                                <button class="btn btn-outline-secondary toggle-password-btn" type="button" data-target="confirm_password" title="Show password">
                                    <i class="bi bi-eye"></i>
                                </button>
                                <?php if (isset($errors['confirm_password'])): ?>
                                    <div class="invalid-feedback d-block"><?php echo htmlspecialchars($errors['confirm_password'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- SECTION 3: Technical Skills Self-Assessment -->
                    <h5 class="fw-bold text-dark border-bottom pb-2 mb-3">3. Technical Skills & Proficiencies</h5>
                    <p class="text-secondary small mb-3">Select the programming languages, frameworks, or tools you are proficient in to help supervisors understand your skills.</p>

                    <!-- Real-time Skill Search Filter -->
                    <div class="mb-3">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white text-secondary"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="registerSkillSearch" placeholder="Search technical skills (e.g. Python, React, Flutter, SQL, Docker)...">
                        </div>
                    </div>

                    <div class="row g-3 mb-4" id="skillsGridContainer">
                        <?php 
                        $oldSkills = $old['skills'] ?? [];
                        $oldSkillMap = [];
                        foreach ($oldSkills as $os) {
                            if (isset($os['skill_id'])) {
                                $oldSkillMap[$os['skill_id']] = $os['proficiency'] ?? 'beginner';
                            }
                        }
                        ?>
                        <?php foreach ($skills as $skill): ?>
                            <?php 
                            $isChecked = isset($oldSkillMap[$skill['id']]);
                            $prof = $oldSkillMap[$skill['id']] ?? 'beginner';
                            ?>
                            <div class="col-md-6 col-lg-4 skill-card-item" data-skill-name="<?php echo htmlspecialchars(strtolower($skill['name'] . ' ' . $skill['category']), ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="border rounded p-3 h-100 bg-light">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input skill-checkbox" type="checkbox" name="selected_skills[]" value="<?php echo (int)$skill['id']; ?>" id="skill_<?php echo (int)$skill['id']; ?>" <?php echo $isChecked ? 'checked' : ''; ?>>
                                        <label class="form-check-label fw-semibold text-dark" for="skill_<?php echo (int)$skill['id']; ?>">
                                            <?php echo htmlspecialchars($skill['name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <span class="badge bg-secondary-subtle text-secondary small ms-1"><?php echo htmlspecialchars($skill['category'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </label>
                                    </div>
                                    <div class="skill-level-select <?php echo $isChecked ? '' : 'd-none'; ?>" id="level_wrap_<?php echo (int)$skill['id']; ?>">
                                        <label class="form-label small text-muted mb-1">Proficiency Level:</label>
                                        <select class="form-select form-select-sm" name="proficiency_<?php echo (int)$skill['id']; ?>">
                                            <option value="beginner" <?php echo $prof === 'beginner' ? 'selected' : ''; ?>>Beginner</option>
                                            <option value="intermediate" <?php echo $prof === 'intermediate' ? 'selected' : ''; ?>>Intermediate</option>
                                            <option value="advanced" <?php echo $prof === 'advanced' ? 'selected' : ''; ?>>Advanced</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Custom Skill Request Section -->
                    <div class="card border border-primary-subtle bg-light-subtle rounded-3 p-3 mb-4 shadow-xs">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <h6 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                <i class="bi bi-patch-question-fill text-primary"></i>
                                <span>Cannot find your technical skill? Add Custom Skill</span>
                            </h6>
                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size: 0.72rem;">Pending Admin Approval</span>
                        </div>
                        <p class="text-secondary small mb-3">You can submit a custom technical skill. Once reviewed and approved by Administrators, it will be automatically added to your profile and the global catalog.</p>
                        <div class="row g-2">
                            <div class="col-md-5">
                                <label class="form-label small fw-semibold text-secondary mb-1">Skill Name</label>
                                <input type="text" class="form-control form-control-sm" name="custom_skill_name" placeholder="e.g. FastAPI, Tailwind, Swift, PyTorch">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-secondary mb-1">Domain Category</label>
                                <select class="form-select form-select-sm" name="custom_skill_category">
                                    <option value="Programming Languages">Programming Languages</option>
                                    <option value="Web & Full Stack">Web & Full Stack</option>
                                    <option value="Mobile Development">Mobile Development</option>
                                    <option value="AI, ML & Data Science">AI, ML & Data Science</option>
                                    <option value="Database & Cloud">Database & Cloud</option>
                                    <option value="Cyber Security & Networking">Cyber Security & Networking</option>
                                    <option value="UI/UX & Design">UI/UX & Design</option>
                                    <option value="DevOps & Tools">DevOps & Tools</option>
                                    <option value="Other" selected>Other</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold text-secondary mb-1">Your Proficiency</label>
                                <select class="form-select form-select-sm" name="custom_skill_proficiency">
                                    <option value="beginner">Beginner</option>
                                    <option value="intermediate" selected>Intermediate</option>
                                    <option value="advanced">Advanced</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="d-grid gap-2 pt-2 mb-3">
                        <button type="submit" class="btn btn-gt-primary btn-lg shadow-sm" id="submitBtn"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>Register & Join Class</button>
                    </div>

                    <div class="text-center pt-2 border-top">
                        <span class="text-secondary">Already have a registered account?</span>
                        <a href="<?php echo htmlspecialchars($baseUrl . '/login?role=student', ENT_QUOTES, 'UTF-8'); ?>" class="fw-semibold text-primary ms-1">Login as Student</a>
                    </div>
                </form>
            </div>

            <script>
            document.querySelectorAll('.skill-checkbox').forEach(function(cb) {
                cb.addEventListener('change', function() {
                    var wrap = document.getElementById('level_wrap_' + this.value);
                    if (wrap) {
                        if (this.checked) {
                            wrap.classList.remove('d-none');
                        } else {
                            wrap.classList.add('d-none');
                        }
                    }
                });
            });

            // Live Technical Skills Search Filter
            var skillSearchInput = document.getElementById('registerSkillSearch');
            if (skillSearchInput) {
                skillSearchInput.addEventListener('input', function() {
                    var query = (this.value || '').trim().toLowerCase();
                    document.querySelectorAll('.skill-card-item').forEach(function(el) {
                        var skillData = el.getAttribute('data-skill-name') || '';
                        el.style.display = (!query || skillData.indexOf(query) !== -1) ? '' : 'none';
                    });
                });
            }

            // Real-time AJAX username availability check
            var usernameDebounceTimer = null;
            var usernameInput = document.getElementById('username');
            var usernameStatus = document.getElementById('usernameStatusMessage');
            var usernameSpinner = document.getElementById('usernameSpinner');

            if (usernameInput) {
                usernameInput.addEventListener('input', function() {
                    clearTimeout(usernameDebounceTimer);
                    var val = this.value.trim();

                    if (val.length === 0) {
                        usernameStatus.className = 'small mt-1 fw-semibold d-none';
                        usernameStatus.textContent = '';
                        usernameInput.classList.remove('is-valid', 'is-invalid');
                        if (usernameSpinner) usernameSpinner.classList.add('d-none');
                        return;
                    }

                    if (usernameSpinner) usernameSpinner.classList.remove('d-none');
                    usernameStatus.className = 'small mt-1 fw-semibold text-muted';
                    usernameStatus.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Checking availability...';

                    usernameDebounceTimer = setTimeout(function() {
                        fetch('<?php echo $baseUrl; ?>/api/check-username?username=' + encodeURIComponent(val))
                            .then(function(res) { return res.json(); })
                            .then(function(data) {
                                if (usernameSpinner) usernameSpinner.classList.add('d-none');
                                if (data.available) {
                                    usernameInput.classList.remove('is-invalid');
                                    usernameInput.classList.add('is-valid');
                                    usernameStatus.className = 'small mt-1 fw-semibold text-success';
                                    usernameStatus.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> ' + data.message;
                                } else {
                                    usernameInput.classList.remove('is-valid');
                                    usernameInput.classList.add('is-invalid');
                                    usernameStatus.className = 'small mt-1 fw-semibold text-danger';
                                    usernameStatus.innerHTML = '<i class="bi bi-exclamation-circle-fill me-1"></i> ' + data.message;
                                }
                            })
                            .catch(function() {
                                if (usernameSpinner) usernameSpinner.classList.add('d-none');
                            });
                    }, 350);
                });
            }
            </script>
        <?php endif; ?>
    </div>
</div>
