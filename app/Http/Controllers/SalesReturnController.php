<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\Dispatch;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Models\Warehouse;
use App\Services\SalesReturnService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SalesReturnController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(private readonly SalesReturnService $returns)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $returns = $this->scopeForCustomerRole(
            SalesReturn::query()
                ->with(['salesOrder', 'customer', 'warehouse', 'dispatch', 'postedBy'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
                ->when($request->filled('search'), function ($q) use ($request) {
                    $term = '%'.$request->search.'%';
                    $q->where(function ($inner) use ($term) {
                        $inner->where('return_number', 'like', $term)
                            ->orWhere('credit_note_reference', 'like', $term)
                            ->orWhereHas('salesOrder', fn ($so) => $so->where('order_number', 'like', $term))
                            ->orWhereHas('dispatch', fn ($d) => $d->where('dispatch_number', 'like', $term));
                    });
                })
                ->latest()
        )->paginate(12)->withQueryString();

        return view('sales.returns.index', [
            'returns' => $returns,
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canManage' => $this->canManage(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $order = SalesOrder::query()
            ->with([
                'items.product',
                'customer',
                'warehouse',
                'dispatches' => fn ($q) => $q->where('status', Dispatch::STATUS_POSTED)->latest(),
            ])
            ->findOrFail($request->integer('sales_order_id'));

        $this->authorizeRecord((int) $order->customer_id);

        $dispatch = null;
        if ($request->filled('dispatch_id')) {
            $dispatch = Dispatch::query()->with('items')->findOrFail($request->integer('dispatch_id'));
            abort_unless((int) $dispatch->sales_order_id === (int) $order->id, 403);
            $this->authorizeRecord((int) $dispatch->customer_id);
        }

        return view('sales.returns.create', [
            'salesOrder' => $order,
            'dispatch' => $dispatch,
            'suggestedLines' => $this->returns->suggestedLines($order, $dispatch),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'reasons' => SalesReturn::REASONS,
            'conditions' => SalesReturnItem::CONDITIONS,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $data = $request->validate([
            'sales_order_id' => ['required', 'exists:sales_orders,id'],
            'dispatch_id' => ['nullable', 'exists:dispatches,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'return_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', Rule::in(SalesReturn::REASONS)],
            'credit_note_reference' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sales_order_item_id' => ['required', 'integer', 'exists:sales_order_items,id'],
            'items.*.dispatch_item_id' => ['nullable', 'integer', 'exists:dispatch_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
            'items.*.accepted_quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.rejected_quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.restock_quantity' => ['nullable', 'integer', 'min:0'],
            'items.*.condition' => ['nullable', 'string', Rule::in(SalesReturnItem::CONDITIONS)],
            'items.*.reason' => ['nullable', 'string', 'max:255'],
            'items.*.notes' => ['nullable', 'string'],
            'post' => ['nullable', 'boolean'],
        ]);

        try {
            $order = SalesOrder::query()->findOrFail($data['sales_order_id']);
            $this->authorizeRecord((int) $order->customer_id);

            $return = $this->returns->createDraft(
                $order,
                $data,
                $data['items'],
                $data['dispatch_id'] ?? null
            );

            if ($request->boolean('post')) {
                $this->returns->post($return);
            }
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('sales-returns.show', $return)
            ->with('success', $request->boolean('post')
                ? 'Return posted. Restockable qty received via InventoryService.'
                : 'Draft return saved.');
    }

    public function show(SalesReturn $salesReturn)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord((int) $salesReturn->customer_id);

        $salesReturn->load([
            'salesOrder.customer', 'customer', 'warehouse', 'dispatch',
            'createdBy', 'postedBy', 'items.product', 'movements.product',
        ]);

        return view('sales.returns.show', [
            'salesReturn' => $salesReturn,
            'canManage' => $this->canManage(),
        ]);
    }

    public function post(SalesReturn $salesReturn)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord((int) $salesReturn->customer_id);

        try {
            $this->returns->post($salesReturn);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Return posted. Only restock quantity increased inventory.');
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.view')
            || $user->hasPermission('sales_orders.return')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isCustomer();
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.return')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isManager();
    }
}
