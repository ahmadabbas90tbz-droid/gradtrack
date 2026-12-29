<?php

// Check CLI execution
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die("Access denied. Migrations can only be executed via CLI.\n");
}

require_once dirname(__DIR__) . '/app/Core/Config.php';
require_once dirname(__DIR__) . '/app/Core/Database.php';

use App\Core\Config;
use App\Core\Database;

// Load environment variables
Config::loadEnv(dirname(__DIR__) . '/.env');

$dbName = Config::get('database.database', 'gradtrack_db');

echo "========================================================\n";
echo " GradTrack Database Migration & Schema Runner\n";
echo " Target Database: {$dbName}\n";
echo " Timezone: " . Config::get('app.timezone', 'Asia/Karachi') . "\n";
echo "========================================================\n\n";

try {
    // 1. Ensure database exists
    echo "[1/4] Checking database existence...\n";
    $adminPdo = Database::getAdminConnection();
    $adminPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    echo "  -> Database `{$dbName}` verified/created successfully.\n\n";

    // 2. Connect to the specific database
    echo "[2/4] Connecting to `{$dbName}`...\n";
    $pdo = Database::getConnection();

    // Create migrations log table if not exists
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `migrations` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `migration` VARCHAR(255) NOT NULL UNIQUE,
            `batch` INT UNSIGNED NOT NULL,
            `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // 3. Scan and execute consolidated base schema (for fresh DB) and/or incremental migration files
    echo "[3/4] Processing schema definition...\n";
    $migrationDir = __DIR__ . '/migrations';
    $files = is_dir($migrationDir) ? glob("{$migrationDir}/*.sql") : [];
    $existingTableCount = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$dbName}' AND table_type = 'BASE TABLE'")->fetchColumn();
    $singleFile = file_exists(__DIR__ . '/gradtrack_complete_database.sql')
        ? __DIR__ . '/gradtrack_complete_database.sql'
        : (file_exists(__DIR__ . '/database.sql') ? __DIR__ . '/database.sql' : null);

    if ($existingTableCount < 70 && $singleFile) {
        $fileName = basename($singleFile);
        echo "  - Fresh database detected ({$existingTableCount} tables). Importing consolidated schema ({$fileName})...\n";
        $sql = file_get_contents($singleFile);
        $pdo->exec($sql);
        echo "    -> Completed {$fileName}\n";
    }

    if (!empty($files)) {
        sort($files);
        $executedMigrations = $pdo->query("SELECT `migration` FROM `migrations`")->fetchAll(PDO::FETCH_COLUMN);
        $batch = (int)$pdo->query("SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`")->fetchColumn();

        $newMigrationsCount = 0;
        foreach ($files as $file) {
            $migrationName = basename($file);
            if (in_array($migrationName, $executedMigrations, true)) {
                echo "  - [SKIPPED] {$migrationName} (already executed)\n";
                continue;
            }

            echo "  - [RUNNING] {$migrationName}...\n";
            $sql = file_get_contents($file);
            $pdo->exec($sql);

            $stmt = $pdo->prepare("INSERT INTO `migrations` (`migration`, `batch`) VALUES (?, ?)");
            $stmt->execute([$migrationName, $batch]);

            echo "    -> Completed {$migrationName}\n";
            $newMigrationsCount++;
        }

        if ($newMigrationsCount === 0) {
            echo "  -> All migrations are up to date.\n";
        }
    } elseif ($existingTableCount >= 70) {
        echo "  -> Database `{$dbName}` already contains {$existingTableCount} tables. Schema is fully up to date.\n";
    } elseif (!$singleFile) {
        echo "  -> Warning: No migration files or consolidated database schema found.\n";
    }
    echo "\n";

    // 4. Verification and table count
    echo "[4/4] Verifying created tables in `{$dbName}`...\n";
    $stmt = $pdo->query("
        SELECT table_name 
        FROM information_schema.tables 
        WHERE table_schema = '{$dbName}' AND table_type = 'BASE TABLE'
        ORDER BY table_name;
    ");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo "  Total Base Tables Found: " . count($tables) . "\n";
    foreach ($tables as $index => $table) {
        printf("  [%02d] %s\n", $index + 1, $table);
    }

    echo "\n========================================================\n";
    echo " Schema verification complete! System is ready.\n";
    echo "========================================================\n";

} catch (\Throwable $e) {
    echo "\n[ERROR] Migration/Schema import failed:\n";
    echo $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
