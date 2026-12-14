<?php

/**
 * MariaDB staging verification for Phase 6.8 financial reporting.
 *
 * Usage: php scripts/verify_phase68_reporting.php
 * Requires .env DB connection pointing at MariaDB/MySQL staging.
 */

use App\Models\ChartOfAccount;
use App\Models\User;
use App\Services\Accounting\BalanceSheetReportService;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\TrialBalanceReportService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! in_array(DB::getDriverName(), ['mysql'], true)) {
    fwrite(STDERR, "Expected mysql/MariaDB driver, got ".DB::getDriverName().PHP_EOL);
    exit(1);
}

echo "Driver: ".DB::getDriverName().' '.DB::selectOne('select version() as v')->v.PHP_EOL;

$admin = User::query()->where('email', 'admin@smartstock.test')->first()
    ?? User::query()->orderBy('id')->first();
if (! $admin) {
    fwrite(STDERR, "No user available for staging verification.\n");
    exit(1);
}
Auth::login($admin);

if (ChartOfAccount::query()->count() === 0) {
    (new AccountingFoundationSeeder)->run();
}

$fyService = app(FiscalPeriodService::class);
if (! \App\Models\FiscalYear::query()->exists()) {
    $fyService->createFiscalYear([
        'name' => 'FY Staging 6.8',
        'starts_on' => '2025-04-01',
        'ends_on' => '2027-03-31',
    ], $admin);
}

$cash = ChartOfAccount::query()->where('code', '1100')->firstOrFail();
$revenue = ChartOfAccount::query()->where('code', '4100')->firstOrFail();
$journals = app(JournalService::class);

$entry = $journals->createDraft([
    'entry_date' => now()->toDateString(),
    'memo' => 'Phase 6.8 staging sample',
    'lines' => [
        ['account_id' => $cash->id, 'debit' => '15.00', 'credit' => '0'],
        ['account_id' => $revenue->id, 'debit' => '0', 'credit' => '15.00'],
    ],
], $admin);
$journals->post($entry, $admin);

$tb = app(TrialBalanceReportService::class)->report(null, now()->toDateString());
$bs = app(BalanceSheetReportService::class)->report(now()->toDateString());

echo 'TB balanced: '.($tb['is_balanced'] ? 'yes' : 'NO imbalance='.$tb['imbalance']).PHP_EOL;
echo 'BS balanced: '.($bs['is_balanced'] ? 'yes' : 'NO imbalance='.$bs['imbalance']).PHP_EOL;

$explain = DB::select('EXPLAIN SELECT jel.account_id, SUM(jel.debit), SUM(jel.credit)
    FROM journal_entry_lines jel
    INNER JOIN journal_entries je ON je.id = jel.journal_entry_id
    WHERE je.status = ? AND je.entry_date <= ?
    GROUP BY jel.account_id', ['posted', now()->toDateString()]);

echo 'EXPLAIN rows: '.count($explain).PHP_EOL;
foreach ($explain as $row) {
    echo '  type='.($row->type ?? '?').' rows='.($row->rows ?? '?').' extra='.($row->Extra ?? '').PHP_EOL;
}

echo 'OK Phase 6.8 staging checks complete.'.PHP_EOL;
