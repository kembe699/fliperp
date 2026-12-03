<?php

namespace App\Services\Audit;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Turns the raw ids an audit entry stores (payment_type_id 6, customer_id 12,
 * received_by 8) into what they name ("Cash", "Acme Ltd", "Levi Mark"), so the
 * audit report reads in words. Lookups are batched per table and limited to
 * the company's own rows (or shared rows with no company); an id that can't be
 * found is left as it was.
 */
class AuditValueResolver
{
    /** Columns whose table isn't simply the plural of the name without `_id`. */
    protected const TABLES = [
        'account_id' => 'chart_of_accounts',
        'cogs_account_id' => 'chart_of_accounts',
        'expense_account_id' => 'chart_of_accounts',
        'inventory_account_id' => 'chart_of_accounts',
        'payment_account_id' => 'chart_of_accounts',
        'revenue_account_id' => 'chart_of_accounts',
        'assigned_to_employee_id' => 'employees',
        'responsible_employee_id' => 'employees',
        'converted_customer_id' => 'customers',
        'selected_supplier_id' => 'suppliers',
        'from_warehouse_id' => 'warehouses',
        'to_warehouse_id' => 'warehouses',
        'grn_id' => 'goods_received_notes',
        'dea_id' => 'grant_deas',
        'project_id' => 'me_projects',
        'payment_journal_entry_id' => 'journal_entries',
        'unit_of_measure_id' => 'units_of_measure',
        'table_id' => 'restaurant_tables',
        'lead_id' => 'crm_leads',
        'deal_id' => 'crm_deals',
        'pipeline_stage_id' => 'crm_pipeline_stages',
        'from_stage_id' => 'crm_pipeline_stages',
        'to_stage_id' => 'crm_pipeline_stages',
        'crm_service_id' => 'crm_services',
        'campaign_id' => 'crm_email_campaigns',
        'raised_by_user_id' => 'users',
        'host_user_id' => 'users',
        'author_id' => 'users',
        'organizer_id' => 'users',
        'sender_id' => 'users',
        'assigned_to' => 'users',
    ];

    /** Columns without `_id` that hold a user. */
    protected const USER_COLUMNS = [
        'adjusted_by', 'approved_by', 'closed_by', 'created_by', 'decided_by', 'dispatched_by', 'generated_by',
        'initiated_by', 'logged_by', 'moved_by', 'paid_by', 'performed_by', 'posted_by', 'processed_by',
        'received_by', 'recorded_by', 'requested_by', 'resolved_by', 'sent_by', 'served_by', 'uploaded_by',
        'updated_by', 'cancelled_by', 'rejected_by', 'voided_by', 'reversed_by', 'submitted_by',
    ];

    /** @var array<string, array<int, string>> */
    protected array $columns = [];

    public function tableFor(string $field): ?string
    {
        if (in_array($field, self::USER_COLUMNS, true)) {
            return 'users';
        }
        $table = self::TABLES[$field] ?? (str_ends_with($field, '_id') ? Str::plural(Str::beforeLast($field, '_id')) : null);
        if ($table === null || in_array($field, ['company_id', 'parent_id'], true)) {
            return null;
        }

        return Schema::hasTable($table) ? $table : null;
    }

    /**
     * Replace the id values in each row's `changes` with their names.
     *
     * @param  array<int, array{changes: array<int, array{field:string, from:mixed, to:mixed}>}>  $rows
     */
    public function resolve(int $companyId, array $rows): array
    {
        $wanted = [];
        foreach ($rows as $row) {
            foreach ($row['changes'] as $change) {
                if ($table = $this->tableFor($change['field'])) {
                    foreach ([$change['from'], $change['to']] as $value) {
                        if (is_numeric($value)) {
                            $wanted[$table][(int) $value] = true;
                        }
                    }
                }
            }
        }

        $labels = [];
        foreach ($wanted as $table => $ids) {
            $labels[$table] = $this->labels($table, $companyId, array_keys($ids));
        }

        foreach ($rows as &$row) {
            foreach ($row['changes'] as &$change) {
                $table = $this->tableFor($change['field']);
                foreach (['from', 'to'] as $side) {
                    $value = $change[$side];
                    if ($table && is_numeric($value) && isset($labels[$table][(int) $value])) {
                        $change[$side] = $labels[$table][(int) $value];
                    }
                }
            }
            unset($change);
        }
        unset($row);

        return $rows;
    }

    /** @return array<int, string> id => label */
    protected function labels(string $table, int $companyId, array $ids): array
    {
        $columns = $this->columns[$table] ??= Schema::getColumnListing($table);
        $has = fn (string $column) => in_array($column, $columns, true);

        $label = match (true) {
            $has('reference_number') => ['reference_number'],
            $has('code') && $has('name') => ['code', 'name'],
            $has('name') => ['name'],
            $has('first_name') && $has('last_name') => ['first_name', 'last_name'],
            $has('title') => ['title'],
            $has('registration_number') => ['registration_number'],
            default => null,
        };
        if ($label === null) {
            return [];
        }

        return DB::table($table)
            ->whereIn('id', $ids)
            ->when($has('company_id'), fn ($query) => $query->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id')))
            ->get(array_merge(['id'], $label))
            ->mapWithKeys(fn ($record) => [
                (int) $record->id => trim(implode(' ', array_map(fn ($column) => (string) $record->{$column}, $label))) ?: '#'.$record->id,
            ])
            ->all();
    }
}
