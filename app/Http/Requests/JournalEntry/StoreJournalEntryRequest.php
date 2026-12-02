<?php

namespace App\Http\Requests\JournalEntry;

use App\Services\Grants\DimensionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch_id' => [
                'nullable',
                Rule::exists('branches', 'id')->where('company_id', $this->user()->company_id),
            ],
            // Optional: left empty, the next JE-0001 style number is assigned.
            'reference_number' => [
                'nullable', 'string', 'max:255',
                Rule::unique('journal_entries', 'reference_number')->where('company_id', $this->user()->company_id),
            ],
            'entry_date' => ['required', 'date'],
            'description' => ['nullable', 'string'],
            'source_module' => ['nullable', 'string', 'max:100'],
            'source_id' => ['nullable', 'integer'],
            'currency_code' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => [
                'required',
                Rule::exists('chart_of_accounts', 'id')->where('company_id', $this->user()->company_id),
            ],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            ...DimensionService::lineRules('lines.*'),
            'lines.*.department_id' => ['nullable', Rule::exists('departments', 'id')->where('company_id', $this->user()->company_id)],
        ];
    }
}
