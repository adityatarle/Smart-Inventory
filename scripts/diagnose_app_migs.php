<?php

$pdo = new PDO('mysql:host=127.0.0.1;dbname=smart-invetory', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rows = $pdo->query('SELECT migration FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
echo 'count='.count($rows).PHP_EOL;
foreach ($rows as $r) {
    if (str_contains($r, 'phase6') || str_contains($r, '2026_11_24') || str_contains($r, '2026_11_23_23')) {
        echo $r.PHP_EOL;
    }
}
echo "--- last 8 ---\n";
foreach (array_slice($rows, -8) as $r) {
    echo $r.PHP_EOL;
}

$cols = $pdo->query('SHOW CREATE TABLE customer_receipts')->fetch(PDO::FETCH_ASSOC);
echo "\nCREATE:\n".$cols['Create Table'].PHP_EOL;
