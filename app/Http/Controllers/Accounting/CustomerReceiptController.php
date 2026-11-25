<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Http\Requests\Accounting\AllocateCustomerReceiptRequest;
use App\Http\Requests\Accounting\StoreCustomerReceiptRequest;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\SalesInvoice;
use App\Services\Accounting\CustomerReceiptService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerReceiptController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(private readonly CustomerReceiptService $receipts)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('customer_receipts.view'), 403);

        $query = CustomerReceipt::query()->with(['customer', 'bankAccount']);
        $this->scopeForCustomerRole($query);

        $entries = $query
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->integer('customer_id')))
            ->latest('receipt_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.receivables.receipts.index', [
            'entries' => $entries,
            'customers' => $this->customersForSelect(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('customer_receipts.create'), 403);

        $customerId = $request->integer('customer_id') ?: null;
        $invoiceId = $request->integer('sales_invoice_id') ?: null;

        return view('accounting.receivables.receipts.create', [
            'customers' => $this->customersForSelect(),
            'bankAccounts' => BankAccount::query()->where('is_active', true)->orderBy('name')->get(),
            'openInvoices' => $customerId
                ? SalesInvoice::query()
                    ->where('customer_id', $customerId)
                    ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
                    ->whereRaw('total > (amount_paid + COALESCE(amount_credited, 0))')
                    ->orderBy('due_date')
                    ->get()
                : collect(),
            'customerId' => $customerId,
            'invoiceId' => $invoiceId,
        ]);
    }

    public function store(StoreCustomerReceiptRequest $request)
    {
        $this->authorizeCustomerId((int) $request->integer('customer_id'));

        try {
            $receipt = $this->receipts->createDraft($request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.receipts.show', $receipt)
            ->with('success', 'Receipt draft saved.');
    }

    public function show(CustomerReceipt $customerReceipt)
    {
        abort_unless(auth()->user()?->hasPermission('customer_receipts.view'), 403);
        $this->authorizeRecord($customerReceipt->customer_id);

        $customerReceipt->load([
            'customer', 'bankAccount', 'journalEntry', 'bankTransaction',
            'allocations.invoice', 'creator', 'poster', 'reversedBy',
        ]);

        $openInvoices = SalesInvoice::query()
            ->where('customer_id', $customerReceipt->customer_id)
            ->where('status', '!=', SalesInvoice::STATUS_CANCELLED)
            ->whereRaw('total > (amount_paid + COALESCE(amount_credited, 0))')
            ->orderBy('due_date')
            ->get();

        return view('accounting.receivables.receipts.show', [
            'receipt' => $customerReceipt,
            'openInvoices' => $openInvoices,
        ]);
    }

    public function post(CustomerReceipt $customerReceipt)
    {
        abort_unless(auth()->user()?->hasPermission('customer_receipts.post'), 403);
        $this->authorizeRecord($customerReceipt->customer_id);

        try {
            $receipt = $this->receipts->post($customerReceipt, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.receipts.show', $receipt)
            ->with('success', 'Receipt posted.');
    }

    public function allocate(AllocateCustomerReceiptRequest $request, CustomerReceipt $customerReceipt)
    {
        $this->authorizeRecord($customerReceipt->customer_id);

        try {
            $receipt = $this->receipts->allocate($customerReceipt, $request->validated('allocations'), $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.receipts.show', $receipt)
            ->with('success', 'Allocations applied.');
    }

    public function reverse(CustomerReceipt $customerReceipt)
    {
        abort_unless(auth()->user()?->hasPermission('customer_receipts.reverse'), 403);
        $this->authorizeRecord($customerReceipt->customer_id);

        try {
            $reversal = $this->receipts->reverse($customerReceipt, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.receipts.show', $reversal)
            ->with('success', 'Receipt reversed.');
    }

    public function destroy(CustomerReceipt $customerReceipt)
    {
        abort_unless(auth()->user()?->hasPermission('customer_receipts.update'), 403);
        $this->authorizeRecord($customerReceipt->customer_id);

        try {
            $this->receipts->deleteDraft($customerReceipt);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.receivables.receipts.index')
            ->with('success', 'Draft deleted.');
    }

    private function customersForSelect()
    {
        $linked = $this->linkedCustomer();
        if (auth()->user()?->isCustomer()) {
            return $linked ? collect([$linked]) : collect();
        }

        return Customer::query()->where('is_active', true)->orderBy('name')->get();
    }

    private function authorizeCustomerId(int $customerId): void
    {
        $this->authorizeRecord($customerId);
    }
}
