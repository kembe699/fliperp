<?php

namespace App\Services\Procurement;

use App\Models\ChartOfAccount;
use App\Models\Company;
use App\Models\GoodsReceivedNote;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ProductAccountResolver;
use App\Services\Grants\DimensionService;
use App\Services\Inventory\StockMovementService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The choke point for GRN confirmation: stock movements, PO receiving
 * progress, the auto-created supplier bill and its journal entry all happen
 * here, atomically, so they can never drift apart.
 */
class GrnService
{


    public function __construct(
        protected StockMovementService $stockMovementService,
        protected JournalEntryService $journalEntryService,
    ) {}

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return GoodsReceivedNote::query()->with('items')->latest('received_date')->latest('id')->paginate($perPage);
    }

    /**
     * Records a goods received note. With $data['receive'] the goods are received
     * straight away — stock in, inventory/payable entry, supplier bill — in the
     * same transaction, so receiving is one step and a failure leaves nothing.
     */
    public function create(array $data): GoodsReceivedNote
    {
        if (! empty($data['receive'])) {
            return DB::transaction(fn () => $this->confirm($this->create(['receive' => false] + $data)));
        }

        return DB::transaction(function () use ($data) {
            $grn = GoodsReceivedNote::create([
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'warehouse_id' => $data['warehouse_id'],
                'supplier_id' => $data['supplier_id'],
                'reference_number' => $data['reference_number'],
                'received_date' => $data['received_date'],
                'status' => 'draft',
                'received_by' => Auth::id(),
                'notes' => $data['notes'] ?? null,
            ]);

            $grn->items()->createMany($this->normalizeItems($data['items']));

            return $grn->load('items');
        });
    }

    public function update(GoodsReceivedNote $grn, array $data): GoodsReceivedNote
    {
        if ($grn->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => ['Only draft GRNs can be edited.'],
            ]);
        }

        return DB::transaction(function () use ($grn, $data) {
            $grn->update(collect($data)->except('items')->toArray());

            if (isset($data['items'])) {
                $grn->items()->delete();
                $grn->items()->createMany($this->normalizeItems($data['items']));
            }

            return $grn->fresh('items');
        });
    }

    public function delete(GoodsReceivedNote $grn): void
    {
        if ($grn->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => ['Only draft GRNs can be deleted; a confirmed GRN has already posted stock and financial records.'],
            ]);
        }

        $grn->delete();
    }

    public function confirm(GoodsReceivedNote $grn): GoodsReceivedNote
    {
        if ($grn->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => ['Only draft GRNs can be confirmed.'],
            ]);
        }

        return DB::transaction(function () use ($grn) {
            $grn = GoodsReceivedNote::query()->lockForUpdate()->with('items')->findOrFail($grn->id);

            // Re-check after the lock: without it, a duplicate confirm
            // request (double-click, retry) would record stock movements,
            // update PO receiving progress, and auto-create a supplier
            // bill a second time instead of being rejected.
            if ($grn->status !== 'draft') {
                throw ValidationException::withMessages([
                    'status' => ['Only draft GRNs can be confirmed.'],
                ]);
            }

            // The supplier bill is built from these costs: a good item received at
            // 0 would silently leave the receipt without a bill.
            $uncosted = $grn->items->filter(fn ($item) => $item->condition === 'good' && (float) $item->unit_cost <= 0);
            if ($uncosted->isNotEmpty()) {
                $names = Product::query()->whereIn('id', $uncosted->pluck('product_id'))->pluck('name')->implode(', ');
                throw ValidationException::withMessages([
                    'items' => ["Enter the unit cost for {$names} — the supplier bill is made from the cost of the goods received."],
                ]);
            }

            // Batch-tracked medicines must arrive with their batch and expiry.
            $batchTracked = Product::query()->whereIn('id', $grn->items->pluck('product_id'))->where('track_batches', true)->pluck('name', 'id');
            $unbatched = $grn->items->filter(fn ($item) => $item->condition === 'good' && $batchTracked->has($item->product_id) && (! $item->batch_number || ! $item->expiry_date));
            if ($unbatched->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['Enter the batch number and expiry date for '.$unbatched->map(fn ($item) => $batchTracked[$item->product_id])->unique()->implode(', ').'.'],
                ]);
            }

            $goodSubtotal = 0.0;
            // Received value per inventory account, department and PO-line
            // coding (SOF/DEA/project/cost centre): each item lands on its
            // category's inventory account under its department, and the
            // coding chosen on the order reaches the ledger.
            $codedAmounts = [];
            $resolver = new ProductAccountResolver;

            foreach ($grn->items as $item) {
                if ($item->condition === 'good') {
                    $this->stockMovementService->record([
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'warehouse_id' => $grn->warehouse_id,
                        'movement_type' => 'purchase',
                        'quantity' => (float) $item->quantity_received,
                        'reference_type' => GoodsReceivedNote::class,
                        'reference_id' => $grn->id,
                        'batch_number' => $item->batch_number,
                        'expiry_date' => $item->expiry_date,
                        'unit_cost' => $item->unit_cost,
                    ]);

                    $value = (float) $item->quantity_received * (float) $item->unit_cost;
                    $goodSubtotal += $value;

                    $coding = $item->purchase_order_item_id
                        ? (PurchaseOrderItem::find($item->purchase_order_item_id)?->only(DimensionService::KEYS) ?? DimensionService::of([]))
                        : DimensionService::of([]);
                    $accounts = $resolver->forProduct($grn->company_id, $item->product_id);
                    $key = implode('-', [$accounts['inventory'], $accounts['department_id'], ...array_values($coding)]);
                    $codedAmounts[$key] ??= ['account_id' => $accounts['inventory'], 'department_id' => $accounts['department_id'], 'dimensions' => $coding, 'amount' => 0.0];
                    $codedAmounts[$key]['amount'] += $value;
                }

                if ($item->purchase_order_item_id) {
                    $poItem = PurchaseOrderItem::query()->lockForUpdate()->find($item->purchase_order_item_id);

                    $poItem?->update([
                        'quantity_received' => (float) $poItem->quantity_received + (float) $item->quantity_received,
                    ]);
                }
            }

            $grn->update(['status' => 'confirmed']);

            if ($grn->purchase_order_id) {
                $this->recomputePurchaseOrderStatus($grn->purchase_order_id);
            }

            $this->autoCreateSupplierBill($grn, $goodSubtotal, array_values($codedAmounts));

            return $grn->fresh(['items', 'purchaseOrder']);
        });
    }

    protected function normalizeItems(array $items): array
    {
        return array_map(fn (array $item) => [
            'product_id' => $item['product_id'],
            'product_variant_id' => $item['product_variant_id'] ?? null,
            'purchase_order_item_id' => $item['purchase_order_item_id'] ?? null,
            'quantity_received' => $item['quantity_received'],
            'unit_cost' => $item['unit_cost'],
            'condition' => $item['condition'] ?? 'good',
            'batch_number' => isset($item['batch_number']) ? (trim((string) $item['batch_number']) ?: null) : null,
            'expiry_date' => $item['expiry_date'] ?? null,
        ], $items);
    }

    protected function recomputePurchaseOrderStatus(int $purchaseOrderId): void
    {
        $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->find($purchaseOrderId);

        if (! $purchaseOrder) {
            return;
        }

        $items = $purchaseOrder->items;
        $allReceived = $items->every(fn ($item) => (float) $item->quantity_received >= (float) $item->quantity_ordered);
        $anyReceived = $items->contains(fn ($item) => (float) $item->quantity_received > 0);

        $status = $allReceived ? 'received' : ($anyReceived ? 'partially_received' : $purchaseOrder->status);

        if ($status !== $purchaseOrder->status) {
            $purchaseOrder->update(['status' => $status]);
        }
    }

    protected function autoCreateSupplierBill(GoodsReceivedNote $grn, float $subtotal, array $codedAmounts = []): ?SupplierBill
    {
        if (SupplierBill::where('grn_id', $grn->id)->exists() || $subtotal <= 0) {
            return null;
        }

        $supplier = Supplier::find($grn->supplier_id);
        $dueDate = Carbon::parse($grn->received_date)->addDays($supplier?->payment_terms_days ?? 30);
        $totalAmount = round($subtotal, 2);

        $bill = SupplierBill::create([
            'supplier_id' => $grn->supplier_id,
            'grn_id' => $grn->id,
            'purchase_order_id' => $grn->purchase_order_id,
            'reference_number' => 'BILL-'.$grn->reference_number,
            'bill_date' => $grn->received_date,
            'due_date' => $dueDate->toDateString(),
            'subtotal' => $totalAmount,
            'tax_amount' => 0,
            'total_amount' => $totalAmount,
            'status' => 'unpaid',
            // Goods are received at base-currency cost, so the bill is too.
            'currency_code' => Company::query()->whereKey($grn->company_id)->value('currency_code'),
            'exchange_rate' => 1,
        ] + (count(array_unique(array_map(fn ($coded) => implode('-', $coded['dimensions']), $codedAmounts))) === 1 ? $codedAmounts[0]['dimensions'] : []));

        $payableAccount = $this->resolveAccount($grn->company_id, 'accounts_payable');

        $journalEntry = $this->journalEntryService->postModuleEntry([
            'reference_number' => 'GRN-JE-'.$grn->reference_number,
            'entry_date' => $grn->received_date,
            'description' => "Goods received from supplier for {$grn->reference_number}",
            'source_module' => 'procurement',
            'source_id' => $grn->id,
            'lines' => [
                ...$this->inventoryLines($totalAmount, $codedAmounts),
                ['account_id' => $payableAccount->id, 'debit' => 0, 'credit' => $totalAmount, 'description' => 'Accounts payable'],
            ],
        ]);

        $bill->update(['journal_entry_id' => $journalEntry->id]);

        return $bill;
    }

    /** One inventory debit per account, department and coding; the last takes any rounding so they sum to $total. */
    protected function inventoryLines(float $total, array $codedAmounts): array
    {
        $amounts = ProductAccountResolver::split($total, array_map(fn ($coded) => $coded['amount'], $codedAmounts));

        return array_map(fn ($coded, $amount) => [
            'account_id' => $coded['account_id'],
            'debit' => $amount,
            'credit' => 0,
            'description' => 'Inventory received',
            'department_id' => $coded['department_id'],
        ] + $coded['dimensions'], $codedAmounts, $amounts);
    }

    /** The company's account for an automatic-posting function (see SystemAccountService). */
    protected function resolveAccount(int $companyId, string $function): ChartOfAccount
    {
        return app(\App\Services\Finance\SystemAccountService::class)->account($companyId, $function);
    }
}
