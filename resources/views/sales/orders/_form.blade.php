@php
    $so = $salesOrder ?? null;
    $existingItems = old('items', $so?->items?->map(fn ($i) => [
        'product_id' => $i->product_id,
        'quantity' => $i->quantity,
        'unit_price' => (float) $i->unit_price,
        'discount_percent' => (float) $i->discount_percent,
        'tax_percent' => (float) $i->tax_percent,
        'description' => $i->description,
    ])->values()->all() ?? [['product_id' => '', 'quantity' => 1, 'unit_price' => 0, 'discount_percent' => 0, 'tax_percent' => 0, 'description' => '']]);
@endphp

<form method="POST" action="{{ $action }}" class="space-y-5"
      x-data="{
        items: @js($existingItems),
        products: @js($products->map(fn ($p) => [
            'id' => $p->id,
            'label' => $p->sku.' — '.$p->name,
            'price' => (float) $p->sell_price,
            'description' => $p->description ?: $p->name,
        ])),
        customers: @js($customers->map(fn ($c) => [
            'id' => $c->id,
            'billing' => $c->billing_address,
            'shipping' => $c->shipping_address ?: $c->billing_address,
            'payment_terms' => $c->payment_terms,
        ])),
        billing_address: @js(old('billing_address', $so->billing_address ?? '')),
        shipping_address: @js(old('shipping_address', $so->shipping_address ?? '')),
        payment_terms: @js(old('payment_terms', $so->payment_terms ?? '')),
        addRow() { this.items.push({ product_id: '', quantity: 1, unit_price: 0, discount_percent: 0, tax_percent: 0, description: '' }) },
        removeRow(i) { if (this.items.length > 1) this.items.splice(i, 1) },
        onProduct(i) {
          const p = this.products.find(x => String(x.id) === String(this.items[i].product_id));
          if (p) {
            this.items[i].unit_price = p.price;
            if (!this.items[i].description) this.items[i].description = p.description;
          }
        },
        onCustomer(e) {
          const c = this.customers.find(x => String(x.id) === String(e.target.value));
          if (c) {
            if (!this.billing_address) this.billing_address = c.billing || '';
            if (!this.shipping_address) this.shipping_address = c.shipping || '';
            if (!this.payment_terms) this.payment_terms = c.payment_terms || '';
          }
        },
        lineTotal(item) {
          const gross = Number(item.quantity||0) * Number(item.unit_price||0);
          const disc = gross * (Number(item.discount_percent||0)/100);
          const sub = gross - disc;
          const tax = sub * (Number(item.tax_percent||0)/100);
          return (sub + tax).toFixed(2);
        },
        grandTotal() {
          return this.items.reduce((s, item) => s + Number(this.lineTotal(item)), 0).toFixed(2);
        }
      }">
    @csrf
    @if(!empty($method)) @method($method) @endif
    @if(!empty($quotationId))
        <input type="hidden" name="quotation_id" value="{{ old('quotation_id', $quotationId) }}">
    @endif

    <div class="ss-card space-y-4 p-4 sm:p-6">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="label">Customer <span class="text-ss-danger">*</span></label>
                <select name="customer_id" class="input" required @disabled($isCustomer) @change="onCustomer($event)">
                    <option value="">Select customer</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(old('customer_id', $so->customer_id ?? '') == $customer->id)>{{ $customer->code ?? '' }} — {{ $customer->name }}</option>
                    @endforeach
                </select>
                @if($isCustomer)
                    <input type="hidden" name="customer_id" value="{{ $customers->first()?->id }}">
                @endif
            </div>
            <div>
                <label class="label">Warehouse <span class="text-ss-danger">*</span></label>
                <select name="warehouse_id" class="input" required>
                    <option value="">Select warehouse</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $so->warehouse_id ?? '') == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">Order date <span class="text-ss-danger">*</span></label>
                <input type="date" name="order_date" class="input" value="{{ old('order_date', optional($so->order_date ?? now())->format('Y-m-d')) }}" required>
            </div>
            <div>
                <label class="label">Expected delivery</label>
                <input type="date" name="expected_delivery_date" class="input" value="{{ old('expected_delivery_date', optional($so->expected_delivery_date ?? null)?->format('Y-m-d')) }}">
            </div>
            @unless($isCustomer)
            <div>
                <label class="label">Sales person</label>
                <select name="sales_person_id" class="input">
                    <option value="">—</option>
                    @foreach($persons as $person)
                        <option value="{{ $person->id }}" @selected(old('sales_person_id', $so->sales_person_id ?? '') == $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="label">Sales partner</label>
                <select name="sales_partner_id" class="input">
                    <option value="">—</option>
                    @foreach($partners as $partner)
                        <option value="{{ $partner->id }}" @selected(old('sales_partner_id', $so->sales_partner_id ?? '') == $partner->id)>{{ $partner->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="label">Blanket order (optional)</label>
                <select name="blanket_order_id" class="input">
                    <option value="">None</option>
                    @foreach($blankets as $blanket)
                        <option value="{{ $blanket->id }}" @selected(old('blanket_order_id', $so->blanket_order_id ?? $blanketOrderId ?? '') == $blanket->id)>{{ $blanket->blanket_number }} · {{ $blanket->customer?->name }}</option>
                    @endforeach
                </select>
            </div>
            @endunless
            <div>
                <label class="label">Payment terms</label>
                <input name="payment_terms" class="input" x-model="payment_terms">
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="label">Billing address</label>
                <textarea name="billing_address" rows="2" class="input" x-model="billing_address"></textarea>
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="label">Shipping address</label>
                <textarea name="shipping_address" rows="2" class="input" x-model="shipping_address"></textarea>
            </div>
            <div class="sm:col-span-2 lg:col-span-3">
                <label class="label">Notes</label>
                <textarea name="notes" rows="2" class="input">{{ old('notes', $so->notes ?? '') }}</textarea>
            </div>
        </div>
    </div>

    <div class="ss-card overflow-hidden">
        <div class="flex items-center justify-between border-b border-white/10 px-4 py-3 sm:px-5">
            <h2 class="font-semibold">Line items</h2>
            <button type="button" class="btn-secondary" @click="addRow()">Add line</button>
        </div>
        <div class="space-y-3 p-4 sm:p-5">
            <template x-for="(item, index) in items" :key="index">
                <div class="grid gap-3 rounded-xl border border-white/10 bg-ss-card-2 p-3 lg:grid-cols-12">
                    <div class="lg:col-span-4">
                        <label class="label">Product</label>
                        <select class="input" x-model="item.product_id" @change="onProduct(index)" :name="`items[${index}][product_id]`" required>
                            <option value="">Select</option>
                            <template x-for="p in products" :key="p.id">
                                <option :value="p.id" x-text="p.label" :selected="String(item.product_id) === String(p.id)"></option>
                            </template>
                        </select>
                    </div>
                    <div class="lg:col-span-2">
                        <label class="label">Description</label>
                        <input type="text" class="input" x-model="item.description" :name="`items[${index}][description]`">
                    </div>
                    <div class="lg:col-span-1">
                        <label class="label">Qty</label>
                        <input type="number" min="1" class="input" x-model.number="item.quantity" :name="`items[${index}][quantity]`" required>
                    </div>
                    <div class="lg:col-span-1">
                        <label class="label">Price</label>
                        <input type="number" step="0.0001" min="0" class="input" x-model.number="item.unit_price" :name="`items[${index}][unit_price]`" required>
                    </div>
                    <div class="lg:col-span-1">
                        <label class="label">Disc %</label>
                        <input type="number" step="0.01" min="0" max="100" class="input" x-model.number="item.discount_percent" :name="`items[${index}][discount_percent]`">
                    </div>
                    <div class="lg:col-span-1">
                        <label class="label">Tax %</label>
                        <input type="number" step="0.01" min="0" max="100" class="input" x-model.number="item.tax_percent" :name="`items[${index}][tax_percent]`">
                    </div>
                    <div class="lg:col-span-1">
                        <label class="label">Total</label>
                        <input type="text" class="input" :value="lineTotal(item)" readonly>
                    </div>
                    <div class="flex items-end lg:col-span-1">
                        <button type="button" class="btn-danger w-full justify-center px-3" @click="removeRow(index)">×</button>
                    </div>
                </div>
            </template>
            <div class="text-right text-sm font-semibold">Grand total: $<span x-text="grandTotal()"></span></div>
        </div>
    </div>

    <div class="flex flex-col gap-2 sm:flex-row">
        <button type="submit" class="btn-secondary justify-center">Save draft</button>
        @unless($isCustomer)
            <button type="submit" name="submit" value="1" class="btn-primary justify-center">Save & submit</button>
        @endunless
        <a href="{{ route('sales-orders.index') }}" class="btn-secondary justify-center">Cancel</a>
    </div>
</form>
