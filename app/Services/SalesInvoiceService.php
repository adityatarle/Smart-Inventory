<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesOrder;
use App\Support\DocumentNumber;
use App\Support\DocumentPricing;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesInvoiceService
{
    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    /**
     * Create an invoice from a sales order, or return the existing one (idempotent).
     *
     * @return array{invoice: SalesInvoice, created: bool}
     */
    public function createFromSalesOrder(SalesOrder $order): array
    {
        try {
            return DB::transaction(function () use ($order) {
                $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $order->load('items');

                $existing = SalesInvoice::query()
                    ->where('sales_order_id', $order->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return ['invoice' => $existing, 'created' => false];
                }

                $this->assertOrderIsInvoiceable($order);

                $invoice = $this->insertInvoice([
                    'sales_order_id' => $order->id,
                    'customer_id' => $order->customer_id,
                    'warehouse_id' => $order->warehouse_id,
                    'sales_person_id' => $order->sales_person_id,
                    'sales_partner_id' => $order->sales_partner_id,
                    'status' => 'submitted',
                    'invoice_date' => now()->toDateString(),
                    'due_date' => now()->addDays(15)->toDateString(),
                    'total' => $order->total,
                    'amount_paid' => 0,
                    'notes' => 'Generated from '.$order->order_number,
                ], $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                ])->all());

                $this->logger->log(
                    'sales_invoice.created',
                    "Created invoice {$invoice->invoice_number} from {$order->order_number}",
                    'sales_orders',
                    $invoice,
                    ['sales_order_id' => $order->id]
                );

                return ['invoice' => $invoice, 'created' => true];
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (QueryException $e) {
            if ($this->isUniqueSalesOrderViolation($e)) {
                $existing = SalesInvoice::query()->where('sales_order_id', $order->id)->first();
                if ($existing) {
                    return ['invoice' => $existing, 'created' => false];
                }
            }

            throw ValidationException::withMessages([
                'invoice' => 'Unable to create invoice. Please try again.',
            ]);
        }
    }

    /**
     * Manual / standalone invoice create. If sales_order_id is set, enforces one-per-order under lock.
     *
     * @param  array<string, mixed>  $header
     * @param  list<array{product_id:int, quantity:int, unit_price:float|int|string}>  $items
     */
    public function createManual(array $header, array $items): SalesInvoice
    {
        try {
            return DB::transaction(function () use ($header, $items) {
                $salesOrderId = $header['sales_order_id'] ?? null;

                if ($salesOrderId) {
                    $order = SalesOrder::query()->whereKey($salesOrderId)->lockForUpdate()->firstOrFail();
                    $this->assertOrderIsInvoiceable($order);

                    $existing = SalesInvoice::query()
                        ->where('sales_order_id', $salesOrderId)
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        throw ValidationException::withMessages([
                            'sales_order_id' => 'An invoice already exists for this sales order ('.$existing->invoice_number.').',
                        ]);
                    }
                }

                $customer = Customer::query()->findOrFail($header['customer_id']);
                $total = '0';
                foreach ($items as $line) {
                    $total = Money::add(
                        $total,
                        DocumentPricing::invoiceLineTotal((int) $line['quantity'], $line['unit_price']),
                        8
                    );
                }

                $invoice = $this->insertInvoice([
                    'sales_order_id' => $salesOrderId,
                    'customer_id' => $customer->id,
                    'warehouse_id' => $header['warehouse_id'],
                    'sales_person_id' => $header['sales_person_id'] ?? $customer->sales_person_id,
                    'sales_partner_id' => $header['sales_partner_id'] ?? $customer->sales_partner_id,
                    'status' => 'submitted',
                    'invoice_date' => $header['invoice_date'] ?? now()->toDateString(),
                    'due_date' => $header['due_date'] ?? now()->addDays(15)->toDateString(),
                    'total' => Money::round($total),
                    'amount_paid' => 0,
                    'notes' => $header['notes'] ?? null,
                ], $items);

                $this->logger->log(
                    'sales_invoice.created',
                    "Created invoice {$invoice->invoice_number}",
                    'sales_orders',
                    $invoice,
                    ['sales_order_id' => $salesOrderId]
                );

                return $invoice;
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (QueryException $e) {
            if ($this->isUniqueSalesOrderViolation($e) && ! empty($header['sales_order_id'])) {
                $existing = SalesInvoice::query()->where('sales_order_id', $header['sales_order_id'])->first();
                throw ValidationException::withMessages([
                    'sales_order_id' => $existing
                        ? 'An invoice already exists for this sales order ('.$existing->invoice_number.').'
                        : 'An invoice already exists for this sales order.',
                ]);
            }

            throw ValidationException::withMessages([
                'invoice' => 'Unable to create invoice. Please try again.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{product_id:int|string, quantity:int|string, unit_price:float|int|string}>  $items
     */
    private function insertInvoice(array $attributes, array $items): SalesInvoice
    {
        $invoice = SalesInvoice::createTrusted([
            'invoice_number' => DocumentNumber::make('INV'),
            'sales_order_id' => $attributes['sales_order_id'] ?? null,
            'customer_id' => $attributes['customer_id'],
            'warehouse_id' => $attributes['warehouse_id'],
            'sales_person_id' => $attributes['sales_person_id'] ?? null,
            'sales_partner_id' => $attributes['sales_partner_id'] ?? null,
            'created_by' => Auth::id(),
            'status' => $attributes['status'] ?? 'submitted',
            'invoice_date' => $attributes['invoice_date'] ?? now()->toDateString(),
            'due_date' => $attributes['due_date'] ?? null,
            'total' => $attributes['total'] ?? 0,
            'amount_paid' => $attributes['amount_paid'] ?? 0,
            'notes' => $attributes['notes'] ?? null,
        ]);

        foreach ($items as $item) {
            SalesInvoiceItem::createTrusted([
                'sales_invoice_id' => $invoice->id,
                'product_id' => $item['product_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ]);
        }

        return $invoice->fresh(['items']);
    }

    private function assertOrderIsInvoiceable(SalesOrder $order): void
    {
        if ($order->isInvoiceable()) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => 'Sales order cannot be invoiced while status is '.$order->statusLabel()
                .'. Allowed: Approved, Processing, Partially Dispatched, Dispatched, or Delivered.',
        ]);
    }

    private function isUniqueSalesOrderViolation(QueryException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'sales_invoices_sales_order_id_unique')
            || (str_contains($message, 'UNIQUE constraint failed') && str_contains($message, 'sales_order_id'))
            || (($e->errorInfo[1] ?? null) === 1062 && str_contains($message, 'sales_order_id'));
    }
}
