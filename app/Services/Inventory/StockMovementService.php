<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\StockBatch;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Notifications\LowStockAlert;
use App\Services\Audit\AuditLogService;
use App\Services\Notifications\NotificationRecipientResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The single choke point for every inventory-affecting write. Every other
 * inventory service (transfers, adjustments, the manual correction endpoint)
 * must move stock through record()/manual() so stock_levels can never drift
 * from the stock_movements history.
 */
class StockMovementService
{
    public function __construct(
        protected AuditLogService $auditLogService,
        protected NotificationRecipientResolver $recipientResolver,
    ) {}

    public function record(array $data): StockMovement
    {
        return DB::transaction(fn () => $this->applyMovement($data)['movement']);
    }

    /**
     * Like record(), but also says which batches the stock went into or came
     * out of: a list of [stock_batch_id, signed quantity] (a null batch id for
     * any part not held in a batch).
     *
     * @return array{movements: array<int, StockMovement>, allocations: array<int, array{0: ?int, 1: float}>}
     */
    public function recordWithAllocations(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $result = $this->applyMovement($data);

            return ['movements' => $result['movements'], 'allocations' => $result['allocations']];
        });
    }

    public function manual(array $data): StockMovement
    {
        return DB::transaction(function () use ($data) {
            $result = $this->applyMovement($data + [
                'movement_type' => 'adjustment',
                'reference_type' => 'manual',
            ]);

            $this->auditLogService->record(
                'manual_stock_adjustment',
                $result['movement'],
                ['quantity_on_hand' => $result['before']],
                ['quantity_on_hand' => $result['after']],
            );

            return $result['movement'];
        });
    }

    protected function applyMovement(array $data): array
    {
        $product = Product::findOrFail($data['product_id']);

        $stockLevel = $this->lockOrCreateStockLevel(
            $data['product_id'],
            $data['product_variant_id'] ?? null,
            $data['warehouse_id'],
        );

        $before = (float) $stockLevel->quantity_on_hand;
        $quantity = (float) $data['quantity'];
        $after = $before + $quantity;

        $allowNegative = ! $product->track_inventory || ($data['allow_negative_stock'] ?? false);

        if ($after < 0 && ! $allowNegative) {
            throw ValidationException::withMessages([
                'quantity' => ['This movement would take quantity_on_hand below zero.'],
            ]);
        }

        $allocations = $product->track_batches && $quantity != 0.0
            ? $this->applyToBatches($product, $data, $before, $quantity, $allowNegative)
            : [[null, $quantity]];

        $stockLevel->update(['quantity_on_hand' => $after]);

        $reorderLevel = (float) $product->reorder_level;
        if ($reorderLevel > 0 && $before >= $reorderLevel && $after < $reorderLevel) {
            $this->notifyLowStock($product, $after, $data['warehouse_id']);
        }

        // One movement per batch the stock went into or came out of.
        $movements = [];
        foreach ($allocations as [$batchId, $sliceQuantity]) {
            $movements[] = StockMovement::create([
                'product_id' => $data['product_id'],
                'product_variant_id' => $data['product_variant_id'] ?? null,
                'warehouse_id' => $data['warehouse_id'],
                'stock_batch_id' => $batchId,
                'movement_type' => $data['movement_type'],
                'quantity' => $sliceQuantity,
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
                'reason' => $data['reason'] ?? null,
                'performed_by' => Auth::id(),
                'moved_at' => $data['moved_at'] ?? now(),
            ]);
        }

        return ['movement' => end($movements), 'movements' => $movements, 'allocations' => $allocations, 'before' => $before, 'after' => $after];
    }

    /**
     * Moves a batch-tracked product's stock in or out of its batches.
     *
     * In: into $data['stock_batch_id'], or the batch named $data['batch_number']
     * (created with $data['expiry_date'] if new), or the NO-BATCH batch.
     *
     * Out: from $data['stock_batch_id'], or else first-expiry-first-out across
     * the batches that have stock. With $data['skip_expired'] (sales) expired
     * batches are left alone, and selling more than the in-date stock is refused.
     *
     * Stock that was on hand before the product tracked batches is first put
     * in the NO-BATCH batch, so the batches always add up to the stock level.
     *
     * @return array<int, array{0: ?int, 1: float}> [stock_batch_id, signed quantity]
     */
    protected function applyToBatches(Product $product, array $data, float $before, float $quantity, bool $allowNegative): array
    {
        $scope = [
            'company_id' => $product->company_id,
            'product_id' => $product->id,
            'product_variant_id' => $data['product_variant_id'] ?? null,
            'warehouse_id' => $data['warehouse_id'],
        ];
        $query = fn () => StockBatch::query()->withoutGlobalScopes()
            ->where('product_id', $scope['product_id'])
            ->where('product_variant_id', $scope['product_variant_id'])
            ->where('warehouse_id', $scope['warehouse_id']);

        $batches = $query()->lockForUpdate()->get();
        $unbatched = round($before - (float) $batches->sum('quantity_on_hand'), 2);
        if ($unbatched > 0) {
            $this->batchNamed($scope, StockBatch::UNBATCHED, null, null)->increment('quantity_on_hand', $unbatched);
            $batches = $query()->lockForUpdate()->get();
        }

        if ($quantity > 0) {
            $batch = ! empty($data['stock_batch_id'])
                ? $batches->firstWhere('id', (int) $data['stock_batch_id']) ?? throw ValidationException::withMessages(['stock_batch_id' => ['That batch is not held for this product in this warehouse.']])
                : $this->batchNamed($scope, trim((string) ($data['batch_number'] ?? '')) ?: StockBatch::UNBATCHED, $data['expiry_date'] ?? null, $data['unit_cost'] ?? null);
            $batch->increment('quantity_on_hand', $quantity);

            return [[$batch->id, $quantity]];
        }

        $needed = round(-$quantity, 2);

        if (! empty($data['stock_batch_id'])) {
            $batch = $batches->firstWhere('id', (int) $data['stock_batch_id'])
                ?? throw ValidationException::withMessages(['stock_batch_id' => ['That batch is not held for this product in this warehouse.']]);
            $take = $allowNegative ? $needed : min($needed, (float) $batch->quantity_on_hand);
            if ($take < $needed) {
                throw ValidationException::withMessages(['quantity' => ["Batch {$batch->batch_number} of {$product->name} only has ".(float) $batch->quantity_on_hand.' left.']]);
            }
            $batch->decrement('quantity_on_hand', $take);

            return [[$batch->id, -$take]];
        }

        $candidates = $batches
            ->filter(fn (StockBatch $batch) => (float) $batch->quantity_on_hand > 0)
            ->filter(fn (StockBatch $batch) => empty($data['skip_expired']) || ! $batch->isExpired())
            ->sortBy(fn (StockBatch $batch) => [$batch->expiry_date === null ? 1 : 0, $batch->expiry_date?->format('Y-m-d') ?? '', $batch->id])
            ->values();

        $available = round((float) $candidates->sum('quantity_on_hand'), 2);
        if (! empty($data['skip_expired']) && $product->track_inventory && $available < $needed && ! $allowNegative) {
            throw ValidationException::withMessages([
                'quantity' => [$available > 0
                    ? "Only {$available} of {$product->name} is in date; the rest has expired. Sell no more than {$available}."
                    : "All the stock of {$product->name} has expired. Write it off and receive fresh stock."],
            ]);
        }

        $allocations = [];
        foreach ($candidates as $batch) {
            if ($needed <= 0) {
                break;
            }
            $take = round(min($needed, (float) $batch->quantity_on_hand), 2);
            $batch->decrement('quantity_on_hand', $take);
            $allocations[] = [$batch->id, -$take];
            $needed = round($needed - $take, 2);
        }

        // Only reachable when going below zero is allowed (or stock isn't tracked).
        if ($needed > 0) {
            $allocations[] = [null, -$needed];
        }

        return $allocations;
    }

    protected function batchNamed(array $scope, string $number, mixed $expiry, mixed $unitCost): StockBatch
    {
        $batch = StockBatch::query()->withoutGlobalScopes()
            ->where('product_id', $scope['product_id'])
            ->where('product_variant_id', $scope['product_variant_id'])
            ->where('warehouse_id', $scope['warehouse_id'])
            ->where('batch_number', $number)
            ->lockForUpdate()
            ->first();

        $expiry = $expiry ? \Illuminate\Support\Carbon::parse($expiry)->toDateString() : null;

        if (! $batch) {
            return StockBatch::create($scope + [
                'batch_number' => $number,
                'expiry_date' => $expiry,
                'quantity_on_hand' => 0,
                'unit_cost' => $unitCost,
            ]);
        }

        if ($expiry && $batch->expiry_date && $batch->expiry_date->toDateString() !== $expiry) {
            throw ValidationException::withMessages([
                'expiry_date' => ["Batch {$number} is already recorded with expiry {$batch->expiry_date->toDateString()}, not {$expiry}."],
            ]);
        }

        if ($expiry && ! $batch->expiry_date) {
            $batch->update(['expiry_date' => $expiry]);
        }

        return $batch;
    }

    /**
     * Fires once per crossing (see the before/after check at the call
     * site), not on every movement while stock stays low — otherwise every
     * sale of an already-low-stock item would re-notify the same alert.
     */
    protected function notifyLowStock(Product $product, float $quantityOnHand, int $warehouseId): void
    {
        $warehouse = Warehouse::find($warehouseId);

        $recipients = $this->recipientResolver->usersWithPermission(
            $product->company_id,
            'stock-adjustments.approve',
            $warehouse?->branch_id,
        );
        Notification::send($recipients, new LowStockAlert($product, $quantityOnHand));
    }

    protected function lockOrCreateStockLevel(int $productId, ?int $productVariantId, int $warehouseId): StockLevel
    {
        $stockLevel = StockLevel::where('product_id', $productId)
            ->where('product_variant_id', $productVariantId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first();

        return $stockLevel ?? StockLevel::create([
            'product_id' => $productId,
            'product_variant_id' => $productVariantId,
            'warehouse_id' => $warehouseId,
            'quantity_on_hand' => 0,
            'quantity_reserved' => 0,
        ]);
    }
}
