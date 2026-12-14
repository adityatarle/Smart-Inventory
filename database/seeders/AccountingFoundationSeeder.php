<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\ChartOfAccount;
use App\Models\SystemAccountMapping;
use App\Services\Accounting\SystemAccountMappingService;
use Illuminate\Database\Seeder;

/**
 * Default manufacturing / distribution chart of accounts.
 * Idempotent — safe to re-run. Does not post historical documents.
 */
class AccountingFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            ['code' => 'CA', 'name' => 'Current Assets', 'nature' => 'asset', 'sort_order' => 10],
            ['code' => 'FA', 'name' => 'Fixed Assets', 'nature' => 'asset', 'sort_order' => 20],
            ['code' => 'CL', 'name' => 'Current Liabilities', 'nature' => 'liability', 'sort_order' => 30],
            ['code' => 'LL', 'name' => 'Long-term Liabilities', 'nature' => 'liability', 'sort_order' => 40],
            ['code' => 'EQ', 'name' => 'Capital and Reserves', 'nature' => 'equity', 'sort_order' => 50],
            ['code' => 'SR', 'name' => 'Sales Revenue', 'nature' => 'income', 'sort_order' => 60],
            ['code' => 'OI', 'name' => 'Other Income', 'nature' => 'income', 'sort_order' => 70],
            ['code' => 'COGS', 'name' => 'Cost of Goods Sold', 'nature' => 'expense', 'sort_order' => 80],
            ['code' => 'OE', 'name' => 'Operating Expenses', 'nature' => 'expense', 'sort_order' => 90],
            ['code' => 'FE', 'name' => 'Financial Expenses', 'nature' => 'expense', 'sort_order' => 100],
        ];

        $groupIds = [];
        foreach ($groups as $g) {
            $group = AccountGroup::query()->updateOrCreate(
                ['code' => $g['code']],
                [
                    'name' => $g['name'],
                    'nature' => $g['nature'],
                    'sort_order' => $g['sort_order'],
                    'is_system' => true,
                    'parent_id' => null,
                ]
            );
            $groupIds[$g['code']] = $group->id;
        }

        $accounts = [
            // Current assets
            ['code' => '1000', 'name' => 'Current Assets', 'group' => 'CA', 'is_group' => true, 'is_postable' => false],
            ['code' => '1100', 'name' => 'Cash in Hand', 'group' => 'CA', 'parent' => '1000', 'is_bank_or_cash' => true],
            ['code' => '1110', 'name' => 'Bank Accounts', 'group' => 'CA', 'parent' => '1000', 'is_group' => true, 'is_postable' => false],
            ['code' => '1111', 'name' => 'Primary Bank Account', 'group' => 'CA', 'parent' => '1110', 'is_bank_or_cash' => true],
            ['code' => '1200', 'name' => 'Accounts Receivable', 'group' => 'CA', 'parent' => '1000'],
            ['code' => '1210', 'name' => 'Customer Advances Control', 'group' => 'CA', 'parent' => '1000'],
            ['code' => '1300', 'name' => 'Inventory Asset', 'group' => 'CA', 'parent' => '1000'],
            ['code' => '1400', 'name' => 'Tax Receivable / Input Tax', 'group' => 'CA', 'parent' => '1000'],

            // Fixed assets
            ['code' => '1500', 'name' => 'Fixed Assets', 'group' => 'FA', 'is_group' => true, 'is_postable' => false],
            ['code' => '1510', 'name' => 'Plant and Machinery', 'group' => 'FA', 'parent' => '1500'],
            ['code' => '1520', 'name' => 'Furniture and Fixtures', 'group' => 'FA', 'parent' => '1500'],
            ['code' => '1530', 'name' => 'Vehicles', 'group' => 'FA', 'parent' => '1500'],

            // Current liabilities
            ['code' => '2000', 'name' => 'Current Liabilities', 'group' => 'CL', 'is_group' => true, 'is_postable' => false],
            ['code' => '2100', 'name' => 'Accounts Payable', 'group' => 'CL', 'parent' => '2000'],
            ['code' => '2110', 'name' => 'Supplier Advances Control', 'group' => 'CL', 'parent' => '2000'],
            ['code' => '2200', 'name' => 'Tax Payable / Output Tax', 'group' => 'CL', 'parent' => '2000'],

            // Long-term liabilities
            ['code' => '2500', 'name' => 'Long-term Liabilities', 'group' => 'LL', 'is_group' => true, 'is_postable' => false],
            ['code' => '2510', 'name' => 'Long-term Loans', 'group' => 'LL', 'parent' => '2500'],

            // Equity
            ['code' => '3000', 'name' => 'Capital and Reserves', 'group' => 'EQ', 'is_group' => true, 'is_postable' => false],
            ['code' => '3100', 'name' => 'Owner Capital', 'group' => 'EQ', 'parent' => '3000'],
            ['code' => '3200', 'name' => 'Retained Earnings', 'group' => 'EQ', 'parent' => '3000'],
            ['code' => '3300', 'name' => 'Opening Balance Equity', 'group' => 'EQ', 'parent' => '3000'],

            // Sales revenue
            ['code' => '4000', 'name' => 'Sales Revenue', 'group' => 'SR', 'is_group' => true, 'is_postable' => false],
            ['code' => '4100', 'name' => 'Product Sales', 'group' => 'SR', 'parent' => '4000'],
            ['code' => '4200', 'name' => 'Sales Returns', 'group' => 'SR', 'parent' => '4000'],

            // Other income
            ['code' => '4500', 'name' => 'Other Income', 'group' => 'OI', 'is_group' => true, 'is_postable' => false],
            ['code' => '4510', 'name' => 'Miscellaneous Income', 'group' => 'OI', 'parent' => '4500'],
            ['code' => '4520', 'name' => 'Interest Income', 'group' => 'OI', 'parent' => '4500'],

            // COGS
            ['code' => '5000', 'name' => 'Cost of Goods Sold', 'group' => 'COGS', 'is_group' => true, 'is_postable' => false],
            ['code' => '5100', 'name' => 'Cost of Goods Sold', 'group' => 'COGS', 'parent' => '5000'],
            ['code' => '5200', 'name' => 'Purchase Expense', 'group' => 'COGS', 'parent' => '5000'],

            // Operating expenses
            ['code' => '6000', 'name' => 'Operating Expenses', 'group' => 'OE', 'is_group' => true, 'is_postable' => false],
            ['code' => '6100', 'name' => 'Salaries and Wages', 'group' => 'OE', 'parent' => '6000'],
            ['code' => '6200', 'name' => 'Rent Expense', 'group' => 'OE', 'parent' => '6000'],
            ['code' => '6300', 'name' => 'Utilities Expense', 'group' => 'OE', 'parent' => '6000'],
            ['code' => '6400', 'name' => 'Office Supplies', 'group' => 'OE', 'parent' => '6000'],

            // Financial expenses
            ['code' => '7000', 'name' => 'Financial Expenses', 'group' => 'FE', 'is_group' => true, 'is_postable' => false],
            ['code' => '7100', 'name' => 'Bank Charges', 'group' => 'FE', 'parent' => '7000'],
            ['code' => '7200', 'name' => 'Interest Expense', 'group' => 'FE', 'parent' => '7000'],
        ];

        $byCode = [];
        foreach ($accounts as $row) {
            $isGroup = (bool) ($row['is_group'] ?? false);
            $parentId = null;
            if (! empty($row['parent'])) {
                $parentId = $byCode[$row['parent']]->id ?? ChartOfAccount::query()->where('code', $row['parent'])->value('id');
            }

            $account = ChartOfAccount::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'account_group_id' => $groupIds[$row['group']],
                    'name' => $row['name'],
                    'nature' => AccountGroup::query()->whereKey($groupIds[$row['group']])->value('nature'),
                    'parent_id' => $parentId,
                    'is_group' => $isGroup,
                    'is_postable' => $isGroup ? false : (bool) ($row['is_postable'] ?? true),
                    'is_system' => true,
                    'is_bank_or_cash' => (bool) ($row['is_bank_or_cash'] ?? false),
                    'is_active' => true,
                    'sort_order' => (int) $row['code'],
                ]
            );
            $byCode[$row['code']] = $account;
        }

        app(SystemAccountMappingService::class)->ensureDefinitionsExist();

        $map = [
            SystemAccountMapping::KEY_CASH => '1100',
            SystemAccountMapping::KEY_BANK => '1111',
            SystemAccountMapping::KEY_ACCOUNTS_RECEIVABLE => '1200',
            SystemAccountMapping::KEY_CUSTOMER_ADVANCES => '1210',
            SystemAccountMapping::KEY_INVENTORY => '1300',
            SystemAccountMapping::KEY_TAX_RECEIVABLE => '1400',
            SystemAccountMapping::KEY_ACCOUNTS_PAYABLE => '2100',
            SystemAccountMapping::KEY_SUPPLIER_ADVANCES => '2110',
            SystemAccountMapping::KEY_TAX_PAYABLE => '2200',
            SystemAccountMapping::KEY_RETAINED_EARNINGS => '3200',
            SystemAccountMapping::KEY_OPENING_BALANCE_EQUITY => '3300',
            SystemAccountMapping::KEY_SALES_REVENUE => '4100',
            SystemAccountMapping::KEY_SALES_RETURNS => '4200',
            SystemAccountMapping::KEY_COGS => '5100',
            SystemAccountMapping::KEY_PURCHASE_EXPENSE => '5200',
            SystemAccountMapping::KEY_BANK_CHARGES => '7100',
            SystemAccountMapping::KEY_INTEREST_INCOME => '4520',
        ];

        foreach ($map as $key => $code) {
            SystemAccountMapping::query()->where('mapping_key', $key)->update([
                'chart_of_account_id' => $byCode[$code]->id,
            ]);
        }
    }
}
