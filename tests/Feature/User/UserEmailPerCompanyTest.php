<?php

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

// Each company is its own tenant: the same email may hold an account in two
// companies, but never twice in one.
beforeEach(function () {
    Mail::fake();
    [$this->companyA, $this->branchA] = createCompanyWithMainBranch(['client_code' => 'COA']);
    [$this->companyB, $this->branchB] = createCompanyWithMainBranch(['client_code' => 'COB']);
    $this->adminA = createUserWithRole('company_admin', $this->companyA, $this->branchA);
    $this->adminB = createUserWithRole('company_admin', $this->companyB, $this->branchB);
});

it('allows the same email in a different company', function () {
    Sanctum::actingAs($this->adminA, ['*']);
    $this->postJson('/api/v1/users', ['name' => 'Levi A', 'email' => 'levi@nilehc.test', 'password' => 'Welcome123', 'roles' => ['company_admin']])
        ->assertCreated();

    Sanctum::actingAs($this->adminB, ['*']);
    $this->postJson('/api/v1/users', ['name' => 'Levi B', 'email' => 'levi@nilehc.test', 'password' => 'Other1234', 'roles' => ['cashier']])
        ->assertCreated();

    expect(User::withoutGlobalScopes()->where('email', 'levi@nilehc.test')->count())->toBe(2);
});

it('refuses the same email twice in one company, ignoring case and spaces', function () {
    Sanctum::actingAs($this->adminA, ['*']);
    $this->postJson('/api/v1/users', ['name' => 'Levi', 'email' => 'levi@nilehc.test', 'password' => 'Welcome123'])->assertCreated();

    $this->postJson('/api/v1/users', ['name' => 'Levi 2', 'email' => 'Levi@NileHC.test', 'password' => 'Welcome123'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');
});

it('lets each account sign in to its own company with its own password', function () {
    Sanctum::actingAs($this->adminA, ['*']);
    $this->postJson('/api/v1/users', ['name' => 'Levi A', 'email' => 'levi@nilehc.test', 'password' => 'Welcome123'])->assertCreated();
    Sanctum::actingAs($this->adminB, ['*']);
    $this->postJson('/api/v1/users', ['name' => 'Levi B', 'email' => 'levi@nilehc.test', 'password' => 'Other1234'])->assertCreated();
    app('auth')->forgetGuards();

    $this->postJson('/api/v1/auth/login', ['client_code' => 'COB', 'email' => 'levi@nilehc.test', 'password' => 'Other1234'])
        ->assertOk()->assertJsonPath('data.user.name', 'Levi B');
    $this->postJson('/api/v1/auth/login', ['client_code' => 'COA', 'email' => 'levi@nilehc.test', 'password' => 'Other1234'])
        ->assertStatus(422);
});

it('refuses changing a user to an email another user in the same company has', function () {
    Sanctum::actingAs($this->adminA, ['*']);
    $other = createUserWithRole('cashier', $this->companyA, $this->branchA);
    $other->update(['email' => 'taken@nilehc.test']);
    $target = createUserWithRole('cashier', $this->companyA, $this->branchA);

    $this->putJson("/api/v1/users/{$target->id}", ['email' => 'taken@nilehc.test'])
        ->assertStatus(422)->assertJsonValidationErrors('email');

    // But an email used only in another company is fine.
    createUserWithRole('cashier', $this->companyB, $this->branchB)->update(['email' => 'elsewhere@nilehc.test']);
    $this->putJson("/api/v1/users/{$target->id}", ['email' => 'elsewhere@nilehc.test'])->assertOk();
});
