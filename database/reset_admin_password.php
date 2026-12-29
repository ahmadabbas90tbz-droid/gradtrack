<?php

declare(strict_types=1);

// CLI execution gatekeeper
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("Access denied. Admin password recovery utility can only be executed via CLI.\n");
}

define('GRADTRACK_ROOT', dirname(__DIR__));

require_once GRADTRACK_ROOT . '/app/Core/Config.php';
require_once GRADTRACK_ROOT . '/app/Core/Database.php';

use App\Core\Config;
use App\Core\Database;

Config::loadEnv(GRADTRACK_ROOT . '/.env');

echo "========================================================\n";
echo " GradTrack — Secure Admin Password Recovery Utility\n";
echo "========================================================\n\n";

$email = $argv[1] ?? null;
$newPassword = $argv[2] ?? null;

// If email not provided, display existing Admin accounts for operator selection
if (!$email) {
    try {
        $admins = Database::fetchAll("SELECT `id`, `name`, `email`, `status`, `created_at` FROM `users` WHERE `role` = 'admin'");
        if (empty($admins)) {
            echo "[NOTICE] No administrator accounts exist yet.\n";
            echo "To provision the first admin, run: php database/create_admin.php\n";
            exit(1);
        }

        echo "Existing Administrator Accounts:\n";
        echo "--------------------------------------------------------\n";
        foreach ($admins as $idx => $admin) {
            echo sprintf(" [%d] ID: %-3d | %-25s | %-28s | Status: %s\n", $idx + 1, $admin['id'], $admin['name'], $admin['email'], $admin['status']);
        }
        echo "--------------------------------------------------------\n\n";

        echo "Enter Admin Email to reset: ";
        $email = trim((string)fgets(STDIN));
    } catch (\Throwable $e) {
        die("[ERROR] Failed to query administrator records: " . $e->getMessage() . "\n");
    }
}

if (!$newPassword) {
    echo "Enter New Password (min 8 characters): ";
    $newPassword = trim((string)fgets(STDIN));
}

$email = strtolower(trim((string)$email));
$newPassword = trim((string)$newPassword);

if (empty($email) || empty($newPassword)) {
    fwrite(STDERR, "\n[ERROR] Both Admin Email and New Password are required.\n");
    exit(1);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "\n[ERROR] Invalid email address format: '{$email}'.\n");
    exit(1);
}

if (strlen($newPassword) < 8) {
    fwrite(STDERR, "\n[ERROR] Password must be at least 8 characters long for production security.\n");
    exit(1);
}

try {
    $admin = Database::fetchOne("SELECT `id`, `name`, `email`, `role`, `status` FROM `users` WHERE `email` = ?", [$email]);

    if (!$admin) {
        fwrite(STDERR, "\n[ERROR] No account found with email '{$email}'.\n");
        exit(1);
    }

    if ($admin['role'] !== 'admin') {
        fwrite(STDERR, "\n[ERROR] Account '{$email}' exists but does not have the 'admin' role. Recovery aborted.\n");
        exit(1);
    }

    $adminId = (int)$admin['id'];
    $adminName = $admin['name'];

    // Generate secure Bcrypt hash (cost factor 12)
    $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

    Database::beginTransaction();

    // Update password hash and reactivate if suspended
    Database::execute(
        "UPDATE `users` SET `password_hash` = ?, `status` = 'active', `updated_at` = UTC_TIMESTAMP() WHERE `id` = ?",
        [$passwordHash, $adminId]
    );

    // Record audited action in audit_logs without exposing passwords
    Database::execute(
        "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
         VALUES (?, 'ADMIN_PASSWORD_RESET_CLI', 'users', ?, ?, 'CLI')",
        [
            $adminId,
            $adminId,
            json_encode([
                'email' => $email,
                'name' => $adminName,
                'method' => 'CLI_UTILITY',
                'reset_at' => gmdate('Y-m-d H:i:s') . ' UTC',
            ])
        ]
    );

    Database::commit();

    echo "\n========================================================\n";
    echo " [SUCCESS] Admin password successfully updated!\n";
    echo "========================================================\n";
    echo "  User ID:    {$adminId}\n";
    echo "  Admin Name: {$adminName}\n";
    echo "  Email:      {$email}\n";
    echo "  Role:       admin\n";
    echo "  Status:     active\n";
    echo "  Action Log: Audited (ADMIN_PASSWORD_RESET_CLI)\n";
    echo "========================================================\n";
    echo "Sign in at: " . Config::get('app.url', 'http://localhost/gradtrack-localhost/public') . "/login\n\n";

} catch (\Throwable $e) {
    if (Database::getConnection()->inTransaction()) {
        Database::rollBack();
    }
    echo "\n[ERROR] Password reset failed: " . $e->getMessage() . "\n";
    exit(1);
}
