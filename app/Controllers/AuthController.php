<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuthService;
use App\Services\PasswordRecoveryService;
use App\Services\SupervisorManagementService;

class AuthController
{
    /**
     * Show registration page.
     */
    public function showRegister(Request $req): void
    {
        if (Auth::check()) {
            Response::redirect('/dashboard');
        }

        $invitationToken = trim($req->query('invitation', ''));
        $invitation = null;
        if (!empty($invitationToken)) {
            $invitation = \App\Services\InvitationService::getInvitationByToken($invitationToken);
        }

        $departments = \App\Services\DepartmentService::getActive();
        $cohorts = Database::fetchAll("SELECT `id`, `department_id`, `label`, `academic_year` FROM `cohorts` WHERE `is_active` = 1 ORDER BY `label` ASC");
        $skills = Database::fetchAll("SELECT `id`, `name`, `category` FROM `skills` WHERE `is_active` = 1 ORDER BY `category` ASC, `name` ASC");

        View::render('auth/register', [
            'departments' => $departments,
            'cohorts' => $cohorts,
            'skills' => $skills,
            'invitation' => $invitation,
            'old' => Session::get('_old_input', []),
            'errors' => Session::get('_form_errors', []),
        ]);

        Session::remove('_old_input');
        Session::remove('_form_errors');
    }

    /**
     * Process student registration form.
     */
    public function register(Request $req): void
    {
        $input = $req->input();

        // Format skills array from POST: selected_skills can be array or scalar
        $skillsPayload = [];
        $selectedSkills = $input['selected_skills'] ?? [];
        if (!is_array($selectedSkills)) {
            $selectedSkills = !empty($selectedSkills) ? [$selectedSkills] : [];
        }

        foreach ($selectedSkills as $skillId) {
            $profKey = 'proficiency_' . $skillId;
            $proficiency = $input[$profKey] ?? 'beginner';
            $skillsPayload[] = [
                'skill_id' => (int)$skillId,
                'proficiency' => $proficiency
            ];
        }

        $registrationData = [
            'name' => $input['name'] ?? '',
            'username' => $input['username'] ?? '',
            'roll_no' => $input['roll_no'] ?? '',
            'email' => $input['email'] ?? '',
            'department_id' => $input['department_id'] ?? 0,
            'cohort_id' => $input['cohort_id'] ?? 0,
            'password' => $input['password'] ?? '',
            'confirm_password' => $input['confirm_password'] ?? '',
            'skills' => $skillsPayload,
        ];

        $invitationToken = trim($input['invitation_token'] ?? '');

        if (empty($invitationToken)) {
            Session::flash('error', 'Students must register using the class invitation link shared by their FYP supervisor.');
            Response::redirect('/register');
        }

        $result = \App\Services\EnrollmentService::registerStudentWithInvitation($invitationToken, $registrationData);

        if (!$result['success']) {
            $formErrors = $result['errors'] ?? ['general' => $result['message'] ?? 'Registration failed.'];
            Session::set('_form_errors', $formErrors);
            // Preserve safe inputs (exclude passwords)
            unset($registrationData['password'], $registrationData['confirm_password']);
            Session::set('_old_input', $registrationData);
            $errorMessage = $formErrors['general'] ?? 'Please resolve the highlighted errors below.';
            Session::flash('error', $errorMessage);
            $redirectUrl = !empty($invitationToken) ? '/register?invitation=' . urlencode($invitationToken) : '/register';
            Response::redirect($redirectUrl);
        }

        // Process custom skill request submitted during registration if provided
        if (!empty($input['custom_skill_name']) && !empty($result['user_id'])) {
            $customSkillName = trim((string)$input['custom_skill_name']);
            $customSkillCat = trim((string)($input['custom_skill_category'] ?? 'Other'));
            $customSkillProf = trim((string)($input['custom_skill_proficiency'] ?? 'intermediate'));
            if (!empty($customSkillName)) {
                try {
                    \App\Services\SkillService::submitCustomSkillRequest(
                        (int)$result['user_id'],
                        $customSkillName,
                        $customSkillCat,
                        $customSkillProf
                    );
                } catch (\Throwable $e) {}
            }
        }

        Session::flash('success', 'Registration submitted successfully! Please check your email to verify your address.');
        Response::redirect('/register-success?email=' . urlencode($result['email']));
    }

    /**
     * Show dedicated supervisor registration page.
     */
    public function showRegisterSupervisor(Request $req): void
    {
        if (Auth::check()) {
            Response::redirect('/dashboard');
        }

        $invitationToken = trim((string)$req->query('invitation_token', (string)$req->query('invitation', (string)$req->query('token', ''))));
        $invitation = null;
        $invitationError = null;

        if (!empty($invitationToken)) {
            $invitation = \App\Services\InvitationService::getInvitationByToken($invitationToken);
            if (!$invitation || empty($invitation['is_valid']) || ($invitation['invitation_type'] ?? '') !== 'supervisor') {
                $invitationError = $invitation['invalid_reason'] ?? 'Invalid or expired co-supervisor invitation link.';
                Session::flash('error', $invitationError);
                $invitation = null;
            }
        }

        $departments = \App\Services\DepartmentService::getActive();

        View::render('auth/register_supervisor', [
            'departments' => $departments,
            'invitation' => $invitation,
            'invitationToken' => $invitationToken,
            'invitationError' => $invitationError,
            'old' => Session::get('_old_input', []),
            'errors' => Session::get('_form_errors', []),
        ]);

        Session::remove('_old_input');
        Session::remove('_form_errors');
    }

    /**
     * Process supervisor registration form.
     */
    public function registerSupervisor(Request $req): void
    {
        $input = $req->input();
        $invitationToken = trim((string)($input['invitation_token'] ?? $input['token'] ?? $req->query('invitation_token', (string)$req->query('token', ''))));

        $registrationData = [
            'name' => $input['name'] ?? '',
            'staff_code' => $input['staff_code'] ?? '',
            'email' => $input['email'] ?? '',
            'department_id' => $input['department_id'] ?? 0,
            'password' => $input['password'] ?? '',
            'confirm_password' => $input['confirm_password'] ?? '',
            'invitation_token' => $invitationToken,
        ];

        $result = AuthService::registerSupervisor($registrationData);

        if (!$result['success']) {
            Session::set('_form_errors', $result['errors']);
            unset($registrationData['password'], $registrationData['confirm_password']);
            Session::set('_old_input', $registrationData);
            $errorMessage = $result['errors']['general'] ?? 'Please resolve the highlighted errors below.';
            Session::flash('error', $errorMessage);
            $redirectUrl = !empty($invitationToken) ? '/register/supervisor?invitation_token=' . urlencode($invitationToken) : '/register/supervisor';
            Response::redirect($redirectUrl);
        }

        Session::flash('success', 'Supervisor registration submitted successfully! Please check your email to verify your address.');
        Response::redirect('/register-success?email=' . urlencode($result['email']) . '&role=supervisor');
    }

    /**
     * Registration success screen.
     */
    public function showRegisterSuccess(Request $req): void
    {
        $email = $req->query('email', '');
        $role = $req->query('role', 'student');
        View::render('auth/register_success', ['email' => $email, 'role' => $role]);
    }

    /**
     * Verify email via token.
     */
    public function showVerifyEmail(Request $req): void
    {
        $token = $req->query('token', '');
        $result = AuthService::verifyEmailToken($token);

        View::render('auth/verify_email', [
            'success' => $result['success'],
            'message' => $result['message'],
        ]);
    }

    /**
     * Show resend email verification view.
     */
    public function showResendVerification(Request $req): void
    {
        View::render('auth/resend_verification', [
            'email' => $req->query('email', '')
        ]);
    }

    /**
     * Process resend verification request.
     */
    public function resendVerification(Request $req): void
    {
        $email = $req->input('email', '');
        if (empty($email)) {
            Session::flash('error', 'Please provide a valid registered email address.');
            Response::redirect('/resend-verification');
        }

        $result = AuthService::resendVerificationEmail($email);
        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/resend-verification?email=' . urlencode($email));
    }

    /**
     * Show login form.
     */
    public function showLogin(Request $req): void
    {
        if (Auth::check()) {
            Response::redirect('/dashboard');
        }

        View::render('auth/login', [
            'old_email' => Session::get('_old_email', ''),
        ]);
        Session::remove('_old_email');
    }

    /**
     * Process common login submission for Admin, Supervisor, and Student.
     */
    public function login(Request $req): void
    {
        $loginInput = trim((string)$req->input('login', (string)$req->input('email', '')));
        $password = (string)$req->input('password', '');
        $remember = !empty($req->input('remember'));
        $ip = $req->ip();

        if (empty($loginInput) || empty($password)) {
            Session::set('_old_email', $loginInput);
            Session::flash('error', 'Email/Username and password are both required.');
            Response::redirect('/login');
        }

        $result = AuthService::login($loginInput, $password, $ip, $remember);

        if (!$result['success']) {
            Session::set('_old_email', $loginInput);

            if ($result['status'] === 'pending_email_verification') {
                Response::redirect('/account-status?status=pending_email_verification&email=' . urlencode($loginInput));
            } elseif ($result['status'] === 'pending_admin_approval') {
                Response::redirect('/account-status?status=pending_admin_approval&name=' . urlencode($result['user']['name']));
            } elseif ($result['status'] === 'rejected') {
                $reason = $result['reason'] ?? 'Registration rejected by administrator.';
                Response::redirect('/account-status?status=rejected&reason=' . urlencode($reason));
            } elseif ($result['status'] === 'suspended') {
                Response::redirect('/account-status?status=suspended');
            } elseif ($result['status'] === 'offboarded') {
                Response::redirect('/account-status?status=offboarded');
            } else {
                Session::flash('error', $result['message']);
                Response::redirect('/login');
            }
        }

        // Active user successfully logged in
        Session::flash('success', "Welcome back, {$result['user']['name']}!");

        // Redirect based on actual authorized role
        if ($result['user']['role'] === 'admin') {
            Response::redirect('/admin/dashboard');
        } elseif ($result['user']['role'] === 'supervisor') {
            Response::redirect('/supervisor/dashboard');
        } else {
            Response::redirect('/student/dashboard');
        }
    }

    /**
     * Display informative status page for pending, rejected, or suspended students.
     */
    public function showAccountStatus(Request $req): void
    {
        $status = $req->query('status', 'pending_admin_approval');
        $email = $req->query('email', '');
        $name = $req->query('name', '');
        $reason = $req->query('reason', '');

        View::render('auth/status', [
            'status' => $status,
            'email' => $email,
            'name' => $name,
            'reason' => $reason
        ]);
    }

    /**
     * User logout.
     */
    public function logout(Request $req): void
    {
        Auth::logout();
        Session::flash('success', 'You have been successfully logged out.');
        Response::redirect('/login');
    }

    /**
     * Show dedicated account recovery options page.
     * Route: GET /forgot-password
     */
    public function showForgotPassword(Request $req): void
    {
        View::render('auth/forgot_password', [
            'title' => 'Recover Your GradTrack Account'
        ]);
    }

    /**
     * Step 1: Show OTP Request Form.
     * Route: GET /forgot-password/otp
     */
    public function showOtpRequest(Request $req): void
    {
        View::render('auth/otp_request', [
            'title' => 'Reset Password via Email OTP',
            'oldEmail' => Session::get('otp_recovery_email', '')
        ]);
    }

    /**
     * Step 1: Process OTP generation and email dispatch.
     * Route: POST /forgot-password/otp
     */
    public function sendOtp(Request $req): void
    {
        $email = (string)$req->input('email', '');
        $ip = $req->ip();

        $result = PasswordRecoveryService::requestOtp($email, $ip);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Response::redirect('/forgot-password/otp');
        }

        Session::set('otp_recovery_email', $result['email']);
        Session::flash('success', $result['message']);
        Response::redirect('/forgot-password/otp/verify');
    }

    /**
     * Step 2: Show OTP Verification Form.
     * Route: GET /forgot-password/otp/verify
     */
    public function showOtpVerify(Request $req): void
    {
        $email = Session::get('otp_recovery_email', (string)$req->query('email', ''));
        if (empty($email)) {
            Session::flash('error', 'Please enter your registered email address first.');
            Response::redirect('/forgot-password/otp');
        }

        View::render('auth/otp_verify', [
            'title' => 'Verify Security Code',
            'email' => $email
        ]);
    }

    /**
     * Step 2: Verify submitted 6-digit OTP.
     * Route: POST /forgot-password/otp/verify
     */
    public function verifyOtp(Request $req): void
    {
        $email = (string)Session::get('otp_recovery_email', (string)$req->input('email', ''));
        $otp = (string)$req->input('otp', '');
        $ip = $req->ip();

        $result = PasswordRecoveryService::verifyOtp($email, $otp, $ip);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Response::redirect('/forgot-password/otp/verify');
        }

        // Store single-use verified session token
        Session::set('otp_verified_token', $result['verified_token']);
        Session::set('otp_verified_user_id', $result['user_id']);
        Session::flash('success', 'Verification code confirmed! Please create a new, strong password.');
        Response::redirect('/forgot-password/otp/reset');
    }

    /**
     * Step 2: Resend 6-digit OTP code.
     * Route: POST /forgot-password/otp/resend
     */
    public function resendOtp(Request $req): void
    {
        $email = (string)Session::get('otp_recovery_email', (string)$req->input('email', ''));
        $ip = $req->ip();

        if (empty($email)) {
            Session::flash('error', 'Recovery session expired. Please restart the process.');
            Response::redirect('/forgot-password/otp');
        }

        $result = PasswordRecoveryService::requestOtp($email, $ip);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/forgot-password/otp/verify');
    }

    /**
     * Step 3: Show Create New Password Form.
     * Route: GET /forgot-password/otp/reset
     */
    public function showOtpResetPassword(Request $req): void
    {
        $verifiedToken = Session::get('otp_verified_token', '');
        if (empty($verifiedToken)) {
            Session::flash('error', 'Please complete identity verification first.');
            Response::redirect('/forgot-password/otp');
        }

        View::render('auth/otp_new_password', [
            'title' => 'Create New Password',
            'verifiedToken' => $verifiedToken
        ]);
    }

    /**
     * Step 3: Process New Password Submission after OTP Verification.
     * Route: POST /forgot-password/otp/reset
     */
    public function processOtpResetPassword(Request $req): void
    {
        $verifiedToken = (string)Session::get('otp_verified_token', (string)$req->input('verified_token', ''));
        $newPassword = (string)$req->input('password', '');
        $confirmPassword = (string)$req->input('confirm_password', '');
        $ip = $req->ip();

        $result = PasswordRecoveryService::resetPasswordWithVerifiedOtp(
            $verifiedToken,
            $newPassword,
            $confirmPassword,
            $ip
        );

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Response::redirect('/forgot-password/otp/reset');
        }

        // Clean up recovery session
        Session::remove('otp_verified_token');
        Session::remove('otp_verified_user_id');
        Session::remove('otp_recovery_email');

        // If initiated while signed in, clear the rotated session cleanly before redirecting to /login
        if (Auth::check()) {
            Auth::logout();
        }

        Session::flash('success', $result['message']);
        Response::redirect('/login');
    }

    /**
     * Show Request Admin Assistance Form.
     * Route: GET /forgot-password/admin-assistance
     */
    public function showAdminAssistance(Request $req): void
    {
        View::render('auth/admin_assistance', [
            'title' => 'Request Admin Assistance'
        ]);
    }

    /**
     * Process Request Admin Assistance Submission.
     * Route: POST /forgot-password/admin-assistance
     */
    public function submitAdminAssistance(Request $req): void
    {
        $email = (string)$req->input('email', '');
        $reason = (string)$req->input('reason', '');
        $ip = $req->ip();

        $result = PasswordRecoveryService::submitAdminAssistance($email, $reason, $ip);

        if ($result['success']) {
            Session::flash('success', $result['message']);
            if (Auth::check()) {
                $role = Auth::role();
                $target = ($role === 'supervisor') ? '/supervisor/profile' : (($role === 'student') ? '/student/profile' : '/dashboard');
                Response::redirect($target);
            }
            Response::redirect('/login');
        } else {
            Session::flash('error', $result['message']);
            Response::redirect('/forgot-password/admin-assistance');
        }
    }

    /**
     * Show Change Password Form for Authenticated Users (Admin, Supervisor, Student).
     * Route: GET /change-password
     */
    public function showChangePassword(Request $req): void
    {
        $user = Auth::user();
        if (!$user) {
            Response::redirect('/login');
        }

        View::render('auth/change_password', [
            'title' => 'Change Account Password',
            'user' => $user
        ]);
    }

    /**
     * Process Change Password Submission for Authenticated Users.
     * Route: POST /change-password
     */
    public function changePassword(Request $req): void
    {
        $userId = Auth::id();
        if (!$userId) {
            Response::redirect('/login');
        }

        $currentPassword = (string)$req->input('current_password', '');
        $newPassword = (string)$req->input('new_password', '');
        $confirmPassword = (string)$req->input('confirm_new_password', $req->input('confirm_password', ''));
        $ip = $req->ip();

        $result = PasswordRecoveryService::changePassword(
            $userId,
            $currentPassword,
            $newPassword,
            $confirmPassword,
            $ip
        );

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/change-password');
    }

    /**
     * Show single-use token reset password form (e.g. from Admin approved reset link).
     * Route: GET /reset-password
     */
    public function showResetPassword(Request $req): void
    {
        $token = (string)$req->query('token', '');
        if (empty($token)) {
            Session::flash('error', 'Invalid or missing password reset link.');
            Response::redirect('/forgot-password');
        }

        View::render('auth/reset_password', ['token' => $token, 'title' => 'Create New Password']);
    }

    /**
     * Process single-use token reset password (e.g. from Admin approved link).
     * Route: POST /reset-password
     */
    public function resetPassword(Request $req): void
    {
        $token = (string)$req->input('token', '');
        $newPassword = (string)$req->input('password', '');
        $confirmPassword = (string)$req->input('confirm_password', '');

        $result = AuthService::resetPassword($token, $newPassword, $confirmPassword);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Response::redirect('/reset-password?token=' . urlencode($token));
        }

        if (Auth::check()) {
            Auth::logout();
        }

        Session::flash('success', $result['message']);
        Response::redirect('/login');
    }

    /**
     * Show Class Invitation Landing Page (/join/{token}).
     * Supports both Student Class Enrollment and Supervisor Co-Supervisor Onboarding.
     */
    public function showJoinClass(Request $req, string $token): void
    {
        $invitation = \App\Services\InvitationService::getInvitationByToken($token);

        $existingEnrollment = null;
        $isAlreadySupervisor = false;

        if ($invitation) {
            $classId = (int)$invitation['class_id'];
            if (Auth::check()) {
                if (Auth::role() === 'student') {
                    $existingEnrollment = Database::fetchOne(
                        "SELECT * FROM `class_enrollments` WHERE `class_id` = ? AND `student_id` = ?",
                        [$classId, Auth::id()]
                    );
                } elseif (Auth::role() === 'supervisor') {
                    $isAlreadySupervisor = \App\Services\ClassService::isSupervisorOfClass($classId, Auth::id());
                }
            }
        }

        View::render('invitation/join', [
            'invitation' => $invitation,
            'token' => $token,
            'existingEnrollment' => $existingEnrollment,
            'isAlreadySupervisor' => $isAlreadySupervisor,
            'currentUser' => Auth::user(),
        ]);
    }

    /**
     * Process Class Invitation Action (/join/{token}).
     * If student invitation: submits enrollment request.
     * If supervisor invitation: links supervisor as co-supervisor.
     */
    public function processJoinClass(Request $req, string $token): void
    {
        $invitation = \App\Services\InvitationService::getInvitationByToken($token);
        if (!$invitation || empty($invitation['is_valid'])) {
            Session::flash('error', $invitation['invalid_reason'] ?? 'This invitation link is invalid or expired.');
            Response::redirect('/join/' . $token);
        }

        if (!Session::verifyCsrfToken($req->input('_csrf_token'))) {
            Session::flash('error', 'Invalid security token.');
            Response::redirect('/join/' . $token);
        }

        $invitationType = $invitation['invitation_type'] ?? 'student';

        // 1. Co-Supervisor Join Flow
        if ($invitationType === 'supervisor') {
            if (!Auth::check() || Auth::role() !== 'supervisor' || (Auth::user()['status'] ?? '') !== 'active') {
                Session::flash('error', 'Please log in with an approved supervisor account to accept this co-supervisor invitation.');
                Response::redirect('/login?role=supervisor&redirect=' . urlencode('/join/' . $token));
            }

            $supervisorId = Auth::id();
            $result = \App\Services\ClassService::addCoSupervisor(
                (int)$invitation['class_id'],
                $supervisorId,
                (int)$invitation['created_by'],
                true
            );

            if ($result['success']) {
                Session::flash('success', $result['message']);
                Response::redirect('/supervisor/classes/' . (int)$invitation['class_id']);
            } else {
                Session::flash('error', $result['message']);
                Response::redirect('/join/' . $token);
            }
            return;
        }

        // 2. Student Enrollment Flow
        if (!Auth::check() || Auth::role() !== 'student') {
            Session::flash('error', 'Please log in with an approved student account to submit an enrollment request.');
            Response::redirect('/login?role=student&redirect=' . urlencode('/join/' . $token));
        }

        $studentId = Auth::id();
        $requestNote = trim($req->input('request_note', ''));

        $result = \App\Services\EnrollmentService::requestEnrollmentByInvitation($token, $studentId, $requestNote);

        if ($result['success']) {
            Session::flash('success', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        Response::redirect('/join/' . $token);
    }

    /**
     * Real-time AJAX endpoint to check username availability.
     */
    public function checkUsernameApi(Request $req): void
    {
        $username = trim($req->query('username', ''));
        if (empty($username)) {
            Response::json(['available' => false, 'message' => 'Please enter a username.']);
            return;
        }

        $error = AuthService::validateUsername($username);
        if ($error !== null) {
            Response::json(['available' => false, 'message' => $error]);
            return;
        }

        if (!AuthService::isUsernameAvailable($username)) {
            Response::json(['available' => false, 'message' => 'This username is already taken. Please choose another username.']);
            return;
        }

        Response::json(['available' => true, 'message' => 'Username is available.']);
    }

    /**
     * Show account onboarding and password setup screen.
     * Route: GET /setup-account
     */
    public function showSetupAccount(Request $req): void
    {
        $token = trim((string)$req->query('token', ''));
        if (empty($token)) {
            Session::flash('error', 'Missing or invalid account setup token.');
            Response::redirect('/login');
        }

        $info = SupervisorManagementService::getAccountSetupInfo($token);
        if (!$info) {
            Session::flash('error', 'This account setup link is invalid, expired, or has already been used.');
            Response::redirect('/login');
        }

        View::render('auth/setup_account', [
            'token' => $token,
            'info' => $info,
            'title' => 'Complete Your Account Setup',
        ]);
    }

    /**
     * Process account onboarding and password creation.
     * Route: POST /setup-account
     */
    public function processSetupAccount(Request $req): void
    {
        $token = trim((string)$req->input('token', ''));
        $password = (string)$req->input('password', '');
        $confirmPassword = (string)$req->input('confirm_password', '');
        $name = trim((string)$req->input('name', ''));

        $result = SupervisorManagementService::setupAccountPassword($token, $password, $confirmPassword, $name);

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            Response::redirect('/setup-account?token=' . urlencode($token));
        }

        Session::flash('success', $result['message']);
        Response::redirect('/login');
    }
}
