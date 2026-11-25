<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PickList extends Model
{
    use TrustsServiceAssignment;

    public const STATUS_PENDING_PICKING = 'pending_picking';

    public const STATUS_PICKING = 'picking';

    public const STATUS_PICKED = 'picked';

    public const STATUS_PACKING = 'packing';

    public const STATUS_PACKED = 'packed';

    public const STATUSES = [
        self::STATUS_PENDING_PICKING,
        self::STATUS_PICKING,
        self::STATUS_PICKED,
        self::STATUS_PACKING,
        self::STATUS_PACKED,
    ];

    /**
     * delivery_note_id is a legacy schema column — not used by Phase 5 pick/pack.
     * Status / actor / timestamp fields are service-controlled.
     */
    protected $fillable = [
        'warehouse_id',
        'sales_order_id',
        'notes',
        'packing_notes',
    ];


    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'picked_at' => 'datetime',
            'packed_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pickedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picked_by');
    }

    public function packedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'packed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PickListItem::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_PICKING => 'Pending Picking',
            self::STATUS_PICKING => 'Picking',
            self::STATUS_PICKED => 'Picked',
            self::STATUS_PACKING => 'Packing',
            self::STATUS_PACKED => 'Packed',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_PICKING => 'bg-slate-400/15 text-slate-300',
            self::STATUS_PICKING => 'bg-amber-400/15 text-amber-300',
            self::STATUS_PICKED => 'bg-sky-400/15 text-sky-300',
            self::STATUS_PACKING => 'bg-orange-400/15 text-orange-300',
            self::STATUS_PACKED => 'bg-emerald-400/15 text-emerald-300',
            default => 'bg-sky-400/15 text-sky-300',
        };
    }

    public function isPickEditable(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING_PICKING,
            self::STATUS_PICKING,
        ], true);
    }

    public function isPackEditable(): bool
    {
        return in_array($this->status, [
            self::STATUS_PICKED,
            self::STATUS_PACKING,
        ], true);
    }
}
