<?php

namespace App\Http\Requests\CashDrawer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordCashDrawerMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['in', 'out'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000000'],
            'reason' => ['required', 'string', 'max:100'],
            // The currency the amount was counted in; the base currency when empty.
            'currency_code' => ['nullable', 'string', 'size:3'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'account_id' => [
                'nullable',
                Rule::exists('chart_of_accounts', 'id')
                    ->where('company_id', $this->user()->company_id)
                    ->where('is_active', true)
                    ->where('is_postable', true),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Say what the money was for, e.g. Breakfast or Transport.',
            'amount.min' => 'Enter an amount above zero.',
        ];
    }
}
