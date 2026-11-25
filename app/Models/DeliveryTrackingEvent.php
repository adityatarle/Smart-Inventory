<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryTrackingEvent extends Model
{
    protected $fillable = [
        'delivery_tracking_id',
        'from_status',
        'to_status',
        'notes',
        'location',
        'recorded_by',
        'occurred_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function deliveryTracking(): BelongsTo
    {
        return $this->belongsTo(DeliveryTracking::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function toStatusLabel(): string
    {
        return match ($this->to_status) {
            DeliveryTracking::STATUS_PENDING => 'Pending',
            DeliveryTracking::STATUS_IN_TRANSIT => 'In Transit',
            DeliveryTracking::STATUS_OUT_FOR_DELIVERY => 'Out for Delivery',
            DeliveryTracking::STATUS_DELIVERED => 'Delivered',
            DeliveryTracking::STATUS_DELIVERY_FAILED => 'Delivery Failed',
            DeliveryTracking::STATUS_RETURNED => 'Returned',
            default => ucfirst(str_replace('_', ' ', (string) $this->to_status)),
        };
    }
}
