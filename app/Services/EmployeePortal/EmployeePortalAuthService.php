<?php

namespace App\Services\EmployeePortal;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployeePortalAuthService
{
    public function login(string $email, string $password, ?string $clientCode = null): array
    {
        // Login runs unauthenticated, so User's CompanyScope is skipped
        // automatically (it only applies once Auth::check() is true) —
        // this search is intentionally unscoped, mirroring AuthService::login().
        // Case-insensitive and trimmed, for the same reason as AuthService::login():
        // PostgreSQL compares exactly, and a phone keyboard autocapitalises the
        // first letter of an email, which then matches nothing and reports back as
        // a wrong password.
        //
        // Emails are unique per company, not platform-wide, so one email can
        // belong to several companies. The account is the one whose password
        // matches (narrowed by client code when given); if that still leaves
        // more than one, the client code is required to choose.
        $candidates = User::whereRaw('LOWER(email) = ?', [Str::lower(trim($email))])
            ->when($clientCode !== null && trim($clientCode) !== '', fn ($q) => $q->whereHas(
                'company', fn ($c) => $c->whereRaw('LOWER(client_code) = ?', [Str::lower(trim($clientCode))])
            ))
            ->get()
            ->filter(fn (User $u) => Hash::check($password, $u->password))
            ->values();

        if ($candidates->count() > 1) {
            throw ValidationException::withMessages([
                'client_code' => ['This email is used in more than one company. Enter your company\'s client code.'],
            ]);
        }

        $user = $candidates->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['This account has been deactivated.'],
            ]);
        }

        if (! $user->hasRole('employee')) {
            throw ValidationException::withMessages([
                'email' => ['This account does not have employee portal access.'],
            ]);
        }

        $employee = $user->employee;

        if (! $employee) {
            throw ValidationException::withMessages([
                'email' => ['No employee record is linked to this account.'],
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken('employee-portal')->plainTextToken;

        return ['token' => $token, 'user' => $user, 'employee' => $employee->load(['branch', 'department', 'position'])];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
