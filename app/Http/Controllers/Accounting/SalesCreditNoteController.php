<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Http\Requests\Accounting\ApplySalesCreditNoteRequest;
use App\Http\Requests\Accounting\StoreSalesCreditNoteRequest;
use App\Models\Customer;
use App\Models\SalesCreditNote;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Services\Accounting\AccountsReceivableService;
use App\Services\Accounting\SalesCreditNoteService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SalesCreditNoteController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(
        private readonly SalesCreditNoteService $notes,
        private readonly AccountsReceivableService $receivables,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('sales_credit_notes.view'), 403);

        $query = SalesCreditNote::query()->with(['customer', 'salesInvoice']);
        $this->scopeForCustomerRole($query);

        $entries = $query
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->latest('credit_note_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.receivables.credit-notes.index', [
            'entries' => $entries,
            'customers' => $this->customersForSelect(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('sales_credit_notes.create'), 403);

        $customerId = $request->integer('customer_id') ?: null;
        $invoiceId = $request->integer('sales_invoice_id') ?: null;
        $returnId = $request->integer('sales_return_id') ?: null;

        $openInvoices = $customerId
            ? SalesInvoice::query()
                ->where('customer_id', $customerId)
                ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
                ->whereRaw('total > (amount_paid + COALESCE(amount_credited, 0))')
                ->orderBy('due_date')
                ->get()
            : collect();

        $returns = $customerId
            ? SalesReturn::query()
                ->where('customer_id', $customerId)
                ->latest('id')
                ->limit(50)
                ->get()
            : collect();

        return view('accounting.receivables.credit-notes.create', [
            'customers' => $this->customersForSelect(),
            'openInvoices' => $openInvoices,
            'returns' => $returns,
            'customerId' => $customerId,
            'invoiceId' => $invoiceId,
            'returnId' => $returnId,
        ]);
    }

    public function store(StoreSalesCreditNoteRequest $request)
    {
        $this->authorizeCustomerId((int) $request->integer('customer_id'));

        try {
            $note = $this->notes->createDraft($request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.credit-notes.show', $note)
            ->with('success', 'Credit note draft saved.');
    }

    public function show(SalesCreditNote $salesCreditNote)
    {
        abort_unless(auth()->user()?->hasPermission('sales_credit_notes.view'), 403);
        $this->authorizeRecord($salesCreditNote->customer_id);

        $salesCreditNote->load([
            'customer', 'salesInvoice', 'salesReturn', 'items.product',
            'applications.invoice', 'journalEntry', 'creator', 'poster', 'reversedBy', 'reverses',
        ]);

        $openInvoices = SalesInvoice::query()
            ->where('customer_id', $salesCreditNote->customer_id)
            ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
            ->whereRaw('total > (amount_paid + COALESCE(amount_credited, 0))')
            ->orderBy('due_date')
            ->get();

        return view('accounting.receivables.credit-notes.show', [
            'note' => $salesCreditNote,
            'openInvoices' => $openInvoices,
            'creditBalance' => $this->receivables->customerUnallocatedCreditNotes($salesCreditNote->customer_id),
        ]);
    }

    public function post(SalesCreditNote $salesCreditNote)
    {
        abort_unless(auth()->user()?->hasPermission('sales_credit_notes.post'), 403);
        $this->authorizeRecord($salesCreditNote->customer_id);

        try {
            $note = $this->notes->post($salesCreditNote, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.credit-notes.show', $note)
            ->with('success', 'Credit note posted.');
    }

    public function apply(ApplySalesCreditNoteRequest $request, SalesCreditNote $salesCreditNote)
    {
        $this->authorizeRecord($salesCreditNote->customer_id);

        try {
            $note = $this->notes->apply($salesCreditNote, $request->validated('applications'), $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.credit-notes.show', $note)
            ->with('success', 'Credit applications applied.');
    }

    public function reverse(SalesCreditNote $salesCreditNote)
    {
        abort_unless(auth()->user()?->hasPermission('sales_credit_notes.reverse'), 403);
        $this->authorizeRecord($salesCreditNote->customer_id);

        try {
            $reversal = $this->notes->reverse($salesCreditNote, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.credit-notes.show', $reversal)
            ->with('success', 'Credit note reversed.');
    }

    public function destroy(SalesCreditNote $salesCreditNote)
    {
        abort_unless(auth()->user()?->hasPermission('sales_credit_notes.update'), 403);
        $this->authorizeRecord($salesCreditNote->customer_id);

        try {
            $this->notes->deleteDraft($salesCreditNote);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.credit-notes.index')
            ->with('success', 'Draft credit note deleted.');
    }

    public function customerHistory(Customer $customer)
    {
        abort_unless(auth()->user()?->hasPermission('sales_credit_notes.view'), 403);
        $this->authorizeRecord($customer->id);

        $notes = SalesCreditNote::query()
            ->with(['salesInvoice', 'applications.invoice'])
            ->where('customer_id', $customer->id)
            ->latest('credit_note_date')
            ->latest('id')
            ->paginate(25);

        return view('accounting.receivables.credit-notes.history', [
            'customer' => $customer,
            'notes' => $notes,
            'creditBalance' => $this->receivables->customerUnallocatedCreditNotes($customer->id),
            'outstanding' => $this->receivables->customerOutstanding($customer->id),
        ]);
    }

    protected function customersForSelect()
    {
        $query = Customer::query()->where('is_active', true)->orderBy('name');
        $linked = $this->linkedCustomer();
        if (auth()->user()?->isCustomer()) {
            $query->whereKey($linked?->id ?? 0);
        }

        return $query->get();
    }

    protected function authorizeCustomerId(int $customerId): void
    {
        $this->authorizeRecord($customerId);
    }
}
