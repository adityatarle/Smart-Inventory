<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\PickList;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\PackingService;
use App\Services\PickingService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PickListController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(
        private readonly PickingService $picking,
        private readonly PackingService $packing,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $pickLists = $this->scopeForCustomerViaSalesOrder(
            PickList::query()
                ->with(['warehouse', 'salesOrder.customer', 'createdBy'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
                ->when($request->filled('search'), function ($q) use ($request) {
                    $term = '%'.$request->search.'%';
                    $q->where(function ($inner) use ($term) {
                        $inner->where('pick_number', 'like', $term)
                            ->orWhereHas('salesOrder', fn ($so) => $so->where('order_number', 'like', $term));
                    });
                })
                ->latest()
        )->paginate(12)->withQueryString();

        return view('sales.pick-lists.index', [
            'pickLists' => $pickLists,
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'statuses' => PickList::STATUSES,
            'canManage' => $this->canManage(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $data = $request->validate([
            'sales_order_id' => ['required', 'exists:sales_orders,id'],
        ]);

        try {
            $order = SalesOrder::query()->findOrFail($data['sales_order_id']);
            $this->authorizeRecord((int) $order->customer_id);

            $pickList = $this->picking->generateForOrder($order);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('pick-lists.show', $pickList)
            ->with('success', 'Pick list '.$pickList->pick_number.' generated.');
    }

    public function show(PickList $pickList)
    {
        abort_unless($this->canView(), 403);
        $pickList->loadMissing('salesOrder');
        $this->authorizeRecord((int) $pickList->salesOrder?->customer_id);

        $pickList->load([
            'warehouse', 'salesOrder.customer', 'createdBy', 'pickedBy', 'packedBy',
            'items.product', 'items.salesOrderItem',
        ]);

        return view('sales.pick-lists.show', [
            'pickList' => $pickList,
            'canManage' => $this->canManage(),
        ]);
    }

    public function start(PickList $pickList)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizePickList($pickList);

        try {
            $this->picking->startPicking($pickList);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Picking started.');
    }

    public function updatePicking(Request $request, PickList $pickList)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizePickList($pickList);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.pick_list_item_id' => ['required', 'integer', 'exists:pick_list_items,id'],
            'items.*.picked_quantity' => ['required', 'integer', 'min:0'],
            'items.*.remarks' => ['nullable', 'string'],
            'complete' => ['nullable', 'boolean'],
        ]);

        try {
            $this->picking->recordPicking($pickList, $data['items']);
            if ($request->boolean('complete')) {
                $this->picking->completePicking($pickList->fresh());
            }
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return back()->with('success', $request->boolean('complete') ? 'Picking completed.' : 'Picking quantities saved.');
    }

    public function completePicking(PickList $pickList)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizePickList($pickList);

        try {
            $this->picking->completePicking($pickList);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Picking completed. Ready for packing.');
    }

    public function startPacking(PickList $pickList)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizePickList($pickList);

        try {
            $this->packing->startPacking($pickList);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Packing started.');
    }

    public function updatePacking(Request $request, PickList $pickList)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizePickList($pickList);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.pick_list_item_id' => ['required', 'integer', 'exists:pick_list_items,id'],
            'items.*.packed_quantity' => ['required', 'integer', 'min:0'],
            'items.*.remarks' => ['nullable', 'string'],
            'packing_notes' => ['nullable', 'string'],
            'complete' => ['nullable', 'boolean'],
        ]);

        try {
            $this->packing->recordPacking($pickList, $data['items'], $data['packing_notes'] ?? null);
            if ($request->boolean('complete')) {
                $this->packing->completePacking($pickList->fresh());
            }
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return back()->with('success', $request->boolean('complete') ? 'Packing completed.' : 'Packing quantities saved.');
    }

    public function completePacking(PickList $pickList)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizePickList($pickList);

        try {
            $this->packing->completePacking($pickList);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Packing completed. Ready for dispatch.');
    }

    private function authorizePickList(PickList $pickList): void
    {
        $pickList->loadMissing('salesOrder');
        $this->authorizeRecord((int) $pickList->salesOrder?->customer_id);
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.view')
            || $user->hasPermission('sales_orders.pick')
            || $user->hasPermission('sales_orders.pack')
            || $user->hasPermission('sales_orders.dispatch')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isCustomer();
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.pick')
            || $user->hasPermission('sales_orders.pack')
            || $user->hasPermission('sales_orders.dispatch')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isManager();
    }
}
