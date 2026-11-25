<?php

/**
 * MariaDB staging verification for Phase 6.4.
 * Recreates smartstock_phase64_staging, migrates, then checks allocation integrity + FOR UPDATE.
 */

declare(strict_types=1);

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\CustomerReceiptService;
use App\Services\Accounting\FiscalPeriodService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

$rootPdo = new PDO('mysql:host=127.0.0.1', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootPdo->exec('DROP DATABASE IF EXISTS smartstock_phase64_staging');
$rootPdo->exec('CREATE DATABASE smartstock_phase64_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo "Recreated smartstock_phase64_staging\n";

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.database' => 'smartstock_phase64_staging',
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
]);
DB::purge('mysql');
DB::reconnect('mysql');

echo 'DB='.DB::connection()->getDatabaseName().' driver='.DB::getDriverName().PHP_EOL;

$migrate = Artisan::call('migrate', ['--force' => true]);
echo Artisan::output();
if ($migrate !== 0) {
    fwrite(STDERR, "migrate failed\n");
    exit(1);
}

if (! Schema::hasTable('customer_receipts')) {
    fwrite(STDERR, "customer_receipts missing after migrate\n");
    exit(1);
}

$admin = User::query()->create([
    'name' => 'AR Staging',
    'email' => 'ar-staging@example.com',
    'password' => 'password',
    'role' => 'admin',
    'is_active' => true,
]);
$role = Role::query()->create(['slug' => 'ar_staging', 'name' => 'AR Staging', 'is_active' => true]);
$perms = [];
foreach ([
    'customer_receipts.create', 'customer_receipts.post', 'customer_receipts.allocate', 'customer_receipts.reverse',
    'journals.create', 'journals.post', 'journals.reverse',
    'bank_accounts.create', 'bank_accounts.manage',
    'accounts.create', 'accounts.manage', 'fiscal_years.manage',
] as $slug) {
    [$module] = explode('.', $slug, 2);
    $perms[] = Permission::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $slug, 'module' => $module, 'description' => $slug]
    )->id;
}
$role->permissions()->sync($perms);
$admin->roles()->sync([$role->id]);
Auth::login($admin->fresh(['roles.permissions']));

app(AccountingFoundationSeeder::class)->run();
app(FiscalPeriodService::class)->createFiscalYear([
    'name' => 'FY 2025-27',
    'starts_on' => '2025-04-01',
    'ends_on' => '2027-03-31',
], $admin);

$bankGl = ChartOfAccount::query()->where('code', '1111')->firstOrFail();
$bank = app(BankAccountService::class)->create([
    'name' => 'Concurrency Bank',
    'account_type' => BankAccount::TYPE_BANK,
    'chart_of_account_id' => $bankGl->id,
    'opening_balance' => '0',
    'opening_balance_date' => '2025-04-01',
], $admin);

$wh = Warehouse::query()->create(['name' => 'STG', 'code' => 'STG', 'is_active' => true]);
$customer = Customer::query()->create(['code' => 'C-STG', 'name' => 'Staging Cust', 'is_active' => true]);
$invoice = SalesInvoice::createTrusted([
    'invoice_number' => 'INV-STG-1',
    'customer_id' => $customer->id,
    'warehouse_id' => $wh->id,
    'created_by' => $admin->id,
    'status' => SalesInvoice::STATUS_SUBMITTED,
    'invoice_date' => '2025-05-01',
    'due_date' => '2025-06-01',
    'total' => '100.00',
    'amount_paid' => 0,
]);

$receipts = app(CustomerReceiptService::class);
$posted = $receipts->post($receipts->createDraft([
    'customer_id' => $customer->id,
    'bank_account_id' => $bank->id,
    'receipt_date' => '2025-05-10',
    'amount' => '100.00',
    'payment_method' => 'bank_transfer',
], $admin), $admin);

echo "Advance posted {$posted->receipt_number} unallocated={$posted->unallocatedAmount()}\n";

$success = 0;
$rejected = 0;

try {
    $receipts->allocate($posted->fresh(), [
        ['sales_invoice_id' => $invoice->id, 'amount' => '80.00'],
    ], $admin);
    $success++;
    echo "allocate#1 OK 80\n";
} catch (ValidationException $e) {
    $rejected++;
    echo 'allocate#1 FAIL '.json_encode($e->errors()).PHP_EOL;
}

try {
    $receipts->allocate($posted->fresh(), [
        ['sales_invoice_id' => $invoice->id, 'amount' => '80.00'],
    ], $admin);
    $success++;
    echo "allocate#2 OK 80 (UNEXPECTED)\n";
} catch (ValidationException $e) {
    $rejected++;
    echo "allocate#2 rejected as expected\n";
}

$posted->refresh();
$invoice->refresh();
echo "allocated_amount={$posted->allocated_amount} unallocated={$posted->unallocatedAmount()} invoice_paid={$invoice->amount_paid}\n";

$bankBalance = app(BankAccountService::class)->calculateBalance($bank->fresh());
$reconcile = app(BankAccountService::class)->balancesReconcile($bank->fresh());
echo "bank_balance={$bankBalance} reconcile=".($reconcile ? 'yes' : 'no').PHP_EOL;

$ok = Money::equal($posted->allocated_amount, '80.00')
    && Money::equal($posted->unallocatedAmount(), '20.00')
    && Money::equal($invoice->amount_paid, '80.00')
    && $success === 1
    && $rejected === 1
    && Money::equal($bankBalance, '100.00')
    && $reconcile;

$pdo2 = new PDO(
    'mysql:host=127.0.0.1;dbname=smartstock_phase64_staging',
    'root',
    '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo2->beginTransaction();
$pdo2->query('SELECT id FROM customer_receipts WHERE id = '.(int) $posted->id.' FOR UPDATE');
$row = DB::selectOne('SELECT id, allocated_amount FROM customer_receipts WHERE id = ?', [$posted->id]);
$pdo2->commit();
echo 'FOR UPDATE dual-connection OK id='.$row->id.PHP_EOL;

echo $ok ? "PASS Phase 6.4 MariaDB allocation integrity\n" : "FAIL Phase 6.4 MariaDB checks\n";
exit($ok ? 0 : 1);
