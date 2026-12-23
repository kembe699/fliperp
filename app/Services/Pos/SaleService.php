<?php

namespace App\Services\Pos;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\PaymentType;
use App\Models\TaxRate;
use App\Notifications\SaleVoided;
use App\Services\Finance\JournalEntryService;
use App\Services\Finance\ProductAccountResolver;
use App\Services\Inventory\StockMovementService;
use App\Services\Notifications\NotificationRecipientResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The choke point for sale completion/void/refund: stock movements, the
 * revenue/tax/COGS journal entry and table status all happen here,
 * atomically, mirroring GrnService's confirm() pattern.
 */
class SaleService
{
    /** Patient and prescription details a pharmacy sale can carry. */
    public const PATIENT_FIELDS = ['patient_name', 'patient_phone', 'patient_age', 'prescriber_name', 'prescription_number', 'insurance_member_number'];

    public function __construct(
        protected StockMovementService $stockMovementService,
        protected JournalEntryService $journalEntryService,
        protected CashDrawerService $cashDrawerService,
        protected NotificationRecipientResolver $recipientResolver,
    ) {}

    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return Sale::query()
            ->with('items', 'payments')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['branch_id'] ?? null, fn ($query, $id) => $query->where('branch_id', $id))
            ->when($filters['served_by'] ?? null, fn ($query, $id) => $query->where('served_by', $id))
            ->when($filters['cash_drawer_session_id'] ?? null, fn ($query, $id) => $query->where('cash_drawer_session_id', $id))
            ->when(
                $filters['payment_type_id'] ?? null,
                fn ($query, $id) => $query->whereHas('payments', fn ($payments) => $payments->where('payment_type_id', $id)),
            )
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('reference_number', 'like', "%{$search}%"))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('sale_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('sale_date', '<=', $to))
            ->latest('sale_date')->latest('id')
            ->paginate($perPage);
    }

    public function heldForCurrentSession(): Collection
    {
        // Accountants see every cashier's held sales in the company, so they
        // can take payment for any of them; cashiers see only their own drawer's.
        $seesAll = Auth::user()?->hasRole('accountant') ?? false;
        $session = $this->cashDrawerService->current();

        if (! $session && ! $seesAll) {
            return collect();
        }

        return Sale::query()
            ->when(! $seesAll, fn ($query) => $query->where('cash_drawer_session_id', $session->id))
            ->where('status', 'held')
            ->with('items', 'payments', 'servedBy:id,name')
            ->latest()
            ->get();
    }

    public function create(array $data): Sale
    {
        return DB::transaction(function () use ($data) {
            $user = Auth::user();
            ['subtotal' => $subtotal, 'taxAmount' => $taxAmount, 'items' => $items] = $this->computeTotals($data['items']);

            $discountAmount = round((float) ($data['discount_amount'] ?? 0), 2);
            $totalAmount = round($subtotal - $discountAmount + $taxAmount, 2);

            $session = $this->cashDrawerService->current();

            $sale = Sale::create([
                'branch_id' => $data['branch_id'] ?? $user->branch_id,
                'warehouse_id' => $data['warehouse_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'cash_drawer_session_id' => $session?->id,
                'table_id' => $data['table_id'] ?? null,
                'reference_number' => $data['reference_number'] ?? $this->generateReferenceNumber(),
                'sale_type' => $data['sale_type'] ?? 'pos',
                'status' => 'held',
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'amount_paid' => 0,
                'served_by' => $user->id,
                'sale_date' => $data['sale_date'] ?? now()->toDateString(),
            ] + collect($data)->only(self::PATIENT_FIELDS)->all());

            $sale->items()->createMany($items);

            $this->syncTableStatus($sale, 'occupied');

            return $sale->fresh(['items', 'payments']);
        });
    }

    public function update(Sale $sale, array $data): Sale
    {
        if ($sale->status !== 'held') {
            throw ValidationException::withMessages([
                'status' => ['Only held sales can be edited.'],
            ]);
        }

        return DB::transaction(function () use ($sale, $data) {
            $previousTableId = $sale->table_id;

            $payload = collect($data)->except('items')->toArray();

            if (isset($data['items'])) {
                ['subtotal' => $subtotal, 'taxAmount' => $taxAmount, 'items' => $items] = $this->computeTotals($data['items']);
                $discountAmount = round((float) ($data['discount_amount'] ?? $sale->discount_amount), 2);

                $payload['subtotal'] = $subtotal;
                $payload['tax_amount'] = $taxAmount;
                $payload['discount_amount'] = $discountAmount;
                $payload['total_amount'] = round($subtotal - $discountAmount + $taxAmount, 2);
            }

            $sale->update($payload);

            if (isset($data['items'])) {
                $sale->items()->delete();
                $sale->items()->createMany($items);
            }

            if ($previousTableId && $previousTableId !== $sale->table_id) {
                RestaurantTable::query()->find($previousTableId)?->update(['status' => 'available']);
            }

            $this->syncTableStatus($sale, 'occupied');

            return $sale->fresh(['items', 'payments']);
        });
    }

    public function delete(Sale $sale): void
    {
        if ($sale->status !== 'held') {
            throw ValidationException::withMessages([
                'status' => ['Only held sales can be deleted.'],
            ]);
        }

        DB::transaction(function () use ($sale) {
            $this->syncTableStatus($sale, 'available');
            $sale->delete();
        });
    }

    public function hold(Sale $sale): Sale
    {
        if ($sale->status !== 'held') {
            throw ValidationException::withMessages([
                'status' => ['Only a sale currently held can be re-held.'],
            ]);
        }

        return $sale;
    }

    public function addPayment(Sale $sale, array $data): SalePayment
    {
        if (! in_array($sale->status, ['held', 'completed'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Payments can only be added to held or completed sales.'],
            ]);
        }

        return DB::transaction(function () use ($sale, $data) {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            // Re-check after the lock: guards against a payment landing on a
            // sale that was voided/refunded by a concurrent request in the
            // gap between the check above and acquiring this lock.
            if (! in_array($sale->status, ['held', 'completed'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Payments can only be added to held or completed sales.'],
                ]);
            }

            $amount = round((float) $data['amount'], 2);

            $payment = SalePayment::create([
                'sale_id' => $sale->id,
                'payment_type_id' => $data['payment_type_id'],
                'amount' => $amount,
                'reference_number' => $data['reference_number'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
            ]);

            if ($sale->status === 'completed') {
                $sale->update(['amount_paid' => round((float) $sale->amount_paid + $amount, 2)]);

                $receivableAccount = $this->resolveAccount($sale->company_id, 'accounts_receivable');
                $cashAccount = $this->resolveAccount($sale->company_id, 'cash');

                $this->journalEntryService->postModuleEntry([
                    'reference_number' => 'SPAY-'.$sale->reference_number.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                    'entry_date' => now()->toDateString(),
                    'description' => "Credit payment received for sale {$sale->reference_number}",
                    'source_module' => 'pos',
                    'source_id' => $sale->id,
                    'lines' => [
                        ['account_id' => $cashAccount->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Cash received'],
                        ['account_id' => $receivableAccount->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Accounts receivable settled'],
                    ],
                ]);
            }

            return $payment;
        });
    }

    /**
     * Completes a held sale. $payments are the payments taken at the till: when
     * given they replace whatever payments the sale already has (leftovers of an
     * earlier attempt that failed), in the same transaction as the completion —
     * so a failed completion saves nothing and a retry can't pay the sale twice.
     *
     * @param  array<int, array{payment_type_id:int, amount:float|string, reference_number?:string|null}>|null  $payments
     */
    public function complete(Sale $sale, ?array $payments = null): Sale
    {
        if ($sale->status !== 'held') {
            throw ValidationException::withMessages([
                'status' => ['Only held sales can be completed.'],
            ]);
        }

        return DB::transaction(function () use ($sale, $payments) {
            $sale = Sale::query()->lockForUpdate()->with('items', 'payments', 'customer')->findOrFail($sale->id);

            // Re-check after the lock: a double-click or duplicate retry that
            // both passed the pre-transaction check would otherwise both
            // reach here, and the second (blocked on the lock until the
            // first commits) would go on to book stock movements and a
            // journal entry a second time for the same sale instead of
            // being rejected as already completed.
            if ($sale->status !== 'held') {
                throw ValidationException::withMessages([
                    'status' => ['Only held sales can be completed.'],
                ]);
            }

            if ($sale->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => ['A sale with no items cannot be completed.'],
                ]);
            }

            // A held sale's payments are not posted anywhere yet (the ledger entry
            // and stock movements happen below), so replacing them is safe.
            if ($payments !== null) {
                $sale->payments()->delete();
                foreach ($payments as $payment) {
                    $sale->payments()->create([
                        'payment_type_id' => $payment['payment_type_id'],
                        'amount' => round((float) $payment['amount'], 2),
                        'reference_number' => $payment['reference_number'] ?? null,
                        'paid_at' => now(),
                    ]);
                }
                $sale->load('payments');
            }

            $paid = round((float) $sale->payments->sum('amount'), 2);
            $totalAmount = round((float) $sale->total_amount, 2);
            $customer = $sale->customer;
            $isCredit = $customer && $customer->customer_type === 'credit';

            if (! $isCredit && abs($paid - $totalAmount) > 0.01) {
                throw ValidationException::withMessages([
                    'payments' => ["Sale payments ({$paid}) must equal the total amount ({$totalAmount}) unless the customer has credit terms."],
                ]);
            }

            if ($paid > $totalAmount + 0.01) {
                throw ValidationException::withMessages([
                    'payments' => ['Sale payments cannot exceed the total amount.'],
                ]);
            }

            $outstandingFromThisSale = round($totalAmount - $paid, 2);

            if ($isCredit && $outstandingFromThisSale > 0) {
                $existingOutstanding = Sale::query()
                    ->where('customer_id', $customer->id)
                    ->where('status', 'completed')
                    ->where('id', '!=', $sale->id)
                    ->get()
                    ->sum(fn ($other) => (float) $other->total_amount - (float) $other->amount_paid);

                if (round($existingOutstanding + $outstandingFromThisSale, 2) > (float) $customer->credit_limit) {
                    throw ValidationException::withMessages([
                        'customer' => ['This sale would exceed the customer\'s credit limit.'],
                    ]);
                }
            }

            $this->assertPrescriptionDetails($sale);

            $cogsTotal = 0.0;

            foreach ($sale->items as $item) {
                $product = Product::findOrFail($item->product_id);

                // skip_expired: a batch-tracked medicine is sold from its
                // in-date batches, earliest expiry first, never an expired one.
                $result = $this->stockMovementService->recordWithAllocations([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'warehouse_id' => $sale->warehouse_id,
                    'movement_type' => 'sale',
                    'quantity' => -abs($item->baseQuantity()),
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'skip_expired' => true,
                ]);

                foreach ($result['allocations'] as [$batchId, $sliceQuantity]) {
                    if ($batchId) {
                        $item->batches()->create(['stock_batch_id' => $batchId, 'quantity' => abs($sliceQuantity)]);
                    }
                }

                $cogsTotal += $item->baseQuantity() * (float) $product->cost_price;
            }

            $cogsTotal = round($cogsTotal, 2);

            $journalEntry = $this->postSaleJournalEntry($sale, $paid, $outstandingFromThisSale, $cogsTotal);

            // The cash goes into the drawer of whoever takes the payment: an
            // accountant finishing another cashier's held sale must not leave it
            // counted in that cashier's drawer.
            $session = $this->cashDrawerService->current();

            $sale->update([
                'status' => 'completed',
                'amount_paid' => $paid,
                'journal_entry_id' => $journalEntry->id,
                'cash_drawer_session_id' => $session?->id ?? $sale->cash_drawer_session_id,
            ]);

            $this->syncTableStatus($sale, 'available');

            return $sale->fresh(['items', 'payments']);
        });
    }

    /**
     * Cancels a held (parked) sale. Nothing was taken or posted for it yet — no
     * stock movement, no ledger entry — so cancelling only drops any payment
     * rows left on it and marks it voided, which takes it off the held list.
     */
    public function cancelHeld(Sale $sale): Sale
    {
        return DB::transaction(function () use ($sale) {
            $sale = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($sale->status !== 'held') {
                throw ValidationException::withMessages([
                    'status' => ['Only a held sale can be cancelled. Void a completed sale instead.'],
                ]);
            }

            $sale->payments()->delete();
            $sale->update(['status' => 'voided']);

            return $sale->fresh(['items', 'payments']);
        });
    }

    public function void(Sale $sale): Sale
    {
        return $this->reverse($sale, 'voided');
    }

    public function refund(Sale $sale): Sale
    {
        return $this->reverse($sale, 'refunded');
    }

    /**
     * Takes back some of a completed, fully paid sale's items and refunds them.
     * Each line's refund is its share of the line total, less its share of the
     * sale discount, plus its tax. Restocked items go back into the batches
     * they were sold from; items not restocked (damaged) stay written off.
     *
     * @param  array{items: array<int, array{sale_item_id: int, quantity: float|string}>, reason?: ?string, restock?: bool, payment_type_id: int}  $data
     */
    public function returnItems(Sale $sale, array $data): SaleReturn
    {
        return DB::transaction(function () use ($sale, $data) {
            $sale = Sale::query()->lockForUpdate()->with('items')->findOrFail($sale->id);

            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['status' => ['Only items from a completed sale can be returned.']]);
            }
            if ((float) $sale->amount_paid + 0.01 < (float) $sale->total_amount) {
                throw ValidationException::withMessages(['status' => ['This sale still has a balance due. Settle it first, or void the whole sale.']]);
            }

            $restock = (bool) ($data['restock'] ?? true);
            $subtotal = (float) $sale->subtotal;
            $lines = [];
            $refundTotal = 0.0;

            foreach ($data['items'] as $row) {
                $quantity = round((float) $row['quantity'], 2);
                if ($quantity <= 0) {
                    continue;
                }
                $item = $sale->items->firstWhere('id', (int) $row['sale_item_id'])
                    ?? throw ValidationException::withMessages(['items' => ['That item is not on this sale.']]);
                $open = round((float) $item->quantity - (float) $item->returned_quantity, 2);
                if ($quantity > $open + 0.001) {
                    $name = Product::withTrashed()->whereKey($item->product_id)->value('name');
                    throw ValidationException::withMessages(['items' => ["Only {$open} of {$name} can still be returned."]]);
                }

                $share = $quantity / (float) $item->quantity;
                $lineShare = round((float) $item->line_total * $share, 2);
                $discountShare = $subtotal > 0 ? round((float) $sale->discount_amount * $lineShare / $subtotal, 2) : 0.0;
                $rate = $item->tax_rate_id ? (float) TaxRate::withoutGlobalScopes()->whereKey($item->tax_rate_id)->value('rate') : 0.0;
                $taxShare = round(round((float) $item->line_total * $rate / 100, 2) * $share, 2);
                $amount = round($lineShare - $discountShare + $taxShare, 2);

                $lines[] = compact('item', 'quantity', 'lineShare', 'discountShare', 'taxShare', 'amount');
                $refundTotal += $amount;
            }

            if (! $lines) {
                throw ValidationException::withMessages(['items' => ['Choose at least one item and quantity to return.']]);
            }

            $refundTotal = round($refundTotal, 2);
            if ($refundTotal > round((float) $sale->amount_paid - (float) $sale->refunded_amount, 2) + 0.01) {
                throw ValidationException::withMessages(['items' => ['The refund would be more than was paid for this sale.']]);
            }

            $paymentType = PaymentType::query()->findOrFail($data['payment_type_id']);
            $session = $this->cashDrawerService->current();

            $saleReturn = SaleReturn::create([
                'company_id' => $sale->company_id,
                'sale_id' => $sale->id,
                'reference_number' => 'RET-'.$sale->reference_number.'-'.Str::upper(Str::random(4)),
                'return_date' => now()->toDateString(),
                'reason' => $data['reason'] ?? null,
                'restock' => $restock,
                'refund_amount' => $refundTotal,
                'payment_type_id' => $paymentType->id,
                'cash_drawer_session_id' => $paymentType->type === 'cash' ? $session?->id : null,
                'processed_by' => Auth::id(),
            ]);

            $resolver = new ProductAccountResolver;
            $journalLines = [];
            $taxTotal = 0.0;

            foreach ($lines as $line) {
                $item = $line['item'];
                $saleReturn->items()->create(['sale_item_id' => $item->id, 'quantity' => $line['quantity'], 'amount' => $line['amount']]);
                $item->update(['returned_quantity' => round((float) $item->returned_quantity + $line['quantity'], 2)]);

                $accounts = $resolver->forProduct($sale->company_id, $item->product_id);
                $revenue = round($line['lineShare'] - $line['discountShare'], 2);
                if ($revenue > 0) {
                    $journalLines[] = ['account_id' => $accounts['revenue'], 'debit' => $revenue, 'credit' => 0, 'description' => 'Sales returned', 'department_id' => $accounts['department_id']];
                }
                $taxTotal += $line['taxShare'];

                $baseQuantity = round($line['quantity'] * (float) ($item->unit_factor ?: 1), 2);
                if ($restock) {
                    $this->returnItemStock($sale, $item, $baseQuantity, 'return', SaleReturn::class, $saleReturn->id);

                    $cost = round($baseQuantity * (float) Product::withTrashed()->whereKey($item->product_id)->value('cost_price'), 2);
                    if ($cost > 0) {
                        $journalLines[] = ['account_id' => $accounts['inventory'], 'debit' => $cost, 'credit' => 0, 'description' => 'Returned stock back in inventory', 'department_id' => $accounts['department_id']];
                        $journalLines[] = ['account_id' => $accounts['cogs'], 'debit' => 0, 'credit' => $cost, 'description' => 'Cost of returned goods', 'department_id' => $accounts['department_id']];
                    }
                }
            }

            $taxTotal = round($taxTotal, 2);
            if ($taxTotal > 0) {
                $journalLines[] = ['account_id' => $this->resolveAccount($sale->company_id, 'tax_payable')->id, 'debit' => $taxTotal, 'credit' => 0, 'description' => 'Tax refunded'];
            }
            $journalLines[] = ['account_id' => $this->resolveAccount($sale->company_id, 'cash')->id, 'debit' => 0, 'credit' => $refundTotal, 'description' => 'Refund paid to customer'];

            // Guard against float drift between the rounded pieces: settle it on the first debit.
            $difference = round(collect($journalLines)->sum('credit') - collect($journalLines)->sum('debit'), 2);
            if ($difference != 0.0) {
                $journalLines[0]['debit'] = round($journalLines[0]['debit'] + $difference, 2);
            }

            $journalEntry = $this->journalEntryService->postModuleEntry([
                'reference_number' => 'SRET-JE-'.$saleReturn->reference_number,
                'entry_date' => now()->toDateString(),
                'description' => "Items returned from sale {$sale->reference_number}",
                'source_module' => 'pos',
                'source_id' => $sale->id,
                'lines' => $journalLines,
            ]);
            $saleReturn->update(['journal_entry_id' => $journalEntry->id]);

            $sale->update(['refunded_amount' => round((float) $sale->refunded_amount + $refundTotal, 2)]);
            $fullyReturned = $sale->items()->get()->every(fn ($item) => (float) $item->returned_quantity + 0.001 >= (float) $item->quantity);
            if ($fullyReturned) {
                $sale->update(['status' => 'refunded']);
            }

            return $saleReturn->fresh(['items']);
        });
    }

    protected function reverse(Sale $sale, string $status): Sale
    {
        if ($sale->status !== 'completed') {
            throw ValidationException::withMessages([
                'status' => ['Only a completed sale can be '.($status === 'voided' ? 'voided' : 'refunded').'.'],
            ]);
        }

        $reversed = DB::transaction(function () use ($sale, $status) {
            $sale = Sale::query()->lockForUpdate()->with('items.batches')->findOrFail($sale->id);

            // Re-check after the lock — see complete() for why: without this
            // a duplicate void/refund request reverses the stock and journal
            // entry a second time instead of being rejected.
            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages([
                    'status' => ['Only a completed sale can be '.($status === 'voided' ? 'voided' : 'refunded').'.'],
                ]);
            }

            // A return already reversed part of the sale; reversing the whole
            // sale's journal entry on top of it would count that part twice.
            if ($sale->returns()->exists()) {
                throw ValidationException::withMessages([
                    'status' => ['Part of this sale was already returned. Return the remaining items instead.'],
                ]);
            }

            foreach ($sale->items as $item) {
                $this->returnItemStock($sale, $item, $item->baseQuantity(), 'return', Sale::class, $sale->id);
            }

            if ($sale->journal_entry_id) {
                $this->journalEntryService->reverse($sale->journalEntry);
            }

            $sale->update(['status' => $status]);

            $this->syncTableStatus($sale, 'available');

            return $sale->fresh(['items', 'payments']);
        });

        if ($status === 'voided') {
            $recipients = $this->recipientResolver->usersWithPermission(
                $reversed->company_id,
                'users.view',
                $reversed->branch_id,
            )->reject(fn ($user) => $user->id === Auth::id());
            Notification::send($recipients, new SaleVoided($reversed));
        }

        return $reversed;
    }

    protected function postSaleJournalEntry(Sale $sale, float $paid, float $outstanding, float $cogsTotal): JournalEntry
    {
        $cashCollected = round($paid, 2);
        $revenueAmount = round((float) $sale->subtotal - (float) $sale->discount_amount, 2);
        $taxAmount = round((float) $sale->tax_amount, 2);

        $lines = [];

        if ($cashCollected > 0) {
            $lines[] = [
                'account_id' => $this->resolveAccount($sale->company_id, 'cash')->id,
                'debit' => $cashCollected,
                'credit' => 0,
                'description' => 'Payments received at sale',
            ];
        }

        if ($outstanding > 0) {
            $lines[] = [
                'account_id' => $this->resolveAccount($sale->company_id, 'accounts_receivable')->id,
                'debit' => $outstanding,
                'credit' => 0,
                'description' => 'Balance due from customer',
            ];
        }

        // Revenue, cost of sales and inventory land on each item's category
        // accounts, under the item's department. The sale-level discount is
        // shared across the revenue lines in proportion to their totals.
        $resolver = new ProductAccountResolver;
        $revenueWeights = [];
        $revenueGroups = [];
        $costGroups = [];
        foreach ($sale->items as $item) {
            $accounts = $resolver->forProduct($sale->company_id, $item->product_id);
            $revenueKey = $accounts['revenue'].'-'.$accounts['department_id'];
            $revenueGroups[$revenueKey] = ['account_id' => $accounts['revenue'], 'department_id' => $accounts['department_id']];
            $revenueWeights[$revenueKey] = ($revenueWeights[$revenueKey] ?? 0) + (float) $item->line_total;

            $costKey = $accounts['cogs'].'-'.$accounts['inventory'].'-'.$accounts['department_id'];
            $costGroups[$costKey] ??= ['cogs' => $accounts['cogs'], 'inventory' => $accounts['inventory'], 'department_id' => $accounts['department_id'], 'cost' => 0.0];
            $costGroups[$costKey]['cost'] += $item->baseQuantity() * (float) Product::withTrashed()->whereKey($item->product_id)->value('cost_price');
        }

        foreach (ProductAccountResolver::split($revenueAmount, $revenueWeights) as $key => $amount) {
            $lines[] = [
                'account_id' => $revenueGroups[$key]['account_id'],
                'debit' => 0,
                'credit' => $amount,
                'description' => 'Sales revenue',
                'department_id' => $revenueGroups[$key]['department_id'],
            ];
        }

        if ($taxAmount > 0) {
            $lines[] = [
                'account_id' => $this->resolveAccount($sale->company_id, 'tax_payable')->id,
                'debit' => 0,
                'credit' => $taxAmount,
                'description' => 'Tax collected',
            ];
        }

        if ($cogsTotal > 0) {
            $costs = ProductAccountResolver::split($cogsTotal, array_map(fn ($group) => $group['cost'], $costGroups));
            foreach ($costs as $key => $amount) {
                if ($amount <= 0) {
                    continue;
                }
                $group = $costGroups[$key];
                $lines[] = ['account_id' => $group['cogs'], 'debit' => $amount, 'credit' => 0, 'description' => 'Cost of goods sold', 'department_id' => $group['department_id']];
                $lines[] = ['account_id' => $group['inventory'], 'debit' => 0, 'credit' => $amount, 'description' => 'Inventory sold', 'department_id' => $group['department_id']];
            }
        }

        return $this->journalEntryService->postModuleEntry([
            'reference_number' => 'SALE-JE-'.$sale->reference_number,
            'entry_date' => $sale->sale_date,
            'description' => "Sale completed for {$sale->reference_number}",
            'source_module' => 'pos',
            'source_id' => $sale->id,
            'lines' => $lines,
        ]);
    }

    protected function computeTotals(array $items): array
    {
        $subtotal = 0.0;
        $taxAmount = 0.0;
        $normalized = [];

        foreach ($items as $item) {
            $quantity = (float) $item['quantity'];
            $unitPrice = (float) $item['unit_price'];
            $discount = (float) ($item['discount_amount'] ?? 0);
            if ($discount > round($quantity * $unitPrice, 2) + 0.001) {
                throw ValidationException::withMessages(['items' => ['A line discount cannot be more than the line amount.']]);
            }
            $lineTotal = round(($quantity * $unitPrice) - $discount, 2);

            $itemTax = 0.0;
            if (! empty($item['tax_rate_id'])) {
                $taxRate = TaxRate::findOrFail($item['tax_rate_id']);
                $itemTax = round($lineTotal * ((float) $taxRate->rate / 100), 2);
            }

            $subtotal += $lineTotal;
            $taxAmount += $itemTax;

            $unit = null;
            if (! empty($item['product_unit_id'])) {
                $unit = ProductUnit::query()->whereKey($item['product_unit_id'])->where('product_id', $item['product_id'])->first()
                    ?? throw ValidationException::withMessages(['items' => ['That pack size does not belong to the product.']]);
            }

            $normalized[] = [
                'product_id' => $item['product_id'],
                'product_variant_id' => $item['product_variant_id'] ?? null,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_rate_id' => $item['tax_rate_id'] ?? null,
                'discount_amount' => $discount,
                'line_total' => $lineTotal,
                'product_unit_id' => $unit?->id,
                'unit_name' => $unit?->name,
                'unit_factor' => $unit ? (float) $unit->factor : 1,
                'dosage_instructions' => ($item['dosage_instructions'] ?? null) ?: null,
            ];
        }

        return [
            'subtotal' => round($subtotal, 2),
            'taxAmount' => round($taxAmount, 2),
            'items' => $normalized,
        ];
    }

    /**
     * Pharmacy: a prescription-only medicine needs the patient and prescriber
     * on the sale; a controlled drug also needs the prescription number and
     * the patient's phone, for the controlled drugs register.
     */
    protected function assertPrescriptionDetails(Sale $sale): void
    {
        if (! Company::find($sale->company_id)?->hasModule('pharmacy')) {
            return;
        }

        $products = Product::withTrashed()->whereIn('id', $sale->items->pluck('product_id'))->get();
        $prescriptionOnly = $products->filter(fn (Product $product) => $product->requires_prescription || $product->is_controlled);
        if ($prescriptionOnly->isEmpty()) {
            return;
        }

        $missing = [];
        if (! $sale->patient_name) {
            $missing[] = 'patient name';
        }
        if (! $sale->prescriber_name) {
            $missing[] = 'prescriber';
        }
        if ($products->contains(fn (Product $product) => $product->is_controlled)) {
            if (! $sale->prescription_number) {
                $missing[] = 'prescription number';
            }
            if (! $sale->patient_phone) {
                $missing[] = 'patient phone';
            }
        }

        if ($missing) {
            throw ValidationException::withMessages([
                'prescription' => [$prescriptionOnly->pluck('name')->implode(', ').' '.($prescriptionOnly->count() === 1 ? 'needs' : 'need').' a prescription. Enter the '.implode(', ', $missing).' first.'],
            ]);
        }
    }

    /**
     * Puts $baseQuantity of a sale line back in stock: into the batches it was
     * sold from (latest expiry first), the rest without a batch.
     */
    protected function returnItemStock(Sale $sale, \App\Models\SaleItem $item, float $baseQuantity, string $movementType, string $referenceType, int $referenceId): void
    {
        $remaining = round($baseQuantity, 2);
        $base = [
            'product_id' => $item->product_id,
            'product_variant_id' => $item->product_variant_id,
            'warehouse_id' => $sale->warehouse_id,
            'movement_type' => $movementType,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
        ];

        $batches = $item->batches()->with('batch')->get()
            ->sortByDesc(fn ($row) => $row->batch?->expiry_date?->format('Y-m-d') ?? '9999-12-31');

        foreach ($batches as $row) {
            $open = round((float) $row->quantity - (float) $row->returned_quantity, 2);
            if ($remaining <= 0 || $open <= 0 || ! $row->batch) {
                continue;
            }
            $take = min($open, $remaining);
            $this->stockMovementService->record($base + ['quantity' => $take, 'stock_batch_id' => $row->stock_batch_id]);
            $row->update(['returned_quantity' => round((float) $row->returned_quantity + $take, 2)]);
            $remaining = round($remaining - $take, 2);
        }

        if ($remaining > 0) {
            $this->stockMovementService->record($base + ['quantity' => $remaining]);
        }
    }

    protected function syncTableStatus(Sale $sale, string $status): void
    {
        if ($sale->sale_type !== 'dine_in' || ! $sale->table_id) {
            return;
        }

        RestaurantTable::query()->find($sale->table_id)?->update(['status' => $status]);
    }

    protected function generateReferenceNumber(): string
    {
        return 'SALE-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));
    }

    /** The company's account for an automatic-posting function (see SystemAccountService). */
    protected function resolveAccount(int $companyId, string $function): ChartOfAccount
    {
        return app(\App\Services\Finance\SystemAccountService::class)->account($companyId, $function);
    }
}
