<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A user's email must be unique within their company only. Each company is a
 * separate tenant, and sign-in asks for the client code, so the same person
 * can hold an account (same email) in several companies.
 *
 * Case-insensitive and whitespace-tolerant, matching AuthService::login() and
 * the users_company_email_unique index on (company_id, LOWER(email)).
 * A null company id means platform accounts, which are unique among themselves.
 */
class UniqueUserEmailInCompany implements ValidationRule
{
    public function __construct(
        private readonly ?int $companyId,
        private readonly ?int $ignoreUserId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $query = DB::table('users')
            ->whereRaw('LOWER(email) = ?', [Str::lower(trim((string) $value))]);

        $this->companyId === null
            ? $query->whereNull('company_id')
            : $query->where('company_id', $this->companyId);

        if ($this->ignoreUserId !== null) {
            $query->where('id', '!=', $this->ignoreUserId);
        }

        if ($query->exists()) {
            $fail('A user with this email already exists in this company.');
        }
    }
}
