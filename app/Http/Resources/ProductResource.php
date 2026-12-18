<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'category_id' => $this->category_id,
            'department_id' => $this->department_id,
            'name' => $this->name,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'description' => $this->description,
            'unit_of_measure_id' => $this->unit_of_measure_id,
            'unit_of_measure_name' => $this->whenLoaded('unitOfMeasure', fn () => $this->unitOfMeasure?->name),
            'cost_price' => (float) $this->cost_price,
            'selling_price' => (float) $this->selling_price,
            'tax_rate_id' => $this->tax_rate_id,
            'reorder_level' => (float) $this->reorder_level,
            'is_active' => $this->is_active,
            'image_url' => $this->image_url,
            'track_inventory' => $this->track_inventory,
            'generic_name' => $this->generic_name,
            'strength' => $this->strength,
            'dosage_form' => $this->dosage_form,
            'manufacturer' => $this->manufacturer,
            'requires_prescription' => (bool) $this->requires_prescription,
            'is_controlled' => (bool) $this->is_controlled,
            'track_batches' => (bool) $this->track_batches,
            'default_dosage' => $this->default_dosage,
            'units' => $this->whenLoaded('units', fn () => $this->units->map(fn ($unit) => [
                'id' => $unit->id,
                'name' => $unit->name,
                'factor' => (float) $unit->factor,
                'selling_price' => (float) $unit->selling_price,
                'barcode' => $unit->barcode,
            ])->values()),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
