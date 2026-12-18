<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Which batch a sale line's stock came from (quantities in base units). */
class SaleItemBatch extends Model
{
    protected $fillable = ['sale_item_id', 'stock_batch_id', 'quantity', 'returned_quantity'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'returned_quantity' => 'decimal:2',
        ];
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }
}
