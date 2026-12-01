<?php

namespace App\Http\Requests\ChartOfAccount;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateChartOfAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency_code'))) {
            $code = strtoupper(trim($this->input('currency_code')));
            $this->merge(['currency_code' => $code === '' ? null : $code]);
        }
    }

    public function rules(): array
    {
        $account = $this->route('chart_of_account');

        return [
            'code' => [
                'sometimes', 'required', 'string', 'max:50',
                Rule::unique('chart_of_accounts', 'code')->where('company_id', $this->user()->company_id)->ignore($account),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'expense'])],
            'parent_id' => [
                'nullable',
                Rule::exists('chart_of_accounts', 'id')->where('company_id', $this->user()->company_id),
            ],
            // An account held in one currency only (a foreign-currency bank account).
            'currency_code' => ['sometimes', 'nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'is_active' => ['nullable', 'boolean'],
            'is_postable' => ['nullable', 'boolean'],
            // Posted to the ledger against 3900 Opening Balance Equity (ChartOfAccountService).
            'opening_balance' => ['sometimes', 'nullable', 'numeric', 'between:-999999999999,999999999999'],
            'opening_balance_date' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
