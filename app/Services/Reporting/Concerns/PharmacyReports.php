<?php

namespace App\Services\Reporting\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Pharmacy reports for the Reports Center: stock expiry, the controlled drugs
 * register, prescription sales, margin per medicine and dead stock.
 */
trait PharmacyReports
{
    /** Batches with stock and their expiry, as at today. */
    protected function expiry(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'document';
        $today = now()->startOfDay();

        $rows = DB::table('stock_batches')
            ->join('products', 'products.id', '=', 'stock_batches.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_batches.warehouse_id')
            ->where('stock_batches.company_id', $companyId)
            ->where('stock_batches.quantity_on_hand', '>', 0)
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('warehouses.branch_id', $b))
            ->get(['products.name AS product', 'products.generic_name', 'products.cost_price', 'warehouses.name AS warehouse', 'stock_batches.batch_number', 'stock_batches.expiry_date', 'stock_batches.quantity_on_hand', 'stock_batches.unit_cost'])
            ->map(function ($b) use ($today) {
                $days = $b->expiry_date ? (int) $today->diffInDays(\Illuminate\Support\Carbon::parse($b->expiry_date), false) : null;
                $status = $days === null ? 'No expiry' : ($days < 0 ? 'Expired' : ($days <= 30 ? 'Expires within 30 days' : ($days <= 90 ? 'Expires within 90 days' : 'In date')));

                return [
                    'product' => $b->product, 'generic' => $b->generic_name ?: '—', 'warehouse' => $b->warehouse, 'batch' => $b->batch_number,
                    'expiry' => $b->expiry_date ? substr((string) $b->expiry_date, 0, 10) : null, 'days_left' => $days, 'status' => $status,
                    'month' => $b->expiry_date ? substr((string) $b->expiry_date, 0, 7) : 'No expiry',
                    'on_hand' => (float) $b->quantity_on_hand,
                    'value' => round((float) $b->quantity_on_hand * (float) ($b->unit_cost ?? $b->cost_price), 2),
                ];
            })
            ->when($f['status'] ?? null, fn ($rows, $s) => $rows->filter(fn ($r) => match ($s) {
                'expired' => $r['status'] === 'Expired',
                'expiring' => in_array($r['status'], ['Expires within 30 days', 'Expires within 90 days'], true),
                'in_date' => in_array($r['status'], ['In date', 'No expiry'], true),
                default => true,
            }))
            ->sortBy(fn ($r) => $r['expiry'] ?? '9999-12-31')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('product', 'Medicine', 'text'), $this->col('generic', 'Generic name', 'text'), $this->col('warehouse', 'Warehouse', 'text'),
                    $this->col('batch', 'Batch', 'text'), $this->col('expiry', 'Expiry', 'date'), $this->col('days_left', 'Days left', 'number'),
                    $this->col('status', 'Status', 'text'), $this->col('on_hand', 'On hand', 'number'), $this->col('value', 'Value at cost', 'money'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['on_hand', 'value']),
            ];
        }

        $label = ['status' => 'Status', 'product' => 'Medicine', 'warehouse' => 'Warehouse', 'month' => 'Expiry month'][$groupBy] ?? 'Group';
        $out = $rows->groupBy($groupBy)->map(fn ($g, $k) => [
            'group' => $k, 'batches' => $g->count(), 'on_hand' => round($g->sum('on_hand'), 2), 'value' => round($g->sum('value'), 2),
        ])->sortKeys()->values();

        return [
            'columns' => [$this->col('group', $label, 'text'), $this->col('batches', 'Batches', 'number'), $this->col('on_hand', 'On hand', 'number'), $this->col('value', 'Value at cost', 'money')],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['batches', 'on_hand', 'value']),
        ];
    }

    /** Every sale of a controlled drug: who it went to, who prescribed it, who sold it. */
    protected function controlledDrugs(int $companyId, array $f): array
    {
        return $this->prescriptionLines($companyId, $f, true);
    }

    /** Sales of prescription-only and controlled medicines. */
    protected function prescriptions(int $companyId, array $f): array
    {
        return $this->prescriptionLines($companyId, $f, false);
    }

    protected function prescriptionLines(int $companyId, array $f, bool $controlledOnly): array
    {
        $groupBy = $f['group_by'] ?? 'document';
        $rows = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('users', 'users.id', '=', 'sales.served_by')
            ->where('sales.company_id', $companyId)
            ->whereIn('sales.status', ['completed', 'refunded'])
            ->whereBetween('sales.sale_date', [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('sales.branch_id', $b))
            ->when($controlledOnly, fn ($q) => $q->where('products.is_controlled', true), fn ($q) => $q->where(fn ($inner) => $inner->where('products.requires_prescription', true)->orWhere('products.is_controlled', true)))
            ->orderBy('sales.sale_date')->orderBy('sales.id')
            ->get(['sales.sale_date', 'sales.reference_number', 'sales.status', 'sales.patient_name', 'sales.patient_phone', 'sales.prescriber_name', 'sales.prescription_number', 'products.name AS product', 'products.strength', 'sale_items.quantity', 'sale_items.returned_quantity', 'sale_items.unit_name', 'sale_items.line_total', 'users.name AS staff'])
            ->map(fn ($s) => [
                'date' => substr((string) $s->sale_date, 0, 10), 'reference' => $s->reference_number,
                'product' => trim($s->product.' '.($s->strength ?? '')), 'quantity' => round((float) $s->quantity - (float) $s->returned_quantity, 2),
                'unit' => $s->unit_name ?: '—', 'patient' => $s->patient_name ?: '—', 'phone' => $s->patient_phone ?: '—',
                'prescriber' => $s->prescriber_name ?: '—', 'prescription' => $s->prescription_number ?: '—', 'staff' => $s->staff ?: '—',
                'amount' => (float) $s->line_total,
            ]);

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'Date', 'date'), $this->col('reference', 'Sale', 'text'), $this->col('product', 'Medicine', 'text'),
                    $this->col('quantity', 'Qty (net of returns)', 'number'), $this->col('unit', 'Unit', 'text'), $this->col('patient', 'Patient', 'text'),
                    $this->col('phone', 'Phone', 'text'), $this->col('prescriber', 'Prescriber', 'text'), $this->col('prescription', 'Prescription no.', 'text'),
                    $this->col('staff', 'Sold by', 'text'), $this->col('amount', 'Amount', 'money'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['quantity', 'amount']),
            ];
        }

        $label = ['product' => 'Medicine', 'prescriber' => 'Prescriber', 'patient' => 'Patient', 'staff' => 'Sold by'][$groupBy] ?? 'Group';
        $out = $rows->groupBy($groupBy)->map(fn ($g, $k) => [
            'group' => $k, 'lines' => $g->count(), 'quantity' => round($g->sum('quantity'), 2), 'amount' => round($g->sum('amount'), 2),
        ])->sortByDesc('amount')->values();

        return [
            'columns' => [$this->col('group', $label, 'text'), $this->col('lines', 'Sales lines', 'number'), $this->col('quantity', 'Quantity', 'number'), $this->col('amount', 'Amount', 'money')],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['lines', 'quantity', 'amount']),
        ];
    }

    /** Sales, cost and margin per medicine (POS sales, net of returns). */
    protected function margins(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'product';
        $rows = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('sales.company_id', $companyId)
            ->whereIn('sales.status', ['completed', 'refunded'])
            ->whereBetween('sales.sale_date', [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('sales.branch_id', $b))
            ->get(['products.name AS product', 'categories.name AS category', 'products.cost_price', 'sale_items.quantity', 'sale_items.returned_quantity', 'sale_items.unit_factor', 'sale_items.line_total'])
            ->map(function ($s) {
                $kept = (float) $s->quantity > 0 ? ((float) $s->quantity - (float) $s->returned_quantity) / (float) $s->quantity : 0;
                $base = ((float) $s->quantity - (float) $s->returned_quantity) * (float) ($s->unit_factor ?: 1);
                $sales = round((float) $s->line_total * $kept, 2);
                $cost = round($base * (float) $s->cost_price, 2);

                return ['product' => $s->product, 'category' => $s->category ?: 'Uncategorised', 'quantity' => round($base, 2), 'sales' => $sales, 'cost' => $cost, 'margin' => round($sales - $cost, 2)];
            });

        $label = ['product' => 'Medicine', 'category' => 'Category'][$groupBy] ?? 'Medicine';
        $key = $groupBy === 'category' ? 'category' : 'product';
        $out = $rows->groupBy($key)->map(function ($g, $k) {
            $sales = round($g->sum('sales'), 2);
            $margin = round($g->sum('margin'), 2);

            return ['group' => $k, 'quantity' => round($g->sum('quantity'), 2), 'sales' => $sales, 'cost' => round($g->sum('cost'), 2), 'margin' => $margin, 'margin_pct' => $sales != 0 ? round($margin / $sales * 100, 1) : 0.0];
        })->sortByDesc('margin')->values();

        $totals = $this->sumColumns($out, ['quantity', 'sales', 'cost', 'margin']);
        $totals['margin_pct'] = ($totals['sales'] ?? 0) != 0 ? round($totals['margin'] / $totals['sales'] * 100, 1) : 0.0;

        return [
            'columns' => [
                $this->col('group', $label, 'text'), $this->col('quantity', 'Qty sold (base units)', 'number'), $this->col('sales', 'Sales (before tax)', 'money'),
                $this->col('cost', 'Cost', 'money'), $this->col('margin', 'Margin', 'money'), $this->col('margin_pct', 'Margin %', 'percent'),
            ],
            'rows' => $out->all(),
            'totals' => $totals,
            'note' => 'Cost uses each product\'s current cost price.',
        ];
    }

    /** Products in stock that did not sell between From and To. */
    protected function deadStock(int $companyId, array $f): array
    {
        $soldIds = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.company_id', $companyId)
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sale_date', [$f['from'], $f['to']])
            ->distinct()->pluck('sale_items.product_id');

        $lastSold = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.company_id', $companyId)
            ->where('sales.status', 'completed')
            ->groupBy('sale_items.product_id')
            ->pluck(DB::raw('MAX(sales.sale_date)'), 'sale_items.product_id');

        $rows = DB::table('stock_levels')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
            ->where('products.company_id', $companyId)
            ->whereNull('products.deleted_at')
            ->where('stock_levels.quantity_on_hand', '>', 0)
            ->whereNotIn('products.id', $soldIds)
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('warehouses.branch_id', $b))
            ->get(['products.id', 'products.name AS product', 'products.cost_price', 'warehouses.name AS warehouse', 'stock_levels.quantity_on_hand'])
            ->map(fn ($s) => [
                'product' => $s->product, 'warehouse' => $s->warehouse, 'on_hand' => (float) $s->quantity_on_hand,
                'value' => round((float) $s->quantity_on_hand * (float) $s->cost_price, 2),
                'last_sold' => isset($lastSold[$s->id]) ? substr((string) $lastSold[$s->id], 0, 10) : null,
            ])
            ->sortByDesc('value')->values();

        return [
            'columns' => [
                $this->col('product', 'Product', 'text'), $this->col('warehouse', 'Warehouse', 'text'), $this->col('on_hand', 'On hand', 'number'),
                $this->col('value', 'Value at cost', 'money'), $this->col('last_sold', 'Last sold', 'date'),
            ],
            'rows' => $rows->all(),
            'totals' => $this->sumColumns($rows, ['on_hand', 'value']),
            'note' => 'Products with stock that had no completed sale in the period.',
        ];
    }
}
