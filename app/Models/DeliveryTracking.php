<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryTracking extends Model
{
    use TrustsServiceAssignment;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_DELIVERY_FAILED = 'delivery_failed';

    public const STATUS_RETURNED = 'returned';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_TRANSIT,
        self::STATUS_OUT_FOR_DELIVERY,
        self::STATUS_DELIVERED,
        self::STATUS_DELIVERY_FAILED,
        self::STATUS_RETURNED,
    ];

    public const TERMINAL_STATUSES = [
        self::STATUS_DELIVERED,
        self::STATUS_RETURNED,
    ];

    protected $fillable = [
        'dispatch_id',
        'sales_order_id',
        'customer_id',
        'warehouse_id',
        'expected_delivery_date',
        'recipient_name',
        'pod_reference',
        'failure_reason',
        'tracking_number',
        'courier_details',
        'shipping_address',
        'remarks',
    ];


    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
            'expected_delivery_date' => 'date',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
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

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeliveryTrackingEvent::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function isDelivered(): bool
    {
        return $this->status === self::STATUS_DELIVERED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_IN_TRANSIT => 'In Transit',
            self::STATUS_OUT_FOR_DELIVERY => 'Out for Delivery',
            self::STATUS_DELIVERED => 'Delivered',
            self::STATUS_DELIVERY_FAILED => 'Delivery Failed',
            self::STATUS_RETURNED => 'Returned',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'bg-slate-400/15 text-slate-300',
            self::STATUS_IN_TRANSIT => 'bg-sky-400/15 text-sky-300',
            self::STATUS_OUT_FOR_DELIVERY => 'bg-amber-400/15 text-amber-300',
            self::STATUS_DELIVERED => 'bg-emerald-400/15 text-emerald-300',
            self::STATUS_DELIVERY_FAILED => 'bg-rose-400/15 text-rose-300',
            self::STATUS_RETURNED => 'bg-orange-400/15 text-orange-300',
            default => 'bg-sky-400/15 text-sky-300',
        };
    }
}
