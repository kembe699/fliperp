<?php

namespace App\Services\Pharmacy;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ProductAccountResolver;
use App\Services\Finance\SystemAccountService;
use App\Services\Inventory\StockMovementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pharmacy work that sits beside the POS and inventory services: stock
 * batches and their expiry, writing off expired stock, a patient's medicine
 * history, and prescription files.
 */
class PharmacyService
{
    /** Prescription images and PDFs are private: they are only served through the API. */
    public const PRESCRIPTION_DISK = 'local';

    public function __construct(
        protected StockMovementService $stockMovementService,
        protected JournalEntryService $journalEntryService,
        protected SystemAccountService $systemAccounts,
    ) {}

    /**
     * Batches with stock, earliest expiry first.
     *
     * @param  array{product_id?: int, warehouse_id?: int, status?: string, within_days?: int, search?: string}  $filters
     */
    public function batches(array $filters): Collection
    {
        $today = now()->toDateString();
        $within = now()->addDays(max(1, (int) ($filters['within_days'] ?? 90)))->toDateString();

        return StockBatch::query()
            ->with(['product:id,name,generic_name,strength,cost_price', 'warehouse:id,name'])
            ->where('quantity_on_hand', '>', 0)
            ->when($filters['product_id'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['warehouse_id'] ?? null, fn ($q, $id) => $q->where('warehouse_id', $id))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner
                ->where('batch_number', 'ilike', "%{$search}%")
                ->orWhereHas('product', fn ($p) => $p->where('name', 'ilike', "%{$search}%")->orWhere('generic_name', 'ilike', "%{$search}%"))))
            ->when(($filters['status'] ?? null) === 'expired', fn ($q) => $q->whereNotNull('expiry_date')->where('expiry_date', '<', $today))
            ->when(($filters['status'] ?? null) === 'expiring', fn ($q) => $q->whereBetween('expiry_date', [$today, $within]))
            ->when(($filters['status'] ?? null) === 'in_date', fn ($q) => $q->where(fn ($inner) => $inner->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today)))
            ->orderByRaw('expiry_date IS NULL, expiry_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Takes expired or damaged stock out of a batch and books its cost as a
     * loss: Dr Expired & Damaged Stock, Cr the product's inventory account.
     */
    public function writeOff(StockBatch $batch, ?float $quantity, string $reason): StockBatch
    {
        return DB::transaction(function () use ($batch, $quantity, $reason) {
            $batch = StockBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $available = (float) $batch->quantity_on_hand;
            $quantity = round($quantity ?? $available, 2);

            if ($quantity <= 0 || $quantity > $available + 0.001) {
                throw ValidationException::withMessages(['quantity' => ["Write off between 0 and {$available}."]]);
            }

            $product = Product::withTrashed()->findOrFail($batch->product_id);

            $this->stockMovementService->record([
                'product_id' => $batch->product_id,
                'product_variant_id' => $batch->product_variant_id,
                'warehouse_id' => $batch->warehouse_id,
                'stock_batch_id' => $batch->id,
                // The movement types are a fixed database enum: a write-off is an adjustment.
                'movement_type' => 'adjustment',
                'quantity' => -$quantity,
                'reference_type' => StockBatch::class,
                'reference_id' => $batch->id,
                'reason' => 'Write-off: '.$reason,
                'allow_negative_stock' => true,
            ]);

            $unitCost = $batch->unit_cost !== null ? (float) $batch->unit_cost : (float) $product->cost_price;
            $value = round($quantity * $unitCost, 2);

            if ($value > 0) {
                $accounts = (new ProductAccountResolver)->forProduct($batch->company_id, $batch->product_id);
                $this->journalEntryService->postModuleEntry([
                    'reference_number' => 'WOFF-'.$batch->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(3)),
                    'entry_date' => now()->toDateString(),
                    'description' => "Stock written off: {$product->name}, batch {$batch->batch_number} ({$reason})",
                    'source_module' => 'inventory',
                    'source_id' => $batch->id,
                    'lines' => [
                        ['account_id' => $this->systemAccounts->account($batch->company_id, 'stock_write_off')->id, 'debit' => $value, 'credit' => 0, 'description' => 'Expired or damaged stock', 'department_id' => $accounts['department_id']],
                        ['account_id' => $accounts['inventory'], 'debit' => 0, 'credit' => $value, 'description' => 'Stock written off', 'department_id' => $accounts['department_id']],
                    ],
                ]);
            }

            return $batch->fresh(['product', 'warehouse']);
        });
    }

    /** What a patient (by phone) was sold before, newest first. */
    public function patientHistory(string $phone, int $limit = 50): Collection
    {
        $phone = trim($phone);

        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.company_id', auth()->user()->company_id)
            ->where('sales.patient_phone', $phone)
            ->whereIn('sales.status', ['completed', 'refunded'])
            ->orderByDesc('sales.sale_date')->orderByDesc('sales.id')
            ->limit($limit)
            ->get([
                'sales.id AS sale_id', 'sales.reference_number', 'sales.sale_date', 'sales.patient_name', 'sales.prescriber_name', 'sales.status',
                'products.name AS product_name', 'products.generic_name', 'products.strength',
                'sale_items.quantity', 'sale_items.unit_name', 'sale_items.dosage_instructions', 'sale_items.returned_quantity',
            ]);
    }

    public function attachPrescription(Sale $sale, UploadedFile $file): Sale
    {
        $previous = $sale->prescription_path;
        $path = $file->store("prescriptions/{$sale->company_id}", self::PRESCRIPTION_DISK);
        $sale->update(['prescription_path' => $path]);

        if ($previous && $previous !== $path) {
            Storage::disk(self::PRESCRIPTION_DISK)->delete($previous);
        }

        return $sale;
    }
}
