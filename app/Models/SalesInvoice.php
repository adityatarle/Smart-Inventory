<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesInvoice extends Model
{
    use TrustsServiceAssignment;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_PARTIALLY_PAID = 'partially_paid';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'sales_order_id',
        'customer_id',
        'warehouse_id',
        'sales_person_id',
        'sales_partner_id',
        'invoice_date',
        'due_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'amount_credited' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }


    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(SalesPerson::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SalesPartner::class, 'sales_partner_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class);
    }

    public function receiptAllocations(): HasMany
    {
        return $this->hasMany(CustomerReceiptAllocation::class);
    }

    public function balanceDue(): float
    {
        return (float) $this->outstandingAmount();
    }

    /** Outstanding as decimal string (BCMath-safe). */
    public function outstandingAmount(): string
    {
        $settled = Money::add($this->amount_paid, $this->amount_credited ?? 0, Money::SCALE);
        $due = Money::sub($this->total, $settled, Money::SCALE);

        return Money::isNegative($due) ? Money::format(0) : Money::format($due);
    }

    public function paymentStatusLabel(): string
    {
        if ($this->status === self::STATUS_CANCELLED) {
            return 'cancelled';
        }
        $settled = Money::format(Money::add($this->amount_paid, $this->amount_credited ?? 0, Money::SCALE));
        if (Money::isZero($settled)) {
            return 'unpaid';
        }
        if (Money::compare($settled, $this->total) >= 0) {
            return 'paid';
        }

        return 'partially_paid';
    }
}

