<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.database' => 'smart-invetory',
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
]);
DB::purge('mysql');
DB::reconnect('mysql');

echo 'DB='.DB::connection()->getDatabaseName().PHP_EOL;
if (Schema::hasTable('supplier_bills') && Schema::hasTable('supplier_payments')) {
    echo "Phase 6.5 tables already present\n";
    exit(0);
}

$status = $kernel->call('migrate', [
    '--force' => true,
    '--path' => 'database/migrations/2026_11_24_160000_phase65_accounts_payable.php',
]);
echo $kernel->output();
echo 'supplier_bills='.(Schema::hasTable('supplier_bills') ? 'yes' : 'no').PHP_EOL;
echo 'supplier_payments='.(Schema::hasTable('supplier_payments') ? 'yes' : 'no').PHP_EOL;
exit($status);
