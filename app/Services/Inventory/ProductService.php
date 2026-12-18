<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\Media\ImageUploadService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(protected ImageUploadService $imageUploadService) {}

    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Product::query()
            ->when($filters['category_id'] ?? null, fn (Builder $query, $id) => $query->where('category_id', $id))
            ->when(($filters['is_active'] ?? null) !== null, fn (Builder $query) => $query->where('is_active', $filters['is_active']))
            ->when($filters['low_stock'] ?? null, fn (Builder $query) => $query->whereHas(
                'stockLevels',
                fn (Builder $stockQuery) => $stockQuery->whereColumn('stock_levels.quantity_on_hand', '<=', 'products.reorder_level'),
            ))
            ->when($filters['search'] ?? null, fn (Builder $query, $search) => $query->where(
                fn (Builder $inner) => $inner
                    ->where('name', 'ilike', "%{$search}%")
                    ->orWhere('sku', 'ilike', "%{$search}%")
                    ->orWhere('barcode', 'ilike', "%{$search}%")
                    ->orWhere('generic_name', 'ilike', "%{$search}%")
                    ->orWhereHas('units', fn (Builder $units) => $units->where('barcode', $search))
            ))
            ->with(['units', 'unitOfMeasure:id,name,abbreviation'])
            ->latest()
            ->paginate($perPage);
    }

    public function create(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $product = Product::create(collect($data)->except('units')->all());

            if (array_key_exists('units', $data)) {
                $this->syncUnits($product, $data['units'] ?? []);
            }

            return $product->load('units');
        });
    }

    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            // The batches must keep adding up to the stock level, so batch
            // tracking can't be switched off while batches still hold stock.
            if ($product->track_batches && array_key_exists('track_batches', $data) && ! $data['track_batches']
                && $product->batches()->where('quantity_on_hand', '>', 0)->exists()) {
                throw ValidationException::withMessages([
                    'track_batches' => ['This product still has stock in batches. Sell, transfer or write it off before turning batch tracking off.'],
                ]);
            }

            $product->update(collect($data)->except('units')->all());

            if (array_key_exists('units', $data)) {
                $this->syncUnits($product, $data['units'] ?? []);
            }

            return $product->load('units');
        });
    }

    /**
     * Replaces a product's pack sizes, keeping the rows whose name is kept so
     * sale lines already pointing at them stay linked.
     *
     * @param  array<int, array{name: string, factor: float|string, selling_price: float|string, barcode?: ?string}>  $units
     */
    protected function syncUnits(Product $product, array $units): void
    {
        $names = collect($units)->pluck('name')->all();
        $product->units()->whereNotIn('name', $names)->delete();

        foreach ($units as $unit) {
            $product->units()->updateOrCreate(
                ['name' => $unit['name']],
                [
                    'factor' => $unit['factor'],
                    'selling_price' => $unit['selling_price'],
                    'barcode' => ($unit['barcode'] ?? null) ?: null,
                ],
            );
        }
    }

    public function delete(Product $product): void
    {
        if (StockMovement::where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages([
                'product' => ['Cannot delete a product that has stock movements. Deactivate it instead.'],
            ]);
        }

        $product->delete();
    }

    public function uploadImage(Product $product, UploadedFile $file): Product
    {
        $url = $this->imageUploadService->replace($file, 'products', $product->image_url);
        $product->update(['image_url' => $url]);

        return $product;
    }

    public function deleteImage(Product $product): Product
    {
        $this->imageUploadService->delete($product->image_url);
        $product->update(['image_url' => null]);

        return $product;
    }

    public function createVariant(Product $product, array $data): ProductVariant
    {
        return $product->variants()->create($data);
    }

    public function updateVariant(ProductVariant $variant, array $data): ProductVariant
    {
        $variant->update($data);

        return $variant;
    }

    public function deleteVariant(ProductVariant $variant): void
    {
        if (StockMovement::where('product_variant_id', $variant->id)->exists()) {
            throw ValidationException::withMessages([
                'variant' => ['Cannot delete a variant that has stock movements.'],
            ]);
        }

        $variant->delete();
    }
}
