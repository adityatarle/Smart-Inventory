<?php

/**
 * Additive migrate of Phase 6.3 + 6.4 onto operational smart-invetory.
 * Drops only incomplete customer_receipts leftovers from a failed partial migrate.
 * Does not truncate operational data.
 */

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

// Incomplete failed migration artifact (no bank FK / no allocations table).
if (Schema::hasTable('customer_receipts') && ! Schema::hasTable('bank_accounts')) {
    echo "Dropping incomplete customer_receipts (phase 6.3 not present yet)\n";
    Schema::dropIfExists('customer_receipt_allocations');
    // May lack FKs; disable checks briefly.
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    Schema::dropIfExists('customer_receipts');
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    DB::table('migrations')->where('migration', '2026_11_24_140000_phase64_accounts_receivable')->delete();
}

$paths = [
    'database/migrations/2026_11_24_100000_phase63_bank_cash_management.php',
    'database/migrations/2026_11_24_140000_phase64_accounts_receivable.php',
];

foreach ($paths as $path) {
    $name = basename($path, '.php');
    $done = DB::table('migrations')->where('migration', $name)->exists();
    if ($done && (
        ($name === '2026_11_24_100000_phase63_bank_cash_management' && Schema::hasTable('bank_accounts'))
        || ($name === '2026_11_24_140000_phase64_accounts_receivable' && Schema::hasTable('customer_receipts'))
    )) {
        echo "SKIP {$name} (already applied)\n";
        continue;
    }
    if ($done && ! Schema::hasTable('bank_accounts') && str_contains($name, 'phase63')) {
        DB::table('migrations')->where('migration', $name)->delete();
        echo "Cleared stale {$name} migration row\n";
    }
    if ($done && ! Schema::hasTable('customer_receipts') && str_contains($name, 'phase64')) {
        DB::table('migrations')->where('migration', $name)->delete();
        echo "Cleared stale {$name} migration row\n";
    }

    echo "Migrating {$name}\n";
    $status = $kernel->call('migrate', ['--force' => true, '--path' => $path]);
    echo $kernel->output();
    if ($status !== 0) {
        exit($status);
    }
}

echo 'bank_accounts='.(Schema::hasTable('bank_accounts') ? 'yes' : 'no').PHP_EOL;
echo 'customer_receipts='.(Schema::hasTable('customer_receipts') ? 'yes' : 'no').PHP_EOL;
echo 'customer_receipt_allocations='.(Schema::hasTable('customer_receipt_allocations') ? 'yes' : 'no').PHP_EOL;
