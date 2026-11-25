<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\ScopesSalesByCustomer;
use App\Http\Requests\StoreQuotationRequest;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesPartner;
use App\Models\SalesPerson;
use App\Models\Warehouse;
use App\Services\QuotationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class QuotationController extends Controller
{
    use ScopesSalesByCustomer;

    public function __construct(private readonly QuotationService $quotations)
    {
    }

    public function index(Request $request)
    {
        abort_unless($this->canView(), 403);

        $quotations = $this->scopeForCustomerRole(
            Quotation::query()->with(['customer', 'warehouse', 'salesPerson'])
        )
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->customer_id))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->warehouse_id))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.$request->search.'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('quotation_number', 'like', $term)
                        ->orWhere('notes', 'like', $term)
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('code', 'like', $term));
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('sales.quotations.index', [
            'quotations' => $quotations,
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'statuses' => Quotation::STATUSES,
            'canManage' => $this->canManage(),
        ]);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('sales.quotations.create', $this->formData());
    }

    public function store(StoreQuotationRequest $request)
    {
        $data = $request->validated();
        $quotation = $this->quotations->createDraft($this->header($data), $data['items']);

        if ($request->boolean('send')) {
            try {
                $this->quotations->send($quotation);
            } catch (ValidationException $e) {
                return redirect()->route('quotations.edit', $quotation)->withErrors($e->errors());
            }

            return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation created and sent.');
        }

        return redirect()->route('quotations.show', $quotation)->with('success', 'Draft quotation saved.');
    }

    public function show(Quotation $quotation)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord($quotation->customer_id);

        $quotation->load([
            'customer', 'warehouse', 'salesPerson', 'partner', 'createdBy',
            'items.product', 'salesOrder', 'convertedSalesOrder',
        ]);

        return view('sales.quotations.show', [
            'quotation' => $quotation,
            'canManage' => $this->canManage(),
        ]);
    }

    public function edit(Quotation $quotation)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($quotation->customer_id);
        abort_unless($quotation->isEditable(), 403);

        return view('sales.quotations.edit', array_merge($this->formData(), [
            'quotation' => $quotation->load('items'),
        ]));
    }

    public function update(StoreQuotationRequest $request, Quotation $quotation)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($quotation->customer_id);

        try {
            $data = $request->validated();
            $quotation = $this->quotations->updateDraft($quotation, $this->header($data), $data['items']);

            if ($request->boolean('send')) {
                $this->quotations->send($quotation);
            }
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('quotations.show', $quotation)->with('success', 'Quotation updated.');
    }

    public function send(Quotation $quotation)
    {
        abort_unless($this->canSend(), 403);
        $this->authorizeRecord($quotation->customer_id);

        try {
            $this->quotations->send($quotation);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Quotation marked as sent.');
    }

    public function accept(Quotation $quotation)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($quotation->customer_id);

        try {
            $this->quotations->accept($quotation);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Quotation accepted.');
    }

    public function reject(Request $request, Quotation $quotation)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($quotation->customer_id);

        $data = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $this->quotations->reject($quotation, $data['rejection_reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Quotation rejected.');
    }

    public function expire(Quotation $quotation)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($quotation->customer_id);

        try {
            $this->quotations->expire($quotation);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Quotation expired.');
    }

    public function convert(Quotation $quotation)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($quotation->customer_id);

        try {
            $order = $this->quotations->convertToSalesOrder($quotation);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('sales-orders.show', $order)
            ->with('success', 'Quotation converted to sales order '.$order->order_number.'.');
    }

    public function duplicate(Quotation $quotation)
    {
        abort_unless($this->canManage(), 403);
        $this->authorizeRecord($quotation->customer_id);

        $copy = $this->quotations->duplicate($quotation);

        return redirect()->route('quotations.edit', $copy)
            ->with('success', 'Quotation duplicated as '.$copy->quotation_number.'.');
    }

    public function print(Quotation $quotation)
    {
        abort_unless($this->canView(), 403);
        $this->authorizeRecord($quotation->customer_id);

        $quotation->load(['customer', 'warehouse', 'salesPerson', 'createdBy', 'items.product']);

        return view('sales.quotations.print', compact('quotation'));
    }

    private function header(array $data): array
    {
        return [
            'customer_id' => $data['customer_id'],
            'warehouse_id' => $data['warehouse_id'],
            'sales_person_id' => $data['sales_person_id'] ?? null,
            'sales_partner_id' => $data['sales_partner_id'] ?? null,
            'quotation_date' => $data['quotation_date'],
            'valid_until' => $data['valid_until'],
            'billing_address' => $data['billing_address'] ?? null,
            'shipping_address' => $data['shipping_address'] ?? null,
            'notes' => $data['notes'] ?? null,
            'terms' => $data['terms'] ?? null,
        ];
    }

    private function formData(): array
    {
        return [
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'sku', 'name', 'sell_price', 'description']),
            'persons' => SalesPerson::query()->where('is_active', true)->orderBy('name')->get(),
            'partners' => SalesPartner::query()->where('is_active', true)->orderBy('name')->get(),
        ];
    }

    private function authorizeRecord(?int $customerId): void
    {
        $linked = $this->linkedCustomer();
        if (auth()->user()->isCustomer() && $linked?->id !== $customerId) {
            abort(403);
        }
    }

    private function canView(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('quotations.view')
            || $user->hasPermission('quotations.manage')
            || $user->hasPermission('sales_orders.view')
            || $user->canOperateOrders()
            || $user->isAdmin()
            || $user->isCustomer();
    }

    private function canManage(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('quotations.create')
            || $user->hasPermission('quotations.update')
            || $user->hasPermission('quotations.manage')
            || $user->hasPermission('quotations.convert')
            || $user->hasPermission('sales_orders.manage')
            || $user->canOperateOrders()
            || $user->isAdmin();
    }

    private function canSend(): bool
    {
        $user = auth()->user();

        return $user->hasPermission('quotations.send')
            || $this->canManage();
    }
}
