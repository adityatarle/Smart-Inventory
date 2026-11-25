<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\Customer;
use App\Services\Accounting\AccountsReceivableService;
use App\Services\Accounting\CustomerStatementService;
use Illuminate\Http\Request;

class CustomerStatementController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(
        private readonly CustomerStatementService $statements,
        private readonly AccountsReceivableService $receivables,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('customer_statements.view'), 403);

        $customers = auth()->user()?->isCustomer()
            ? collect(array_filter([$this->linkedCustomer()]))
            : Customer::query()->where('is_active', true)->orderBy('name')->get();

        return view('accounting.receivables.statements.index', compact('customers'));
    }

    public function show(Request $request, Customer $customer)
    {
        abort_unless(auth()->user()?->hasPermission('customer_statements.view'), 403);
        $this->authorizeRecord($customer->id);

        $statement = $this->statements->statement(
            $customer,
            $request->get('from'),
            $request->get('to')
        );

        return view('accounting.receivables.statements.show', [
            'statement' => $statement,
            'outstanding' => $this->receivables->customerOutstanding($customer->id),
            'advances' => $this->receivables->customerUnallocatedAdvances($customer->id),
        ]);
    }
}
