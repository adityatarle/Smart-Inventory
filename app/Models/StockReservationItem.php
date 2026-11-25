<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservationItem extends Model
{
    use TrustsServiceAssignment;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PARTIALLY_RELEASED = 'partially_released';

    public const STATUS_RELEASED = 'released';

    protected $fillable = [
        'stock_reservation_id',
        'sales_order_item_id',
        'product_id',
        'warehouse_id',
        'quantity',
    ];


    public function reservation(): BelongsTo
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id');
    }

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function remainingQuantity(): int
    {
        return max(0, (int) $this->quantity - (int) $this->released_quantity);
    }
}
