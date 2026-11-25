<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Http\Requests\StoreSalesOrderRequest;
use App\Models\BlanketOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesPartner;
use App\Models\SalesPerson;
use App\Models\Warehouse;
use App\Models\ActivityLog;
use App\Models\WarehouseStock;
use App\Services\SalesApprovalService;
use App\Services\SalesInvoiceService;
use App\Services\SalesOrderService;
use App\Services\StockReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SalesOrderController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(
        private readonly SalesOrderService $orders,
        private readonly SalesApprovalService $approvals,
        private readonly StockReservationService $reservations,
        private readonly SalesInvoiceService $invoices,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $orders = $this->scopeForCustomerRole(
            SalesOrder::query()->with(['warehouse', 'customer', 'salesPerson', 'createdBy'])
        )
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('order_number', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)
                        ->orWhere('notes', 'like', $term)
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('code', 'like', $term));
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('sales.orders.index', [
            'orders' => $orders,
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'statuses' => SalesOrder::STATUSES,
            'canManage' => $this->canManage(),
        ]);
    }

    public function create(Request $request)
    {
        $user = auth()->user();
        abort_unless(
            $this->canManage() || ($user->isCustomer() && $this->linkedCustomer()),
            403
        );

        return view('sales.orders.create', array_merge($this->formData(), [
            'blanketOrderId' => $request->integer('blanket_order_id') ?: null,
            'quotationId' => $request->integer('quotation_id') ?: null,
        ]));
    }

    public function store(StoreSalesOrderRequest $request)
    {
        $user = Auth::user();
        $data = $request->validated();

        $linked = $this->linkedCustomer();
        if ($user->isCustomer()) {
            abort_unless($linked && (int) $data['customer_id'] === $linked->id, 403);
        }

        try {
            $order = $this->orders->createDraft($this->header($data), $data['items']);

            if ($request->boolean('submit') && ! $user->isCustomer()) {
                $this->orders->submit($order);
            }
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('sales-orders.show', $order)->with('success', 'Sales order saved.');
    }

    public function show(SalesOrder $salesOrder)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord($salesOrder->customer_id);

        $salesOrder->load([
            'warehouse', 'customer', 'salesPerson', 'partner', 'quotation', 'blanketOrder',
            'createdBy', 'submitter', 'approver', 'rejector', 'items.product', 'invoice',
            'reservations.items.product',
        ]);

        $reservationIds = $salesOrder->reservations()->pluck('id');
        $reservationMorph = (new \App\Models\StockReservation)->getMorphClass();

        $approvalHistory = ActivityLog::query()
            ->where(function ($q) use ($salesOrder, $reservationIds, $reservationMorph) {
                $q->where(function ($inner) use ($salesOrder) {
                    $inner->where('subject_type', $salesOrder->getMorphClass())
                        ->where('subject_id', $salesOrder->id);
                });
                if ($reservationIds->isNotEmpty()) {
                    $q->orWhere(function ($inner) use ($reservationIds, $reservationMorph) {
                        $inner->where('subject_type', $reservationMorph)
                            ->whereIn('subject_id', $reservationIds);
                    });
                }
            })
            ->whereIn('action', [
                'sales_order.created',
                'sales_order.updated',
                'sales_order.submitted',
                'sales_order.approved',
                'sales_order.rejected',
                'sales_order.cancelled',
                'stock_reservation.created',
                'stock_reservation.released',
            ])
            ->with('user')
            ->latest()
            ->limit(30)
            ->get();

        $stockPreview = $this->stockPreviewForOrder($salesOrder);

        return view('sales.orders.show', [
            'salesOrder' => $salesOrder,
            'canManage' => $this->canManage(),
            'canApprove' => $this->canApprove(),
            'canReserve' => $this->canReserve(),
            'activeReservation' => $this->reservations->activeReservationFor($salesOrder),
            'stockPreview' => $stockPreview,
            'approvalHistory' => $approvalHistory,
        ]);
    }

    public function approvals(Request $request)
    {
        abort_unless($this->canApprove() || $this->canView(), 403);

        $orders = SalesOrder::query()
            ->with(['warehouse', 'customer', 'submitter'])
            ->where('status', SalesOrder::STATUS_PENDING_APPROVAL)
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('order_number', 'like', $term)
                        ->orWhere('customer_name', 'like', $term);
                });
            })
            ->latest('submitted_at')
            ->paginate(12)
            ->withQueryString();

        return view('sales.orders.approvals', [
            'orders' => $orders,
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canApprove' => $this->canApprove(),
        ]);
    }

    public function edit(SalesOrder $salesOrder)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($salesOrder->customer_id);
        abort_unless($salesOrder->isEditable(), 403);

        return view('sales.orders.edit', array_merge($this->formData(), [
            'salesOrder' => $salesOrder->load('items'),
            'blanketOrderId' => $salesOrder->blanket_order_id,
            'quotationId' => $salesOrder->quotation_id,
        ]));
    }

    public function update(StoreSalesOrderRequest $request, SalesOrder $salesOrder)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($salesOrder->customer_id);

        try {
            $data = $request->validated();
            $salesOrder = $this->orders->updateDraft($salesOrder, $this->header($data), $data['items']);

            if ($request->boolean('submit')) {
                $this->orders->submit($salesOrder);
            }
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', 'Sales order updated.');
    }

    public function submit(SalesOrder $salesOrder)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($salesOrder->customer_id);

        try {
            $this->orders->submit($salesOrder);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Sales order submitted for approval.');
    }

    public function approve(SalesOrder $salesOrder)
    {
        abort_unless($this->canApprove(), 403);

        try {
            $this->approvals->approve($salesOrder);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Sales order approved.');
    }

    public function reject(Request $request, SalesOrder $salesOrder)
    {
        abort_unless($this->canApprove(), 403);

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->approvals->reject($salesOrder, $data['rejection_reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Sales order rejected.');
    }

    public function print(SalesOrder $salesOrder)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord($salesOrder->customer_id);

        $salesOrder->load(['customer', 'warehouse', 'salesPerson', 'createdBy', 'items.product']);

        return view('sales.orders.print', compact('salesOrder'));
    }

    public function reserve(SalesOrder $salesOrder)
    {
        abort_unless($this->canReserve(), 403);

        try {
            $reservation = $this->reservations->reserveForOrder($salesOrder);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()
            ->route('sales-orders.reservation', $salesOrder)
            ->with('success', 'Stock reserved ('.$reservation->reservation_number.'). Physical stock unchanged.');
    }

    public function reservation(SalesOrder $salesOrder)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord($salesOrder->customer_id);

        $salesOrder->load(['customer', 'warehouse', 'items.product']);
        $reservation = $this->reservations->activeReservationFor($salesOrder)
            ?: $salesOrder->reservations()->with(['items.product', 'reservedBy'])->latest('id')->first();

        $stockPreview = $this->stockPreviewForOrder($salesOrder);

        return view('sales.orders.reservation', [
            'salesOrder' => $salesOrder,
            'reservation' => $reservation,
            'stockPreview' => $stockPreview,
            'canReserve' => $this->canReserve(),
        ]);
    }

    /**
     * Legacy fulfill retired (Phase 5.12.9) — retained as 410 Gone; never mutates stock.
     * Stock-out must go through DispatchService + InventoryService only.
     */
    public function fulfill(SalesOrder $salesOrder)
    {
        abort_unless($this->canManage(), 403);

        abort(410, 'Legacy fulfill is retired. Create and post a dispatch to issue stock via InventoryService.');
    }


    /**
     * @return array<int, array{physical:int, reserved:int, available:int}>
     */
    private function stockPreviewForOrder(SalesOrder $salesOrder): array
    {
        $productIds = $salesOrder->items->pluck('product_id')->unique()->filter()->values();
        if ($productIds->isEmpty()) {
            return [];
        }

        $stocks = WarehouseStock::query()
            ->where('warehouse_id', $salesOrder->warehouse_id)
            ->whereIn('product_id', $productIds)
            ->get()
            ->keyBy('product_id');

        $preview = [];
        foreach ($salesOrder->items as $item) {
            $stock = $stocks->get($item->product_id);
            $preview[$item->id] = [
                'physical' => (int) ($stock?->quantity ?? 0),
                'reserved' => (int) ($stock?->reserved_quantity ?? 0),
                'available' => (int) ($stock?->availableQuantity() ?? 0),
            ];
        }

        return $preview;
    }

    public function createInvoice(SalesOrder $salesOrder)
    {
        abort_unless($this->canManage(), 403);

        try {
            $result = $this->invoices->createFromSalesOrder($salesOrder);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()
            ->route('sales-invoices.show', $result['invoice'])
            ->with('success', $result['created']
                ? 'Sales invoice created.'
                : 'Invoice already exists for this order.');
    }

    public function cancel(Request $request, SalesOrder $salesOrder)
    {
        abort_unless($this->canManage() || auth()->user()->isCustomer(), 403);
        $this->authorizeRecord($salesOrder->customer_id);

        try {
            $this->orders->cancel($salesOrder, $request->input('cancellation_reason'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Sales order cancelled.');
    }

    private function header(array $data): array
    {
        return [
            'customer_id' => $data['customer_id'],
            'warehouse_id' => $data['warehouse_id'],
            'sales_person_id' => $data['sales_person_id'] ?? null,
            'sales_partner_id' => $data['sales_partner_id'] ?? null,
            'quotation_id' => $data['quotation_id'] ?? null,
            'blanket_order_id' => $data['blanket_order_id'] ?? null,
            'order_date' => $data['order_date'],
            'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
            'billing_address' => $data['billing_address'] ?? null,
            'shipping_address' => $data['shipping_address'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function formData(): array
    {
        $linked = $this->linkedCustomer();

        return [
            'customers' => $linked
                ? collect([$linked])
                : Customer::where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
            'products' => Product::where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name', 'sell_price', 'description']),
            'persons' => SalesPerson::where('is_active', true)->orderBy('name')->get(),
            'partners' => SalesPartner::where('is_active', true)->orderBy('name')->get(),
            'blankets' => BlanketOrder::where('status', 'active')->with('customer')->latest()->get(),
            'isCustomer' => auth()->user()->isCustomer(),
        ];
    }

    private function authorizeRecord(?int $customerId): void
    {
        $linked = $this->linkedCustomer();
        if (Auth::user()->isCustomer() && $linked?->id !== $customerId) {
            abort(403);
        }
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.view')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isCustomer();
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.create')
            || $user->hasPermission('sales_orders.update')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin();
    }

    private function canApprove(): bool
    {
        return (bool) auth()->user()?->canApproveSalesOrders();
    }

    private function canReserve(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.reserve')
            || $user->hasPermission('sales_orders.confirm')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isManager();
    }
}
