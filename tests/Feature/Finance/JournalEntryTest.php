<?php

use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    $this->accounts = seedChartOfAccounts($this->company);
    $this->admin = createUserWithRole('company_admin', $this->company, $this->branch);
    Sanctum::actingAs($this->admin, ['*']);
});

it('creates a balanced journal entry as draft', function () {
    $response = $this->postJson('/api/v1/journal-entries', [
        'reference_number' => 'JE-001',
        'entry_date' => now()->toDateString(),
        'description' => 'Opening balance',
        'lines' => [
            ['account_id' => $this->accounts['1000']->id, 'debit' => 500, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 500],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.total_debit', 500)
        ->assertJsonPath('data.total_credit', 500);

    $this->assertDatabaseHas('journal_entries', ['reference_number' => 'JE-001', 'status' => 'draft']);
});

it('rejects an unbalanced journal entry', function () {
    $response = $this->postJson('/api/v1/journal-entries', [
        'reference_number' => 'JE-002',
        'entry_date' => now()->toDateString(),
        'lines' => [
            ['account_id' => $this->accounts['1000']->id, 'debit' => 500, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 400],
        ],
    ]);

    $response->assertStatus(422)->assertJsonPath('success', false);

    $this->assertDatabaseMissing('journal_entries', ['reference_number' => 'JE-002']);
});

it('posts a draft journal entry', function () {
    $entryId = $this->postJson('/api/v1/journal-entries', [
        'reference_number' => 'JE-003',
        'entry_date' => now()->toDateString(),
        'lines' => [
            ['account_id' => $this->accounts['1000']->id, 'debit' => 300, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 300],
        ],
    ])->json('data.id');

    $response = $this->postJson("/api/v1/journal-entries/{$entryId}/post");

    $response->assertOk()
        ->assertJsonPath('data.status', 'posted')
        ->assertJsonPath('data.posted_by', $this->admin->id);

    $this->assertDatabaseHas('journal_entries', ['id' => $entryId, 'status' => 'posted']);
});

it('blocks a user from posting their own draft journal entry when another eligible poster exists', function () {
    $secondAdmin = createUserWithRole('company_admin', $this->company, $this->branch);

    $entryId = $this->postJson('/api/v1/journal-entries', [
        'reference_number' => 'JE-SOD-001',
        'entry_date' => now()->toDateString(),
        'lines' => [
            ['account_id' => $this->accounts['1000']->id, 'debit' => 150, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 150],
        ],
    ])->json('data.id'); // created as $this->admin

    // $this->admin created it and also has journal-entries.post, but
    // $secondAdmin — another user in the same company who also holds that
    // permission — exists, so self-posting is blocked (maker-checker).
    $this->postJson("/api/v1/journal-entries/{$entryId}/post")->assertStatus(403);

    Sanctum::actingAs($secondAdmin, ['*']);
    $this->postJson("/api/v1/journal-entries/{$entryId}/post")
        ->assertOk()
        ->assertJsonPath('data.status', 'posted');
});

it('reverses a posted journal entry with swapped debit and credit lines', function () {
    $entryId = $this->postJson('/api/v1/journal-entries', [
        'reference_number' => 'JE-004',
        'entry_date' => now()->toDateString(),
        'lines' => [
            ['account_id' => $this->accounts['1000']->id, 'debit' => 200, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 200],
        ],
    ])->json('data.id');

    $this->postJson("/api/v1/journal-entries/{$entryId}/post");

    $response = $this->postJson("/api/v1/journal-entries/{$entryId}/reverse");

    $response->assertCreated()
        ->assertJsonPath('data.status', 'posted')
        ->assertJsonPath('data.reference_number', 'JE-004-REV')
        ->assertJsonPath('data.total_debit', 200)
        ->assertJsonPath('data.total_credit', 200);

    $this->assertDatabaseHas('journal_entries', ['id' => $entryId, 'status' => 'reversed']);

    $reversalId = $response->json('data.id');
    $this->assertDatabaseHas('journal_entry_lines', [
        'journal_entry_id' => $reversalId,
        'account_id' => $this->accounts['1000']->id,
        'debit' => 0,
        'credit' => 200,
    ]);
});

it('rejects reversing an entry that is still a draft', function () {
    $entryId = $this->postJson('/api/v1/journal-entries', [
        'reference_number' => 'JE-005',
        'entry_date' => now()->toDateString(),
        'lines' => [
            ['account_id' => $this->accounts['1000']->id, 'debit' => 100, 'credit' => 0],
            ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 100],
        ],
    ])->json('data.id');

    $this->postJson("/api/v1/journal-entries/{$entryId}/reverse")
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('numbers hand-made entries in sequence when the reference is left empty, and keeps a typed one', function () {
    $lines = [
        ['account_id' => $this->accounts['1000']->id, 'debit' => 10, 'credit' => 0],
        ['account_id' => $this->accounts['4000']->id, 'debit' => 0, 'credit' => 10],
    ];
    $entry = fn (array $extra = []) => $this->postJson('/api/v1/journal-entries', ['entry_date' => now()->toDateString(), 'lines' => $lines] + $extra);

    $this->getJson('/api/v1/journal-entries/next-reference')->assertOk()->assertJsonPath('data.reference_number', 'JE-0001');
    $entry()->assertCreated()->assertJsonPath('data.reference_number', 'JE-0001');
    $entry(['reference_number' => null])->assertCreated()->assertJsonPath('data.reference_number', 'JE-0002');

    // A typed number is kept, and a higher JE-number moves the sequence on.
    $entry(['reference_number' => 'JE-093'])->assertCreated()->assertJsonPath('data.reference_number', 'JE-093');
    $entry(['reference_number' => 'misc-7'])->assertCreated();
    $this->getJson('/api/v1/journal-entries/next-reference')->assertJsonPath('data.reference_number', 'JE-0094');
    $entry()->assertCreated()->assertJsonPath('data.reference_number', 'JE-0094');

    // Another company starts its own sequence.
    [$other, $otherBranch] = createCompanyWithMainBranch();
    seedChartOfAccounts($other);
    Sanctum::actingAs(createUserWithRole('company_admin', $other, $otherBranch), ['*']);
    $this->getJson('/api/v1/journal-entries/next-reference')->assertJsonPath('data.reference_number', 'JE-0001');
});
