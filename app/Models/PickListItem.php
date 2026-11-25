<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickListItem extends Model
{
    use TrustsServiceAssignment;

    protected $fillable = [
        'pick_list_id',
        'sales_order_item_id',
        'product_id',
        'quantity',
        'remarks',
    ];


    public function pickList(): BelongsTo
    {
        return $this->belongsTo(PickList::class);
    }

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function requestedQuantity(): int
    {
        return (int) $this->quantity;
    }

    public function remainingToPick(): int
    {
        return max(0, $this->requestedQuantity() - (int) $this->picked_quantity);
    }

    public function remainingToPack(): int
    {
        return max(0, (int) $this->picked_quantity - (int) $this->packed_quantity);
    }
}
