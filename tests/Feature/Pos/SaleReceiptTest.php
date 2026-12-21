<?php

use App\Services\Inventory\StockMovementService;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    seedChartOfAccounts($this->company);
    $this->cashier = createUserWithRole('cashier', $this->company, $this->branch);
    $this->warehouse = createWarehouse($this->company, $this->branch);
    $this->paymentTypeCash = createPaymentType($this->company);
    $this->product = createProduct($this->company, ['cost_price' => 100, 'selling_price' => 200]);

    Sanctum::actingAs($this->cashier, ['*']);

    app(StockMovementService::class)->record([
        'product_id' => $this->product->id,
        'warehouse_id' => $this->warehouse->id,
        'movement_type' => 'purchase',
        'quantity' => 50,
    ]);

    $this->createCompletedSale = function () {
        $sale = $this->postJson('/api/v1/sales', [
            'warehouse_id' => $this->warehouse->id,
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 200],
            ],
        ])->json('data');

        $this->postJson("/api/v1/sales/{$sale['id']}/payments", [
            'payment_type_id' => $this->paymentTypeCash->id,
            'amount' => $sale['total_amount'],
        ])->assertCreated();

        $this->postJson("/api/v1/sales/{$sale['id']}/complete")->assertOk();

        return $sale['id'];
    };
});

it('returns an 80mm receipt PDF for a completed sale', function () {
    $saleId = ($this->createCompletedSale)();

    $response = $this->get("/api/v1/sales/{$saleId}/receipt");

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
});

it('defaults to an inline disposition and switches to attachment with ?download=1', function () {
    $saleId = ($this->createCompletedSale)();

    $inline = $this->get("/api/v1/sales/{$saleId}/receipt");
    expect($inline->headers->get('Content-Disposition'))->toContain('inline');

    $attachment = $this->get("/api/v1/sales/{$saleId}/receipt?download=1");
    expect($attachment->headers->get('Content-Disposition'))->toContain('attachment');
});

it('returns 404 for a sale belonging to another company', function () {
    $saleId = ($this->createCompletedSale)();

    [$otherCompany, $otherBranch] = createCompanyWithMainBranch();
    $otherCashier = createUserWithRole('cashier', $otherCompany, $otherBranch);
    Sanctum::actingAs($otherCashier, ['*']);

    $this->get("/api/v1/sales/{$saleId}/receipt")->assertStatus(404);
});

it('returns 403 for a user without sales.view permission', function () {
    $saleId = ($this->createCompletedSale)();

    $stockClerk = createUserWithRole('cashier', $this->company, $this->branch);
    $stockClerk->syncRoles([]);
    Sanctum::actingAs($stockClerk, ['*']);

    $this->get("/api/v1/sales/{$saleId}/receipt")->assertStatus(403);
});

it('gives cashiers the second currency at today\'s rate, or null when none is set', function () {
    $this->getJson('/api/v1/exchange-rates/second')->assertOk()->assertJsonPath('data', null);

    \App\Models\ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 4000, 'effective_date' => now()->subDays(10)->toDateString()]);
    \App\Models\ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 4500, 'effective_date' => now()->subDay()->toDateString()]);
    // A rate that only starts tomorrow is not used yet.
    \App\Models\ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 9999, 'effective_date' => now()->addDay()->toDateString()]);

    $this->getJson('/api/v1/exchange-rates/second')->assertOk()
        ->assertJsonPath('data.currency_code', 'SSP')
        ->assertJsonPath('data.rate', 4500);
    $this->getJson('/api/v1/exchange-rates/second?date='.now()->subDays(5)->toDateString())->assertOk()
        ->assertJsonPath('data.rate', 4000);
});

it('prints item prices and the total in the second currency on the receipt', function () {
    \App\Models\ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 4500, 'effective_date' => now()->subDay()->toDateString()]);
    $saleId = ($this->createCompletedSale)();
    $sale = \App\Models\Sale::with(['items.product', 'items.variant', 'payments.paymentType', 'branch', 'customer'])->findOrFail($saleId);
    $second = app(\App\Services\Finance\ExchangeRateService::class)->secondCurrency($this->company->id, now()->toDateString());

    $html = view('pdf.receipt', [
        'sale' => $sale, 'company' => $this->company, 'branch' => $sale->branch, 'currencyCode' => $this->company->currency_code,
        'second' => $second, 'barcodePng' => '', 'qrDataUri' => '', 'verificationCode' => '1',
    ])->render();

    expect($html)->toContain('Rate : 1 '.$this->company->currency_code.' = 4,500 SSP')
        ->toContain('900,000.00')      // unit price 200 x 4500
        ->toContain('1,800,000.00')    // line and sale total 400 x 4500
        ->toContain('Total (SSP)');

    $this->get("/api/v1/sales/{$saleId}/receipt")->assertOk();
});

it('prints a held sale as an unpaid order with the amount due', function () {
    $held = $this->postJson('/api/v1/sales', [
        'warehouse_id' => $this->warehouse->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 200]],
    ])->json('data');
    $sale = \App\Models\Sale::with(['items.product', 'items.variant', 'payments.paymentType', 'branch', 'customer'])->findOrFail($held['id']);
    expect($sale->status)->toBe('held');

    $render = fn ($sale) => view('pdf.receipt', [
        'sale' => $sale, 'company' => $this->company, 'branch' => $sale->branch, 'currencyCode' => $this->company->currency_code,
        'second' => null, 'barcodePng' => '', 'qrDataUri' => '', 'verificationCode' => '1',
    ])->render();

    expect($render($sale))->toContain('UNPAID ORDER')->toContain('Amount Due :')->toContain('400.00')
        ->not->toContain('CASH SALE / TAX INVOICE')->not->toContain('Fiscal Doc No')->not->toContain('No payments recorded');

    $this->get("/api/v1/sales/{$held['id']}/receipt")->assertOk();

    // Once paid it prints as the normal receipt.
    $paid = \App\Models\Sale::with(['items.product', 'items.variant', 'payments.paymentType', 'branch', 'customer'])->findOrFail(($this->createCompletedSale)());
    expect($render($paid))->toContain('CASH SALE / TAX INVOICE')->toContain('Fiscal Doc No')->not->toContain('UNPAID ORDER');
});
