<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\Customer;
use App\Models\DeliveryTracking;
use App\Models\Dispatch;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesReturn;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportController extends Controller
{
    use ScopesSalesByCustomer;

    /** Soft cap for CSV / aggregation exports to prevent unbounded responses. */
    public const EXPORT_ROW_LIMIT = 10000;

    /** Soft cap for customer/product aggregation report rows. */
    public const AGGREGATION_LIMIT = 500;

    public function index()
    {
        abort_unless($this->canView(), 403);

        return view('sales.reports', [
            'customers' => $this->customerOptions(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function orderRegister(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $query = $this->soQuery($request)->with(['customer', 'warehouse'])->latest();

        if ($request->boolean('export')) {
            return $this->streamCsv(
                $query->limit(self::EXPORT_ROW_LIMIT)->cursor(),
                'so-register',
                ['order_number', 'customer', 'warehouse', 'status', 'order_date', 'total'],
                fn ($o) => [
                    $o->order_number,
                    $o->customer?->name ?: $o->customer_name,
                    $o->warehouse?->name,
                    $o->status,
                    optional($o->order_date)->format('Y-m-d'),
                    $o->total,
                ]
            );
        }

        return view('sales.report-order-register', [
            'orders' => $query->paginate(25)->withQueryString(),
            'customers' => $this->customerOptions(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'statuses' => SalesOrder::STATUSES,
        ]);
    }

    public function quotationRegister(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $query = Quotation::query()
            ->with(['customer', 'warehouse']);
        $this->scopeForCustomerRole($query);
        $query
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('quotation_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('quotation_date', '<=', $request->date_to))
            ->latest();

        if ($request->boolean('export')) {
            return $this->streamCsv(
                $query->limit(self::EXPORT_ROW_LIMIT)->cursor(),
                'quotation-register',
                ['quotation_number', 'customer', 'warehouse', 'status', 'quotation_date', 'total'],
                fn ($q) => [
                    $q->quotation_number,
                    $q->customer?->name,
                    $q->warehouse?->name,
                    $q->status,
                    optional($q->quotation_date)->format('Y-m-d'),
                    $q->total,
                ]
            );
        }

        return view('sales.report-quotation-register', [
            'quotations' => $query->paginate(25)->withQueryString(),
            'customers' => $this->customerOptions(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'statuses' => Quotation::STATUSES,
        ]);
    }

    public function customerWise(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $query = SalesOrder::query()
            ->selectRaw('customer_id, COUNT(*) as orders, COALESCE(SUM(total),0) as ordered_value')
            ->whereNotNull('customer_id')
            ->whereNotIn('status', [
                SalesOrder::STATUS_DRAFT,
                SalesOrder::STATUS_CANCELLED,
                SalesOrder::STATUS_REJECTED,
            ]);
        $this->scopeForCustomerRole($query);
        $rows = $query
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('order_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('order_date', '<=', $request->date_to))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->groupBy('customer_id')
            ->with('customer')
            ->orderByDesc('ordered_value')
            ->limit(self::AGGREGATION_LIMIT)
            ->get();

        return view('sales.report-customer', [
            'rows' => $rows,
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function productWise(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $rows = SalesOrderItem::query()
            ->selectRaw('product_id, SUM(quantity) as ordered_qty, SUM(dispatched_quantity) as dispatched_qty, SUM(returned_quantity) as returned_qty, SUM(line_total) as ordered_value')
            ->whereHas('salesOrder', function ($q) use ($request) {
                $this->scopeForCustomerRole($q);
                $q->whereNotIn('status', [
                    SalesOrder::STATUS_DRAFT,
                    SalesOrder::STATUS_CANCELLED,
                    SalesOrder::STATUS_REJECTED,
                ])
                    ->when($request->filled('date_from'), fn ($qq) => $qq->whereDate('order_date', '>=', $request->date_from))
                    ->when($request->filled('date_to'), fn ($qq) => $qq->whereDate('order_date', '<=', $request->date_to))
                    ->when($request->filled('customer_id'), fn ($qq) => $qq->where('customer_id', $request->customer_id))
                    ->when($request->filled('warehouse_id'), fn ($qq) => $qq->where('warehouse_id', $request->warehouse_id));
            })
            ->groupBy('product_id')
            ->with('product')
            ->orderByDesc('ordered_value')
            ->limit(self::AGGREGATION_LIMIT)
            ->get();

        return view('sales.report-product', [
            'rows' => $rows,
            'customers' => $this->customerOptions(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function dispatchRegister(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $query = Dispatch::query()->with(['salesOrder', 'customer', 'warehouse']);
        $this->scopeForCustomerRole($query);
        $query
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('dispatch_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('dispatch_date', '<=', $request->date_to))
            ->latest();

        if ($request->boolean('export')) {
            return $this->streamCsv(
                $query->limit(self::EXPORT_ROW_LIMIT)->cursor(),
                'dispatch-register',
                ['dispatch_number', 'sales_order', 'customer', 'warehouse', 'status', 'dispatch_date', 'tracking'],
                fn ($d) => [
                    $d->dispatch_number,
                    $d->salesOrder?->order_number,
                    $d->customer?->name,
                    $d->warehouse?->name,
                    $d->status,
                    optional($d->dispatch_date)->format('Y-m-d'),
                    $d->tracking_number,
                ]
            );
        }

        return view('sales.report-dispatch', [
            'dispatches' => $query->paginate(25)->withQueryString(),
            'customers' => $this->customerOptions(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'statuses' => [Dispatch::STATUS_DRAFT, Dispatch::STATUS_POSTED, Dispatch::STATUS_CANCELLED],
        ]);
    }

    public function deliveryPerformance(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $query = DeliveryTracking::query()->with(['salesOrder', 'dispatch', 'customer']);
        $this->scopeForCustomerRole($query);
        $query
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date_to))
            ->latest();

        $summaryQuery = DeliveryTracking::query();
        $this->scopeForCustomerRole($summaryQuery);
        $summaryDist = (clone $summaryQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $summary = [
            'total' => (int) $summaryDist->sum(),
            'delivered' => (int) ($summaryDist[DeliveryTracking::STATUS_DELIVERED] ?? 0),
            'failed' => (int) ($summaryDist[DeliveryTracking::STATUS_DELIVERY_FAILED] ?? 0),
            'in_flight' => (int) $summaryDist
                ->reject(fn ($_, $status) => in_array($status, DeliveryTracking::TERMINAL_STATUSES, true))
                ->sum(),
            'returned' => (int) ($summaryDist[DeliveryTracking::STATUS_RETURNED] ?? 0),
        ];

        return view('sales.report-delivery', [
            'deliveries' => $query->paginate(25)->withQueryString(),
            'summary' => $summary,
            'customers' => $this->customerOptions(),
            'statuses' => DeliveryTracking::STATUSES,
        ]);
    }

    public function returns(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $query = SalesReturn::query()->with(['salesOrder', 'customer', 'warehouse', 'items']);
        $this->scopeForCustomerRole($query);
        $query
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('return_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('return_date', '<=', $request->date_to))
            ->latest();

        if ($request->boolean('export')) {
            return $this->streamCsv(
                $query->limit(self::EXPORT_ROW_LIMIT)->cursor(),
                'sales-returns',
                ['return_number', 'sales_order', 'customer', 'warehouse', 'status', 'return_date', 'restock_qty', 'credit_note'],
                fn ($r) => [
                    $r->return_number,
                    $r->salesOrder?->order_number,
                    $r->customer?->name,
                    $r->warehouse?->name,
                    $r->status,
                    optional($r->return_date)->format('Y-m-d'),
                    $r->items->sum('restock_quantity'),
                    $r->credit_note_reference,
                ]
            );
        }

        return view('sales.report-returns', [
            'returns' => $query->paginate(25)->withQueryString(),
            'customers' => $this->customerOptions(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'statuses' => [SalesReturn::STATUS_DRAFT, SalesReturn::STATUS_POSTED, SalesReturn::STATUS_CANCELLED],
        ]);
    }

    public function summary(Request $request)
    {
        abort_unless($this->canView(), 403);
        $this->assertCustomerFilterAllowed($request);

        $base = $this->soQuery($request);
        $statusDist = (clone $base)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $quotationQuery = Quotation::query();
        $this->scopeForCustomerRole($quotationQuery);
        $returnQuery = SalesReturn::query()->where('status', SalesReturn::STATUS_POSTED);
        $this->scopeForCustomerRole($returnQuery);

        return view('sales.report-summary', [
            'summary' => [
                'orders' => (int) $statusDist->sum(),
                'value' => (float) (clone $base)->sum('total'),
                'pending' => (int) ($statusDist[SalesOrder::STATUS_PENDING_APPROVAL] ?? 0),
                'processing' => (int) ($statusDist[SalesOrder::STATUS_PROCESSING] ?? 0),
                'dispatched' => (int) ($statusDist[SalesOrder::STATUS_PARTIALLY_DISPATCHED] ?? 0)
                    + (int) ($statusDist[SalesOrder::STATUS_DISPATCHED] ?? 0),
                'delivered' => (int) ($statusDist[SalesOrder::STATUS_DELIVERED] ?? 0),
                'cancelled' => (int) ($statusDist[SalesOrder::STATUS_CANCELLED] ?? 0),
                'quotations' => $quotationQuery
                    ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
                    ->when($request->filled('date_from'), fn ($q) => $q->whereDate('quotation_date', '>=', $request->date_from))
                    ->when($request->filled('date_to'), fn ($q) => $q->whereDate('quotation_date', '<=', $request->date_to))
                    ->count(),
                'returns_posted' => $returnQuery
                    ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
                    ->when($request->filled('date_from'), fn ($q) => $q->whereDate('return_date', '>=', $request->date_from))
                    ->when($request->filled('date_to'), fn ($q) => $q->whereDate('return_date', '<=', $request->date_to))
                    ->count(),
            ],
            'customers' => $this->customerOptions(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function soQuery(Request $request): Builder
    {
        $query = SalesOrder::query();
        $this->scopeForCustomerRole($query);

        return $query
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('order_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('order_date', '<=', $request->date_to));
    }

    /**
     * @param  iterable<int, mixed>  $rows
     * @param  list<string>  $headers
     */
    private function streamCsv(iterable $rows, string $file, array $headers, callable $map): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows, $headers, $map) {
            $h = fopen('php://output', 'w');
            fputcsv($h, $headers);
            foreach ($rows as $row) {
                fputcsv($h, $map($row));
            }
            fclose($h);
        }, $file.'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function customerOptions()
    {
        $query = Customer::query()->orderBy('name');
        if (auth()->user()?->isCustomer()) {
            $linked = $this->linkedCustomer();

            return $query->whereKey($linked?->id ?? 0)->get(['id', 'name', 'code']);
        }

        return $query->get(['id', 'name', 'code']);
    }

    private function assertCustomerFilterAllowed(Request $request): void
    {
        if (! auth()->user()?->isCustomer()) {
            return;
        }

        $linked = $this->linkedCustomer();
        if ($request->filled('customer_id') && (int) $request->customer_id !== (int) ($linked?->id ?? 0)) {
            abort(403);
        }
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('reports.view')
            || $user->hasPermission('sales_orders.view')
            || $user->hasPermission('sales_orders.manage')
            || $user->hasPermission('quotations.view')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isManager()
            || $user->isCustomer();
    }
}
