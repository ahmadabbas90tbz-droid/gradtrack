<?php

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

header('Content-Type: text/html; charset=utf-8');

$candidatePaths = [
    __DIR__ . '/../.env',
    __DIR__ . '/.env',
    __DIR__ . '/../.env.production',
    __DIR__ . '/.env.production',
    dirname(__DIR__, 2) . '/.env',
];

$envFile = null;
foreach ($candidatePaths as $p) {
    if (file_exists($p)) {
        $envFile = $p;
        break;
    }
}

if (!$envFile) {
    die("<h3>Error: No .env or .env.production file found in checked directories.</h3>");
}

$envLines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$env = [];
foreach ($envLines as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) continue;
    if (str_contains($line, '=')) {
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        $env[$k] = $v;
    }
}

$host = $env['DB_HOST'] ?? '127.0.0.1';
$port = (int)($env['DB_PORT'] ?? 3306);
$db   = $env['DB_DATABASE'] ?? '';
$user = $env['DB_USERNAME'] ?? '';
$pass = $env['DB_PASSWORD'] ?? '';

echo "<!DOCTYPE html><html><head><title>Database Connection Diagnostic</title>";
echo "<style>body{font-family:sans-serif;max-width:700px;margin:40px auto;padding:20px;background:#f8fafc;color:#1e293b;}";
echo ".card{background:#fff;padding:25px;border-radius:12px;box-shadow:0 4px 6px -1px rgba(0,0,0,0.1);border:1px solid #e2e8f0;}";
echo ".badge{padding:4px 8px;border-radius:4px;font-weight:bold;} .badge-ok{background:#dcfce7;color:#166534;} .badge-err{background:#fee2e2;color:#991b1b;}</style></head><body>";
echo "<div class='card'>";
echo "<h2>GradTrack Live Database Diagnostic</h2>";
echo "<p><strong>Loaded Config File:</strong> <code>" . htmlspecialchars(basename($envFile)) . "</code></p>";
echo "<ul>";
echo "<li><strong>DB_HOST:</strong> <code>" . htmlspecialchars($host) . "</code></li>";
echo "<li><strong>DB_PORT:</strong> <code>" . htmlspecialchars((string)$port) . "</code></li>";
echo "<li><strong>DB_DATABASE:</strong> <code>" . htmlspecialchars($db) . "</code></li>";
echo "<li><strong>DB_USERNAME:</strong> <code>" . htmlspecialchars($user) . "</code></li>";
echo "<li><strong>DB_PASSWORD:</strong> <code>" . (strlen($pass) > 0 ? "Configured (" . strlen($pass) . " chars)" : "EMPTY!") . "</code></li>";
echo "</ul>";

echo "<h3>Connection Test Result:</h3>";

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
    $start = microtime(true);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $duration = round((microtime(true) - $start) * 1000, 2);

    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $tableCount = count($tables);

    echo "<p><span class='badge badge-ok'>SUCCESS (Connected in {$duration} ms)</span></p>";
    echo "<p>MySQL Server Version: <strong>" . htmlspecialchars($pdo->getAttribute(PDO::ATTR_SERVER_VERSION)) . "</strong></p>";
    echo "<p>Database contains <strong>{$tableCount}</strong> tables.</p>";

    if ($tableCount === 0) {
        echo "<p style='color:#b45309;'>⚠️ Warning: The database is connected but has 0 tables! Please import <code>gradtrack_production.sql</code>.</p>";
    } else {
        echo "<p style='color:#166534;'>✅ All database checks passed! Registration and login can now be performed.</p>";
    }

} catch (\Throwable $e) {
    echo "<p><span class='badge badge-err'>CONNECTION FAILED</span></p>";
    echo "<div style='background:#fef2f2;border:1px solid #f87171;padding:15px;border-radius:8px;color:#991b1b;font-family:monospace;margin-top:10px;'>";
    echo "<strong>Error Message:</strong><br>" . htmlspecialchars($e->getMessage()) . "<br><br>";
    echo "<strong>Error Code:</strong> " . htmlspecialchars((string)$e->getCode());
    echo "</div>";

    echo "<h4 style='margin-top:20px;'>Common Solutions on ALC Hosting / cPanel:</h4>";
    echo "<ol>";
    echo "<li>If error is <strong>Access Denied (1045)</strong>: Verify your MySQL password in cPanel/vPanel.</li>";
    echo "<li>If error is <strong>Connection Timed Out (2002)</strong>: Verify DB_HOST in your cPanel dashboard (e.g. <code>sql304.alchosting.xyz</code>).</li>";
    echo "<li>If error is <strong>Too Many Connections (1203)</strong>: ALC Hosting / free hosting limit active MySQL connections per hour; wait 5 minutes and retry.</li>";
    echo "</ol>";
}

echo "</div></body></html>";
