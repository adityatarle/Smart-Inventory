<?php

namespace Tests\Feature;

use App\Models\AccountGroup;
use App\Models\AccountingPeriod;
use App\Models\ChartOfAccount;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\ChartOfAccountsService;
use App\Services\Accounting\FiscalPeriodService;
use App\Services\Accounting\GeneralLedgerService;
use App\Services\Accounting\JournalService;
use App\Support\Money;
use Database\Seeders\AccountingFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase62AccountingFoundationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ChartOfAccountsService $coa;

    private FiscalPeriodService $fiscal;

    private JournalService $journals;

    private GeneralLedgerService $ledger;

    private ChartOfAccount $cash;

    private ChartOfAccount $revenue;

    private FiscalYear $fy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUserWithPermissions([
            'accounting.view',
            'accounts.view', 'accounts.create', 'accounts.update', 'accounts.manage',
            'fiscal_years.view', 'fiscal_years.manage',
            'accounting_periods.view', 'accounting_periods.manage',
            'journals.view', 'journals.create', 'journals.update', 'journals.post', 'journals.reverse',
            'general_ledger.view',
            'accounting_settings.manage',
        ], 'acct-admin@example.com');

        Auth::login($this->admin);

        $this->coa = app(ChartOfAccountsService::class);
        $this->fiscal = app(FiscalPeriodService::class);
        $this->journals = app(JournalService::class);
        $this->ledger = app(GeneralLedgerService::class);

        $this->seed(AccountingFoundationSeeder::class);

        $this->cash = ChartOfAccount::query()->where('code', '1100')->firstOrFail();
        $this->revenue = ChartOfAccount::query()->where('code', '4100')->firstOrFail();

        $this->fy = $this->fiscal->createFiscalYear([
            'name' => 'FY 2025-26',
            'starts_on' => '2025-04-01',
            'ends_on' => '2026-03-31',
        ], $this->admin);
    }

    public function test_reports_phpunit_database_driver(): void
    {
        $this->assertContains(DB::getDriverName(), ['sqlite', 'mysql']);
    }

    public function test_account_group_and_account_creation(): void
    {
        $group = $this->coa->createGroup([
            'code' => 'TST',
            'name' => 'Test Group',
            'nature' => 'asset',
        ]);

        $account = $this->coa->createAccount([
            'account_group_id' => $group->id,
            'code' => '9999',
            'name' => 'Test Account',
            'is_postable' => true,
        ]);

        $this->assertSame('TST', $group->code);
        $this->assertSame('9999', $account->code);
        $this->assertTrue($account->is_postable);
        $this->assertSame('asset', $account->nature);
    }

    public function test_unique_account_codes(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        ChartOfAccount::query()->create([
            'account_group_id' => $this->cash->account_group_id,
            'code' => '1100',
            'name' => 'Duplicate',
            'nature' => 'asset',
            'is_postable' => true,
        ]);
    }

    public function test_parent_child_account_hierarchy(): void
    {
        $parent = ChartOfAccount::query()->where('code', '1000')->firstOrFail();
        $this->assertTrue($parent->is_group);
        $this->assertFalse($parent->is_postable);

        $child = $this->coa->createAccount([
            'account_group_id' => $parent->account_group_id,
            'code' => '1199',
            'name' => 'Petty Cash',
            'parent_id' => $parent->id,
            'is_bank_or_cash' => true,
        ]);

        $this->assertSame($parent->id, (int) $child->parent_id);
    }

    public function test_non_postable_group_account_rejection(): void
    {
        $groupAccount = ChartOfAccount::query()->where('code', '1000')->firstOrFail();

        $this->expectException(ValidationException::class);

        $this->journals->createDraft([
            'entry_date' => '2025-05-15',
            'memo' => 'Bad',
            'lines' => [
                ['account_id' => $groupAccount->id, 'debit' => '100', 'credit' => '0'],
                ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => '100'],
            ],
        ], $this->admin);
    }

    public function test_fiscal_year_overlap_rejection(): void
    {
        $this->expectException(ValidationException::class);

        $this->fiscal->createFiscalYear([
            'name' => 'Overlap',
            'starts_on' => '2025-10-01',
            'ends_on' => '2026-09-30',
        ], $this->admin);
    }

    public function test_period_generation_and_overlap_guard(): void
    {
        $this->assertGreaterThanOrEqual(12, $this->fy->periods()->count());

        $period = $this->fy->periods()->first();
        $this->assertNotNull($period);

        // Direct create overlapping period should fail unique period_number; date overlap checked at FY level.
        $this->expectException(\Illuminate\Database\QueryException::class);
        AccountingPeriod::query()->create([
            'fiscal_year_id' => $this->fy->id,
            'name' => 'Dup',
            'period_number' => $period->period_number,
            'starts_on' => $period->starts_on,
            'ends_on' => $period->ends_on,
            'status' => 'open',
        ]);
    }

    public function test_closed_period_posting_rejection(): void
    {
        $period = AccountingPeriod::query()
            ->where('fiscal_year_id', $this->fy->id)
            ->whereDate('starts_on', '<=', '2025-05-15')
            ->whereDate('ends_on', '>=', '2025-05-15')
            ->firstOrFail();

        $draft = $this->journals->createDraft([
            'entry_date' => '2025-05-15',
            'memo' => 'To post later',
            'lines' => $this->balancedLines('100.00'),
        ], $this->admin);

        // Simulate period closed after draft creation (close service blocks while drafts exist).
        $period->update([
            'status' => AccountingPeriod::STATUS_CLOSED,
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by' => $this->admin->id,
        ]);

        $this->expectException(ValidationException::class);
        $this->journals->post($draft->fresh(), $this->admin);
    }

    public function test_cannot_create_journal_in_closed_period(): void
    {
        $period = AccountingPeriod::query()
            ->where('fiscal_year_id', $this->fy->id)
            ->whereDate('starts_on', '<=', '2025-05-15')
            ->whereDate('ends_on', '>=', '2025-05-15')
            ->firstOrFail();

        $this->fiscal->closePeriod($period, $this->admin);

        $this->expectException(ValidationException::class);
        $this->journals->createDraft([
            'entry_date' => '2025-05-15',
            'lines' => $this->balancedLines('10.00'),
        ], $this->admin);
    }

    public function test_cannot_close_period_with_draft_journals(): void
    {
        $period = AccountingPeriod::query()
            ->where('fiscal_year_id', $this->fy->id)
            ->whereDate('starts_on', '<=', '2025-05-20')
            ->whereDate('ends_on', '>=', '2025-05-20')
            ->firstOrFail();

        $this->journals->createDraft([
            'entry_date' => '2025-05-20',
            'lines' => $this->balancedLines('10.00'),
        ], $this->admin);

        $this->expectException(ValidationException::class);
        $this->fiscal->closePeriod($period, $this->admin);
    }

    public function test_balanced_journal_posting(): void
    {
        $entry = $this->journals->createDraft([
            'entry_date' => '2025-06-10',
            'memo' => 'Sale cash',
            'lines' => $this->balancedLines('250.50'),
        ], $this->admin);

        $posted = $this->journals->post($entry, $this->admin);

        $this->assertSame(JournalEntry::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->posted_at);
        $this->assertTrue(Money::equal($posted->total_debit, $posted->total_credit));
        $this->assertTrue(Money::equal($posted->total_debit, '250.50'));
    }

    public function test_unbalanced_journal_rejection(): void
    {
        $this->expectException(ValidationException::class);

        $this->journals->createDraft([
            'entry_date' => '2025-06-10',
            'lines' => [
                ['account_id' => $this->cash->id, 'debit' => '100', 'credit' => '0'],
                ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => '90'],
            ],
        ], $this->admin);
    }

    public function test_debit_and_credit_both_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->journals->createDraft([
            'entry_date' => '2025-06-10',
            'lines' => [
                ['account_id' => $this->cash->id, 'debit' => '50', 'credit' => '50'],
                ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => '0'],
            ],
        ], $this->admin);
    }

    public function test_zero_value_line_rejection(): void
    {
        $this->expectException(ValidationException::class);

        $this->journals->createDraft([
            'entry_date' => '2025-06-10',
            'lines' => [
                ['account_id' => $this->cash->id, 'debit' => '100', 'credit' => '0'],
                ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => '0'],
            ],
        ], $this->admin);
    }

    public function test_draft_excluded_posted_included_in_ledger(): void
    {
        $draft = $this->journals->createDraft([
            'entry_date' => '2025-07-01',
            'lines' => $this->balancedLines('80.00'),
        ], $this->admin);

        $posted = $this->journals->createDraft([
            'entry_date' => '2025-07-02',
            'lines' => $this->balancedLines('120.00'),
        ], $this->admin);
        $this->journals->post($posted, $this->admin);

        $ledger = $this->ledger->accountLedger($this->cash, '2025-07-01', '2025-07-31');

        $this->assertTrue(Money::equal($ledger['period_debit'], '120.00'));
        $this->assertSame(1, $ledger['lines']->total());
        $this->assertSame(JournalEntry::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_posted_journal_immutability(): void
    {
        $entry = $this->journals->createDraft([
            'entry_date' => '2025-08-01',
            'lines' => $this->balancedLines('10.00'),
        ], $this->admin);
        $this->journals->post($entry, $this->admin);

        $this->expectException(ValidationException::class);
        $this->journals->updateDraft($entry->fresh(), [
            'entry_date' => '2025-08-01',
            'lines' => $this->balancedLines('20.00'),
        ], $this->admin);
    }

    public function test_reversal_equal_and_opposite_and_duplicate_rejected(): void
    {
        $entry = $this->journals->createDraft([
            'entry_date' => '2025-09-01',
            'lines' => $this->balancedLines('75.25'),
        ], $this->admin);
        $posted = $this->journals->post($entry, $this->admin);

        $reversal = $this->journals->reverse($posted, $this->admin);

        $this->assertSame(JournalEntry::STATUS_POSTED, $reversal->status);
        $this->assertSame($posted->id, (int) $reversal->reverses_id);
        $this->assertSame(JournalEntry::STATUS_REVERSED, $posted->fresh()->status);
        $this->assertSame($reversal->id, (int) $posted->fresh()->reversed_by_id);

        $origLine = $posted->lines()->orderBy('line_no')->first();
        $revLine = $reversal->lines()->where('account_id', $origLine->account_id)->first();
        $this->assertTrue(Money::equal($origLine->debit, $revLine->credit));
        $this->assertTrue(Money::equal($origLine->credit, $revLine->debit));

        $this->expectException(ValidationException::class);
        $this->journals->reverse($posted->fresh(), $this->admin);
    }

    public function test_unauthorized_post_and_reverse(): void
    {
        $viewer = $this->makeUserWithPermissions([
            'journals.view',
        ], 'acct-viewer@example.com');

        $entry = $this->journals->createDraft([
            'entry_date' => '2025-10-01',
            'lines' => $this->balancedLines('40.00'),
        ], $this->admin);

        $this->actingAs($viewer)
            ->post(route('accounting.journals.post', $entry))
            ->assertForbidden();

        $posted = $this->journals->post($entry->fresh(), $this->admin);

        $this->actingAs($viewer)
            ->post(route('accounting.journals.reverse', $posted))
            ->assertForbidden();
    }

    public function test_concurrent_journal_number_generation_sequential(): void
    {
        $first = $this->journals->createDraft([
            'entry_date' => '2025-11-01',
            'lines' => $this->balancedLines('1.00'),
        ], $this->admin);
        $second = $this->journals->createDraft([
            'entry_date' => '2025-11-01',
            'lines' => $this->balancedLines('2.00'),
        ], $this->admin);

        $this->assertNotSame($first->entry_number, $second->entry_number);
        $this->assertSame(2, JournalEntry::query()->count());
        $this->assertSame(2, (int) $this->fy->fresh()->journal_sequence);
    }

    public function test_money_helpers_avoid_float_compare_pitfalls(): void
    {
        $this->assertTrue(Money::equal('10.10', Money::add('10.00', '0.10', 2)));
        $this->assertFalse(Money::isZero('0.01'));
        $this->assertTrue(Money::isZero('0.00'));
    }

    public function test_system_accounts_seeded_and_mapped(): void
    {
        $this->assertGreaterThan(5, AccountGroup::count());
        $this->assertTrue(ChartOfAccount::query()->where('code', '2100')->exists());
        $this->assertDatabaseHas('system_account_mappings', [
            'mapping_key' => 'accounts_receivable',
        ]);
        $ar = ChartOfAccount::query()->where('code', '1200')->first();
        $this->assertNotNull($ar);
        $this->assertDatabaseHas('system_account_mappings', [
            'mapping_key' => 'accounts_receivable',
            'chart_of_account_id' => $ar->id,
        ]);
    }

    public function test_cannot_delete_account_with_journal_lines(): void
    {
        $entry = $this->journals->createDraft([
            'entry_date' => '2025-12-01',
            'lines' => $this->balancedLines('5.00'),
        ], $this->admin);
        $this->journals->post($entry, $this->admin);

        // Use a non-system account created for deletion attempt after posting to cash (system)
        $group = AccountGroup::query()->where('code', 'CA')->firstOrFail();
        $temp = $this->coa->createAccount([
            'account_group_id' => $group->id,
            'code' => '1188',
            'name' => 'Temp Cash',
            'is_bank_or_cash' => true,
        ]);

        $je = $this->journals->createDraft([
            'entry_date' => '2025-12-02',
            'lines' => [
                ['account_id' => $temp->id, 'debit' => '5.00', 'credit' => '0'],
                ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => '5.00'],
            ],
        ], $this->admin);
        $this->journals->post($je, $this->admin);

        $this->expectException(ValidationException::class);
        $this->coa->deleteAccount($temp->fresh());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function balancedLines(string $amount): array
    {
        return [
            ['account_id' => $this->cash->id, 'debit' => $amount, 'credit' => '0'],
            ['account_id' => $this->revenue->id, 'debit' => '0', 'credit' => $amount],
        ];
    }

    /**
     * @param  list<string>  $permissionSlugs
     */
    private function makeUserWithPermissions(array $permissionSlugs, string $email, string $legacyRole = 'staff'): User
    {
        $user = User::query()->create([
            'name' => 'Accounting Tester',
            'email' => $email,
            'password' => 'password',
            'role' => $legacyRole,
            'is_active' => true,
        ]);

        $role = Role::query()->firstOrCreate(
            ['slug' => 'test_accountant_'.md5($email)],
            ['name' => 'Test Accountant', 'description' => 'Test', 'is_active' => true]
        );

        $ids = [];
        foreach ($permissionSlugs as $slug) {
            [$module] = explode('.', $slug, 2);
            $permission = Permission::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $slug,
                    'module' => $module,
                    'description' => $slug,
                ]
            );
            $ids[] = $permission->id;
        }

        $role->permissions()->sync($ids);
        $user->roles()->sync([$role->id]);

        return $user->fresh(['roles.permissions']);
    }
}
