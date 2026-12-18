<?php

namespace App\Http\Requests\User;

use App\Models\Role;
use App\Rules\UniqueUserEmailInCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->route('user');
        $companyId = $user->company_id ?? $this->user()->company_id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', new UniqueUserEmailInCompany($user->company_id, $user->id)],
            'password' => ['nullable', Password::min(8)->mixedCase()->numbers()],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_active' => ['nullable', 'boolean'],
            'branch_id' => $companyId
                ? ['nullable', Rule::exists('branches', 'id')->where('company_id', $companyId)]
                : ['prohibited'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where(
                fn ($query) => $companyId
                    ? $query->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
                        // platform_admin and the like: only the platform company hands them out
                        ->when(Role::platformOnlyHiddenFor($companyId), fn ($q) => $q->whereNotIn('name', Role::PLATFORM_ONLY))
                    : $query, // platform super_admin (no company_id) may assign any role
            )],
        ];
    }
}
