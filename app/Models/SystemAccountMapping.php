<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemAccountMapping extends Model
{
    public const KEY_ACCOUNTS_RECEIVABLE = 'accounts_receivable';

    public const KEY_ACCOUNTS_PAYABLE = 'accounts_payable';

    public const KEY_SALES_REVENUE = 'sales_revenue';

    public const KEY_SALES_RETURNS = 'sales_returns';

    public const KEY_PURCHASE_EXPENSE = 'purchase_expense';

    public const KEY_INVENTORY = 'inventory';

    public const KEY_COGS = 'cost_of_goods_sold';

    public const KEY_CASH = 'cash';

    public const KEY_BANK = 'bank';

    public const KEY_TAX_PAYABLE = 'tax_payable';

    public const KEY_TAX_RECEIVABLE = 'tax_receivable';

    public const KEY_CUSTOMER_ADVANCES = 'customer_advances';

    public const KEY_SUPPLIER_ADVANCES = 'supplier_advances';

    public const KEY_RETAINED_EARNINGS = 'retained_earnings';

    public const KEY_OPENING_BALANCE_EQUITY = 'opening_balance_equity';

    public const KEY_BANK_CHARGES = 'bank_charges';

    public const KEY_INTEREST_INCOME = 'interest_income';

    public const DEFINITIONS = [
        self::KEY_ACCOUNTS_RECEIVABLE => ['label' => 'Accounts Receivable', 'description' => 'Customer outstanding balances'],
        self::KEY_ACCOUNTS_PAYABLE => ['label' => 'Accounts Payable', 'description' => 'Supplier outstanding balances'],
        self::KEY_SALES_REVENUE => ['label' => 'Sales Revenue', 'description' => 'Primary sales income'],
        self::KEY_SALES_RETURNS => ['label' => 'Sales Returns', 'description' => 'Sales returns and credit notes'],
        self::KEY_PURCHASE_EXPENSE => ['label' => 'Purchase Expense', 'description' => 'Purchase / expense account'],
        self::KEY_INVENTORY => ['label' => 'Inventory', 'description' => 'Stock / inventory asset'],
        self::KEY_COGS => ['label' => 'Cost of Goods Sold', 'description' => 'Cost of goods sold'],
        self::KEY_CASH => ['label' => 'Cash', 'description' => 'Default cash account'],
        self::KEY_BANK => ['label' => 'Bank', 'description' => 'Default bank account'],
        self::KEY_TAX_PAYABLE => ['label' => 'Tax Payable', 'description' => 'Output / payable tax'],
        self::KEY_TAX_RECEIVABLE => ['label' => 'Tax Receivable', 'description' => 'Input / receivable tax'],
        self::KEY_CUSTOMER_ADVANCES => ['label' => 'Customer Advances', 'description' => 'Unapplied customer advances'],
        self::KEY_SUPPLIER_ADVANCES => ['label' => 'Supplier Advances', 'description' => 'Supplier advances / prepayments'],
        self::KEY_RETAINED_EARNINGS => ['label' => 'Retained Earnings', 'description' => 'Retained earnings / reserves'],
        self::KEY_OPENING_BALANCE_EQUITY => ['label' => 'Opening Balance Equity', 'description' => 'Opening balance equity'],
        self::KEY_BANK_CHARGES => ['label' => 'Bank Charges', 'description' => 'Bank fees and charges expense'],
        self::KEY_INTEREST_INCOME => ['label' => 'Interest Income', 'description' => 'Bank interest income'],
    ];

    protected $fillable = [
        'mapping_key',
        'label',
        'description',
        'chart_of_account_id',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'chart_of_account_id');
    }
}
