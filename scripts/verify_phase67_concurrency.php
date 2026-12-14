<?php

declare(strict_types=1);

use App\Models\BankAccount;
use App\Models\ChartOfAccount;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\BankAccountService;
use App\Services\Accounting\BankReconciliationService;
use App\Services\Accounting\BankStatementImportService;
use App\Services\Accounting\BankStatementMatchingService;
use App\Services\Accounting\BankTransactionService;
use App\Services\Accounting\FiscalPeriodService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

$rootPdo = new PDO('mysql:host=127.0.0.1', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootPdo->exec('DROP DATABASE IF EXISTS smartstock_phase67_staging');
$rootPdo->exec('CREATE DATABASE smartstock_phase67_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo "Recreated smartstock_phase67_staging\n";

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.database' => 'smartstock_phase67_staging',
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
]);
DB::purge('mysql');
DB::reconnect('mysql');

echo 'DB='.DB::connection()->getDatabaseName().PHP_EOL;
Artisan::call('migrate', ['--force' => true]);
echo Artisan::output();

foreach (['bank_statements', 'bank_statement_lines', 'bank_reconciliations', 'bank_reconciliation_matches'] as $table) {
    if (! Schema::hasTable($table)) {
        fwrite(STDERR, "Missing table {$table}\n");
        exit(1);
    }
}

$admin = User::query()->create([
    'name' => 'Recon Staging',
    'email' => 'recon-staging@example.com',
    'password' => 'password',
    'role' => 'admin',
    'is_active' => true,
]);
$role = Role::query()->create(['slug' => 'recon_staging', 'name' => 'Recon Staging', 'is_active' => true]);
$perms = [];
foreach ([
    'bank_statements.import', 'bank_reconciliation.create', 'bank_reconciliation.match', 'bank_reconciliation.complete',
    'bank_accounts.create', 'bank_accounts.manage', 'bank_transactions.create', 'bank_transactions.post',
    'journals.create', 'journals.post', 'accounts.create', 'accounts.manage', 'fiscal_years.manage',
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

$gl = ChartOfAccount::query()->where('code', '1111')->firstOrFail();
$bank = app(BankAccountService::class)->create([
    'name' => 'Staging Bank',
    'account_type' => BankAccount::TYPE_BANK,
    'chart_of_account_id' => $gl->id,
    'opening_balance' => '1000.00',
    'opening_balance_date' => '2025-04-01',
], $admin);

$income = ChartOfAccount::query()->where('code', '4510')->firstOrFail();
$txn = app(BankTransactionService::class)->post(app(BankTransactionService::class)->createDeposit([
    'bank_account_id' => $bank->id,
    'transaction_date' => '2025-05-10',
    'amount' => '100.00',
    'contra_account_id' => $income->id,
    'reference_number' => 'STG-100',
], $admin), $admin);

$csv = "transaction_date,description,reference_number,debit_amount,credit_amount,running_balance,external_transaction_id\n";
$csv .= "2025-05-10,Deposit,STG-100,0,100.00,1100.00,EXT-A\n";
$csv .= "2025-05-10,Dup amount,,0,100.00,1200.00,EXT-B\n";
$file = UploadedFile::fake()->createWithContent('stg.csv', $csv);

$imports = app(BankStatementImportService::class);
$preview = $imports->preview($file, BankStatementImportService::DEFAULT_COLUMNS, '1000.00', '1200.00');
$statement = $imports->confirmImport([
    'bank_account_id' => $bank->id,
    'statement_reference' => 'STG-67',
    'statement_start_date' => '2025-05-01',
    'statement_end_date' => '2025-05-31',
    'opening_balance' => '1000.00',
    'closing_balance' => '1200.00',
], $preview, $admin, 'stg.csv');

$recons = app(BankReconciliationService::class);
$matching = app(BankStatementMatchingService::class);
$recon = $recons->start($statement, $admin);

$ok = 0;
$fail = 0;
foreach ($statement->lines as $line) {
    try {
        $matching->matchManual($recon->fresh(), $line, $txn->fresh(), $admin);
        $ok++;
    } catch (ValidationException) {
        $fail++;
    }
}

echo "match ok={$ok} fail={$fail}\n";
if ($ok !== 1 || $fail !== 1) {
    fwrite(STDERR, "Expected one match success and one duplicate rejection\n");
    exit(1);
}

$charges = ChartOfAccount::query()->where('code', '7100')->firstOrFail();
if (! $charges) {
    fwrite(STDERR, "Bank charges CoA missing\n");
    exit(1);
}

echo "Phase 6.7 MariaDB staging verification OK\n";
echo 'book_balance='.app(BankAccountService::class)->calculateBalance($bank->fresh()).PHP_EOL;
