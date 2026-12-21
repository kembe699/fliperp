<?php

use App\Models\StockMovement;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    $this->admin = createUserWithRole('company_admin', $this->company, $this->branch);
    $this->warehouse = createWarehouse($this->company, $this->branch);

    Sanctum::actingAs($this->admin, ['*']);
});

it('performs CRUD on products', function () {
    $category = createCategory($this->company);
    $unit = createUnitOfMeasure($this->company);
    $department = \App\Models\Department::create(['company_id' => $this->company->id, 'name' => 'Shop']);

    $response = $this->postJson('/api/v1/products', [
        'category_id' => $category->id,
        'department_id' => $department->id,
        'unit_of_measure_id' => $unit->id,
        'name' => 'Bottled Water',
        'sku' => 'WATER-500',
        'cost_price' => 500,
        'selling_price' => 1000,
        'reorder_level' => 20,
    ]);

    $response->assertCreated()->assertJsonPath('data.sku', 'WATER-500');
    $productId = $response->json('data.id');

    $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/products/{$productId}")->assertOk();

    $this->putJson("/api/v1/products/{$productId}", ['selling_price' => 1200])
        ->assertOk()
        ->assertJsonPath('data.selling_price', 1200);

    $this->deleteJson("/api/v1/products/{$productId}")->assertOk()->assertJsonPath('success', true);
    $this->assertSoftDeleted('products', ['id' => $productId]);
});

it('manages variants nested under a product', function () {
    $product = createProduct($this->company);

    $response = $this->postJson("/api/v1/products/{$product->id}/variants", [
        'name' => 'Large / Red',
        'sku' => $product->sku.'-LG-RED',
        'price_adjustment' => 5,
    ]);

    $response->assertCreated()->assertJsonPath('data.name', 'Large / Red');
    $variantId = $response->json('data.id');

    $this->getJson("/api/v1/products/{$product->id}/variants")->assertOk()->assertJsonCount(1, 'data');

    $this->putJson("/api/v1/products/{$product->id}/variants/{$variantId}", ['price_adjustment' => 7.5])
        ->assertOk()
        ->assertJsonPath('data.price_adjustment', 7.5);

    $this->deleteJson("/api/v1/products/{$product->id}/variants/{$variantId}")
        ->assertOk()
        ->assertJsonPath('success', true);

    $this->assertDatabaseMissing('product_variants', ['id' => $variantId]);
});

it('prevents deleting a product that has stock movements', function () {
    $product = createProduct($this->company);

    StockMovement::create([
        'company_id' => $this->company->id,
        'product_id' => $product->id,
        'warehouse_id' => $this->warehouse->id,
        'movement_type' => 'purchase',
        'quantity' => 10,
        'performed_by' => $this->admin->id,
        'moved_at' => now(),
    ]);

    $this->deleteJson("/api/v1/products/{$product->id}")
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    $this->assertDatabaseHas('products', ['id' => $product->id, 'deleted_at' => null]);
});

it('saves products without a SKU, and two of them do not clash', function () {
    $category = createCategory($this->company);
    $unit = createUnitOfMeasure($this->company);
    $department = \App\Models\Department::create(['company_id' => $this->company->id, 'name' => 'Shop']);
    $base = [
        'category_id' => $category->id,
        'department_id' => $department->id,
        'unit_of_measure_id' => $unit->id,
        'cost_price' => 500,
        'selling_price' => 1000,
    ];

    $this->postJson('/api/v1/products', $base + ['name' => 'Soap'])
        ->assertCreated()->assertJsonPath('data.sku', null);
    $this->postJson('/api/v1/products', $base + ['name' => 'Salt', 'sku' => ''])
        ->assertCreated()->assertJsonPath('data.sku', null);

    // A SKU can still be given, and still has to be unique within the company.
    $withSku = $this->postJson('/api/v1/products', $base + ['name' => 'Rice', 'sku' => 'RICE-1'])->assertCreated();
    $this->postJson('/api/v1/products', $base + ['name' => 'Rice 2', 'sku' => 'RICE-1'])
        ->assertUnprocessable()->assertJsonValidationErrors('sku');

    // Clearing the SKU on an existing product works too.
    $this->putJson('/api/v1/products/'.$withSku->json('data.id'), ['sku' => null])
        ->assertOk()->assertJsonPath('data.sku', null);
});

it('saves a picture link longer than 255 characters, and refuses one over 2048 with a message', function () {
    $category = createCategory($this->company);
    $unit = createUnitOfMeasure($this->company);
    $department = \App\Models\Department::create(['company_id' => $this->company->id, 'name' => 'Shop']);
    $base = [
        'category_id' => $category->id,
        'department_id' => $department->id,
        'unit_of_measure_id' => $unit->id,
        'cost_price' => 2,
        'selling_price' => 4,
    ];
    $longUrl = 'https://example.com/medias/357.webp?context='.str_repeat('a', 400);

    $this->postJson('/api/v1/products', $base + ['name' => 'Romafen Gel', 'image_url' => $longUrl])
        ->assertCreated()->assertJsonPath('data.image_url', $longUrl);

    $this->postJson('/api/v1/products', $base + ['name' => 'Too long', 'image_url' => 'https://example.com/'.str_repeat('a', 2100)])
        ->assertUnprocessable()->assertJsonValidationErrors('image_url');
});

it('puts opening stock from the new product form into the default warehouse and books it at cost', function () {
    seedChartOfAccounts($this->company);
    $this->warehouse->update(['is_default' => true]);
    $category = createCategory($this->company);
    $unit = createUnitOfMeasure($this->company);
    $department = \App\Models\Department::create(['company_id' => $this->company->id, 'name' => 'Shop']);
    $base = [
        'category_id' => $category->id, 'department_id' => $department->id, 'unit_of_measure_id' => $unit->id,
        'cost_price' => 2.5, 'selling_price' => 4,
    ];

    $id = $this->postJson('/api/v1/products', $base + ['name' => 'Paracetamol 500mg', 'opening_stock' => 40])
        ->assertCreated()->json('data.id');

    expect((float) \App\Models\StockLevel::where('product_id', $id)->where('warehouse_id', $this->warehouse->id)->value('quantity_on_hand'))->toEqual(40.0);
    $movement = StockMovement::where('product_id', $id)->sole();
    expect($movement->reference_type)->toBe('opening_stock')->and((float) $movement->quantity)->toEqual(40.0);

    $entry = \App\Models\JournalEntry::where('source_module', 'inventory')->where('source_id', $id)->sole();
    expect($entry->status)->toBe('posted');
    $lines = $entry->lines()->with('account')->get()->mapWithKeys(fn ($l) => [$l->account->code => [(float) $l->debit, (float) $l->credit]]);
    expect($lines['1200'])->toEqual([100.0, 0.0])->and($lines['3900'])->toEqual([0.0, 100.0]);

    // No opening stock: no movement, no journal.
    $none = $this->postJson('/api/v1/products', $base + ['name' => 'Ibuprofen', 'opening_stock' => 0])->assertCreated()->json('data.id');
    expect(StockMovement::where('product_id', $none)->exists())->toBeFalse()
        ->and(\App\Models\JournalEntry::where('source_module', 'inventory')->where('source_id', $none)->exists())->toBeFalse();

    // Batch-tracked: lands in the named batch with its expiry.
    $batched = $this->postJson('/api/v1/products', $base + [
        'name' => 'Amoxicillin 250mg', 'track_batches' => true, 'opening_stock' => 12,
        'opening_batch_number' => 'AMX-01', 'opening_expiry_date' => '2028-03-31',
    ])->assertCreated()->json('data.id');
    $batch = \App\Models\StockBatch::where('product_id', $batched)->sole();
    expect($batch->batch_number)->toBe('AMX-01')->and((float) $batch->quantity_on_hand)->toEqual(12.0)
        ->and($batch->expiry_date->toDateString())->toBe('2028-03-31');

    // Not tracked: refused, nothing saved.
    $this->postJson('/api/v1/products', $base + ['name' => 'Service fee', 'track_inventory' => false, 'opening_stock' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors('opening_stock');
    $this->assertDatabaseMissing('products', ['name' => 'Service fee']);
});
