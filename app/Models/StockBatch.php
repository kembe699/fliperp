<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a product's stock in one warehouse that shares a batch (lot) number
 * and expiry date. The batches of a product in a warehouse add up to its
 * stock level; StockMovementService keeps them in step.
 */
class StockBatch extends TenantModel
{
    /** The batch that holds stock received without a batch number. */
    public const UNBATCHED = 'NO-BATCH';

    protected $fillable = [
        'company_id',
        'product_id',
        'product_variant_id',
        'warehouse_id',
        'batch_number',
        'expiry_date',
        'quantity_on_hand',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'quantity_on_hand' => 'decimal:2',
            'unit_cost' => 'decimal:4',
        ];
    }

    public function isExpired(?\DateTimeInterface $on = null): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(($on ? \Illuminate\Support\Carbon::instance($on) : now())->startOfDay());
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
