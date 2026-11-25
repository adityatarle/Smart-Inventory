<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SalesOrder extends Model
{
    use TrustsServiceAssignment;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PARTIALLY_DISPATCHED = 'partially_dispatched';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_PROCESSING,
        self::STATUS_PARTIALLY_DISPATCHED,
        self::STATUS_DISPATCHED,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
    ];

    /** Sales-order statuses allowed to create a linked sales invoice (Phase 5.12.6). */
    public const INVOICEABLE_STATUSES = [
        self::STATUS_APPROVED,
        self::STATUS_PROCESSING,
        self::STATUS_PARTIALLY_DISPATCHED,
        self::STATUS_DISPATCHED,
        self::STATUS_DELIVERED,
    ];

    /**
     * Request-safe attributes only. Status, money, approval, and audit fields
     * are written via TrustsServiceAssignment (forceFill) in services.
     */
    protected $fillable = [
        'warehouse_id',
        'customer_id',
        'sales_person_id',
        'sales_partner_id',
        'quotation_id',
        'blanket_order_id',
        'customer_name',
        'order_date',
        'expected_delivery_date',
        'billing_address',
        'shipping_address',
        'payment_terms',
        'notes',
        'rejection_reason',
        'cancellation_reason',
    ];


    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_delivery_date' => 'date',
            'total' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(SalesPerson::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(SalesPartner::class, 'sales_partner_id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function blanketOrder(): BelongsTo
    {
        return $this->belongsTo(BlanketOrder::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(SalesInvoice::class);
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function pickLists(): HasMany
    {
        return $this->hasMany(PickList::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class);
    }

    public function deliveryTrackings(): HasMany
    {
        return $this->hasMany(DeliveryTracking::class);
    }

    public function salesReturns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function activeReservation(): HasOne
    {
        return $this->hasOne(StockReservation::class)
            ->whereIn('status', [
                StockReservation::STATUS_ACTIVE,
                StockReservation::STATUS_PARTIALLY_RELEASED,
            ])
            ->latestOfMany();
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPendingApproval(): bool
    {
        return $this->status === self::STATUS_PENDING_APPROVAL;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REJECTED], true);
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, [
            self::STATUS_DRAFT,
            self::STATUS_PENDING_APPROVAL,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
            self::STATUS_PROCESSING,
        ], true);
    }

    public function isInvoiceable(): bool
    {
        return in_array($this->status, self::INVOICEABLE_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_PENDING_APPROVAL => 'Pending Approval',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_PROCESSING => 'Processing',
            self::STATUS_PARTIALLY_DISPATCHED => 'Partially Dispatched',
            self::STATUS_DISPATCHED => 'Dispatched',
            self::STATUS_DELIVERED => 'Delivered',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'bg-slate-400/15 text-slate-300',
            self::STATUS_PENDING_APPROVAL => 'bg-amber-400/15 text-amber-300',
            self::STATUS_APPROVED, self::STATUS_PROCESSING => 'bg-sky-400/15 text-sky-300',
            self::STATUS_REJECTED, self::STATUS_CANCELLED => 'bg-rose-400/15 text-rose-300',
            self::STATUS_PARTIALLY_DISPATCHED => 'bg-orange-400/15 text-orange-300',
            self::STATUS_DISPATCHED => 'bg-violet-400/15 text-violet-300',
            self::STATUS_DELIVERED => 'bg-emerald-400/15 text-emerald-300',
            default => 'bg-sky-400/15 text-sky-300',
        };
    }
}
