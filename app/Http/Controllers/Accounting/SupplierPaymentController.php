<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\AllocateSupplierPaymentRequest;
use App\Http\Requests\Accounting\StoreSupplierPaymentRequest;
use App\Models\BankAccount;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\Accounting\SupplierPaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SupplierPaymentController extends Controller
{
    public function __construct(private readonly SupplierPaymentService $payments)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_payments.view'), 403);

        $entries = SupplierPayment::query()
            ->with(['supplier', 'bankAccount'])
            ->whereNull('reverses_id')
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->latest('payment_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.payables.payments.index', [
            'entries' => $entries,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_payments.create'), 403);

        $supplierId = $request->integer('supplier_id') ?: null;

        return view('accounting.payables.payments.create', [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'bankAccounts' => BankAccount::query()->where('is_active', true)->orderBy('name')->get(),
            'openBills' => $supplierId
                ? SupplierBill::query()
                    ->where('supplier_id', $supplierId)
                    ->whereIn('status', [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID])
                    ->whereRaw('total_amount > (amount_paid + COALESCE(amount_debited, 0))')
                    ->orderBy('due_date')
                    ->get()
                : collect(),
            'supplierId' => $supplierId,
            'billId' => $request->integer('supplier_bill_id') ?: null,
        ]);
    }

    public function store(StoreSupplierPaymentRequest $request)
    {
        try {
            $payment = $this->payments->createDraft($request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.payments.show', $payment)
            ->with('success', 'Payment draft saved.');
    }

    public function show(SupplierPayment $supplierPayment)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_payments.view'), 403);

        $supplierPayment->load([
            'supplier', 'bankAccount', 'journalEntry', 'bankTransaction',
            'allocations.bill', 'creator', 'poster',
        ]);

        $openBills = SupplierBill::query()
            ->where('supplier_id', $supplierPayment->supplier_id)
            ->whereIn('status', [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID])
            ->whereRaw('total_amount > (amount_paid + COALESCE(amount_debited, 0))')
            ->orderBy('due_date')
            ->get();

        return view('accounting.payables.payments.show', [
            'payment' => $supplierPayment,
            'openBills' => $openBills,
        ]);
    }

    public function post(SupplierPayment $supplierPayment)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_payments.post'), 403);

        try {
            $payment = $this->payments->post($supplierPayment, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.payments.show', $payment)
            ->with('success', 'Payment posted.');
    }

    public function allocate(AllocateSupplierPaymentRequest $request, SupplierPayment $supplierPayment)
    {
        try {
            $payment = $this->payments->allocate($supplierPayment, $request->validated('allocations'), $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.payments.show', $payment)
            ->with('success', 'Allocations applied.');
    }

    public function reverse(SupplierPayment $supplierPayment)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_payments.reverse'), 403);

        try {
            $reversal = $this->payments->reverse($supplierPayment, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.payments.show', $reversal)
            ->with('success', 'Payment reversed.');
    }

    public function destroy(SupplierPayment $supplierPayment)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_payments.update'), 403);

        try {
            $this->payments->deleteDraft($supplierPayment);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.payments.index')
            ->with('success', 'Draft deleted.');
    }
}
