<?php

declare(strict_types=1);

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\SupplierBillService;
use App\Services\Accounting\SupplierPaymentService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

$rootPdo = new PDO('mysql:host=127.0.0.1', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootPdo->exec('DROP DATABASE IF EXISTS smartstock_phase65_staging');
$rootPdo->exec('CREATE DATABASE smartstock_phase65_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo "Recreated smartstock_phase65_staging\n";

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.database' => 'smartstock_phase65_staging',
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
]);
DB::purge('mysql');
DB::reconnect('mysql');

echo 'DB='.DB::connection()->getDatabaseName().PHP_EOL;
Artisan::call('migrate', ['--force' => true]);
echo Artisan::output();

if (! Schema::hasTable('supplier_bills') || ! Schema::hasTable('supplier_payments')) {
    fwrite(STDERR, "AP tables missing\n");
    exit(1);
}

$admin = User::query()->create([
    'name' => 'AP Staging',
    'email' => 'ap-staging@example.com',
    'password' => 'password',
    'role' => 'admin',
    'is_active' => true,
]);
$role = Role::query()->create(['slug' => 'ap_staging', 'name' => 'AP Staging', 'is_active' => true]);
$perms = [];
foreach ([
    'supplier_bills.create', 'supplier_bills.post', 'supplier_payments.create', 'supplier_payments.post', 'supplier_payments.allocate',
    'journals.create', 'journals.post', 'journals.reverse',
    'bank_accounts.create', 'bank_accounts.manage', 'accounts.create', 'accounts.manage', 'fiscal_years.manage',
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
    'name' => 'AP Conc Bank',
    'account_type' => BankAccount::TYPE_BANK,
    'chart_of_account_id' => $bankGl->id,
    'opening_balance' => '5000',
    'opening_balance_date' => '2025-04-01',
], $admin);

Warehouse::query()->create(['name' => 'STG', 'code' => 'STG65', 'is_active' => true]);
$supplier = Supplier::query()->create(['code' => 'S65', 'name' => 'Staging Supplier', 'is_active' => true]);

$bills = app(SupplierBillService::class);
$payments = app(SupplierPaymentService::class);

$bill = $bills->post($bills->createDraft([
    'supplier_id' => $supplier->id,
    'supplier_invoice_number' => 'STG-INV-1',
    'bill_date' => '2025-05-10',
    'items' => [['description' => 'Svc', 'quantity' => 1, 'unit_price' => '100.00', 'line_type' => 'expense']],
], $admin), $admin);

$posted = $payments->post($payments->createDraft([
    'supplier_id' => $supplier->id,
    'bank_account_id' => $bank->id,
    'payment_date' => '2025-05-11',
    'amount' => '100.00',
    'payment_method' => 'bank_transfer',
], $admin), $admin);

$success = 0;
$rejected = 0;
try {
    $payments->allocate($posted->fresh(), [['supplier_bill_id' => $bill->id, 'amount' => '80.00']], $admin);
    $success++;
    echo "allocate#1 OK\n";
} catch (ValidationException $e) {
    $rejected++;
    echo 'allocate#1 FAIL '.json_encode($e->errors()).PHP_EOL;
}

try {
    $payments->allocate($posted->fresh(), [['supplier_bill_id' => $bill->id, 'amount' => '80.00']], $admin);
    $success++;
    echo "allocate#2 unexpected OK\n";
} catch (ValidationException $e) {
    $rejected++;
    echo "allocate#2 rejected as expected\n";
}

$posted->refresh();
$bill->refresh();
$bankBalance = app(BankAccountService::class)->calculateBalance($bank->fresh());
$reconcile = app(BankAccountService::class)->balancesReconcile($bank->fresh());

$pdo2 = new PDO('mysql:host=127.0.0.1;dbname=smartstock_phase65_staging', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo2->beginTransaction();
$pdo2->query('SELECT id FROM supplier_payments WHERE id = '.(int) $posted->id.' FOR UPDATE');
$row = DB::selectOne('SELECT id, allocated_amount FROM supplier_payments WHERE id = ?', [$posted->id]);
$pdo2->commit();

$ok = Money::equal($posted->allocated_amount, '80.00')
    && Money::equal($posted->unallocatedAmount(), '20.00')
    && Money::equal($bill->amount_paid, '80.00')
    && $success === 1 && $rejected === 1
    && Money::equal($bankBalance, '4900.00')
    && $reconcile
    && $bill->status === SupplierBill::STATUS_PARTIALLY_PAID;

echo "allocated={$posted->allocated_amount} bill_paid={$bill->amount_paid} bank={$bankBalance} for_update_id={$row->id}\n";
echo $ok ? "PASS Phase 6.5 MariaDB allocation integrity\n" : "FAIL Phase 6.5 MariaDB checks\n";
exit($ok ? 0 : 1);
