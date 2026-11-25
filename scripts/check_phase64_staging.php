<?php

$pdo = new PDO('mysql:host=127.0.0.1;dbname=smartstock_phase64_staging', 'root', '');
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
echo 'tables='.count($tables).PHP_EOL;
echo in_array('customer_receipts', $tables, true) ? "customer_receipts=yes\n" : "customer_receipts=no\n";
$mig = $pdo->query("SELECT migration FROM migrations WHERE migration LIKE '%phase64%' OR migration LIKE '%140000%'")->fetchAll(PDO::FETCH_COLUMN);
echo 'phase64 migrations: '.implode(',', $mig ?: ['none']).PHP_EOL;
