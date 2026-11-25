<?php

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

echo 'Migrating '.Illuminate\Support\Facades\DB::connection()->getDatabaseName().PHP_EOL;
$status = $kernel->call('migrate', ['--force' => true]);
echo $kernel->output();
exit($status);
