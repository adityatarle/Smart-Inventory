<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\SalesPartner;
use App\Models\SalesPerson;
use App\Models\Warehouse;
use App\Services\SalesInvoiceService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SalesInvoiceController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(private readonly SalesInvoiceService $invoices)
    {
    }

    public function index()
    {
        $invoices = $this->scopeForCustomerRole(
            SalesInvoice::query()->with(['customer', 'warehouse', 'salesOrder', 'salesPerson'])
        )->latest()->paginate(12);

        return view('sales.invoices.index', compact('invoices'));
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()->canOperateOrders(), 403);

        return view('sales.invoices.create', array_merge($this->formData(), [
            'salesOrderId' => $request->integer('sales_order_id') ?: null,
        ]));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->canOperateOrders(), 403);

        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'sales_order_id' => ['nullable', 'exists:sales_orders,id'],
            'sales_person_id' => ['nullable', 'exists:sales_persons,id'],
            'sales_partner_id' => ['nullable', 'exists:sales_partners,id'],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        try {
            $invoice = $this->invoices->createManual($data, $data['items']);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('sales-invoices.show', $invoice)->with('success', 'Sales invoice created.');
    }

    public function show(SalesInvoice $salesInvoice)
    {
        $this->authorizeRecord($salesInvoice->customer_id);
        $salesInvoice->load(['customer', 'warehouse', 'salesOrder', 'salesPerson', 'partner', 'createdBy', 'items.product']);

        return view('sales.invoices.show', compact('salesInvoice'));
    }

    /**
     * Legacy pay route — Phase 6.4 requires customer receipts.
     * Does not set amount_paid directly; redirects into the receipt workflow.
     */
    public function markPaid(SalesInvoice $salesInvoice)
    {
        abort_unless(
            auth()->user()->hasPermission('customer_receipts.create')
            || auth()->user()->canOperateOrders(),
            403
        );

        $this->authorizeRecord($salesInvoice->customer_id);

        if ($salesInvoice->status === SalesInvoice::STATUS_CANCELLED) {
            return back()->withErrors(['status' => 'Cancelled invoices cannot be paid.']);
        }

        if ($salesInvoice->status === SalesInvoice::STATUS_PAID) {
            return back()->withErrors(['status' => 'Invoice is already fully paid via receipts.']);
        }

        return redirect()
            ->route('accounting.receivables.receipts.create', [
                'customer_id' => $salesInvoice->customer_id,
                'sales_invoice_id' => $salesInvoice->id,
            ])
            ->with('info', 'Record a customer receipt to apply payment. Direct mark-paid is disabled.');
    }

    public function cancel(SalesInvoice $salesInvoice)
    {
        abort_unless(auth()->user()->canOperateOrders(), 403);

        if ($salesInvoice->status === SalesInvoice::STATUS_PAID) {
            return back()->withErrors(['status' => 'Paid invoices cannot be cancelled.']);
        }
        if ((float) $salesInvoice->amount_paid > 0) {
            return back()->withErrors(['status' => 'Invoices with receipt allocations cannot be cancelled. Reverse receipts first.']);
        }

        $salesInvoice->updateTrusted(['status' => SalesInvoice::STATUS_CANCELLED]);


        return back()->with('success', 'Invoice cancelled.');
    }

    private function formData(): array
    {
        return [
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
            'products' => Product::where('is_active', true)->orderBy('name')->get(),
            'persons' => SalesPerson::where('is_active', true)->orderBy('name')->get(),
            'partners' => SalesPartner::where('is_active', true)->orderBy('name')->get(),
            'orders' => SalesOrder::with('customer')
                ->whereIn('status', SalesOrder::INVOICEABLE_STATUSES)
                ->latest()
                ->take(50)
                ->get(),
        ];
    }

    private function authorizeRecord(?int $customerId): void
    {
        $linked = $this->linkedCustomer();
        if (auth()->user()->isCustomer() && $linked?->id !== $customerId) {
            abort(403);
        }
    }
}
