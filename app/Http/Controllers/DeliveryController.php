<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Models\DeliveryTracking;
use App\Models\Dispatch;
use App\Services\DeliveryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeliveryController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(private readonly DeliveryService $deliveries)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $deliveries = $this->scopeForCustomerRole(
            DeliveryTracking::query()
                ->with(['salesOrder', 'customer', 'dispatch', 'warehouse'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->when($request->filled('search'), function ($q) use ($request) {
                    $term = '%'.$request->search.'%';
                    $q->where(function ($inner) use ($term) {
                        $inner->where('delivery_number', 'like', $term)
                            ->orWhere('tracking_number', 'like', $term)
                            ->orWhereHas('salesOrder', fn ($so) => $so->where('order_number', 'like', $term))
                            ->orWhereHas('dispatch', fn ($d) => $d->where('dispatch_number', 'like', $term));
                    });
                })
                ->latest()
        )->paginate(12)->withQueryString();

        return view('sales.deliveries.index', [
            'deliveries' => $deliveries,
            'statuses' => DeliveryTracking::STATUSES,
            'canManage' => $this->canManage(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $dispatch = Dispatch::query()
            ->with(['salesOrder.customer', 'customer', 'warehouse', 'deliveryTracking'])
            ->findOrFail($request->integer('dispatch_id'));

        $this->authorizeRecord((int) $dispatch->customer_id);

        abort_unless($dispatch->isPosted(), 422, 'Only posted dispatches can start delivery tracking.');
        abort_if($dispatch->deliveryTracking, 422, 'Delivery tracking already exists for this dispatch.');

        return view('sales.deliveries.create', [
            'dispatch' => $dispatch,
            'salesOrder' => $dispatch->salesOrder,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $data = $request->validate([
            'dispatch_id' => ['required', 'exists:dispatches,id'],
            'expected_delivery_date' => ['nullable', 'date'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'courier_details' => ['nullable', 'string', 'max:255'],
            'shipping_address' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $dispatch = Dispatch::query()->findOrFail($data['dispatch_id']);
            $this->authorizeRecord((int) $dispatch->customer_id);

            $tracking = $this->deliveries->createFromDispatch($dispatch, $data);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('deliveries.show', $tracking)
            ->with('success', 'Delivery tracking started. Dispatch is not treated as delivered until status is updated.');
    }

    public function show(DeliveryTracking $delivery)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord((int) $delivery->customer_id);

        $delivery->load([
            'dispatch.items.product', 'salesOrder.customer', 'customer', 'warehouse',
            'createdBy', 'events.recordedBy',
        ]);

        return view('sales.deliveries.show', [
            'delivery' => $delivery,
            'allowedTransitions' => $this->deliveries->allowedTransitions($delivery),
            'canManage' => $this->canManage(),
        ]);
    }

    public function updateStatus(Request $request, DeliveryTracking $delivery)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord((int) $delivery->customer_id);

        $allowed = $this->deliveries->allowedTransitions($delivery);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in($allowed)],
            'notes' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'pod_reference' => ['nullable', 'string', 'max:255'],
            'failure_reason' => ['nullable', 'string', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:255'],
            'courier_details' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        try {
            $this->deliveries->updateStatus($delivery, $data['status'], $data);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return back()->with('success', 'Delivery status updated. No inventory changes were made.');
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.view')
            || $user->hasPermission('sales_orders.deliver')
            || $user->hasPermission('sales_orders.dispatch')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isCustomer();
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('sales_orders.deliver')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isManager();
    }
}
