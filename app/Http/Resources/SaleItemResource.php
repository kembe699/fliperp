<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sale_id' => $this->sale_id,
            'product_id' => $this->product_id,
            'product_variant_id' => $this->product_variant_id,
            'quantity' => (float) $this->quantity,
            'unit_price' => (float) $this->unit_price,
            'tax_rate_id' => $this->tax_rate_id,
            'discount_amount' => (float) $this->discount_amount,
            'line_total' => (float) $this->line_total,
            'product_unit_id' => $this->product_unit_id,
            'unit_name' => $this->unit_name,
            'unit_factor' => (float) ($this->unit_factor ?? 1),
            'dosage_instructions' => $this->dosage_instructions,
            'returned_quantity' => (float) $this->returned_quantity,
        ];
    }
}
