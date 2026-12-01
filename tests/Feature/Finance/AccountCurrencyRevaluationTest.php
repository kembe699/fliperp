<?php

use App\Models\ChartOfAccount;
use App\Models\ExchangeRate;
use Database\Seeders\CurrencySeeder;
use Laravel\Sanctum\Sanctum;

// Base currency USD. SSP rates (SSP per 1 USD): 4,500 from 1 March, 5,000 from 20 March.
beforeEach(function () {
    $this->seed(CurrencySeeder::class);
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    $this->accounts = seedChartOfAccounts($this->company);
    $this->admin = createUserWithRole('company_admin', $this->company, $this->branch);
    Sanctum::actingAs($this->admin, ['*']);

    ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 4500, 'effective_date' => '2026-03-01']);
    ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 5000, 'effective_date' => '2026-03-20']);

    $this->sspBank = ChartOfAccount::find($this->postJson('/api/v1/chart-of-accounts', [
        'code' => '1020', 'name' => 'Equity Bank SSP', 'type' => 'asset', 'currency_code' => 'ssp',
    ])->assertCreated()->assertJsonPath('data.currency_code', 'SSP')->json('data.id'));
});

function fxPostEntry($test, array $payload): \Illuminate\Testing\TestResponse
{
    $response = $test->postJson('/api/v1/journal-entries', $payload);
    if ($response->status() === 201) {
        $test->postJson('/api/v1/journal-entries/'.$response->json('data.id').'/post')->assertOk();
    }

    return $response;
}

function fxAccountRow($test, int $id): array
{
    return $test->getJson("/api/v1/chart-of-accounts/{$id}")->assertOk()->json('data');
}

it('refuses an entry in another currency on an account held in SSP', function () {
    fxPostEntry($this, [
        'reference_number' => 'JE-USD', 'entry_date' => '2026-03-05',
        'lines' => [
            ['account_id' => $this->sspBank->id, 'debit' => 200, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 200],
        ],
    ])->assertStatus(422)->assertJsonValidationErrors('lines');

    expect(fxPostEntry($this, [
        'reference_number' => 'JE-SSP', 'entry_date' => '2026-03-05', 'currency_code' => 'SSP',
        'lines' => [
            ['account_id' => $this->sspBank->id, 'debit' => 900000, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 900000],
        ],
    ])->status())->toBe(201);
});

it('refuses switching an existing SSP draft entry to USD', function () {
    $id = $this->postJson('/api/v1/journal-entries', [
        'reference_number' => 'JE-SSP', 'entry_date' => '2026-03-05', 'currency_code' => 'SSP',
        'lines' => [
            ['account_id' => $this->sspBank->id, 'debit' => 900000, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 900000],
        ],
    ])->assertCreated()->json('data.id');

    $this->putJson("/api/v1/journal-entries/{$id}", ['currency_code' => 'USD'])
        ->assertStatus(422)->assertJsonValidationErrors('lines');
});

it('shows the balance in the account currency next to the base balance', function () {
    fxPostEntry($this, [
        'reference_number' => 'JE-IN', 'entry_date' => '2026-03-05', 'currency_code' => 'SSP',
        'lines' => [
            ['account_id' => $this->sspBank->id, 'debit' => 900000, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 900000],
        ],
    ])->assertCreated();
    fxPostEntry($this, [
        'reference_number' => 'JE-OUT', 'entry_date' => '2026-03-25', 'currency_code' => 'SSP',
        'lines' => [
            ['account_id' => $this->accounts['5000']->id, 'debit' => 500000, 'credit' => 0],
            ['account_id' => $this->sspBank->id, 'debit' => 0, 'credit' => 500000],
        ],
    ])->assertCreated();

    $row = fxAccountRow($this, $this->sspBank->id);
    expect($row['currency_balance'])->toEqual(400000)
        ->and($row['balance'])->toEqual(100); // 200 - 100 USD at each day's rate
});

it('takes an opening balance in the account currency', function () {
    $this->putJson("/api/v1/chart-of-accounts/{$this->sspBank->id}", ['opening_balance' => 450000, 'opening_balance_date' => '2026-03-02'])->assertOk();

    $row = fxAccountRow($this, $this->sspBank->id);
    expect($row['currency_balance'])->toEqual(450000)->and($row['balance'])->toEqual(100);
});

it('keeps system accounts free of a fixed currency', function () {
    $this->putJson("/api/v1/chart-of-accounts/{$this->accounts['1000']->id}", ['currency_code' => 'SSP'])
        ->assertStatus(422)->assertJsonValidationErrors('currency_code');

    $this->putJson('/api/v1/system-accounts', ['accounts' => ['cash' => $this->sspBank->id]])
        ->assertStatus(422);
});

it('refuses a currency on an account that already has entries in another currency', function () {
    $bank = ChartOfAccount::find($this->postJson('/api/v1/chart-of-accounts', ['code' => '1030', 'name' => 'Old bank', 'type' => 'asset'])->json('data.id'));
    fxPostEntry($this, [
        'reference_number' => 'JE-USD', 'entry_date' => '2026-03-05',
        'lines' => [
            ['account_id' => $bank->id, 'debit' => 50, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 50],
        ],
    ])->assertCreated();

    $this->putJson("/api/v1/chart-of-accounts/{$bank->id}", ['currency_code' => 'SSP'])
        ->assertStatus(422)->assertJsonValidationErrors('currency_code');
    $this->putJson("/api/v1/chart-of-accounts/{$bank->id}", ['currency_code' => 'USD'])->assertOk();
});

it('revalues SSP accounts at month end and posts the unrealised loss', function () {
    fxPostEntry($this, [
        'reference_number' => 'JE-IN', 'entry_date' => '2026-03-05', 'currency_code' => 'SSP',
        'lines' => [
            ['account_id' => $this->sspBank->id, 'debit' => 900000, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 900000],
        ],
    ])->assertCreated();
    fxPostEntry($this, [
        'reference_number' => 'JE-OUT', 'entry_date' => '2026-03-25', 'currency_code' => 'SSP',
        'lines' => [
            ['account_id' => $this->accounts['5000']->id, 'debit' => 500000, 'credit' => 0],
            ['account_id' => $this->sspBank->id, 'debit' => 0, 'credit' => 500000],
        ],
    ])->assertCreated();

    $preview = $this->getJson('/api/v1/fx-revaluation/preview?date=2026-03-31')->assertOk()->json('data');
    expect($preview['rows'])->toHaveCount(1)
        ->and($preview['rows'][0]['currency_balance'])->toEqual(400000)
        ->and($preview['rows'][0]['book_value'])->toEqual(100)
        ->and($preview['rows'][0]['revalued_value'])->toEqual(80)
        ->and($preview['rows'][0]['gain'])->toEqual(-20)
        ->and($preview['missing_rates'])->toBe([]);

    $entry = $this->postJson('/api/v1/fx-revaluation', ['date' => '2026-03-31'])->assertCreated()->json('data');
    expect($entry['reference_number'])->toBe('FXREV-20260331')->and($entry['status'])->toBe('posted');

    $row = fxAccountRow($this, $this->sspBank->id);
    expect($row['balance'])->toEqual(80)->and($row['currency_balance'])->toEqual(400000);

    $fx = ChartOfAccount::where('company_id', $this->company->id)->where('code', '5500')->first();
    expect(fxAccountRow($this, $fx->id)['balance'])->toEqual(20); // loss, an expense debit

    // Already at the rate: nothing left to post.
    $this->postJson('/api/v1/fx-revaluation', ['date' => '2026-03-31'])->assertStatus(422);
});

it('posts a gain when the currency strengthens', function () {
    ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 4000, 'effective_date' => '2026-04-01']);
    fxPostEntry($this, [
        'reference_number' => 'JE-IN', 'entry_date' => '2026-03-05', 'currency_code' => 'SSP',
        'lines' => [
            ['account_id' => $this->sspBank->id, 'debit' => 900000, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 900000],
        ],
    ])->assertCreated();

    $this->postJson('/api/v1/fx-revaluation', ['date' => '2026-04-30'])->assertCreated();
    expect(fxAccountRow($this, $this->sspBank->id)['balance'])->toEqual(225); // 900,000 / 4,000
});

it('refuses to revalue without a rate for the date', function () {
    $eur = ChartOfAccount::find($this->postJson('/api/v1/chart-of-accounts', ['code' => '1040', 'name' => 'EUR bank', 'type' => 'asset', 'currency_code' => 'EUR'])->json('data.id'));
    ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'EUR', 'rate' => 0.9, 'effective_date' => '2026-03-01']);
    fxPostEntry($this, [
        'reference_number' => 'JE-EUR', 'entry_date' => '2026-03-05', 'currency_code' => 'EUR',
        'lines' => [
            ['account_id' => $eur->id, 'debit' => 90, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 90],
        ],
    ])->assertCreated();

    $this->getJson('/api/v1/fx-revaluation/preview?date=2026-02-28')->assertOk()->assertJsonPath('data.rows', []);
    ExchangeRate::where('currency_code', 'EUR')->update(['effective_date' => '2026-03-31']);
    $this->postJson('/api/v1/fx-revaluation', ['date' => '2026-03-10'])->assertStatus(422)->assertJsonValidationErrors('date');
});
