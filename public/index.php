<?php

declare(strict_types=1);

// Define base paths
define('GRADTRACK_START', microtime(true));
define('GRADTRACK_ROOT', dirname(__DIR__));

// PSR-4 Autoloader for App\ namespace and PHPMailer
spl_autoload_register(function (string $class) {
    if (str_starts_with($class, 'PHPMailer\\PHPMailer\\')) {
        $file = GRADTRACK_ROOT . '/app/Vendor/PHPMailer/' . substr($class, 20) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
        return;
    }

    $prefix = 'App\\';
    $baseDir = GRADTRACK_ROOT . '/app/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

require_once GRADTRACK_ROOT . '/app/Core/helpers.php';

use App\Controllers\AdminController;
use App\Controllers\AnalyticsController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\BroadcastController;
use App\Controllers\ChatController;
use App\Controllers\ClassController;
use App\Controllers\DashboardController;
use App\Controllers\GroupController;
use App\Controllers\GroupTaskController;
use App\Controllers\MeetingController;
use App\Controllers\NotificationController;
use App\Controllers\PlanningController;
use App\Controllers\ProposalController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;
use App\Controllers\SkillController;
use App\Controllers\SupervisorStudentController;
use App\Controllers\TaskController;
use App\Controllers\ThesisController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;

// Load environment configuration
$envCandidates = [
    GRADTRACK_ROOT . '/.env',
    GRADTRACK_ROOT . '/.env.production',
    GRADTRACK_ROOT . '/public/.env',
    __DIR__ . '/.env',
    __DIR__ . '/.env.production',
    dirname(__DIR__, 2) . '/.env',
];
foreach ($envCandidates as $envPath) {
    if (file_exists($envPath)) {
        Config::loadEnv($envPath);
        break;
    }
}

// Configure runtime error reporting
$debug = (bool)Config::get('app.debug', true);
if ($debug) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(0);
}

// Global Exception Handler
set_exception_handler(function (\Throwable $e) use ($debug) {
    Logger::exception($e, [
        'uri' => $_SERVER['REQUEST_URI'] ?? '',
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    ]);

    if ($debug) {
        $details = $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString();
        Response::error('Application Exception: ' . $e->getMessage(), 500, $details);
    } else {
        Response::error('An unexpected server error occurred. Please contact the university administrator.', 500);
    }
});

// Global Error Handler
set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) use ($debug) {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    Logger::error("PHP Notice/Warning: [{$errno}] {$errstr} in {$errfile}:{$errline}");
    if ($errno === E_USER_ERROR || $errno === E_RECOVERABLE_ERROR) {
        throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
    }
    return true;
});

// Set application timezone
date_default_timezone_set(Config::get('app.timezone', 'Asia/Karachi'));

// HTTP Security Headers
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

// Restrict unsupported HTTP methods
$allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];
$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($requestMethod, $allowedMethods, true)) {
    Response::error('405 Method Not Allowed', 405);
}

// Initialize secure session
Session::start();

// Initialize request and router
$request = new Request();
$router = new Router();

// ==============================================================================
// 1. Public & Guest Routes
// ==============================================================================

// Welcome / Landing
$router->get('/', function (Request $req) {
    if (Auth::check()) {
        Response::redirect('/dashboard');
    }
    Response::redirect('/login');
});

// JSON Health API Endpoint
$router->get('/api/health', function (Request $req) {
    try {
        $pdo = Database::getConnection();
        $dbName = Config::get('database.database');
        $tableCount = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$dbName}' AND table_type = 'BASE TABLE'")->fetchColumn();

        // Check key migration tables directly
        $checkTable = function (string $tableName) use ($pdo): bool {
            try {
                $pdo->query("SELECT 1 FROM `{$tableName}` LIMIT 0");
                return true;
            } catch (\Throwable $e) {
                return false;
            }
        };

        $hasCds = $checkTable('chat_delivery_states');
        $hasCmr = $checkTable('chat_message_receipts');
        $hasCsrh = $checkTable('co_supervisor_removal_history');

        // Check key migration columns
        $hasRevBy = false;
        try {
            $colStmt = $pdo->query("SHOW COLUMNS FROM `class_supervisors` LIKE 'revoked_by'");
            $hasRevBy = (bool)$colStmt->fetch();
        } catch (\Throwable $e) {}

        $allMigrationsOk = ($hasCds && $hasCmr && $hasCsrh && $hasRevBy);

        Response::json([
            'status' => $allMigrationsOk ? 'healthy' : 'pending_migrations',
            'app' => Config::get('app.name'),
            'environment' => Config::get('app.env'),
            'server_time' => date('Y-m-d H:i:s T'),
            'database' => [
                'connected' => true,
                'name' => $dbName,
                'total_tables' => $tableCount,
                'all_migrations_up_to_date' => $allMigrationsOk,
                'checks' => [
                    'chat_delivery_states (Migration 022)' => $hasCds,
                    'chat_message_receipts (Migration 022)' => $hasCmr,
                    'co_supervisor_removal_history (Migration 021)' => $hasCsrh,
                    'class_supervisors.revoked_by (Migration 021)' => $hasRevBy,
                ]
            ],
            'auth' => [
                'authenticated' => Auth::check(),
                'role' => Auth::role(),
            ]
        ]);
    } catch (\Throwable $e) {
        Response::json([
            'status' => 'unhealthy',
            'error' => $e->getMessage(),
        ], 500);
    }
});

// Web Deployment Verification Route
$verifierHandler = function (Request $req) {
    $verifierPath = __DIR__ . '/verify_deployment.php';
    if (file_exists($verifierPath)) {
        require $verifierPath;
    } else {
        Response::html('<h3>Verifier script not found in public folder. Please upload public/verify_deployment.php</h3>', 404);
    }
};
$router->get('/verify_deployment.php', $verifierHandler);
$router->get('/verify-deployment', $verifierHandler);
$router->post('/verify_deployment.php', $verifierHandler);
$router->post('/verify-deployment', $verifierHandler);

// Real-time username check API endpoint
$router->get('/api/check-username', [AuthController::class, 'checkUsernameApi']);

// Registration (Student & Supervisor)
$router->get('/register', [AuthController::class, 'showRegister'], ['guest']);
$router->get('/register/student', [AuthController::class, 'showRegister'], ['guest']);
$router->post('/register', [AuthController::class, 'register'], ['guest', 'csrf']);
$router->post('/register/student', [AuthController::class, 'register'], ['guest', 'csrf']);
$router->get('/register/supervisor', [AuthController::class, 'showRegisterSupervisor'], ['guest']);
$router->post('/register/supervisor', [AuthController::class, 'registerSupervisor'], ['guest', 'csrf']);
$router->get('/register-success', [AuthController::class, 'showRegisterSuccess']);

// Email Verification
$router->get('/verify-email', [AuthController::class, 'showVerifyEmail']);
$router->get('/resend-verification', [AuthController::class, 'showResendVerification']);
$router->post('/resend-verification', [AuthController::class, 'resendVerification'], ['csrf']);

// Authentication (Login & Logout)
$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest', 'csrf']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth', 'csrf']);

// Account Status Notification Screens
$router->get('/account-status', [AuthController::class, 'showAccountStatus']);

// Class Invitation Landing & Student Enrollment
$router->get('/join/{token}', [AuthController::class, 'showJoinClass']);
$router->post('/join/{token}', [AuthController::class, 'processJoinClass'], ['auth', 'csrf']);

// Password Recovery (Phase 2 Upgrade: Dual Recovery Options - OTP & Admin Assistance; safely accessible to guests and authenticated users)
$router->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
$router->post('/forgot-password', [AuthController::class, 'sendResetLink'], ['csrf']);

// Option 1: Email OTP Password Reset
$router->get('/forgot-password/otp', [AuthController::class, 'showOtpRequest']);
$router->post('/forgot-password/otp', [AuthController::class, 'sendOtp'], ['csrf']);
$router->get('/forgot-password/otp/verify', [AuthController::class, 'showOtpVerify']);
$router->post('/forgot-password/otp/verify', [AuthController::class, 'verifyOtp'], ['csrf']);
$router->post('/forgot-password/otp/resend', [AuthController::class, 'resendOtp'], ['csrf']);
$router->get('/forgot-password/otp/reset', [AuthController::class, 'showOtpResetPassword']);
$router->post('/forgot-password/otp/reset', [AuthController::class, 'processOtpResetPassword'], ['csrf']);

// Option 2: Request Admin Assistance
$router->get('/forgot-password/admin-assistance', [AuthController::class, 'showAdminAssistance']);
$router->post('/forgot-password/admin-assistance', [AuthController::class, 'submitAdminAssistance'], ['csrf']);

// Admin-Generated Single-Use Reset Token Workflow
$router->get('/reset-password', [AuthController::class, 'showResetPassword']);
$router->post('/reset-password', [AuthController::class, 'resetPassword'], ['csrf']);

// Phase 3: Secure Account Onboarding & Setup Workflow
$router->get('/setup-account', [AuthController::class, 'showSetupAccount'], ['guest']);
$router->post('/setup-account', [AuthController::class, 'processSetupAccount'], ['guest', 'csrf']);

// Authenticated User Change Password (Admin, Supervisor, Student)
$router->get('/change-password', [AuthController::class, 'showChangePassword'], ['auth']);
$router->post('/change-password', [AuthController::class, 'changePassword'], ['auth', 'csrf']);

// ==============================================================================
// 2. Role-Based Dashboards & Supervisor Class / Group Operations
// ==============================================================================

$router->get('/dashboard', [DashboardController::class, 'index'], ['auth']);
$router->get('/student/dashboard', [DashboardController::class, 'studentDashboard'], ['auth', 'student']);
$router->get('/student/proposal', [DashboardController::class, 'studentProposal'], ['auth', 'student']);
$router->get('/student/group', [DashboardController::class, 'studentGroup'], ['auth', 'student']);
$router->get('/student/project', [DashboardController::class, 'studentProject'], ['auth', 'student']);
$router->get('/student/more', [DashboardController::class, 'studentProject'], ['auth', 'student']);
$router->get('/student/submissions', [DashboardController::class, 'studentSubmissions'], ['auth', 'student']);
$router->get('/student/profile', [DashboardController::class, 'studentProfile'], ['auth', 'student']);
$router->get('/student/messages', [ChatController::class, 'studentMessagesIndex'], ['auth', 'student']);
$router->get('/supervisor/dashboard', [DashboardController::class, 'supervisorDashboard'], ['auth', 'supervisor']);
$router->get('/supervisor/academics', [DashboardController::class, 'supervisorAcademics'], ['auth', 'supervisor']);
$router->get('/supervisor/projects', [DashboardController::class, 'supervisorProjects'], ['auth', 'supervisor']);
$router->get('/supervisor/communication', [DashboardController::class, 'supervisorCommunication'], ['auth', 'supervisor']);
$router->get('/supervisor/co-supervisors', [DashboardController::class, 'supervisorCoSupervisors'], ['auth', 'supervisor']);
$router->get('/supervisor/profile', [DashboardController::class, 'supervisorProfile'], ['auth', 'supervisor']);

// Supervisor Academic Class Management
$router->get('/supervisor/classes', [ClassController::class, 'index'], ['auth', 'supervisor']);
$router->get('/supervisor/classes/create', [ClassController::class, 'create'], ['auth', 'supervisor']);
$router->post('/supervisor/classes', [ClassController::class, 'store'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/classes/{id}', [ClassController::class, 'show'], ['auth', 'supervisor']);
$router->get('/supervisor/classes/{id}/edit', [ClassController::class, 'edit'], ['auth', 'supervisor']);
$router->post('/supervisor/classes/{id}', [ClassController::class, 'update'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{id}/archive', [ClassController::class, 'archive'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{id}/invitations/regenerate', [ClassController::class, 'regenerateInvitation'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{id}/invitations/deactivate', [ClassController::class, 'deactivateInvitation'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{id}/supervisors/remove', [ClassController::class, 'removeCoSupervisor'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{id}/supervisors/assign', [ClassController::class, 'assignExistingSupervisor'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{id}/co-supervisors/invite', [ClassController::class, 'inviteCoSupervisor'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{classId}/co-supervisors/{coSupervisorId}/permissions', [ClassController::class, 'updateCoSupervisorPermissions'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{classId}/enrollments/{id}/approve', [ClassController::class, 'approveEnrollment'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{classId}/enrollments/{id}/reject', [ClassController::class, 'rejectEnrollment'], ['auth', 'supervisor', 'csrf']);


// Supervisor Students Management & Suspension
$router->get('/supervisor/students', [SupervisorStudentController::class, 'index'], ['auth', 'supervisor']);
$router->get('/supervisor/students/{id}', [SupervisorStudentController::class, 'show'], ['auth', 'supervisor']);
$router->post('/supervisor/students/{id}/suspend', [SupervisorStudentController::class, 'suspend'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/students/{id}/reactivate', [SupervisorStudentController::class, 'reactivate'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/students/{id}/delete', [SupervisorStudentController::class, 'deleteStudent'], ['auth', 'supervisor', 'csrf']);

// Secondary Supervisor Class-Level Suspension & Reactivation
$router->post('/supervisor/classes/{classId}/supervisors/{supervisorId}/suspend', [SupervisorStudentController::class, 'suspendSecondarySupervisor'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{classId}/supervisors/{supervisorId}/reactivate', [SupervisorStudentController::class, 'reactivateSecondarySupervisor'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/classes/{classId}/supervisors/{supervisorId}/delete', [SupervisorStudentController::class, 'deleteSecondarySupervisor'], ['auth', 'supervisor', 'csrf']);

// Supervisor FYP Group Management
$router->get('/supervisor/classes/{id}/groups/create', [GroupController::class, 'create'], ['auth', 'supervisor']);
$router->post('/supervisor/classes/{id}/groups', [GroupController::class, 'store'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/groups/{id}', [GroupController::class, 'show'], ['auth']);
$router->post('/supervisor/groups/{id}/members/add', [GroupController::class, 'directAddMember'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/groups/{id}/members/remove', [GroupController::class, 'directRemoveMember'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/groups/{id}/leader', [GroupController::class, 'directChangeLeader'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/groups/{id}/request-change', [GroupController::class, 'requestMemberChange'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/group-changes', [GroupController::class, 'supervisorGroupChanges'], ['auth', 'supervisor']);
$router->post('/supervisor/group-changes/{id}/review', [GroupController::class, 'reviewGroupChange'], ['auth', 'supervisor', 'csrf']);

// Group Leader FYP Group Membership Change Request
$router->post('/student/group/request-change', [GroupController::class, 'studentRequestMemberChange'], ['auth', 'student', 'csrf']);

// FYP Group Name Change & Rename Approval System
$router->post('/student/group/rename-request', [GroupController::class, 'studentRequestRename'], ['auth', 'student', 'csrf']);
$router->post('/supervisor/group-rename-requests/{id}/review', [GroupController::class, 'supervisorReviewRename'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/groups/{id}/rename', [GroupController::class, 'supervisorDirectRename'], ['auth', 'supervisor', 'csrf']);
$router->get('/admin/groups/{id}', [GroupController::class, 'show'], ['auth', 'admin']);
$router->post('/admin/groups/{id}/rename', [GroupController::class, 'adminDirectRename'], ['auth', 'admin', 'csrf']);
$router->post('/supervisor/groups/{id}/delete', [GroupController::class, 'deleteGroup'], ['auth', 'csrf']);
$router->post('/admin/groups/{id}/delete', [GroupController::class, 'deleteGroup'], ['auth', 'csrf']);
$router->post('/groups/{id}/delete', [GroupController::class, 'deleteGroup'], ['auth', 'csrf']);
$router->get('/api/groups/{id}/rename-history', [GroupController::class, 'groupRenameHistory'], ['auth']);

// ==============================================================================
// 3. Phase 3: FYP Proposal Management & Bulk Downloads
// ==============================================================================

// Supervisor Proposal Management & Reviews
$router->get('/supervisor/proposals', [ProposalController::class, 'index'], ['auth', 'supervisor']);
$router->post('/supervisor/proposals/deadline', [ProposalController::class, 'setDeadline'], ['auth', 'supervisor']);
$router->get('/supervisor/proposals/change-requests', [ProposalController::class, 'showChangeRequests'], ['auth', 'supervisor']);
$router->get('/supervisor/proposals/change-requests/{id}', [ProposalController::class, 'showChangeRequest'], ['auth', 'supervisor']);
$router->post('/supervisor/proposals/change-requests/{id}/review', [ProposalController::class, 'processChangeRequestReview'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/proposals/download-all', [ProposalController::class, 'bulkDownload'], ['auth', 'supervisor']);
$router->post('/supervisor/proposals/bulk-download', [ProposalController::class, 'bulkDownload'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/proposals/versions/{id}/download', [ProposalController::class, 'downloadVersion'], ['auth']);
$router->get('/supervisor/proposals/versions/{id}/preview', [ProposalController::class, 'preview'], ['auth']);
$router->post('/supervisor/proposals/{id}/review', [ProposalController::class, 'review'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/proposals/{id}/download', [ProposalController::class, 'downloadSingle'], ['auth', 'supervisor']);
$router->get('/supervisor/proposals/{id}', [ProposalController::class, 'show'], ['auth', 'supervisor']);

// Student / Group Leader Proposal Submission & Downloads
$router->get('/student/proposals/template', [ProposalController::class, 'downloadTemplate'], ['auth', 'student']);
$router->get('/student/proposals/change-request', [ProposalController::class, 'showChangeRequestForm'], ['auth', 'student']);
$router->post('/student/proposals/change-request', [ProposalController::class, 'submitChangeRequest'], ['auth', 'student', 'csrf']);
$router->post('/student/proposals/submit', [ProposalController::class, 'submit'], ['auth', 'student', 'csrf']);
$router->get('/student/proposals/versions/{id}/download', [ProposalController::class, 'downloadVersion'], ['auth', 'student']);
$router->get('/student/proposals/versions/{id}/preview', [ProposalController::class, 'preview'], ['auth', 'student']);

// ==============================================================================
// 4. Phase 4: Automatic Weekly Planning, Recommendations & Task Management
// ==============================================================================
// 4. Group Leader-Based Task Management & Weekly Progress Reporting
// ==============================================================================

// Group Leader Project Task Management Dashboard & Task Lifecycle Actions
$router->get('/student/tasks/manage', [GroupTaskController::class, 'manageDashboard'], ['auth', 'student']);
$router->post('/student/timeline/configure', [GroupTaskController::class, 'configureTimeline'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks', [GroupTaskController::class, 'storeTask'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/update', [GroupTaskController::class, 'updateTask'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/transfer', [GroupTaskController::class, 'transferTask'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/submit-completion', [GroupTaskController::class, 'submitCompletion'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/review-completion', [GroupTaskController::class, 'reviewCompletion'], ['auth', 'student', 'csrf']);
$router->get('/student/tasks/evidence/{id}/download', [GroupTaskController::class, 'downloadCompletionEvidence'], ['auth']);
$router->post('/student/tasks/{id}/complete', [GroupTaskController::class, 'markComplete'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/reopen', [GroupTaskController::class, 'reopenTask'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/archive', [GroupTaskController::class, 'archiveTask'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/delete', [GroupTaskController::class, 'deleteTask'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/status', [GroupTaskController::class, 'changeStatus'], ['auth', 'student', 'csrf']);

// Student Weekly Tasks Workspace & Progress Reporting
$router->get('/student/tasks', [GroupTaskController::class, 'myTasks'], ['auth', 'student']);
$router->get('/student/reports', [GroupTaskController::class, 'myReports'], ['auth', 'student']);
$router->get('/student/reports/submit', [GroupTaskController::class, 'submitReportForm'], ['auth', 'student']);
$router->post('/student/reports/submit', [GroupTaskController::class, 'processSubmitReport'], ['auth', 'student', 'csrf']);
$router->get('/student/reports/inbox', [GroupTaskController::class, 'leaderReportsInbox'], ['auth', 'student']);
$router->post('/student/reports/{id}/review', [GroupTaskController::class, 'leaderReviewReport'], ['auth', 'student', 'csrf']);
$router->get('/student/reports/evidence/{id}/download', [GroupTaskController::class, 'downloadEvidence'], ['auth']);

// Supervisor Task Directory, Group Progress & Task Actions
$router->get('/supervisor/tasks', [TaskController::class, 'supervisorIndex'], ['auth', 'supervisor']);
$router->get('/supervisor/groups/{id}/tasks', [TaskController::class, 'groupTasks'], ['auth', 'supervisor']);
$router->get('/supervisor/solo/{id}/tasks', [TaskController::class, 'soloTasks'], ['auth', 'supervisor']);
$router->post('/supervisor/solo/tasks/{id}/review', [TaskController::class, 'reviewSoloGroupTask'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/tasks/{id}/assign', [TaskController::class, 'assign'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/tasks/{id}/review', [TaskController::class, 'review'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/group-tasks/{id}/review', [TaskController::class, 'reviewGroupTask'], ['auth', 'supervisor', 'csrf']);

// Dynamic Project Rescheduling Routes (Group Leader Model)
$router->get('/supervisor/groups/{id}/reschedule', [PlanningController::class, 'groupReschedule'], ['auth', 'supervisor']);
$router->post('/supervisor/groups/{id}/reschedule', [PlanningController::class, 'processGroupReschedule'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/plans/{id}/reschedule', [PlanningController::class, 'rescheduleForm'], ['auth', 'supervisor']);
$router->post('/supervisor/plans/{id}/reschedule/preview', [PlanningController::class, 'reschedulePreview'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/plans/{id}/reschedule/approve', [PlanningController::class, 'rescheduleApprove'], ['auth', 'supervisor', 'csrf']);

// Preserved Planning Wizard & Legacy Routes (Preserves historical access)
$router->get('/supervisor/groups/{id}/planning', [PlanningController::class, 'wizard'], ['auth', 'supervisor']);
$router->post('/supervisor/groups/{id}/planning/generate', [PlanningController::class, 'generate'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/plans/{id}', [PlanningController::class, 'show'], ['auth', 'supervisor']);
$router->post('/supervisor/plans/{id}/approve', [PlanningController::class, 'approve'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/plans/{id}/reject', [PlanningController::class, 'reject'], ['auth', 'supervisor', 'csrf']);
$router->post('/student/planning/resubmit', [PlanningController::class, 'studentResubmit'], ['auth', 'student', 'csrf']);
$router->post('/supervisor/planned-tasks/{id}', [PlanningController::class, 'updateTask'], ['auth', 'supervisor', 'csrf']);
$router->get('/api/tasks/{id}/recommendations', [PlanningController::class, 'recommendations'], ['auth', 'supervisor']);

// Legacy Task Submission & Evidence Download Routes (Preserved for historical submissions)
$router->post('/student/tasks/{id}/progress', [TaskController::class, 'saveProgress'], ['auth', 'student', 'csrf']);
$router->post('/student/tasks/{id}/submit', [TaskController::class, 'submit'], ['auth', 'student', 'csrf']);
$router->get('/tasks/evidence/{id}/download', [TaskController::class, 'downloadEvidence'], ['auth']);

// ==============================================================================
// 5. Phase 5: Notifications & Inbox
// ==============================================================================

$router->get('/notifications', [NotificationController::class, 'index'], ['auth']);
$router->post('/notifications/{id}/read', [NotificationController::class, 'markRead'], ['auth', 'csrf']);
$router->post('/notifications/read-all', [NotificationController::class, 'markAllRead'], ['auth', 'csrf']);
$router->get('/api/notifications/unread-count', [NotificationController::class, 'unreadCount'], ['auth']);
$router->get('/api/live/status', [DashboardController::class, 'apiLiveStatus'], ['auth']);

// ==============================================================================
// 8. Phase 3: Group Chat, File Sharing & Group Leader–Supervisor Communication
// ==============================================================================

// Student Shared Group Chat & Leader-Supervisor Messages
$router->get('/student/group/chat', [ChatController::class, 'studentGroupChat'], ['auth', 'student']);
$router->get('/student/supervisor/messages', [ChatController::class, 'studentSupervisorMessages'], ['auth', 'student']);

// Supervisor Messages Directory & Conversation with Group Leader
$router->get('/supervisor/messages', [ChatController::class, 'supervisorIndex'], ['auth', 'supervisor']);
$router->get('/supervisor/messages/{groupId}', [ChatController::class, 'supervisorGroupConversation'], ['auth', 'supervisor']);

// Secure Chat Attachment Streaming (Download & Inline Preview)
$router->get('/chat/files/{id}/download', [ChatController::class, 'downloadAttachment'], ['auth']);
$router->get('/chat/files/{id}/preview', [ChatController::class, 'previewAttachment'], ['auth']);

// Chat AJAX Real-Time Polling & Messaging APIs
$router->get('/api/chat/messages', [ChatController::class, 'apiGetMessages'], ['auth']);
$router->post('/api/chat/send', [ChatController::class, 'apiSendMessage'], ['auth', 'csrf']);
$router->post('/api/chat/read', [ChatController::class, 'apiMarkRead'], ['auth', 'csrf']);
$router->post('/api/chat/delivery', [ChatController::class, 'apiMarkDelivered'], ['auth']);
$router->get('/api/chat/message-info', [ChatController::class, 'apiMessageInfo'], ['auth']);
$router->get('/api/chat/unread-counts', [ChatController::class, 'apiUnreadCounts'], ['auth']);

// ==============================================================================
// 9. Final Thesis Submission, Supervisor Review & Completion Routes
// ==============================================================================

// Student Final Thesis Management & Submission
$router->get('/student/thesis', [ThesisController::class, 'showStudentThesis'], ['auth', 'student']);
$router->post('/student/thesis/submit', [ThesisController::class, 'submitStudentThesis'], ['auth', 'student', 'csrf']);
$router->get('/student/thesis/download/{versionId}', [ThesisController::class, 'downloadThesisFile'], ['auth']);
$router->get('/student/thesis/preview/{versionId}', [ThesisController::class, 'previewThesisFile'], ['auth']);

// Supervisor Final Thesis Review Queue & Evaluation
$router->get('/supervisor/thesis-reviews', [ThesisController::class, 'indexSupervisorReviews'], ['auth']);
$router->get('/supervisor/thesis-reviews/{groupId}', [ThesisController::class, 'showSupervisorReview'], ['auth']);
$router->post('/supervisor/thesis-reviews/{groupId}/review', [ThesisController::class, 'processSupervisorReview'], ['auth', 'csrf']);
$router->get('/supervisor/thesis-reviews/{groupId}/download/{versionId}', [ThesisController::class, 'downloadThesisFile'], ['auth']);
$router->get('/supervisor/thesis-reviews/{groupId}/preview/{versionId}', [ThesisController::class, 'previewThesisFile'], ['auth']);

// ==============================================================================
// 10. Primary Supervisor Broadcast & One-Way Announcement System
// ==============================================================================

// Supervisor Broadcast Management
$router->get('/supervisor/broadcasts', [BroadcastController::class, 'index'], ['auth', 'supervisor']);
$router->get('/supervisor/broadcasts/create', [BroadcastController::class, 'create'], ['auth', 'supervisor']);
$router->post('/supervisor/broadcasts', [BroadcastController::class, 'store'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/broadcasts/{id}', [BroadcastController::class, 'show'], ['auth', 'supervisor']);
$router->get('/api/supervisor/broadcasts/recipients-preview', [BroadcastController::class, 'apiRecipientsPreview'], ['auth', 'supervisor']);

// Student One-Way Announcement Inbox & Read Receipts (Group Leaders, Group Members & Solo Students)
$router->get('/student/broadcasts', [BroadcastController::class, 'studentInbox'], ['auth', 'student']);
$router->post('/student/broadcasts/{id}/read', [BroadcastController::class, 'studentMarkRead'], ['auth', 'student', 'csrf']);
$router->post('/api/broadcasts/delivered', [BroadcastController::class, 'apiAcknowledgeDelivery'], ['auth', 'student']);

// FYP Meeting Management System (Supervisor & Student Portals)
$router->get('/supervisor/meetings', [MeetingController::class, 'supervisorIndex'], ['auth', 'supervisor']);
$router->get('/supervisor/meetings/create', [MeetingController::class, 'create'], ['auth', 'supervisor']);
$router->post('/supervisor/meetings', [MeetingController::class, 'store'], ['auth', 'supervisor', 'csrf']);
$router->get('/supervisor/meetings/{id}', [MeetingController::class, 'supervisorShow'], ['auth', 'supervisor']);
$router->get('/supervisor/meetings/{id}/edit', [MeetingController::class, 'edit'], ['auth', 'supervisor']);
$router->post('/supervisor/meetings/{id}', [MeetingController::class, 'update'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/meetings/{id}/cancel', [MeetingController::class, 'cancel'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/meetings/{id}/complete', [MeetingController::class, 'complete'], ['auth', 'supervisor', 'csrf']);
$router->post('/supervisor/meetings/{id}/notes', [MeetingController::class, 'saveNotes'], ['auth', 'supervisor', 'csrf']);
$router->get('/api/supervisor/meetings/targets', [MeetingController::class, 'apiTargets'], ['auth', 'supervisor']);

$router->get('/student/meetings', [MeetingController::class, 'studentIndex'], ['auth', 'student']);
$router->get('/student/meetings/{id}', [MeetingController::class, 'studentShow'], ['auth', 'student']);

// Admin Institutional Broadcast Oversight
$router->get('/admin/broadcasts', [BroadcastController::class, 'adminIndex'], ['auth', 'admin']);
$router->get('/admin/broadcasts/{id}', [BroadcastController::class, 'adminShow'], ['auth', 'admin']);

// ==============================================================================
// 6. Admin Routes (Admin Authority Required)
// ==============================================================================

$router->get('/admin', function (Request $req) {
    Response::redirect('/admin/dashboard');
}, ['auth', 'admin']);
$router->get('/admin/dashboard', [AdminController::class, 'dashboard'], ['auth', 'admin']);
$router->get('/admin/users', [AdminController::class, 'usersHub'], ['auth', 'admin']);
$router->get('/admin/academics', [AdminController::class, 'academicsHub'], ['auth', 'admin']);
$router->get('/admin/approvals', [AdminController::class, 'approvalsHub'], ['auth', 'admin']);
$router->get('/admin/reports', [ReportController::class, 'index'], ['auth', 'admin']);
$router->get('/supervisor', function (Request $req) {
    Response::redirect('/supervisor/dashboard');
}, ['auth', 'supervisor']);
$router->get('/student', function (Request $req) {
    Response::redirect('/student/dashboard');
}, ['auth', 'student']);

// Student Management
$router->get('/admin/students', [AdminController::class, 'students'], ['auth', 'admin']);
$router->get('/admin/students/{id}', [AdminController::class, 'studentDetail'], ['auth', 'admin']);
$router->post('/admin/students/{id}/approve', [AdminController::class, 'approveStudent'], ['auth', 'admin', 'csrf']);
$router->post('/admin/students/{id}/reject', [AdminController::class, 'rejectStudent'], ['auth', 'admin', 'csrf']);
$router->post('/admin/students/{id}/toggle-status', [AdminController::class, 'toggleStudentStatus'], ['auth', 'admin', 'csrf']);
$router->post('/admin/students/{id}/delete', [AdminController::class, 'deleteStudent'], ['auth', 'admin', 'csrf']);
$router->get('/admin/students/{id}/delete', function(Request $req, string $id) { \App\Core\Response::redirect('/admin/students/' . $id); }, ['auth', 'admin']);

// Supervisor Management
$router->get('/admin/supervisors', [AdminController::class, 'supervisors'], ['auth', 'admin']);
$router->post('/admin/supervisors/create', [AdminController::class, 'createSupervisor'], ['auth', 'admin', 'csrf']);
$router->get('/admin/supervisors/{id}', [AdminController::class, 'supervisorDetail'], ['auth', 'admin']);
$router->post('/admin/supervisors/{id}/approve', [AdminController::class, 'approveSupervisor'], ['auth', 'admin', 'csrf']);
$router->post('/admin/supervisors/{id}/reject', [AdminController::class, 'rejectSupervisor'], ['auth', 'admin', 'csrf']);
$router->post('/admin/supervisors/{id}/toggle-status', [AdminController::class, 'toggleSupervisorStatus'], ['auth', 'admin', 'csrf']);
$router->post('/admin/supervisors/{id}/transfer-class', [AdminController::class, 'transferClass'], ['auth', 'admin', 'csrf']);
$router->post('/admin/supervisors/{id}/offboard', [AdminController::class, 'offboardSupervisor'], ['auth', 'admin', 'csrf']);
$router->get('/admin/supervisors/{id}/offboard', function(Request $req, string $id) { \App\Core\Response::redirect('/admin/supervisors/' . $id); }, ['auth', 'admin']);
$router->post('/admin/supervisors/{id}/remove-co-supervisor', [AdminController::class, 'removeCoSupervisorAssignment'], ['auth', 'admin', 'csrf']);
$router->get('/admin/supervisors/{id}/remove-co-supervisor', function(Request $req, string $id) { \App\Core\Response::redirect('/admin/supervisors/' . $id); }, ['auth', 'admin']);
$router->post('/admin/supervisors/{id}/delete', [AdminController::class, 'deleteSupervisor'], ['auth', 'admin', 'csrf']);
$router->get('/admin/supervisors/{id}/delete', function(Request $req, string $id) { \App\Core\Response::redirect('/admin/supervisors/' . $id); }, ['auth', 'admin']);

// Admin Institution-Wide Classes
$router->get('/admin/classes', [AdminController::class, 'classes'], ['auth', 'admin']);

// Admin Class Enrollment Requests
$router->get('/admin/enrollments', [AdminController::class, 'enrollments'], ['auth', 'admin']);
$router->post('/admin/enrollments/{id}/approve', [AdminController::class, 'approveEnrollment'], ['auth', 'admin', 'csrf']);
$router->post('/admin/enrollments/{id}/reject', [AdminController::class, 'rejectEnrollment'], ['auth', 'admin', 'csrf']);

// Admin FYP Group Membership Change Requests
$router->get('/admin/group-changes', [AdminController::class, 'groupChanges'], ['auth', 'admin']);
$router->post('/admin/group-changes/{id}/review', [AdminController::class, 'reviewGroupChange'], ['auth', 'admin', 'csrf']);

// Admin Supervisors Academic Scope Management
$router->post('/admin/supervisors/{id}/scopes/assign', [AdminController::class, 'assignScope'], ['auth', 'admin', 'csrf']);
$router->post('/admin/supervisors/{id}/scopes/{cohort_id}/revoke', [AdminController::class, 'revokeScope'], ['auth', 'admin', 'csrf']);

// Admin Password Reset Requests (Phase 2 Upgrade)
$router->get('/admin/password-resets', [AdminController::class, 'passwordResetRequests'], ['auth', 'admin']);
$router->post('/admin/password-resets/{id}/approve', [AdminController::class, 'approvePasswordReset'], ['auth', 'admin', 'csrf']);
$router->post('/admin/password-resets/{id}/reject', [AdminController::class, 'rejectPasswordReset'], ['auth', 'admin', 'csrf']);

// Admin Dynamic Department Management
$router->post('/admin/departments', [SettingsController::class, 'createDepartment'], ['auth', 'admin', 'csrf']);
$router->post('/admin/departments/{id}/update', [SettingsController::class, 'updateDepartment'], ['auth', 'admin', 'csrf']);
$router->post('/admin/departments/{id}/toggle-status', [SettingsController::class, 'toggleDepartmentStatus'], ['auth', 'admin', 'csrf']);
$router->post('/admin/departments/{id}/delete', [SettingsController::class, 'deleteDepartment'], ['auth', 'admin', 'csrf']);

// Technical Skills Catalog, Dynamic Requests & Recommendations
$router->get('/admin/skills', [SkillController::class, 'index'], ['auth', 'admin']);
$router->post('/admin/skills/add', [SkillController::class, 'addSkill'], ['auth', 'admin', 'csrf']);
$router->post('/admin/skills/{id}/toggle', [SkillController::class, 'toggleSkill'], ['auth', 'admin', 'csrf']);
$router->post('/admin/skills/{id}/delete', [SkillController::class, 'deleteSkill'], ['auth', 'admin', 'csrf']);
$router->post('/admin/skills/requests/{id}/approve', [SkillController::class, 'approveRequest'], ['auth', 'admin', 'csrf']);
$router->post('/admin/skills/requests/{id}/reject', [SkillController::class, 'rejectRequest'], ['auth', 'admin', 'csrf']);
$router->post('/admin/skills/recommendations/{id}/approve', [SkillController::class, 'approveRecommendation'], ['auth', 'admin', 'csrf']);
$router->post('/admin/skills/recommendations/{id}/reject', [SkillController::class, 'rejectRecommendation'], ['auth', 'admin', 'csrf']);
$router->post('/supervisor/skills/recommend', [SkillController::class, 'recommendSkill'], ['auth', 'supervisor', 'csrf']);
$router->post('/student/skills/custom', [SkillController::class, 'studentSubmitCustom'], ['auth', 'student', 'csrf']);


// ==============================================================================
// 7. Phase 6: Advanced Dashboards, Analytics, Reports & Administration
// ==============================================================================

// Institutional Reports (Role Scoped)
$router->get('/reports', [ReportController::class, 'index'], ['auth']);
$router->get('/reports/view', [ReportController::class, 'view'], ['auth']);
$router->get('/reports/export/csv', [ReportController::class, 'exportCsv'], ['auth']);
$router->get('/reports/print', [ReportController::class, 'printReport'], ['auth']);

// Analytics Dashboards & Personal Progress
$router->get('/admin/analytics', [AnalyticsController::class, 'adminAnalytics'], ['auth', 'admin']);
$router->get('/supervisor/analytics', [AnalyticsController::class, 'supervisorAnalytics'], ['auth', 'supervisor']);
$router->get('/student/progress', [AnalyticsController::class, 'studentProgress'], ['auth', 'student']);

// Analytics Dynamic Refresh APIs
$router->get('/api/analytics/admin', [AnalyticsController::class, 'adminAnalyticsApi'], ['auth', 'admin']);
$router->get('/api/analytics/supervisor', [AnalyticsController::class, 'supervisorAnalyticsApi'], ['auth', 'supervisor']);

// Institutional Audit Logs
$router->get('/admin/audit-logs', [AuditController::class, 'index'], ['auth', 'admin']);

// University System Settings
$router->get('/admin/settings', [SettingsController::class, 'index'], ['auth', 'admin']);
$router->post('/admin/settings', [SettingsController::class, 'update'], ['auth', 'admin', 'csrf']);
$router->post('/admin/settings/mail', [SettingsController::class, 'updateMail'], ['auth', 'admin', 'csrf']);
$router->get('/admin/settings/mail', function() { \App\Core\Response::redirect('/admin/settings#mail-settings'); }, ['auth', 'admin']);
$router->post('/admin/settings/test-email', [SettingsController::class, 'sendTestEmail'], ['auth', 'admin', 'csrf']);
$router->get('/admin/settings/test-email', function() { \App\Core\Response::redirect('/admin/settings#mail-settings'); }, ['auth', 'admin']);
$router->post('/admin/settings/process-outbox', [SettingsController::class, 'processOutbox'], ['auth', 'admin', 'csrf']);
$router->post('/admin/settings/retry-email/{id}', [SettingsController::class, 'retryEmail'], ['auth', 'admin', 'csrf']);
$router->post('/admin/settings/cancel-email/{id}', [SettingsController::class, 'cancelEmail'], ['auth', 'admin', 'csrf']);

// Website Branding Logo Management
$router->get('/branding/logo', [SettingsController::class, 'serveLogo']);
$router->post('/admin/settings/logo', [SettingsController::class, 'uploadWebsiteLogo'], ['auth', 'admin', 'csrf']);
$router->get('/admin/settings/logo', function() { \App\Core\Response::redirect('/admin/settings#website-branding'); }, ['auth', 'admin']);
$router->post('/admin/settings/logo/restore', [SettingsController::class, 'restoreDefaultWebsiteLogo'], ['auth', 'admin', 'csrf']);
$router->get('/admin/settings/logo/restore', function() { \App\Core\Response::redirect('/admin/settings#website-branding'); }, ['auth', 'admin']);

// Chat Retention & Automatic Message Deletion
$router->post('/admin/settings/chat-retention', [SettingsController::class, 'updateChatRetention'], ['auth', 'admin', 'csrf']);
$router->get('/admin/settings/chat-retention', function() { \App\Core\Response::redirect('/admin/settings#chat-retention-settings'); }, ['auth', 'admin']);
$router->post('/admin/settings/chat-retention/preview', [SettingsController::class, 'previewChatRetention'], ['auth', 'admin']);
$router->post('/admin/settings/chat-retention/cleanup', [SettingsController::class, 'runManualChatCleanup'], ['auth', 'admin', 'csrf']);

// Token-authenticated Web Cron endpoint for external schedulers (e.g. cron-job.org) on hosts without CLI crontab
$cronHandler = function(Request $req) {
    $cronSecret = \App\Services\EmailQueueService::ensureCronToken();
    $providedToken = (string)($req->query('token') ?? $req->post('token') ?? '');

    if (empty($providedToken)) {
        $providedToken = trim((string)($req->header('X-Cron-Token') ?? ''));
    }

    if (empty($providedToken)) {
        $authHeader = $req->header('Authorization') ?? '';
        if (preg_match('/Bearer\s+(\S+)$/i', $authHeader, $matches)) {
            $providedToken = trim($matches[1]);
        }
    }

    if (empty($cronSecret) || empty($providedToken) || !hash_equals((string)$cronSecret, $providedToken)) {
        \App\Core\Response::json([
            'success' => false,
            'error' => 'Unauthorized: Invalid or missing cron token.',
            'hint' => 'Pass token as ?token=YOUR_CRON_TOKEN or X-Cron-Token header'
        ], 403);
        return;
    }

    $meetingRemindersResult = ['checked' => 0, 'reminded_meetings' => 0, 'queued_emails' => 0];
    try {
        if (class_exists(\App\Services\MeetingService::class)) {
            $meetingRemindersResult = \App\Services\MeetingService::processDueMeetingReminders();
        }
    } catch (\Throwable $e) {}

    $limit = min(max(1, (int)($req->query('limit') ?? $req->post('limit') ?? 30)), 50);
    $result = \App\Services\EmailQueueService::processQueue($limit);

    // Non-blocking daily check for automated chat retention cleanup
    $chatRetentionResult = \App\Services\ChatRetentionService::runScheduledCleanupIfDue();

    \App\Core\Response::json([
        'success' => true,
        'timestamp' => gmdate('Y-m-d H:i:s') . ' UTC',
        'jobs_processed' => $result['processed'],
        'emails_sent' => $result['sent'],
        'emails_failed' => $result['failed'],
        'errors' => $result['errors'],
        'meeting_reminders' => $meetingRemindersResult,
        'chat_retention' => $chatRetentionResult,
        'summary' => $result
    ]);
};

// Dedicated token-authenticated Web Cron endpoint for Chat Retention cleanup
$cronChatCleanupHandler = function(Request $req) {
    $cronSecret = \App\Services\EmailQueueService::ensureCronToken();
    $providedToken = (string)($req->query('token') ?? $req->post('token') ?? '');

    if (empty($providedToken)) {
        $providedToken = trim((string)($req->header('X-Cron-Token') ?? ''));
    }

    if (empty($providedToken)) {
        $authHeader = $req->header('Authorization') ?? '';
        if (preg_match('/Bearer\s+(\S+)$/i', $authHeader, $matches)) {
            $providedToken = trim($matches[1]);
        }
    }

    if (empty($cronSecret) || empty($providedToken) || !hash_equals((string)$cronSecret, $providedToken)) {
        \App\Core\Response::json([
            'success' => false,
            'error' => 'Unauthorized: Invalid or missing cron token.',
            'hint' => 'Pass token as ?token=YOUR_CRON_TOKEN or X-Cron-Token header'
        ], 403);
        return;
    }

    $result = \App\Services\ChatRetentionService::runCleanup('scheduler');
    \App\Core\Response::json([
        'success' => true,
        'timestamp' => gmdate('Y-m-d H:i:s') . ' UTC',
        'result' => $result
    ]);
};

$router->get('/api/cron/process-emails', $cronHandler);
$router->post('/api/cron/process-emails', $cronHandler);
$router->get('/cron/process-email-outbox', $cronHandler);
$router->post('/cron/process-email-outbox', $cronHandler);

$router->get('/api/cron/cleanup-chat', $cronChatCleanupHandler);
$router->post('/api/cron/cleanup-chat', $cronChatCleanupHandler);
$router->get('/cron/cleanup-chat', $cronChatCleanupHandler);
$router->post('/cron/cleanup-chat', $cronChatCleanupHandler);

// Dispatch request through router
$router->dispatch($request);
