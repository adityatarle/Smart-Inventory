<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\StoreSupplierBillRequest;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\Accounting\SupplierBillService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SupplierBillController extends Controller
{
    public function __construct(private readonly SupplierBillService $bills)
    {
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_bills.view'), 403);

        $entries = SupplierBill::query()
            ->with(['supplier', 'purchaseOrder', 'goodsReceipt'])
            ->whereNull('reverses_id')
            ->search($request->get('search'))
            ->status($request->get('status'))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->latest('bill_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.payables.bills.index', [
            'entries' => $entries,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_bills.create'), 403);

        $poId = $request->integer('purchase_order_id') ?: null;
        $grnId = $request->integer('goods_receipt_id') ?: null;
        $po = $poId ? PurchaseOrder::query()->with('items.product')->find($poId) : null;
        $grn = $grnId ? GoodsReceipt::query()->with('items.product', 'items.purchaseOrderItem')->find($grnId) : null;

        return view('accounting.payables.bills.create', [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->limit(500)->get(),
            'purchaseOrders' => PurchaseOrder::query()->whereIn('status', [
                PurchaseOrder::STATUS_APPROVED,
                PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                PurchaseOrder::STATUS_FULLY_RECEIVED,
            ])->latest('id')->limit(200)->get(),
            'goodsReceipts' => GoodsReceipt::query()->where('status', GoodsReceipt::STATUS_SUBMITTED)->latest('id')->limit(200)->get(),
            'po' => $po,
            'grn' => $grn,
            'supplierId' => $request->integer('supplier_id') ?: ($po?->supplier_id ?: $grn?->supplier_id),
        ]);
    }

    public function store(StoreSupplierBillRequest $request)
    {
        try {
            $bill = $this->bills->createDraft($request->validated(), $request->user());
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.bills.show', $bill)
            ->with('success', 'Supplier bill draft saved.');
    }

    public function show(SupplierBill $supplierBill)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_bills.view'), 403);

        $supplierBill->load([
            'supplier', 'purchaseOrder', 'goodsReceipt', 'items.product',
            'journalEntry', 'paymentAllocations.payment', 'creator', 'poster',
        ]);

        return view('accounting.payables.bills.show', ['bill' => $supplierBill]);
    }

    public function post(SupplierBill $supplierBill)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_bills.post'), 403);

        try {
            $bill = $this->bills->post($supplierBill, request()->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.bills.show', $bill)
            ->with('success', 'Supplier bill posted.');
    }

    public function reverse(SupplierBill $supplierBill)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_bills.reverse'), 403);

        try {
            $reversal = $this->bills->reverse($supplierBill, request()->user(), request('memo'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.bills.show', $reversal)
            ->with('success', 'Supplier bill reversed.');
    }

    public function destroy(SupplierBill $supplierBill)
    {
        abort_unless(auth()->user()?->hasPermission('supplier_bills.update'), 403);

        try {
            $this->bills->deleteDraft($supplierBill);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('accounting.payables.bills.index')
            ->with('success', 'Draft deleted.');
    }
}
