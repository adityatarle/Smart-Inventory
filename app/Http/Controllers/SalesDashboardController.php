<?php

namespace App\Http\Controllers;

use App\Models\DeliveryTracking;
use App\Models\Dispatch;
use App\Models\PickList;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesReturn;
use App\Models\StockReservation;
use Illuminate\Support\Facades\DB;

class SalesDashboardController extends Controller
{
    public function index()
    {
        abort_unless($this->canView(), 403);

        $excluded = [
            SalesOrder::STATUS_DRAFT,
            SalesOrder::STATUS_CANCELLED,
            SalesOrder::STATUS_REJECTED,
        ];

        $ymExpr = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', COALESCE(order_date, created_at))"
            : "DATE_FORMAT(COALESCE(order_date, created_at), '%Y-%m')";

        $monthly = SalesOrder::query()
            ->selectRaw("{$ymExpr} as ym, COALESCE(SUM(total),0) as value")
            ->whereNotIn('status', $excluded)
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('ym')
            ->orderBy('ym')
            ->pluck('value', 'ym');

        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'));

        $statusDist = SalesOrder::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $customerWise = SalesOrder::query()
            ->selectRaw('customer_id, COALESCE(SUM(total),0) as value, COUNT(*) as orders')
            ->whereNotNull('customer_id')
            ->whereNotIn('status', $excluded)
            ->groupBy('customer_id')
            ->orderByDesc('value')
            ->limit(8)
            ->get();
        $customerWise->load('customer');

        $topProducts = SalesOrderItem::query()
            ->selectRaw('product_id, SUM(quantity) as ordered_qty, SUM(dispatched_quantity) as dispatched_qty, SUM(line_total) as value')
            ->whereHas('salesOrder', fn ($q) => $q->whereNotIn('status', $excluded))
            ->groupBy('product_id')
            ->with('product')
            ->orderByDesc('value')
            ->limit(8)
            ->get();

        $warehouseWise = SalesOrder::query()
            ->selectRaw('warehouse_id, COALESCE(SUM(total),0) as value, COUNT(*) as orders')
            ->whereNotNull('warehouse_id')
            ->whereNotIn('status', $excluded)
            ->groupBy('warehouse_id')
            ->orderByDesc('value')
            ->limit(8)
            ->get();
        $warehouseWise->load('warehouse');

        // One status histogram drives KPI counts (avoids repeated COUNT fan-out).
        $statusCountsMap = $statusDist->map(fn ($v) => (int) $v);
        $pendingDispatch = (int) ($statusCountsMap[SalesOrder::STATUS_PROCESSING] ?? 0)
            + (int) ($statusCountsMap[SalesOrder::STATUS_PARTIALLY_DISPATCHED] ?? 0);

        $monthStart = now()->startOfMonth();

        return view('sales.dashboard', [
            'stats' => [
                'total' => (int) $statusCountsMap->sum(),
                'pending_approval' => (int) ($statusCountsMap[SalesOrder::STATUS_PENDING_APPROVAL] ?? 0),
                'processing' => (int) ($statusCountsMap[SalesOrder::STATUS_PROCESSING] ?? 0),
                'pending_dispatch' => $pendingDispatch,
                'delivered' => (int) ($statusCountsMap[SalesOrder::STATUS_DELIVERED] ?? 0),
                'monthly_value' => (float) SalesOrder::query()
                    ->whereNotIn('status', $excluded)
                    ->where('created_at', '>=', $monthStart)
                    ->sum('total'),
                'quotations_open' => Quotation::whereIn('status', [
                    Quotation::STATUS_SENT,
                    Quotation::STATUS_ACCEPTED,
                ])->count(),
                'active_reservations' => StockReservation::whereIn('status', [
                    StockReservation::STATUS_ACTIVE,
                    StockReservation::STATUS_PARTIALLY_RELEASED,
                ])->count(),
                'open_deliveries' => DeliveryTracking::whereNotIn('status', DeliveryTracking::TERMINAL_STATUSES)->count(),
                'returns_month' => SalesReturn::query()
                    ->where('status', SalesReturn::STATUS_POSTED)
                    ->where('posted_at', '>=', $monthStart)
                    ->count(),
                'dispatches_month' => Dispatch::query()
                    ->where('status', Dispatch::STATUS_POSTED)
                    ->where('posted_at', '>=', $monthStart)
                    ->count(),
            ],
            'months' => $months,
            'monthlyValues' => $months->map(fn ($m) => (float) ($monthly[$m] ?? 0)),
            'statusLabels' => collect(SalesOrder::STATUSES)->mapWithKeys(fn ($s) => [
                $s => str_replace('_', ' ', ucfirst($s)),
            ]),
            'statusCounts' => collect(SalesOrder::STATUSES)->map(fn ($s) => (int) ($statusCountsMap[$s] ?? 0)),

            'customerWise' => $customerWise,
            'topProducts' => $topProducts,
            'warehouseWise' => $warehouseWise,
            'recentOrders' => SalesOrder::with(['customer', 'warehouse'])->latest()->take(8)->get(),
            'pendingApprovals' => SalesOrder::with(['customer', 'submitter'])
                ->where('status', SalesOrder::STATUS_PENDING_APPROVAL)
                ->latest('submitted_at')
                ->take(6)
                ->get(),
            'pendingPicking' => PickList::with(['salesOrder', 'warehouse'])
                ->whereIn('status', [PickList::STATUS_PENDING_PICKING, PickList::STATUS_PICKING])
                ->latest()
                ->take(6)
                ->get(),
            'pendingDispatch' => PickList::with(['salesOrder', 'warehouse'])
                ->where('status', PickList::STATUS_PACKED)
                ->latest()
                ->take(6)
                ->get(),
            'recentDeliveries' => DeliveryTracking::with(['salesOrder', 'dispatch', 'customer'])
                ->latest()
                ->take(6)
                ->get(),
        ]);
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.view')
            || $user->hasPermission('reports.view')
            || $user->hasPermission('sales_orders.manage')
            || $user->hasPermission('quotations.view')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isManager();
    }
}
