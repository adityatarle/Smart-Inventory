<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\Dispatch;
use App\Models\PickList;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\DispatchService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DispatchController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(private readonly DispatchService $dispatches)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $dispatches = $this->scopeForCustomerRole(
            Dispatch::query()
                ->with(['salesOrder', 'customer', 'warehouse', 'postedBy'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
                ->when($request->filled('search'), function ($q) use ($request) {
                    $term = '%'.$request->search.'%';
                    $q->where(function ($inner) use ($term) {
                        $inner->where('dispatch_number', 'like', $term)
                            ->orWhere('tracking_number', 'like', $term)
                            ->orWhereHas('salesOrder', fn ($so) => $so->where('order_number', 'like', $term));
                    });
                })
                ->latest()
        )->paginate(12)->withQueryString();

        return view('sales.dispatches.index', [
            'dispatches' => $dispatches,
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canManage' => $this->canManage(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $order = SalesOrder::query()
            ->with(['items.product', 'customer', 'warehouse', 'pickLists' => fn ($q) => $q->where('status', PickList::STATUS_PACKED)->latest()])
            ->findOrFail($request->integer('sales_order_id'));

        $this->authorizeRecord((int) $order->customer_id);

        $pickList = null;
        if ($request->filled('pick_list_id')) {
            $pickList = PickList::query()->with('items')->findOrFail($request->integer('pick_list_id'));
            abort_unless((int) $pickList->sales_order_id === (int) $order->id, 403);
        } else {
            $pickList = $order->pickLists->first();
            if ($pickList) {
                $pickList->load('items');
            }
        }

        return view('sales.dispatches.create', [
            'salesOrder' => $order,
            'pickList' => $pickList,
            'suggestedLines' => $this->dispatches->suggestedLines($order, $pickList),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $data = $request->validate([
            'sales_order_id' => ['required', 'exists:sales_orders,id'],
            'pick_list_id' => ['nullable', 'exists:pick_lists,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'dispatch_date' => ['required', 'date'],
            'transporter' => ['nullable', 'string', 'max:255'],
            'vehicle_number' => ['nullable', 'string', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'courier_details' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sales_order_item_id' => ['required', 'integer', 'exists:sales_order_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
            'post' => ['nullable', 'boolean'],
        ]);

        try {
            $order = SalesOrder::query()->findOrFail($data['sales_order_id']);
            $this->authorizeRecord((int) $order->customer_id);

            $dispatch = $this->dispatches->createDraft(
                $order,
                $data,
                $data['items'],
                $data['pick_list_id'] ?? null
            );

            if ($request->boolean('post')) {
                $this->dispatches->post($dispatch);
            }
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('dispatches.show', $dispatch)
            ->with('success', $request->boolean('post')
                ? 'Dispatch posted and inventory updated.'
                : 'Draft dispatch saved.');
    }

    public function show(Dispatch $dispatch)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord((int) $dispatch->customer_id);

        $dispatch->load([
            'salesOrder.customer', 'customer', 'warehouse', 'pickList',
            'createdBy', 'postedBy', 'items.product', 'movements.product', 'deliveryTracking',
        ]);

        return view('sales.dispatches.show', [
            'dispatch' => $dispatch,
            'canManage' => $this->canManage(),
        ]);
    }

    public function post(Dispatch $dispatch)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord((int) $dispatch->customer_id);

        try {
            $this->dispatches->post($dispatch);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Dispatch posted. Stock issued via InventoryService and reservations released.');
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.view')
            || $user->hasPermission('sales_orders.dispatch')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isCustomer();
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.dispatch')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isManager();
    }
}
