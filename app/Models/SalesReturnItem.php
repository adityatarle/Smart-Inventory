<?php

namespace App\Models;

use App\Models\Concerns\TrustsServiceAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesReturnItem extends Model
{
    use TrustsServiceAssignment;

    public const CONDITION_GOOD = 'good';

    public const CONDITION_DAMAGED = 'damaged';

    public const CONDITION_DEFECTIVE = 'defective';

    public const CONDITION_WRONG = 'wrong';

    public const CONDITION_OTHER = 'other';

    public const CONDITIONS = [
        self::CONDITION_GOOD,
        self::CONDITION_DAMAGED,
        self::CONDITION_DEFECTIVE,
        self::CONDITION_WRONG,
        self::CONDITION_OTHER,
    ];

    protected $fillable = [
        'sales_return_id',
        'sales_order_item_id',
        'dispatch_item_id',
        'product_id',
        'quantity',
        'accepted_quantity',
        'rejected_quantity',
        'restock_quantity',
        'reason',
        'condition',
        'sku',
        'description',
        'unit_cost',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:4',
        ];
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function dispatchItem(): BelongsTo
    {
        return $this->belongsTo(DispatchItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function conditionLabel(): string
    {
        return match ($this->condition) {
            self::CONDITION_GOOD => 'Good',
            self::CONDITION_DAMAGED => 'Damaged',
            self::CONDITION_DEFECTIVE => 'Defective',
            self::CONDITION_WRONG => 'Wrong item',
            self::CONDITION_OTHER => 'Other',
            default => ucfirst((string) $this->condition),
        };
    }
}
