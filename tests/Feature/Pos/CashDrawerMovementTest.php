<?php

use App\Models\JournalEntry;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    $this->accounts = seedChartOfAccounts($this->company);
    $this->cashier = createUserWithRole('cashier', $this->company, $this->branch);
    Sanctum::actingAs($this->cashier, ['*']);
    $this->postJson('/api/v1/cash-drawer/open', ['branch_id' => $this->branch->id, 'opening_float' => 1000])->assertCreated();
});

function lineFor(JournalEntry $entry, string $code): array
{
    $line = $entry->lines()->with('account')->get()->first(fn ($l) => $l->account->code === $code);

    return ['debit' => (float) $line?->debit, 'credit' => (float) $line?->credit];
}

it('takes cash out for breakfast: books the expense, lowers the expected cash and shows on the shift', function () {
    $response = $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 150, 'reason' => 'Breakfast'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'out')
        ->assertJsonPath('data.account_code', '5200')
        ->assertJsonPath('data.recorded_by_name', $this->cashier->name);

    $entry = JournalEntry::findOrFail($response->json('data.journal_entry_id'));
    expect($entry->status)->toBe('posted');
    expect(lineFor($entry, '5200'))->toBe(['debit' => 150.0, 'credit' => 0.0]);
    expect(lineFor($entry, '1000'))->toBe(['debit' => 0.0, 'credit' => 150.0]);

    $current = $this->getJson('/api/v1/cash-drawer/current')->json('data');
    expect((float) $current['expected_closing'])->toBe(850.0);
    expect((float) $current['cash_out_total'])->toBe(150.0);

    expect($this->getJson('/api/v1/cash-drawer/movements')->json('data.0.reason'))->toBe('Breakfast');

    // Closing with what's really left (850) shows no shortage.
    $this->postJson('/api/v1/cash-drawer/close', ['closing_float' => 850])->assertOk()->assertJsonPath('data.variance', 0);
});

it('puts cash in from the chosen account and raises the expected cash', function () {
    $options = $this->getJson('/api/v1/cash-drawer/movement-accounts')->assertOk()->json('data');
    expect(collect($options['accounts'])->pluck('code'))->not->toContain('1000');
    expect(collect($options['accounts'])->firstWhere('id', $options['default_out_account_id'])['code'])->toBe('5200');
    $equity = \App\Models\ChartOfAccount::findOrFail($options['default_in_account_id'] ?? collect($options['accounts'])->firstWhere('type', '!=', 'expense')['id']);

    $response = $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'in', 'amount' => 500, 'reason' => 'Float top-up', 'account_id' => $equity->id])
        ->assertCreated();

    $entry = JournalEntry::findOrFail($response->json('data.journal_entry_id'));
    expect(lineFor($entry, '1000'))->toBe(['debit' => 500.0, 'credit' => 0.0]);
    expect(lineFor($entry, $equity->code))->toBe(['debit' => 0.0, 'credit' => 500.0]);
    expect((float) $this->getJson('/api/v1/cash-drawer/current')->json('data.expected_closing'))->toBe(1500.0);
});

it('refuses taking out more than is in the drawer, a missing reason, or the cash account itself', function () {
    $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 1000.01, 'reason' => 'Transport'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 10])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    $cash = \App\Models\ChartOfAccount::where('company_id', $this->company->id)->where('code', '1000')->firstOrFail();
    $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'in', 'amount' => 10, 'reason' => 'x', 'account_id' => $cash->id])
        ->assertUnprocessable()->assertJsonValidationErrors('account_id');

    expect(\App\Models\CashDrawerMovement::count())->toBe(0);
});

it('lists cash in/out on the report with totals, and the shift report shows each shift\'s totals', function () {
    $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 100, 'reason' => 'Breakfast'])->assertCreated();
    $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 50, 'reason' => 'Transport'])->assertCreated();

    $accountant = createUserWithRole('accountant', $this->company, $this->branch);
    Sanctum::actingAs($accountant, ['*']);

    $report = $this->getJson('/api/v1/cash-drawer-movements')->assertOk();
    expect($report->json('meta.total'))->toBe(2);
    expect($report->json('totals'))->toBe(['cash_in' => 0, 'cash_out' => 150]);
    expect($this->getJson('/api/v1/cash-drawer-movements?search=transport')->json('meta.total'))->toBe(1);

    expect((float) $this->getJson('/api/v1/cash-drawer-sessions')->json('data.0.cash_out_total'))->toBe(150.0);
});

it('needs an open drawer to record cash in or out', function () {
    $this->postJson('/api/v1/cash-drawer/close', ['closing_float' => 1000])->assertOk();

    $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 10, 'reason' => 'Breakfast'])
        ->assertUnprocessable()->assertJsonValidationErrors('cash_drawer_session');
});

it('takes cash out counted in the second currency, converting at today\'s rate and posting in base', function () {
    \App\Models\ExchangeRate::create(['company_id' => $this->company->id, 'currency_code' => 'SSP', 'rate' => 3000, 'effective_date' => now()->subDay()->toDateString()]);

    $response = $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 15000, 'currency_code' => 'SSP', 'reason' => 'Transport'])
        ->assertCreated()
        ->assertJsonPath('data.amount', 5)
        ->assertJsonPath('data.currency_code', 'SSP')
        ->assertJsonPath('data.foreign_amount', 15000)
        ->assertJsonPath('data.exchange_rate', 3000);

    $entry = JournalEntry::findOrFail($response->json('data.journal_entry_id'));
    expect(lineFor($entry, '5200'))->toBe(['debit' => 5.0, 'credit' => 0.0]);
    expect(lineFor($entry, '1000'))->toBe(['debit' => 0.0, 'credit' => 5.0]);
    expect($entry->description)->toContain('SSP 15,000.00 at 3000');
    expect((float) $this->getJson('/api/v1/cash-drawer/current')->json('data.expected_closing'))->toBe(995.0);

    // A currency with no rate is refused.
    $this->postJson('/api/v1/cash-drawer/movements', ['type' => 'out', 'amount' => 10, 'currency_code' => 'KES', 'reason' => 'Water'])
        ->assertUnprocessable()->assertJsonValidationErrors('currency_code');
});
