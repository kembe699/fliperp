<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pack size a product is also sold in, e.g. a strip of 10 or a box of 100 tablets. */
class ProductUnit extends Model
{
    protected $fillable = ['product_id', 'name', 'factor', 'selling_price', 'barcode'];

    protected function casts(): array
    {
        return [
            'factor' => 'decimal:4',
            'selling_price' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
