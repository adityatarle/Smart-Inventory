<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\ApplyPurchaseDebitNoteRequest;
use App\Http\Requests\Accounting\StorePurchaseDebitNoteRequest;
use App\Models\PurchaseDebitNote;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\Accounting\AccountsPayableService;
use App\Services\Accounting\PurchaseDebitNoteService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PurchaseDebitNoteController extends Controller
{
    public function __construct(
        private readonly PurchaseDebitNoteService $notes,
        private readonly AccountsPayableService $payables,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('purchase_debit_notes.view'), 403);

        $entries = PurchaseDebitNote::query()
            ->with(['supplier', 'supplierBill'])
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->latest('debit_note_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.payables.debit-notes.index', [
            'entries' => $entries,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('purchase_debit_notes.create'), 403);

        $supplierId = $request->integer('supplier_id') ?: null;
        $billId = $request->integer('supplier_bill_id') ?: null;

        $openBills = $supplierId
            ? SupplierBill::query()
                ->where('supplier_id', $supplierId)
                ->whereIn('status', [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID])
                ->whereRaw('total_amount > (amount_paid + COALESCE(amount_debited, 0))')
                ->orderBy('due_date')
                ->get()
            : collect();

        return view('accounting.payables.debit-notes.create', [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'openBills' => $openBills,
            'supplierId' => $supplierId,
            'billId' => $billId,
        ]);
    }

    public function store(StorePurchaseDebitNoteRequest $request)
    {
        try {
            $note = $this->notes->createDraft($request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.debit-notes.show', $note)
            ->with('success', 'Debit note draft saved.');
    }

    public function show(PurchaseDebitNote $purchaseDebitNote)
    {
        abort_unless(auth()->user()?->hasPermission('purchase_debit_notes.view'), 403);

        $purchaseDebitNote->load([
            'supplier', 'supplierBill', 'items.product',
            'applications.bill', 'journalEntry', 'creator', 'poster', 'reversedBy', 'reverses',
        ]);

        $openBills = SupplierBill::query()
            ->where('supplier_id', $purchaseDebitNote->supplier_id)
            ->whereIn('status', [SupplierBill::STATUS_POSTED, SupplierBill::STATUS_PARTIALLY_PAID])
            ->whereRaw('total_amount > (amount_paid + COALESCE(amount_debited, 0))')
            ->orderBy('due_date')
            ->get();

        return view('accounting.payables.debit-notes.show', [
            'note' => $purchaseDebitNote,
            'openBills' => $openBills,
            'debitBalance' => $this->payables->supplierUnallocatedDebitNotes($purchaseDebitNote->supplier_id),
        ]);
    }

    public function post(PurchaseDebitNote $purchaseDebitNote)
    {
        abort_unless(auth()->user()?->hasPermission('purchase_debit_notes.post'), 403);

        try {
            $note = $this->notes->post($purchaseDebitNote, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.debit-notes.show', $note)
            ->with('success', 'Debit note posted.');
    }

    public function apply(ApplyPurchaseDebitNoteRequest $request, PurchaseDebitNote $purchaseDebitNote)
    {
        try {
            $note = $this->notes->apply($purchaseDebitNote, $request->validated('applications'), $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.debit-notes.show', $note)
            ->with('success', 'Debit applications applied.');
    }

    public function reverse(PurchaseDebitNote $purchaseDebitNote)
    {
        abort_unless(auth()->user()?->hasPermission('purchase_debit_notes.reverse'), 403);

        try {
            $reversal = $this->notes->reverse($purchaseDebitNote, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.debit-notes.show', $reversal)
            ->with('success', 'Debit note reversed.');
    }

    public function destroy(PurchaseDebitNote $purchaseDebitNote)
    {
        abort_unless(auth()->user()?->hasPermission('purchase_debit_notes.update'), 403);

        try {
            $this->notes->deleteDraft($purchaseDebitNote);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.debit-notes.index')
            ->with('success', 'Draft debit note deleted.');
    }

    public function supplierHistory(Supplier $supplier)
    {
        abort_unless(auth()->user()?->hasPermission('purchase_debit_notes.view'), 403);

        $notes = PurchaseDebitNote::query()
            ->with(['supplierBill', 'applications.bill'])
            ->where('supplier_id', $supplier->id)
            ->latest('debit_note_date')
            ->latest('id')
            ->paginate(25);

        return view('accounting.payables.debit-notes.history', [
            'supplier' => $supplier,
            'notes' => $notes,
            'debitBalance' => $this->payables->supplierUnallocatedDebitNotes($supplier->id),
            'outstanding' => $this->payables->supplierOutstanding($supplier->id),
        ]);
    }
}
