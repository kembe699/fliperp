<?php

use App\Models\Currency;
use App\Models\ExchangeRate;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    $this->admin = createUserWithRole('company_admin', $this->company, $this->branch);
    Sanctum::actingAs($this->admin, ['*']);
});

it('adds a currency that then shows in the list, can be rated and set on an account', function () {
    $this->postJson('/api/v1/currencies', ['code' => 'cdf', 'name' => 'Congolese Franc', 'symbol' => 'FC'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'CDF')
        ->assertJsonPath('data.is_system', false)
        ->assertJsonPath('data.can_manage', true);

    expect(collect($this->getJson('/api/v1/currencies')->json('data'))->pluck('code'))->toContain('CDF');

    $this->postJson('/api/v1/exchange-rates', ['currency_code' => 'CDF', 'rate' => 2800, 'effective_date' => '2026-12-01'])->assertCreated();
    $this->postJson('/api/v1/chart-of-accounts', ['code' => '1090', 'name' => 'Rawbank CDF', 'type' => 'asset', 'currency_code' => 'CDF'])
        ->assertCreated();
});

it('rejects a duplicate or malformed code', function () {
    $this->postJson('/api/v1/currencies', ['code' => 'USD', 'name' => 'Again', 'symbol' => '$'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/currencies', ['code' => 'US', 'name' => 'Short', 'symbol' => '$'])->assertUnprocessable()->assertJsonValidationErrors('code');
});

it('lets the adding company rename its currency but not change built-in ones or another company\'s', function () {
    $mine = Currency::create(['code' => 'CDF', 'name' => 'Congo Franc', 'symbol' => 'F', 'company_id' => $this->company->id]);
    [$other] = createCompanyWithMainBranch();
    $theirs = Currency::create(['code' => 'ETB', 'name' => 'Birr', 'symbol' => 'Br', 'company_id' => $other->id]);
    $builtIn = Currency::where('code', 'USD')->firstOrFail();

    $this->putJson("/api/v1/currencies/{$mine->id}", ['name' => 'Congolese Franc', 'symbol' => 'FC'])->assertOk()->assertJsonPath('data.name', 'Congolese Franc');
    $this->putJson("/api/v1/currencies/{$builtIn->id}", ['name' => 'Renamed'])->assertForbidden();
    $this->putJson("/api/v1/currencies/{$theirs->id}", ['name' => 'Renamed'])->assertForbidden();
    $this->deleteJson("/api/v1/currencies/{$builtIn->id}")->assertForbidden();
    expect($builtIn->fresh()->name)->toBe('US Dollar');
});

it('removes an unused currency but keeps one that a rate or account uses', function () {
    $unused = Currency::create(['code' => 'CDF', 'name' => 'Congolese Franc', 'symbol' => 'FC', 'company_id' => $this->company->id]);
    $used = Currency::create(['code' => 'ETB', 'name' => 'Ethiopian Birr', 'symbol' => 'Br', 'company_id' => $this->company->id]);
    ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'ETB', 'rate' => 150, 'effective_date' => '2026-12-01']);

    $this->deleteJson("/api/v1/currencies/{$unused->id}")->assertOk();
    $this->deleteJson("/api/v1/currencies/{$used->id}")->assertUnprocessable()->assertJsonValidationErrors('code');

    expect(Currency::where('code', 'CDF')->exists())->toBeFalse()
        ->and(Currency::where('code', 'ETB')->exists())->toBeTrue();
});

it('needs the exchange-rate permissions to manage currencies', function () {
    $cashier = createUserWithRole('cashier', $this->company, $this->branch);
    Sanctum::actingAs($cashier, ['*']);

    $this->postJson('/api/v1/currencies', ['code' => 'CDF', 'name' => 'Congolese Franc', 'symbol' => 'FC'])->assertForbidden();
});
