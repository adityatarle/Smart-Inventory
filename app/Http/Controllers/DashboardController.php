<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $totalProducts = Product::count();
        $totalOrders = SalesOrder::count() + PurchaseOrder::count();
        $lowStock = WarehouseStock::query()
            ->join('products', 'products.id', '=', 'warehouse_stocks.product_id')
            ->whereColumn('warehouse_stocks.quantity', '<=', 'products.reorder_level')
            ->count();
        $openAlertCount = \App\Models\StockAlert::query()->open()->count();


        $categoryStock = Category::query()
            ->leftJoin('products', 'products.category_id', '=', 'categories.id')
            ->leftJoin('warehouse_stocks', 'warehouse_stocks.product_id', '=', 'products.id')
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('categories.name')
            ->get([
                'categories.name',
                DB::raw('COALESCE(SUM(warehouse_stocks.quantity), 0) as qty'),
            ]);

        $warehouseStock = Warehouse::query()
            ->leftJoin('warehouse_stocks', 'warehouse_stocks.warehouse_id', '=', 'warehouses.id')
            ->groupBy('warehouses.id', 'warehouses.name')
            ->orderBy('warehouses.name')
            ->get([
                'warehouses.name',
                DB::raw('COALESCE(SUM(warehouse_stocks.quantity), 0) as qty'),
            ]);

        $ymExpr = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";

        $monthlySales = SalesOrder::query()
            ->selectRaw("{$ymExpr} as ym, COUNT(*) as total")
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('ym')
            ->orderBy('ym')
            ->pluck('total', 'ym');

        $monthlyPurchases = PurchaseOrder::query()
            ->selectRaw("{$ymExpr} as ym, COUNT(*) as total")
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('ym')
            ->orderBy('ym')
            ->pluck('total', 'ym');

        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'));

        $stockInOut = StockMovement::query()
            ->selectRaw("{$ymExpr} as ym,
                SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as stock_in,
                SUM(CASE WHEN quantity < 0 THEN ABS(quantity) ELSE 0 END) as stock_out")
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->keyBy('ym');

        $recentOrders = SalesOrder::with(['customer', 'warehouse'])->latest()->take(6)->get();
        $lowStockItems = WarehouseStock::with(['product', 'warehouse'])
            ->join('products', 'products.id', '=', 'warehouse_stocks.product_id')
            ->whereColumn('warehouse_stocks.quantity', '<=', 'products.reorder_level')
            ->select('warehouse_stocks.*')
            ->latest('warehouse_stocks.updated_at')
            ->take(6)
            ->get();
        $recentActivities = ActivityLog::with('user')->latest()->take(8)->get();

        $soStatusCounts = SalesOrder::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $orderStatus = [
            'pending_approval' => (int) ($soStatusCounts[SalesOrder::STATUS_PENDING_APPROVAL] ?? 0),
            'processing' => (int) ($soStatusCounts[SalesOrder::STATUS_PROCESSING] ?? 0),
            'dispatched' => (int) ($soStatusCounts[SalesOrder::STATUS_PARTIALLY_DISPATCHED] ?? 0)
                + (int) ($soStatusCounts[SalesOrder::STATUS_DISPATCHED] ?? 0),
            'delivered' => (int) ($soStatusCounts[SalesOrder::STATUS_DELIVERED] ?? 0),
            'cancelled' => (int) ($soStatusCounts[SalesOrder::STATUS_CANCELLED] ?? 0),
            'draft' => (int) ($soStatusCounts[SalesOrder::STATUS_DRAFT] ?? 0),
        ];

        $stockTotals = WarehouseStock::query()
            ->selectRaw('COALESCE(SUM(quantity), 0) as units, COALESCE(SUM(quantity * average_cost), 0) as value')
            ->first();

        return view('dashboard.index', [
            'kpis' => [
                'products' => $totalProducts,
                'inventory_value' => (float) ($stockTotals->value ?? 0),

                'orders' => $totalOrders,
                'low_stock' => $lowStock,
                'open_alerts' => $openAlertCount,
            ],
            'categoryStock' => $categoryStock,
            'warehouseStock' => $warehouseStock,
            'months' => $months,
            'monthlySales' => $months->map(fn ($m) => (int) ($monthlySales[$m] ?? 0)),
            'monthlyPurchases' => $months->map(fn ($m) => (int) ($monthlyPurchases[$m] ?? 0)),
            'stockIn' => $months->map(fn ($m) => (int) ($stockInOut[$m]->stock_in ?? 0)),
            'stockOut' => $months->map(fn ($m) => (int) ($stockInOut[$m]->stock_out ?? 0)),
            'recentOrders' => $recentOrders,
            'lowStockItems' => $lowStockItems,
            'recentActivities' => $recentActivities,
            'orderStatus' => $orderStatus,
            'totalWarehouses' => Warehouse::count(),
            'totalUnits' => (int) ($stockTotals->units ?? 0),
        ]);
    }
}
