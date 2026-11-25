<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\Accounting\AccountsPayableService;
use App\Services\Accounting\SupplierStatementService;
use Illuminate\Http\Request;

class SupplierStatementController extends Controller
{
    public function __construct(
        private readonly SupplierStatementService $statements,
        private readonly AccountsPayableService $payables,
    ) {
    }

    public function index()
    {
        abort_unless(auth()->user()?->hasPermission('supplier_statements.view'), 403);

        return view('accounting.payables.statements.index', [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function show(Request $request, Supplier $supplier)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_statements.view'), 403);

        $statement = $this->statements->statement(
            $supplier,
            $request->get('from'),
            $request->get('to')
        );

        return view('accounting.payables.statements.show', [
            'statement' => $statement,
            'outstanding' => $this->payables->supplierOutstanding($supplier->id),
            'advances' => $this->payables->supplierUnallocatedAdvances($supplier->id),
        ]);
    }
}
