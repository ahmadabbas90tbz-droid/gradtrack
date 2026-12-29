<?php

// Check CLI execution
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("Access denied. Admin initialization can only be executed via CLI.\n");
}

define('GRADTRACK_ROOT', dirname(__DIR__));

require_once GRADTRACK_ROOT . '/app/Core/Config.php';
require_once GRADTRACK_ROOT . '/app/Core/Database.php';

use App\Core\Config;
use App\Core\Database;

Config::loadEnv(GRADTRACK_ROOT . '/.env');

echo "========================================================\n";
echo " GradTrack Initial Admin Account Provisioning\n";
echo "========================================================\n\n";

$name = $argv[1] ?? null;
$email = $argv[2] ?? null;
$password = $argv[3] ?? null;

// If arguments not provided, prompt interactively
if (!$name) {
    echo "Enter Admin Full Name: ";
    $name = trim(fgets(STDIN));
}

if (!$email) {
    echo "Enter Admin Email: ";
    $email = trim(fgets(STDIN));
}

if (!$password) {
    echo "Enter Admin Password (min 8 chars): ";
    $password = trim(fgets(STDIN));
}

if (empty($name) || empty($email) || empty($password)) {
    die("[ERROR] Name, Email, and Password are all required.\n");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die("[ERROR] Invalid email address format.\n");
}

if (strlen($password) < 8) {
    die("[ERROR] Password must be at least 8 characters long.\n");
}

// Normalize email
$email = strtolower(trim($email));

try {
    $existing = Database::fetchOne("SELECT `id`, `role` FROM `users` WHERE `email` = ?", [$email]);
    if ($existing) {
        die("[ERROR] An account with email '{$email}' already exists.\n");
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    Database::beginTransaction();

    Database::execute(
        "INSERT INTO `users` (`name`, `email`, `password_hash`, `role`, `status`, `email_verified_at`)
         VALUES (?, ?, ?, 'admin', 'active', UTC_TIMESTAMP())",
        [$name, $email, $hash]
    );

    $adminId = (int)Database::lastInsertId();

    // Log admin creation in audit_logs
    Database::execute(
        "INSERT INTO `audit_logs` (`actor_user_id`, `action`, `subject_type`, `subject_id`, `change_summary_json`, `ip_address`)
         VALUES (?, 'ADMIN_INITIALIZED', 'users', ?, ?, 'CLI')",
        [$adminId, $adminId, json_encode(['email' => $email, 'name' => $name, 'role' => 'admin'])]
    );

    Database::commit();

    echo "\n[SUCCESS] Administrator account initialized successfully!\n";
    echo "  User ID: {$adminId}\n";
    echo "  Name:    {$name}\n";
    echo "  Email:   {$email}\n";
    echo "  Role:    admin\n";
    echo "  Status:  active\n";
    echo "========================================================\n";

} catch (\Throwable $e) {
    if (Database::getConnection()->inTransaction()) {
        Database::rollBack();
    }
    echo "[ERROR] Failed to initialize admin account: " . $e->getMessage() . "\n";
    exit(1);
}
