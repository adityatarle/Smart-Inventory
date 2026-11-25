<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockReservation extends Model
{
    use TrustsServiceAssignment;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PARTIALLY_RELEASED = 'partially_released';

    public const STATUS_RELEASED = 'released';

    public const STATUS_CANCELLED = 'cancelled';

    /** Statuses that hold ATP and block a second reservation for the same sales order. */
    public const ACTIVE_STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PARTIALLY_RELEASED,
    ];

    protected $fillable = [
        'sales_order_id',
        'warehouse_id',
        'notes',
    ];


    protected function casts(): array
    {
        return [
            'reserved_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function reservedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockReservationItem::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_PARTIALLY_RELEASED => 'Partially Released',
            self::STATUS_RELEASED => 'Released',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }
}
