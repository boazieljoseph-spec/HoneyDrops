<?php
// Usage: php scripts/import_mysql_to_sqlite.php
// Copies every table (except `migrations`) from local MySQL into SQLite.

$mysql = new PDO(
    'mysql:host=127.0.0.1;port=3306;dbname=honeydropsdb;charset=utf8mb4',
    'root',
    '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$sqlitePath = __DIR__ . '/../database/database.sqlite';
$sqlite = new PDO('sqlite:' . $sqlitePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$sqlite->exec('PRAGMA foreign_keys = OFF');
$sqlite->exec('PRAGMA journal_mode = WAL');

// Tables in honeydropsdb
$tablesStmt = $mysql->query("SHOW TABLES");
$tables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

foreach ($tables as $table) {
    if ($table === 'migrations') {
        echo "skip migrations (already populated by migrate)\n";
        continue;
    }

    // Check target table exists
    $exists = $sqlite->query("SELECT name FROM sqlite_master WHERE type='table' AND name=" . $sqlite->quote($table))->fetch();
    if (! $exists) {
        echo "WARN: target table $table does not exist in sqlite, skipping\n";
        continue;
    }

    // Truncate target
    $sqlite->exec('DELETE FROM ' . $table);

    // Get column names from MySQL
    $colsStmt = $mysql->query("SHOW COLUMNS FROM `$table`");
    $columns = $colsStmt->fetchAll(PDO::FETCH_COLUMN);
    $colList = implode(', ', array_map(fn($c) => '"' . $c . '"', $columns));
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));

    $select = $mysql->query("SELECT * FROM `$table`");
    $insert = $sqlite->prepare("INSERT INTO \"$table\" ($colList) VALUES ($placeholders)");

    $count = 0;
    while ($row = $select->fetch(PDO::FETCH_NUM)) {
        $insert->execute($row);
        $count++;
    }
    echo "imported $count rows into $table\n";
}

// Fix autoincrement sequences
foreach ($tables as $table) {
    if ($table === 'migrations') continue;
    try {
        $max = $sqlite->query("SELECT MAX(id) FROM \"$table\"")->fetchColumn();
        if ($max !== null) {
            // ensure sqlite_sequence row exists
            $sqlite->exec("INSERT OR REPLACE INTO sqlite_sequence(name, seq) VALUES ('$table', $max)");
        }
    } catch (\Throwable $e) {
        // table has no id column; ignore
    }
}

echo "done\n";
