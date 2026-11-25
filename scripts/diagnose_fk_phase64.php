<?php

$pdo = new PDO('mysql:host=127.0.0.1;dbname=smart-invetory', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

foreach (['bank_accounts', 'customers', 'customer_receipts', 'journal_entries', 'users', 'bank_transactions'] as $t) {
    $exists = $pdo->query("SHOW TABLES LIKE ".$pdo->quote($t))->fetch();
    echo $t.': '.($exists ? 'yes' : 'NO').PHP_EOL;
    if ($exists) {
        $cols = $pdo->query("SHOW COLUMNS FROM `$t` WHERE Field IN ('id')")->fetch(PDO::FETCH_ASSOC);
        $status = $pdo->query("SHOW TABLE STATUS LIKE ".$pdo->quote($t))->fetch(PDO::FETCH_ASSOC);
        echo '  id='.json_encode($cols).' engine='.$status['Engine'].' collate='.$status['Collation'].PHP_EOL;
    }
}

$migs = $pdo->query("SELECT migration FROM migrations WHERE migration LIKE '%phase63%' OR migration LIKE '%phase64%'")->fetchAll(PDO::FETCH_COLUMN);
echo 'migrations: '.implode(', ', $migs ?: ['none']).PHP_EOL;
