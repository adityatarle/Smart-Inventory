<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\PurchaseDebitNoteService;
use App\Services\Accounting\SalesCreditNoteService;
use App\Services\Accounting\SupplierBillService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

$rootPdo = new PDO('mysql:host=127.0.0.1', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootPdo->exec('DROP DATABASE IF EXISTS smartstock_phase66_staging');
$rootPdo->exec('CREATE DATABASE smartstock_phase66_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo "Recreated smartstock_phase66_staging\n";

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.database' => 'smartstock_phase66_staging',
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
]);
DB::purge('mysql');
DB::reconnect('mysql');

echo 'DB='.DB::connection()->getDatabaseName().PHP_EOL;
Artisan::call('migrate', ['--force' => true]);
echo Artisan::output();

if (! Schema::hasTable('sales_credit_notes') || ! Schema::hasTable('purchase_debit_notes')) {
    fwrite(STDERR, "Phase 6.6 tables missing\n");
    exit(1);
}
if (! Schema::hasColumn('sales_invoices', 'amount_credited') || ! Schema::hasColumn('supplier_bills', 'amount_debited')) {
    fwrite(STDERR, "amount_credited/amount_debited columns missing\n");
    exit(1);
}

$admin = User::query()->create([
    'name' => 'CN Staging',
    'email' => 'cn-staging@example.com',
    'password' => 'password',
    'role' => 'admin',
    'is_active' => true,
]);
$role = Role::query()->create(['slug' => 'cn_staging', 'name' => 'CN Staging', 'is_active' => true]);
$perms = [];
foreach ([
    'sales_credit_notes.create', 'sales_credit_notes.post', 'sales_credit_notes.update', 'sales_credit_notes.reverse',
    'purchase_debit_notes.create', 'purchase_debit_notes.post', 'purchase_debit_notes.update', 'purchase_debit_notes.reverse',
    'supplier_bills.create', 'supplier_bills.post',
    'journals.create', 'journals.post', 'journals.reverse',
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

$warehouse = Warehouse::query()->create(['name' => 'STG66', 'code' => 'STG66', 'is_active' => true]);
$customer = Customer::query()->create(['code' => 'C66', 'name' => 'Staging Customer', 'is_active' => true]);
$supplier = Supplier::query()->create(['code' => 'S66', 'name' => 'Staging Supplier', 'is_active' => true]);

$invoice = SalesInvoice::createTrusted([
    'invoice_number' => 'INV-STG-66',
    'customer_id' => $customer->id,
    'warehouse_id' => $warehouse->id,
    'created_by' => $admin->id,
    'status' => SalesInvoice::STATUS_SUBMITTED,
    'invoice_date' => '2025-05-01',
    'due_date' => '2025-05-31',
    'total' => Money::round('100.00'),
    'amount_paid' => 0,
    'amount_credited' => 0,
]);

$creditNotes = app(SalesCreditNoteService::class);
$cn = $creditNotes->post($creditNotes->createDraft([
    'customer_id' => $customer->id,
    'credit_note_date' => '2025-05-10',
    'items' => [['description' => 'Staging CN', 'quantity' => 1, 'unit_price' => '100.00']],
], $admin), $admin);

$ok = 0;
$fail = 0;
for ($i = 0; $i < 2; $i++) {
    try {
        $creditNotes->apply($cn->fresh(), [
            ['sales_invoice_id' => $invoice->id, 'amount' => '100.00'],
        ], $admin);
        $ok++;
    } catch (ValidationException) {
        $fail++;
    }
}

echo "CN apply ok={$ok} fail={$fail}\n";
if ($ok !== 1 || $fail !== 1) {
    fwrite(STDERR, "Expected exactly one successful concurrent CN application\n");
    exit(1);
}
if (! Money::equal($invoice->fresh()->amount_credited, '100.00')) {
    fwrite(STDERR, "Invoice amount_credited mismatch\n");
    exit(1);
}

$bills = app(SupplierBillService::class);
$bill = $bills->post($bills->createDraft([
    'supplier_id' => $supplier->id,
    'supplier_invoice_number' => 'SUP-STG-66',
    'bill_date' => '2025-05-11',
    'items' => [['description' => 'Svc', 'quantity' => 1, 'unit_price' => '80.00', 'line_type' => 'expense']],
], $admin), $admin);

$debitNotes = app(PurchaseDebitNoteService::class);
$dnA = $debitNotes->createDraft([
    'supplier_id' => $supplier->id,
    'supplier_bill_id' => $bill->id,
    'debit_note_date' => '2025-05-12',
    'items' => [['description' => 'A', 'quantity' => 1, 'unit_price' => '50.00', 'line_type' => 'expense']],
], $admin);
$dnB = $debitNotes->createDraft([
    'supplier_id' => $supplier->id,
    'supplier_bill_id' => $bill->id,
    'debit_note_date' => '2025-05-12',
    'items' => [['description' => 'B', 'quantity' => 1, 'unit_price' => '50.00', 'line_type' => 'expense']],
], $admin);

$postOk = 0;
$postFail = 0;
foreach ([$dnA, $dnB] as $draft) {
    try {
        $debitNotes->post($draft->fresh(), $admin);
        $postOk++;
    } catch (ValidationException) {
        $postFail++;
    }
}

echo "DN post ok={$postOk} fail={$postFail}\n";
if ($postOk !== 1 || $postFail !== 1) {
    fwrite(STDERR, "Expected one DN post success and one outstanding-limit rejection\n");
    exit(1);
}

$debited = Money::format($bill->fresh()->amount_debited);
echo "bill amount_debited={$debited}\n";
if (! Money::equal($debited, '50.00')) {
    fwrite(STDERR, "Expected amount_debited 50.00\n");
    exit(1);
}

echo "Phase 6.6 MariaDB staging verification OK\n";
