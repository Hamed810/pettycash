<?php
$pdo = new PDO("mysql:host=db;dbname=nextcloud_iso_test", "nextcloud", "nextcloud");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Get all pettycash tables
$tables = [];
$stmt = $pdo->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'pettycash_%' ORDER BY TABLE_NAME");
while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
    $tables[] = $row[0];
}
echo "TABLES:" . implode(",", $tables) . PHP_EOL;

// For each table, get columns
foreach ($tables as $table) {
    echo "=== TABLE: $table ===" . PHP_EOL;
    $cols = $pdo->query("
        SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_MAXIMUM_LENGTH, NUMERIC_PRECISION, NUMERIC_SCALE, EXTRA, COLUMN_TYPE
        FROM INFORMATION_SCHEMA.COLUMNS 
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' 
        ORDER BY ORDINAL_POSITION
    ");
    while ($c = $cols->fetch(PDO::FETCH_ASSOC)) {
        echo "  COL: " . json_encode($c) . PHP_EOL;
    }

    // Primary key
    $pk = $pdo->query("
        SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.STATISTICS 
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND INDEX_NAME = 'PRIMARY' 
        ORDER BY SEQ_IN_INDEX
    ");
    $pkCols = [];
    while ($r = $pk->fetch(PDO::FETCH_NUM)) {
        $pkCols[] = $r[0];
    }
    echo "  PK: " . implode(",", $pkCols) . PHP_EOL;

    // Indexes (non-primary)
    $idxs = $pdo->query("
        SELECT DISTINCT INDEX_NAME, NON_UNIQUE FROM INFORMATION_SCHEMA.STATISTICS 
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND INDEX_NAME != 'PRIMARY'
        ORDER BY INDEX_NAME
    ");
    while ($i = $idxs->fetch(PDO::FETCH_ASSOC)) {
        $idxName = $i['INDEX_NAME'];
        $colsStmt = $pdo->query("
            SELECT COLUMN_NAME, SEQ_IN_INDEX FROM INFORMATION_SCHEMA.STATISTICS 
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND INDEX_NAME = '$idxName'
            ORDER BY SEQ_IN_INDEX
        ");
        $idxCols = [];
        while ($c = $colsStmt->fetch(PDO::FETCH_NUM)) {
            $idxCols[] = $c[0];
        }
        echo "  IDX: $idxName (unique=" . ($i['NON_UNIQUE'] == 0 ? 'yes' : 'no') . ") cols=" . implode(",", $idxCols) . PHP_EOL;
    }

    // Foreign keys
    $fks = $pdo->query("
        SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table' AND REFERENCED_TABLE_NAME IS NOT NULL
        ORDER BY CONSTRAINT_NAME, COLUMN_NAME
    ");
    while ($f = $fks->fetch(PDO::FETCH_ASSOC)) {
        echo "  FK: " . json_encode($f) . PHP_EOL;
    }

    // Check constraints (MySQL 8+/MariaDB 10.2+)
    $checks = $pdo->query("
        SELECT CONSTRAINT_NAME, CLAUSE FROM INFORMATION_SCHEMA.CHECK_CONSTRAINTS 
        WHERE CONSTRAINT_SCHEMA = DATABASE()
    ");
    $foundCheck = false;
    while ($c = $checks->fetch(PDO::FETCH_ASSOC)) {
        // CHECK_CONSTRAINTS is global, need to find which table - this is tricky in MariaDB
        // Let's skip for now, check via table_constraints
    }
}

echo PHP_EOL . "=== CHECK CONSTRAINTS ===" . PHP_EOL;
$checks = $pdo->query("
    SELECT CONSTRAINT_NAME, CONSTRAINT_SCHEMA, TABLE_NAME, CLAUSE 
    FROM INFORMATION_SCHEMA.CHECK_CONSTRAINTS 
    WHERE CONSTRAINT_SCHEMA = DATABASE()
");
while ($c = $checks->fetch(PDO::FETCH_ASSOC)) {
    echo "  CHECK: " . json_encode($c) . PHP_EOL;
}
