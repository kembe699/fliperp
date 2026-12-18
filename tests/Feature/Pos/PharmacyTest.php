<?php

use App\Models\JournalEntryLine;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItemBatch;
use App\Models\StockBatch;
use App\Models\StockLevel;
use App\Services\Inventory\StockMovementService;
use App\Support\Modules;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    $this->company->update(['enabled_modules' => Modules::keys()]);
    $this->accounts = seedChartOfAccounts($this->company);
    $this->admin = createUserWithRole('company_admin', $this->company, $this->branch);
    $this->warehouse = createWarehouse($this->company, $this->branch);
    $this->taxRate = createTaxRate($this->company, ['rate' => 18]);
    $this->cash = createPaymentType($this->company);
    $this->product = createProduct($this->company, ['name' => 'Amoxil 500mg', 'cost_price' => 100, 'selling_price' => 200]);
    $this->product->update(['track_batches' => true, 'generic_name' => 'Amoxicillin']);

    Sanctum::actingAs($this->admin, ['*']);

    $this->receive = function (float $qty, string $batch, ?string $expiry, $product = null) {
        return app(StockMovementService::class)->record([
            'product_id' => ($product ?? $this->product)->id,
            'warehouse_id' => $this->warehouse->id,
            'movement_type' => 'purchase',
            'quantity' => $qty,
            'batch_number' => $batch,
            'expiry_date' => $expiry,
            'unit_cost' => 100,
        ]);
    };

    // Creates and completes a POS sale, paying it in full in cash.
    $this->sell = function (array $items, array $extra = [], int $status = 200) {
        $sale = $this->postJson('/api/v1/sales', array_merge([
            'warehouse_id' => $this->warehouse->id,
            'items' => $items,
        ], $extra))->assertCreated()->json('data');

        $response = $this->postJson("/api/v1/sales/{$sale['id']}/complete", [
            'payments' => [['payment_type_id' => $this->cash->id, 'amount' => $sale['total_amount']]],
        ])->assertStatus($status);

        return $status === 200 ? $response->json('data') : $sale;
    };

    $this->onHand = fn ($product = null) => (float) StockLevel::where('product_id', ($product ?? $this->product)->id)
        ->where('warehouse_id', $this->warehouse->id)->value('quantity_on_hand');
});

it('sells the batch that expires first and records which batches left', function () {
    ($this->receive)(5, 'LATE', now()->addDays(300)->toDateString());
    ($this->receive)(5, 'EARLY', now()->addDays(40)->toDateString());

    $sale = ($this->sell)([['product_id' => $this->product->id, 'quantity' => 7, 'unit_price' => 200]]);

    expect((float) StockBatch::where('batch_number', 'EARLY')->value('quantity_on_hand'))->toBe(0.0)
        ->and((float) StockBatch::where('batch_number', 'LATE')->value('quantity_on_hand'))->toBe(3.0)
        ->and(($this->onHand)())->toBe(3.0);

    $taken = SaleItemBatch::whereIn('sale_item_id', collect($sale['items'])->pluck('id'))->get();
    expect($taken)->toHaveCount(2)
        ->and((float) $taken->sum('quantity'))->toBe(7.0);
});

it('never sells expired stock', function () {
    ($this->receive)(5, 'OLD', now()->subDay()->toDateString());
    ($this->receive)(2, 'NEW', now()->addDays(200)->toDateString());

    $sale = $this->postJson('/api/v1/sales', [
        'warehouse_id' => $this->warehouse->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 4, 'unit_price' => 200]],
    ])->json('data');

    $this->postJson("/api/v1/sales/{$sale['id']}/complete", [
        'payments' => [['payment_type_id' => $this->cash->id, 'amount' => $sale['total_amount']]],
    ])->assertStatus(422)->assertSee('in date');

    expect(($this->onHand)())->toBe(7.0)
        ->and(Sale::find($sale['id'])->status)->toBe('held');

    // Two in-date units can still be sold.
    ($this->sell)([['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 200]]);
    expect((float) StockBatch::where('batch_number', 'OLD')->value('quantity_on_hand'))->toBe(5.0);
});

it('sells by pack size: stock and cost of sales count the base units', function () {
    ($this->receive)(50, 'B1', now()->addYear()->toDateString());
    $strip = ProductUnit::create(['product_id' => $this->product->id, 'name' => 'Strip of 10', 'factor' => 10, 'selling_price' => 1500]);

    $sale = ($this->sell)([['product_id' => $this->product->id, 'product_unit_id' => $strip->id, 'quantity' => 2, 'unit_price' => 1500]]);

    expect(($this->onHand)())->toBe(30.0)
        ->and($sale['items'][0]['unit_name'])->toBe('Strip of 10');

    $cogs = JournalEntryLine::where('journal_entry_id', $sale['journal_entry_id'])->where('account_id', $this->accounts['5300']->id)->value('debit');
    expect((float) $cogs)->toBe(2000.0); // 20 tablets × 100
});

it('rejects a pack size that belongs to another product', function () {
    $other = createProduct($this->company);
    $box = ProductUnit::create(['product_id' => $other->id, 'name' => 'Box', 'factor' => 100, 'selling_price' => 1000]);

    $this->postJson('/api/v1/sales', [
        'warehouse_id' => $this->warehouse->id,
        'items' => [['product_id' => $this->product->id, 'product_unit_id' => $box->id, 'quantity' => 1, 'unit_price' => 1000]],
    ])->assertStatus(422);
});

it('takes a line discount off the line and refuses one bigger than the line', function () {
    ($this->receive)(10, 'B1', now()->addYear()->toDateString());

    $sale = ($this->sell)([['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 200, 'discount_amount' => 50]]);
    expect((float) $sale['subtotal'])->toBe(350.0);

    $this->postJson('/api/v1/sales', [
        'warehouse_id' => $this->warehouse->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 200, 'discount_amount' => 500]],
    ])->assertStatus(422);
});

it('needs the patient and prescriber for prescription-only medicine', function () {
    $this->product->update(['requires_prescription' => true]);
    ($this->receive)(10, 'B1', now()->addYear()->toDateString());
    $item = [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 200]];

    ($this->sell)($item, [], 422);

    $sale = ($this->sell)($item, ['patient_name' => 'Jane Doe', 'prescriber_name' => 'Dr. Lado']);
    expect($sale['status'])->toBe('completed')
        ->and($sale['patient_name'])->toBe('Jane Doe');
});

it('needs the prescription number and phone for controlled drugs and lists them in the register', function () {
    $this->product->update(['is_controlled' => true]);
    ($this->receive)(10, 'B1', now()->addYear()->toDateString());
    $item = [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 200]];

    ($this->sell)($item, ['patient_name' => 'Jane Doe', 'prescriber_name' => 'Dr. Lado'], 422);
    ($this->sell)($item, ['patient_name' => 'Jane Doe', 'prescriber_name' => 'Dr. Lado', 'prescription_number' => 'RX-9', 'patient_phone' => '0912345678']);

    $rows = $this->getJson('/api/v1/reports/center/controlled-drugs?from='.now()->subDay()->toDateString().'&to='.now()->addDay()->toDateString())
        ->assertOk()->json('data.rows');
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['prescription'])->toBe('RX-9');

    $history = $this->getJson('/api/v1/pharmacy/patient-history?phone=0912345678')->assertOk()->json('data');
    expect($history)->toHaveCount(1);
});

it('leaves companies without the Pharmacy module alone', function () {
    $this->company->update(['enabled_modules' => array_values(array_diff(Modules::keys(), ['pharmacy']))]);
    $this->product->update(['requires_prescription' => true, 'track_batches' => false]);
    app(StockMovementService::class)->record(['product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id, 'movement_type' => 'purchase', 'quantity' => 5]);

    ($this->sell)([['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 200]]);

    $this->getJson('/api/v1/pharmacy/batches')->assertForbidden();
    $this->getJson('/api/v1/reports/center/expiry')->assertForbidden();
});

it('returns part of a sale: refunds it, restocks it and books it', function () {
    ($this->receive)(10, 'B1', now()->addYear()->toDateString());
    $sale = ($this->sell)([['product_id' => $this->product->id, 'quantity' => 4, 'unit_price' => 200, 'tax_rate_id' => $this->taxRate->id]]);
    $itemId = $sale['items'][0]['id'];

    $result = $this->postJson("/api/v1/sales/{$sale['id']}/returns", [
        'items' => [['sale_item_id' => $itemId, 'quantity' => 1]],
        'restock' => true,
        'payment_type_id' => $this->cash->id,
        'reason' => 'Wrong strength',
    ])->assertCreated()->json('data');

    expect((float) $result['refund_amount'])->toBe(236.0) // 200 + 18% tax
        ->and(($this->onHand)())->toBe(7.0)
        ->and($result['sale']['status'])->toBe('completed');

    $entryId = \App\Models\SaleReturn::where('sale_id', $sale['id'])->value('journal_entry_id');
    $lines = JournalEntryLine::where('journal_entry_id', $entryId)->get();
    expect(round((float) $lines->sum('debit'), 2))->toBe(round((float) $lines->sum('credit'), 2))
        ->and((float) $lines->firstWhere('account_id', $this->accounts['1000']->id)->credit)->toBe(236.0);

    // Can't return more than is left, and the rest refunds the whole sale.
    $this->postJson("/api/v1/sales/{$sale['id']}/returns", [
        'items' => [['sale_item_id' => $itemId, 'quantity' => 4]], 'restock' => false, 'payment_type_id' => $this->cash->id,
    ])->assertStatus(422);

    $last = $this->postJson("/api/v1/sales/{$sale['id']}/returns", [
        'items' => [['sale_item_id' => $itemId, 'quantity' => 3]], 'restock' => false, 'payment_type_id' => $this->cash->id,
    ])->assertCreated()->json('data');

    expect($last['sale']['status'])->toBe('refunded')
        ->and(($this->onHand)())->toBe(7.0); // not restocked

    // A sale with returns can't also be fully reversed.
    $this->postJson("/api/v1/sales/{$sale['id']}/refund")->assertStatus(422);
});

it('writes off an expired batch to the Expired & Damaged Stock expense', function () {
    ($this->receive)(5, 'OLD', now()->subDays(3)->toDateString());
    $batch = StockBatch::where('batch_number', 'OLD')->first();

    $batches = $this->getJson('/api/v1/pharmacy/batches?status=expired')->assertOk()->json('data');
    expect($batches)->toHaveCount(1);

    $this->postJson("/api/v1/pharmacy/batches/{$batch->id}/write-off", ['quantity' => 2, 'reason' => 'Expired'])->assertOk();

    expect((float) $batch->fresh()->quantity_on_hand)->toBe(3.0)
        ->and(($this->onHand)())->toBe(3.0);

    $expense = \App\Models\ChartOfAccount::where('company_id', $this->company->id)->where('code', '5600')->first();
    expect($expense)->not->toBeNull()
        ->and((float) JournalEntryLine::where('account_id', $expense->id)->sum('debit'))->toBe(200.0);
});

it('moves batches with their expiry on a stock transfer', function () {
    ($this->receive)(6, 'B7', now()->addDays(120)->toDateString());
    $other = createWarehouse($this->company, $this->branch);

    $transfer = $this->postJson('/api/v1/stock-transfers', [
        'from_warehouse_id' => $this->warehouse->id,
        'to_warehouse_id' => $other->id,
        'reference_number' => 'TR-1',
        'items' => [['product_id' => $this->product->id, 'quantity' => 4]],
    ])->assertCreated()->json('data');
    $this->postJson("/api/v1/stock-transfers/{$transfer['id']}/complete")->assertOk();

    $moved = StockBatch::where('warehouse_id', $other->id)->where('batch_number', 'B7')->first();
    expect($moved)->not->toBeNull()
        ->and((float) $moved->quantity_on_hand)->toBe(4.0)
        ->and($moved->expiry_date->toDateString())->toBe(now()->addDays(120)->toDateString());
});

it('prints dosage labels for a sale', function () {
    ($this->receive)(5, 'B1', now()->addYear()->toDateString());
    $sale = ($this->sell)([['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 200, 'dosage_instructions' => '1 capsule 3 times a day']]);

    $this->get("/api/v1/sales/{$sale['id']}/labels")->assertOk()->assertHeader('Content-Type', 'application/pdf');
});
