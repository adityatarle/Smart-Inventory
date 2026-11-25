<?php

$pdo = new PDO('mysql:host=127.0.0.1;dbname=smartstock_phase64_staging', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$pdo->exec('DELETE FROM migrations WHERE migration = "2026_11_24_140000_phase64_accounts_receivable"');
$pdo->exec('DROP TABLE IF EXISTS customer_receipt_allocations');
$pdo->exec('DROP TABLE IF EXISTS customer_receipts');

echo "Cleared phase64 migration record and tables.\n";

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.database' => 'smartstock_phase64_staging',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
]);

Illuminate\Support\Facades\DB::purge('mysql');
Illuminate\Support\Facades\DB::reconnect('mysql');

$status = $kernel->call('migrate', ['--force' => true, '--path' => 'database/migrations/2026_11_24_140000_phase64_accounts_receivable.php']);
echo $kernel->output();

$tables = Illuminate\Support\Facades\DB::select('SHOW TABLES LIKE "customer_receipt%"');
echo 'receipt tables: '.count($tables).PHP_EOL;
foreach ($tables as $t) {
    echo json_encode($t).PHP_EOL;
}
exit($status);
