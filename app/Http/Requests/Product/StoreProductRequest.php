<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $companyId = $this->user()->company_id;

        return [
            'category_id' => ['required', Rule::exists('categories', 'id')->where('company_id', $companyId)],
            'department_id' => ['required', Rule::exists('departments', 'id')->where('company_id', $companyId)],
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products', 'sku')->where('company_id', $companyId)],
            'barcode' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'unit_of_measure_id' => ['required', Rule::exists('units_of_measure', 'id')->where('company_id', $companyId)],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'tax_rate_id' => ['nullable', 'integer'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'track_inventory' => ['nullable', 'boolean'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'strength' => ['nullable', 'string', 'max:100'],
            'dosage_form' => ['nullable', 'string', 'max:100'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'requires_prescription' => ['nullable', 'boolean'],
            'is_controlled' => ['nullable', 'boolean'],
            'track_batches' => ['nullable', 'boolean'],
            'default_dosage' => ['nullable', 'string', 'max:500'],
            // Pack sizes. The full list is sent each time: missing ones are removed.
            'units' => ['sometimes', 'array', 'max:10'],
            'units.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'units.*.factor' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'units.*.selling_price' => ['required', 'numeric', 'min:0'],
            'units.*.barcode' => ['nullable', 'string', 'max:100'],
            // Stock already on the shelf when the product is added. Goes into
            // the warehouse given (the default one if none) and is booked at
            // cost: Dr Inventory, Cr Opening Balance Equity.
            'opening_stock' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'opening_warehouse_id' => ['nullable', Rule::exists('warehouses', 'id')->where('company_id', $companyId)],
            'opening_batch_number' => ['nullable', 'string', 'max:100'],
            'opening_expiry_date' => ['nullable', 'date'],
        ];
    }
}
