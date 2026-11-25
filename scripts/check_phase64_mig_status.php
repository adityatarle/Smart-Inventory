<?php

$pdo = new PDO('mysql:host=127.0.0.1;dbname=smartstock_phase64_staging', 'root', '');
$rows = $pdo->query('SELECT id, migration, batch FROM migrations ORDER BY id DESC LIMIT 15')->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $row) {
    echo $row['id'].' | '.$row['migration'].' | batch '.$row['batch'].PHP_EOL;
}
echo '--- files ---'.PHP_EOL;
foreach (glob(__DIR__.'/../database/migrations/*phase64*') as $f) {
    echo basename($f).PHP_EOL;
}
