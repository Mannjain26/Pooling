<?php
/**
 * Run schema.sql against the Carpooling database.
 * Execute once: php database/migrate.php
 */
$pdo = new PDO(
    'mysql:host=localhost;port=3306;dbname=Carpooling;charset=utf8mb4',
    'root', 'root',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$sql = file_get_contents(__DIR__ . '/schema.sql');

// Remove comment lines and split on semicolons more carefully
// Execute line by line using multi-query approach
$pdo->exec($sql);

echo "Schema applied.\n";

// Verify tables
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo "Tables in Carpooling: " . (empty($tables) ? "(none)" : implode(', ', $tables)) . "\n";

// Show row counts
foreach ($tables as $t) {
    $count = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    echo "  $t: $count rows\n";
}
