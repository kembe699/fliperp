<?php

namespace App\Services\Reporting\Concerns;

use App\Models\BudgetPeriod;
use App\Models\Grant;
use App\Services\Budgeting\BudgetVsActualService;
use App\Services\Grants\GrantReportService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Reports Center's operational reports — payment requests, tax, fixed
 * assets, purchase orders, quotations, stock adjustments and transfers, cash
 * drawers, HR (employees, leave, attendance, contracts), dispatches, budget vs
 * actual and grants — in the same columns/rows/totals shape as the rest, so
 * one table, the same filters and the same CSV/Excel/PDF exports serve them.
 *
 * Used by ReportsCenterService (col, grouped, sumColumns, rate come from it).
 */
trait OperationalReports
{
    // ── Payment requests ────────────────────────────────────────────────────

    /** Every payment request raised in the period, where it stands and how long approval took. */
    protected function paymentRequests(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'document';
        $requests = DB::table('payment_requests')
            ->leftJoin('users AS requester', 'requester.id', '=', 'payment_requests.requested_by')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'payment_requests.supplier_id')
            ->leftJoin('grants', 'grants.id', '=', 'payment_requests.grant_id')
            ->where('payment_requests.company_id', $companyId)
            ->whereBetween('payment_requests.request_date', [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('payment_requests.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('payment_requests.status', $s))
            ->get([
                'payment_requests.id', 'payment_requests.request_date', 'payment_requests.reference_number', 'payment_requests.payee_name',
                'payment_requests.description', 'payment_requests.status', 'payment_requests.amount', 'payment_requests.currency_code',
                'payment_requests.base_amount', 'payment_requests.submitted_at', 'payment_requests.approved_at', 'payment_requests.payment_date',
                'payment_requests.approval_round', 'requester.name AS requester', 'suppliers.name AS supplier', 'grants.code AS grant_code',
            ]);

        // The step each request in approval is waiting on.
        $waiting = DB::table('payment_request_approvals')
            ->whereIn('payment_request_id', $requests->pluck('id'))->where('status', 'pending')
            ->orderBy('sequence')->get(['payment_request_id', 'round', 'label'])
            ->groupBy('payment_request_id');

        $rows = $requests->map(function ($r) use ($waiting) {
            $step = collect($waiting->get($r->id, []))->firstWhere('round', $r->approval_round);
            $days = $r->submitted_at && $r->approved_at
                ? round((strtotime((string) $r->approved_at) - strtotime((string) $r->submitted_at)) / 86400, 1) : null;

            return [
                'date' => substr((string) $r->request_date, 0, 10),
                'reference' => $r->reference_number,
                'payee' => $r->supplier ?: ($r->payee_name ?: '—'),
                'description' => $r->description ?: '',
                'requester' => $r->requester ?: '—',
                'grant' => $r->grant_code ?: 'No SOF',
                'status' => str_replace('_', ' ', $r->status),
                'waiting_on' => $step ? $step->label : '',
                'original' => $r->currency_code.' '.number_format((float) $r->amount, 2),
                'amount' => round((float) $r->base_amount, 2),
                'approval_days' => $days,
                'paid_on' => $r->payment_date ? substr((string) $r->payment_date, 0, 10) : null,
            ];
        })->sortByDesc('date')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'Date', 'date'), $this->col('reference', 'Reference', 'text'), $this->col('payee', 'Payee', 'text'),
                    $this->col('description', 'Description', 'text'), $this->col('requester', 'Raised by', 'text'), $this->col('grant', 'SOF', 'text'),
                    $this->col('status', 'Status', 'text'), $this->col('waiting_on', 'Waiting on', 'text'), $this->col('original', 'Requested', 'text'),
                    $this->col('amount', 'Amount (base)', 'money'), $this->col('approval_days', 'Days to approve', 'number'), $this->col('paid_on', 'Paid on', 'date'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['amount']),
            ];
        }

        return $this->grouped($rows, $groupBy, [
            'status' => 'Status', 'payee' => 'Payee', 'requester' => 'Raised by', 'grant' => 'SOF',
        ], 'amount', 'Amount (base)', 'Requests');
    }

    // ── Tax / VAT ───────────────────────────────────────────────────────────

    /**
     * Tax charged on sales and invoices (output tax) against tax paid on
     * supplier bills (input tax), for documents that carry tax. Net payable =
     * output − input. Base currency.
     */
    protected function tax(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'month';
        $rows = collect();

        $this->salesQuery($companyId, $f)->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')->where('sales.tax_amount', '>', 0)
            ->get(['sales.sale_date', 'sales.reference_number', 'sales.subtotal', 'sales.discount_amount', 'sales.tax_amount', 'customers.name AS party'])
            ->each(fn ($s) => $rows->push([
                'date' => substr((string) $s->sale_date, 0, 10), 'reference' => $s->reference_number, 'type' => 'Output tax — POS sale',
                'party' => $s->party ?: 'Walk-in', 'taxable_sales' => round($s->subtotal - $s->discount_amount, 2), 'output_tax' => round((float) $s->tax_amount, 2),
                'taxable_purchases' => 0.0, 'input_tax' => 0.0,
            ]));

        $this->invoicesQuery($companyId, $f)->leftJoin('customers', 'customers.id', '=', 'invoices.customer_id')->where('invoices.tax_amount', '>', 0)
            ->get(['invoices.invoice_date', 'invoices.reference_number', 'invoices.subtotal', 'invoices.discount_amount', 'invoices.tax_amount', 'invoices.exchange_rate', 'customers.name AS party'])
            ->each(function ($i) use ($rows) {
                $r = (float) $i->exchange_rate ?: 1.0;
                $rows->push([
                    'date' => substr((string) $i->invoice_date, 0, 10), 'reference' => $i->reference_number, 'type' => 'Output tax — invoice',
                    'party' => $i->party ?: '—', 'taxable_sales' => round(($i->subtotal - $i->discount_amount) / $r, 2), 'output_tax' => round($i->tax_amount / $r, 2),
                    'taxable_purchases' => 0.0, 'input_tax' => 0.0,
                ]);
            });

        $this->billsQuery($companyId, $f)->leftJoin('suppliers', 'suppliers.id', '=', 'supplier_bills.supplier_id')->where('supplier_bills.tax_amount', '>', 0)
            ->get(['supplier_bills.bill_date', 'supplier_bills.reference_number', 'supplier_bills.subtotal', 'supplier_bills.tax_amount', 'supplier_bills.exchange_rate', 'suppliers.name AS party'])
            ->each(function ($b) use ($rows) {
                $r = (float) $b->exchange_rate ?: 1.0;
                $rows->push([
                    'date' => substr((string) $b->bill_date, 0, 10), 'reference' => $b->reference_number, 'type' => 'Input tax — supplier bill',
                    'party' => $b->party ?: '—', 'taxable_sales' => 0.0, 'output_tax' => 0.0,
                    'taxable_purchases' => round($b->subtotal / $r, 2), 'input_tax' => round($b->tax_amount / $r, 2),
                ]);
            });

        $rows = $rows->map(fn ($r) => $r + ['net' => round($r['output_tax'] - $r['input_tax'], 2)]);
        $money = ['taxable_sales', 'output_tax', 'taxable_purchases', 'input_tax', 'net'];
        $moneyCols = [
            $this->col('taxable_sales', 'Taxable sales', 'money'), $this->col('output_tax', 'Output tax', 'money'),
            $this->col('taxable_purchases', 'Taxable purchases', 'money'), $this->col('input_tax', 'Input tax', 'money'),
            $this->col('net', 'Net tax payable', 'money'),
        ];
        $kpis = [
            ['key' => 'output_tax', 'label' => 'Output tax (charged)', 'value' => round($rows->sum('output_tax'), 2), 'type' => 'money'],
            ['key' => 'input_tax', 'label' => 'Input tax (paid)', 'value' => round($rows->sum('input_tax'), 2), 'type' => 'money'],
            ['key' => 'net', 'label' => 'Net tax payable', 'value' => round($rows->sum('net'), 2), 'type' => 'money'],
        ];

        if ($groupBy === 'document') {
            $rows = $rows->sortByDesc('date')->values();

            return [
                'kpis' => $kpis,
                'columns' => array_merge([$this->col('date', 'Date', 'date'), $this->col('reference', 'Reference', 'text'), $this->col('type', 'Type', 'text'), $this->col('party', 'Customer / supplier', 'text')], $moneyCols),
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, $money),
            ];
        }

        $label = ['month' => 'Month', 'day' => 'Day', 'type' => 'Type', 'party' => 'Customer / supplier'][$groupBy] ?? 'Group';
        $keyOf = fn ($r) => match ($groupBy) {
            'month' => substr($r['date'], 0, 7),
            'day' => $r['date'],
            default => $r[$groupBy] ?? '—',
        };
        $out = $rows->groupBy($keyOf)->map(function ($g, $k) use ($money) {
            $row = ['group' => $k, 'documents' => $g->count()];
            foreach ($money as $key) {
                $row[$key] = round($g->sum($key), 2);
            }

            return $row;
        });
        $out = (in_array($groupBy, ['month', 'day'], true) ? $out->sortKeysDesc() : $out->sortByDesc('output_tax'))->values();

        return [
            'kpis' => $kpis,
            'columns' => array_merge([$this->col('group', $label, 'text'), $this->col('documents', 'Documents', 'number')], $moneyCols),
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, array_merge(['documents'], $money)),
        ];
    }

    // ── Fixed assets ────────────────────────────────────────────────────────

    /** The asset register as at the To date: cost, depreciation to date and in the period, book value. */
    protected function assets(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'document';
        $assets = DB::table('assets')
            ->leftJoin('asset_categories', 'asset_categories.id', '=', 'assets.asset_category_id')
            ->leftJoin('branches', 'branches.id', '=', 'assets.branch_id')
            ->leftJoin('employees', 'employees.id', '=', 'assets.assigned_to_employee_id')
            ->where('assets.company_id', $companyId)->whereNull('assets.deleted_at')
            ->where(fn ($q) => $q->whereNull('assets.purchase_date')->orWhere('assets.purchase_date', '<=', $f['to']))
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('assets.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('assets.status', $s))
            ->get(['assets.id', 'assets.asset_code', 'assets.name', 'assets.purchase_date', 'assets.purchase_cost', 'assets.status', 'asset_categories.name AS category', 'branches.name AS branch', 'employees.first_name', 'employees.last_name']);

        $schedules = DB::table('asset_depreciation_schedules')->whereIn('asset_id', $assets->pluck('id'))
            ->where('period_date', '<=', $f['to'])->orderBy('period_date')
            ->get(['asset_id', 'period_date', 'depreciation_amount', 'accumulated_depreciation'])->groupBy('asset_id');

        $rows = $assets->map(function ($a) use ($schedules, $f) {
            $own = collect($schedules->get($a->id, []));
            $accumulated = (float) ($own->last()->accumulated_depreciation ?? 0);
            $cost = (float) $a->purchase_cost;

            return [
                'code' => $a->asset_code ?: '—', 'name' => $a->name, 'category' => $a->category ?: 'Uncategorised', 'branch' => $a->branch ?: '—',
                'status' => str_replace('_', ' ', $a->status), 'assigned' => trim(($a->first_name ?? '').' '.($a->last_name ?? '')) ?: '—',
                'purchased' => $a->purchase_date ? substr((string) $a->purchase_date, 0, 10) : null,
                'cost' => round($cost, 2),
                'period_depreciation' => round($own->filter(fn ($s) => substr((string) $s->period_date, 0, 10) >= $f['from'])->sum('depreciation_amount'), 2),
                'accumulated' => round($accumulated, 2),
                'book_value' => round($cost - $accumulated, 2),
            ];
        })->sortBy('code')->values();
        $money = ['cost', 'period_depreciation', 'accumulated', 'book_value'];
        $moneyCols = [
            $this->col('cost', 'Cost', 'money'), $this->col('period_depreciation', 'Depreciation in period', 'money'),
            $this->col('accumulated', 'Accumulated depreciation', 'money'), $this->col('book_value', 'Net book value', 'money'),
        ];

        if ($groupBy === 'document') {
            return [
                'columns' => array_merge([
                    $this->col('code', 'Code', 'text'), $this->col('name', 'Asset', 'text'), $this->col('category', 'Category', 'text'),
                    $this->col('branch', 'Branch', 'text'), $this->col('status', 'Status', 'text'), $this->col('assigned', 'Assigned to', 'text'),
                    $this->col('purchased', 'Purchased', 'date'),
                ], $moneyCols),
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, $money),
            ];
        }

        return $this->summed($rows, $groupBy, ['category' => 'Category', 'branch' => 'Branch', 'status' => 'Status'], 'Assets', $money, $moneyCols, 'cost');
    }

    // ── Purchase orders ─────────────────────────────────────────────────────

    /** Orders raised in the period: ordered, received, still to receive, and billed. */
    protected function purchaseOrders(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'supplier';
        $orders = DB::table('purchase_orders')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->where('purchase_orders.company_id', $companyId)
            ->whereBetween('purchase_orders.order_date', [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('purchase_orders.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('purchase_orders.status', $s))
            ->get(['purchase_orders.id', 'purchase_orders.order_date', 'purchase_orders.expected_delivery_date', 'purchase_orders.reference_number', 'purchase_orders.status', 'suppliers.name AS supplier']);

        $items = DB::table('purchase_order_items')->whereIn('purchase_order_id', $orders->pluck('id'))
            ->selectRaw('purchase_order_id, SUM(quantity_ordered * unit_cost) AS ordered, SUM(quantity_received * unit_cost) AS received')
            ->groupBy('purchase_order_id')->get()->keyBy('purchase_order_id');
        $billed = DB::table('supplier_bills')->whereIn('purchase_order_id', $orders->pluck('id'))
            ->selectRaw('purchase_order_id, SUM(total_amount / '.$this->rate('supplier_bills').') AS billed')
            ->groupBy('purchase_order_id')->pluck('billed', 'purchase_order_id');

        $rows = $orders->map(function ($o) use ($items, $billed) {
            $ordered = (float) ($items[$o->id]->ordered ?? 0);
            $received = (float) ($items[$o->id]->received ?? 0);

            return [
                'date' => substr((string) $o->order_date, 0, 10),
                'expected' => $o->expected_delivery_date ? substr((string) $o->expected_delivery_date, 0, 10) : null,
                'reference' => $o->reference_number, 'supplier' => $o->supplier ?: '—', 'status' => str_replace('_', ' ', $o->status),
                'ordered' => round($ordered, 2), 'received' => round($received, 2),
                'to_receive' => $o->status === 'cancelled' ? 0.0 : round(max($ordered - $received, 0), 2),
                'billed' => round((float) ($billed[$o->id] ?? 0), 2),
            ];
        })->sortByDesc('date')->values();
        $money = ['ordered', 'received', 'to_receive', 'billed'];
        $moneyCols = [
            $this->col('ordered', 'Ordered', 'money'), $this->col('received', 'Received', 'money'),
            $this->col('to_receive', 'Still to receive', 'money'), $this->col('billed', 'Billed', 'money'),
        ];

        if ($groupBy === 'document') {
            return [
                'columns' => array_merge([
                    $this->col('date', 'Order date', 'date'), $this->col('expected', 'Expected', 'date'), $this->col('reference', 'Reference', 'text'),
                    $this->col('supplier', 'Supplier', 'text'), $this->col('status', 'Status', 'text'),
                ], $moneyCols),
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, $money),
            ];
        }

        return $this->summed($rows, $groupBy, ['supplier' => 'Supplier', 'status' => 'Status'], 'Orders', $money, $moneyCols, 'ordered');
    }

    // ── Quotations ──────────────────────────────────────────────────────────

    /** Quotations issued in the period and how many became invoices. */
    protected function quotations(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'customer';
        $quotes = DB::table('quotations')
            ->leftJoin('customers', 'customers.id', '=', 'quotations.customer_id')
            ->leftJoin('users', 'users.id', '=', 'quotations.created_by')
            ->where('quotations.company_id', $companyId)
            ->whereBetween('quotations.quotation_date', [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('quotations.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('quotations.status', $s))
            ->get(['quotations.id', 'quotations.quotation_date', 'quotations.valid_until', 'quotations.reference_number', 'quotations.status', 'quotations.total_amount', 'customers.name AS customer', 'users.name AS staff']);

        $invoiced = DB::table('invoices')->whereIn('quotation_id', $quotes->pluck('id'))->where('status', '!=', 'cancelled')
            ->selectRaw('quotation_id, SUM(total_amount / '.$this->rate('invoices').') AS total, MIN(reference_number) AS ref')
            ->groupBy('quotation_id')->get()->keyBy('quotation_id');

        $rows = $quotes->map(function ($q) use ($invoiced) {
            $inv = $invoiced->get($q->id);
            $converted = $inv !== null || $q->status === 'converted';

            return [
                'date' => substr((string) $q->quotation_date, 0, 10),
                'valid_until' => $q->valid_until ? substr((string) $q->valid_until, 0, 10) : null,
                'reference' => $q->reference_number, 'customer' => $q->customer ?: '—', 'staff' => $q->staff ?: '—',
                'status' => $q->status, 'invoice' => $inv->ref ?? '',
                'amount' => round((float) $q->total_amount, 2),
                'invoiced' => round((float) ($inv->total ?? 0), 2),
                'converted' => $converted ? 1 : 0,
            ];
        })->sortByDesc('date')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'Date', 'date'), $this->col('valid_until', 'Valid until', 'date'), $this->col('reference', 'Reference', 'text'),
                    $this->col('customer', 'Customer', 'text'), $this->col('staff', 'By', 'text'), $this->col('status', 'Status', 'text'),
                    $this->col('invoice', 'Invoice', 'text'), $this->col('amount', 'Quoted', 'money'), $this->col('invoiced', 'Invoiced', 'money'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['amount', 'invoiced']),
            ];
        }

        $label = ['customer' => 'Customer', 'status' => 'Status', 'staff' => 'By', 'month' => 'Month'][$groupBy] ?? 'Group';
        $keyOf = fn ($r) => $groupBy === 'month' ? substr($r['date'], 0, 7) : ($r[$groupBy] ?? '—');
        $out = $rows->groupBy($keyOf)->map(fn ($g, $k) => [
            'group' => $k, 'quotes' => $g->count(), 'converted' => $g->sum('converted'),
            'conversion' => $g->count() ? round($g->sum('converted') / $g->count() * 100, 2) : 0.0,
            'amount' => round($g->sum('amount'), 2), 'invoiced' => round($g->sum('invoiced'), 2),
        ]);
        $out = ($groupBy === 'month' ? $out->sortKeysDesc() : $out->sortByDesc('amount'))->values();
        $count = $rows->count();

        return [
            'columns' => [
                $this->col('group', $label, 'text'), $this->col('quotes', 'Quotations', 'number'), $this->col('converted', 'Became invoices', 'number'),
                $this->col('conversion', 'Conversion rate', 'percent'), $this->col('amount', 'Quoted', 'money'), $this->col('invoiced', 'Invoiced', 'money'),
            ],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['quotes', 'converted', 'amount', 'invoiced']) + ['conversion' => $count ? round($rows->sum('converted') / $count * 100, 2) : 0.0],
        ];
    }

    // ── Stock adjustments & transfers ───────────────────────────────────────

    /** Counted vs system stock per adjustment line, and what the difference is worth at cost. */
    protected function stockAdjustments(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'document';
        $rows = DB::table('stock_adjustment_items')
            ->join('stock_adjustments', 'stock_adjustments.id', '=', 'stock_adjustment_items.stock_adjustment_id')
            ->join('products', 'products.id', '=', 'stock_adjustment_items.product_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'stock_adjustments.warehouse_id')
            ->leftJoin('users', 'users.id', '=', 'stock_adjustments.adjusted_by')
            ->where('stock_adjustments.company_id', $companyId)
            ->whereBetween(DB::raw('CAST(stock_adjustments.created_at AS DATE)'), [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('warehouses.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('stock_adjustments.status', $s))
            ->get(['stock_adjustments.created_at', 'stock_adjustments.reference_number', 'stock_adjustments.reason', 'stock_adjustments.status', 'warehouses.name AS warehouse', 'users.name AS staff', 'products.name AS product', 'products.cost_price', 'stock_adjustment_items.system_quantity', 'stock_adjustment_items.counted_quantity', 'stock_adjustment_items.variance'])
            ->map(fn ($a) => [
                'date' => substr((string) $a->created_at, 0, 10), 'reference' => $a->reference_number, 'warehouse' => $a->warehouse ?: '—',
                'product' => $a->product, 'reason' => $a->reason ?: 'No reason given', 'status' => $a->status, 'staff' => $a->staff ?: '—',
                'system' => (float) $a->system_quantity, 'counted' => (float) $a->counted_quantity, 'variance' => (float) $a->variance,
                'value' => round((float) $a->variance * (float) $a->cost_price, 2),
            ])->sortByDesc('date')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'Date', 'date'), $this->col('reference', 'Reference', 'text'), $this->col('warehouse', 'Warehouse', 'text'),
                    $this->col('product', 'Product', 'text'), $this->col('reason', 'Reason', 'text'), $this->col('status', 'Status', 'text'),
                    $this->col('staff', 'By', 'text'), $this->col('system', 'System qty', 'number'), $this->col('counted', 'Counted qty', 'number'),
                    $this->col('variance', 'Difference', 'number'), $this->col('value', 'Value at cost', 'money'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['variance', 'value']),
            ];
        }

        $label = ['reason' => 'Reason', 'product' => 'Product', 'warehouse' => 'Warehouse'][$groupBy] ?? 'Group';
        $out = $rows->groupBy($groupBy)->map(fn ($g, $k) => [
            'group' => $k, 'lines' => $g->count(), 'variance' => round($g->sum('variance'), 2),
            'gain' => round($g->where('value', '>', 0)->sum('value'), 2), 'loss' => round(-$g->where('value', '<', 0)->sum('value'), 2),
            'value' => round($g->sum('value'), 2),
        ])->sortBy('value')->values();

        return [
            'columns' => [
                $this->col('group', $label, 'text'), $this->col('lines', 'Lines', 'number'), $this->col('variance', 'Net difference (qty)', 'number'),
                $this->col('gain', 'Found (value)', 'money'), $this->col('loss', 'Lost (value)', 'money'), $this->col('value', 'Net value', 'money'),
            ],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['lines', 'variance', 'gain', 'loss', 'value']),
        ];
    }

    /** Stock moved between warehouses, with its value at cost. */
    protected function stockTransfers(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'route';
        $rows = DB::table('stock_transfer_items')
            ->join('stock_transfers', 'stock_transfers.id', '=', 'stock_transfer_items.stock_transfer_id')
            ->join('products', 'products.id', '=', 'stock_transfer_items.product_id')
            ->leftJoin('warehouses AS w_from', 'w_from.id', '=', 'stock_transfers.from_warehouse_id')
            ->leftJoin('warehouses AS w_to', 'w_to.id', '=', 'stock_transfers.to_warehouse_id')
            ->leftJoin('users', 'users.id', '=', 'stock_transfers.initiated_by')
            ->where('stock_transfers.company_id', $companyId)
            ->whereBetween(DB::raw('CAST(stock_transfers.created_at AS DATE)'), [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where(fn ($w) => $w->where('w_from.branch_id', $b)->orWhere('w_to.branch_id', $b)))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('stock_transfers.status', $s))
            ->get(['stock_transfers.created_at', 'stock_transfers.reference_number', 'stock_transfers.status', 'w_from.name AS from_wh', 'w_to.name AS to_wh', 'users.name AS staff', 'products.name AS product', 'products.cost_price', 'stock_transfer_items.quantity'])
            ->map(fn ($t) => [
                'date' => substr((string) $t->created_at, 0, 10), 'reference' => $t->reference_number,
                'route' => ($t->from_wh ?: '—').' → '.($t->to_wh ?: '—'), 'product' => $t->product,
                'status' => str_replace('_', ' ', $t->status), 'staff' => $t->staff ?: '—',
                'quantity' => (float) $t->quantity, 'value' => round((float) $t->quantity * (float) $t->cost_price, 2),
            ])->sortByDesc('date')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'Date', 'date'), $this->col('reference', 'Reference', 'text'), $this->col('route', 'From → to', 'text'),
                    $this->col('product', 'Product', 'text'), $this->col('status', 'Status', 'text'), $this->col('staff', 'By', 'text'),
                    $this->col('quantity', 'Quantity', 'number'), $this->col('value', 'Value at cost', 'money'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['quantity', 'value']),
            ];
        }

        $label = ['route' => 'From → to', 'product' => 'Product', 'status' => 'Status'][$groupBy] ?? 'Group';
        $out = $rows->groupBy($groupBy)->map(fn ($g, $k) => [
            'group' => $k, 'lines' => $g->count(), 'quantity' => round($g->sum('quantity'), 2), 'value' => round($g->sum('value'), 2),
        ])->sortByDesc('value')->values();

        return [
            'columns' => [$this->col('group', $label, 'text'), $this->col('lines', 'Lines', 'number'), $this->col('quantity', 'Quantity', 'number'), $this->col('value', 'Value at cost', 'money')],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['lines', 'quantity', 'value']),
        ];
    }

    // ── Cash drawers ────────────────────────────────────────────────────────

    /** Every cash drawer session opened in the period: expected vs counted, shortages and what was recovered. */
    protected function cashDrawers(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'cashier';
        $rows = DB::table('cash_drawer_sessions')
            ->leftJoin('users', 'users.id', '=', 'cash_drawer_sessions.user_id')
            ->leftJoin('branches', 'branches.id', '=', 'cash_drawer_sessions.branch_id')
            ->where('cash_drawer_sessions.company_id', $companyId)
            ->whereBetween(DB::raw('CAST(cash_drawer_sessions.opened_at AS DATE)'), [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('cash_drawer_sessions.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('cash_drawer_sessions.status', $s))
            ->get(['cash_drawer_sessions.opened_at', 'cash_drawer_sessions.closed_at', 'cash_drawer_sessions.status', 'cash_drawer_sessions.opening_float', 'cash_drawer_sessions.expected_closing', 'cash_drawer_sessions.closing_float', 'cash_drawer_sessions.variance', 'cash_drawer_sessions.recovered_amount', 'users.name AS cashier', 'branches.name AS branch'])
            ->map(function ($s) {
                $variance = (float) $s->variance;
                $short = $variance < 0 ? -$variance : 0.0;
                $recovered = (float) $s->recovered_amount;

                return [
                    'date' => substr((string) $s->opened_at, 0, 10), 'opened' => substr((string) $s->opened_at, 0, 16),
                    'closed' => $s->closed_at ? substr((string) $s->closed_at, 0, 16) : 'Still open',
                    'cashier' => $s->cashier ?: '—', 'branch' => $s->branch ?: '—', 'status' => $s->status,
                    'opening' => round((float) $s->opening_float, 2), 'expected' => round((float) $s->expected_closing, 2),
                    'counted' => round((float) $s->closing_float, 2), 'variance' => round($variance, 2),
                    'short' => round($short, 2), 'over' => round($variance > 0 ? $variance : 0.0, 2),
                    'recovered' => round($recovered, 2), 'unrecovered' => round(max($short - $recovered, 0), 2),
                ];
            })->sortByDesc('opened')->values();
        $money = ['short', 'over', 'recovered', 'unrecovered'];
        $moneyCols = [
            $this->col('short', 'Short', 'money'), $this->col('over', 'Over', 'money'),
            $this->col('recovered', 'Recovered', 'money'), $this->col('unrecovered', 'Still to recover', 'money'),
        ];

        if ($groupBy === 'document') {
            return [
                'columns' => array_merge([
                    $this->col('opened', 'Opened', 'text'), $this->col('closed', 'Closed', 'text'), $this->col('cashier', 'Cashier', 'text'),
                    $this->col('branch', 'Branch', 'text'), $this->col('expected', 'Expected', 'money'), $this->col('counted', 'Counted', 'money'),
                    $this->col('variance', 'Variance', 'money'),
                ], $moneyCols),
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, array_merge(['expected', 'counted', 'variance'], $money)),
            ];
        }

        return $this->summed($rows, $groupBy, ['cashier' => 'Cashier', 'branch' => 'Branch'], 'Shifts', array_merge(['variance'], $money), array_merge([$this->col('variance', 'Net variance', 'money')], $moneyCols), 'short');
    }

    // ── Human resources ─────────────────────────────────────────────────────

    /** Headcount now, by department, branch, position, employment type or status. */
    protected function employees(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'department';
        $rows = DB::table('employees')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->leftJoin('positions', 'positions.id', '=', 'employees.position_id')
            ->leftJoin('branches', 'branches.id', '=', 'employees.branch_id')
            ->where('employees.company_id', $companyId)->whereNull('employees.deleted_at')
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('employees.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('employees.status', $s))
            ->get(['employees.employee_code', 'employees.first_name', 'employees.last_name', 'employees.hire_date', 'employees.termination_date', 'employees.employment_type', 'employees.status', 'departments.name AS department', 'positions.title AS position', 'branches.name AS branch'])
            ->map(fn ($e) => [
                'code' => $e->employee_code ?: '—', 'name' => trim($e->first_name.' '.$e->last_name),
                'department' => $e->department ?: 'No department', 'position' => $e->position ?: 'No position', 'branch' => $e->branch ?: '—',
                'type' => str_replace('_', ' ', $e->employment_type), 'status' => str_replace('_', ' ', $e->status),
                'hired' => $e->hire_date ? substr((string) $e->hire_date, 0, 10) : null,
                'years' => $e->hire_date ? round((strtotime((string) ($e->termination_date ?: now()->toDateString())) - strtotime((string) $e->hire_date)) / (365.25 * 86400), 1) : null,
                'active' => $e->status === 'active' ? 1 : 0, 'on_leave' => $e->status === 'on_leave' ? 1 : 0, 'terminated' => $e->status === 'terminated' ? 1 : 0,
            ])->sortBy('name')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('code', 'Code', 'text'), $this->col('name', 'Employee', 'text'), $this->col('department', 'Department', 'text'),
                    $this->col('position', 'Position', 'text'), $this->col('branch', 'Branch', 'text'), $this->col('type', 'Employment', 'text'),
                    $this->col('status', 'Status', 'text'), $this->col('hired', 'Hired', 'date'), $this->col('years', 'Years of service', 'number'),
                ],
                'rows' => $rows->all(),
                'totals' => ['code' => $rows->count().' employees'],
            ];
        }

        $label = ['department' => 'Department', 'branch' => 'Branch', 'position' => 'Position', 'type' => 'Employment', 'status' => 'Status'][$groupBy] ?? 'Group';
        $out = $rows->groupBy($groupBy)->map(fn ($g, $k) => [
            'group' => $k, 'headcount' => $g->count(), 'active' => $g->sum('active'), 'on_leave' => $g->sum('on_leave'), 'terminated' => $g->sum('terminated'),
            'avg_years' => round($g->whereNotNull('years')->avg('years') ?? 0, 1),
        ])->sortByDesc('headcount')->values();

        return [
            'columns' => [
                $this->col('group', $label, 'text'), $this->col('headcount', 'Employees', 'number'), $this->col('active', 'Active', 'number'),
                $this->col('on_leave', 'On leave', 'number'), $this->col('terminated', 'Left', 'number'), $this->col('avg_years', 'Average years of service', 'number'),
            ],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['headcount', 'active', 'on_leave', 'terminated']),
        ];
    }

    /** Leave taken or requested in the period (requests overlapping it). */
    protected function leave(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'employee';
        $rows = DB::table('leave_requests')
            ->join('employees', 'employees.id', '=', 'leave_requests.employee_id')
            ->leftJoin('leave_types', 'leave_types.id', '=', 'leave_requests.leave_type_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->where('employees.company_id', $companyId)
            ->where('leave_requests.start_date', '<=', $f['to'])->where('leave_requests.end_date', '>=', $f['from'])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('employees.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('leave_requests.status', $s))
            ->get(['leave_requests.start_date', 'leave_requests.end_date', 'leave_requests.days_count', 'leave_requests.status', 'leave_requests.reason', 'leave_types.name AS type', 'leave_types.is_paid', 'employees.employee_code', 'employees.first_name', 'employees.last_name', 'departments.name AS department'])
            ->map(fn ($l) => [
                'date' => substr((string) $l->start_date, 0, 10), 'end' => substr((string) $l->end_date, 0, 10),
                'employee' => trim($l->first_name.' '.$l->last_name).' ('.$l->employee_code.')', 'department' => $l->department ?: 'No department',
                'type' => $l->type ?: '—', 'paid' => $l->is_paid ? 'Paid' : 'Unpaid', 'status' => $l->status, 'reason' => $l->reason ?: '',
                'days' => (float) $l->days_count,
                'approved_days' => $l->status === 'approved' ? (float) $l->days_count : 0.0,
            ])->sortByDesc('date')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'From', 'date'), $this->col('end', 'To', 'date'), $this->col('employee', 'Employee', 'text'),
                    $this->col('department', 'Department', 'text'), $this->col('type', 'Leave type', 'text'), $this->col('paid', 'Paid / unpaid', 'text'),
                    $this->col('status', 'Status', 'text'), $this->col('days', 'Days', 'number'), $this->col('reason', 'Reason', 'text'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['days']),
            ];
        }

        $label = ['employee' => 'Employee', 'type' => 'Leave type', 'department' => 'Department', 'status' => 'Status'][$groupBy] ?? 'Group';
        $out = $rows->groupBy($groupBy)->map(fn ($g, $k) => [
            'group' => $k, 'requests' => $g->count(), 'days' => round($g->sum('days'), 1), 'approved_days' => round($g->sum('approved_days'), 1),
        ])->sortByDesc('days')->values();

        return [
            'columns' => [$this->col('group', $label, 'text'), $this->col('requests', 'Requests', 'number'), $this->col('days', 'Days requested', 'number'), $this->col('approved_days', 'Days approved', 'number')],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['requests', 'days', 'approved_days']),
        ];
    }

    /** Attendance in the period: days present, late, absent and on leave, and hours worked. */
    protected function attendance(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'employee';
        $rows = DB::table('attendance')
            ->join('employees', 'employees.id', '=', 'attendance.employee_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->where('employees.company_id', $companyId)
            ->whereBetween('attendance.date', [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('employees.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('attendance.status', $s))
            ->get(['attendance.date', 'attendance.clock_in', 'attendance.clock_out', 'attendance.status', 'employees.employee_code', 'employees.first_name', 'employees.last_name', 'departments.name AS department'])
            ->map(function ($a) {
                $hours = $a->clock_in && $a->clock_out ? max((strtotime((string) $a->clock_out) - strtotime((string) $a->clock_in)) / 3600, 0) : 0.0;

                return [
                    'date' => substr((string) $a->date, 0, 10),
                    'employee' => trim($a->first_name.' '.$a->last_name).' ('.$a->employee_code.')', 'department' => $a->department ?: 'No department',
                    'status' => str_replace('_', ' ', $a->status), 'clock_in' => $a->clock_in ? substr((string) $a->clock_in, 0, 5) : '',
                    'clock_out' => $a->clock_out ? substr((string) $a->clock_out, 0, 5) : '', 'hours' => round($hours, 2),
                    'present' => $a->status === 'present' ? 1 : 0, 'late' => $a->status === 'late' ? 1 : 0,
                    'absent' => $a->status === 'absent' ? 1 : 0, 'on_leave' => $a->status === 'on_leave' ? 1 : 0,
                ];
            })->sortByDesc('date')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'Date', 'date'), $this->col('employee', 'Employee', 'text'), $this->col('department', 'Department', 'text'),
                    $this->col('status', 'Status', 'text'), $this->col('clock_in', 'In', 'text'), $this->col('clock_out', 'Out', 'text'), $this->col('hours', 'Hours', 'number'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['hours']),
            ];
        }

        $label = ['employee' => 'Employee', 'department' => 'Department', 'day' => 'Day'][$groupBy] ?? 'Group';
        $keyOf = fn ($r) => $groupBy === 'day' ? $r['date'] : ($r[$groupBy] ?? '—');
        $out = $rows->groupBy($keyOf)->map(fn ($g, $k) => [
            'group' => $k, 'present' => $g->sum('present'), 'late' => $g->sum('late'), 'absent' => $g->sum('absent'), 'on_leave' => $g->sum('on_leave'),
            'hours' => round($g->sum('hours'), 2),
        ]);
        $out = ($groupBy === 'day' ? $out->sortKeysDesc() : $out->sortKeys())->values();

        return [
            'columns' => [
                $this->col('group', $label, 'text'), $this->col('present', 'Present', 'number'), $this->col('late', 'Late', 'number'),
                $this->col('absent', 'Absent', 'number'), $this->col('on_leave', 'On leave', 'number'), $this->col('hours', 'Hours worked', 'number'),
            ],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['present', 'late', 'absent', 'on_leave', 'hours']),
        ];
    }

    /** Employment contracts in force at any point in the period, soonest ending first. */
    protected function contracts(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'document';
        $today = now()->toDateString();
        $rows = DB::table('employee_contracts')
            ->join('employees', 'employees.id', '=', 'employee_contracts.employee_id')
            ->leftJoin('departments', 'departments.id', '=', 'employees.department_id')
            ->where('employees.company_id', $companyId)->whereNull('employees.deleted_at')
            ->where('employee_contracts.start_date', '<=', $f['to'])
            ->where(fn ($q) => $q->whereNull('employee_contracts.end_date')->orWhere('employee_contracts.end_date', '>=', $f['from']))
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('employees.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('employee_contracts.status', $s))
            ->get(['employee_contracts.contract_type', 'employee_contracts.start_date', 'employee_contracts.end_date', 'employee_contracts.base_salary', 'employee_contracts.currency_code', 'employee_contracts.status', 'employees.employee_code', 'employees.first_name', 'employees.last_name', 'departments.name AS department'])
            ->map(function ($c) use ($today) {
                $end = $c->end_date ? substr((string) $c->end_date, 0, 10) : null;

                return [
                    'employee' => trim($c->first_name.' '.$c->last_name).' ('.$c->employee_code.')', 'department' => $c->department ?: 'No department',
                    'type' => ucfirst(str_replace('_', ' ', (string) $c->contract_type)), 'status' => $c->status ?: '—',
                    'start' => substr((string) $c->start_date, 0, 10), 'end' => $end,
                    'days_left' => $end ? (int) round((strtotime($end) - strtotime($today)) / 86400) : null,
                    'salary' => $c->base_salary !== null ? trim(($c->currency_code ?: '').' '.number_format((float) $c->base_salary, 2)) : '—',
                    'ending_90' => $end && $end >= $today && $end <= now()->addDays(90)->toDateString() ? 1 : 0,
                    'open_ended' => $end ? 0 : 1,
                ];
            })->sortBy(fn ($r) => $r['end'] ?? '9999-12-31')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('employee', 'Employee', 'text'), $this->col('department', 'Department', 'text'), $this->col('type', 'Contract type', 'text'),
                    $this->col('status', 'Status', 'text'), $this->col('start', 'Start', 'date'), $this->col('end', 'End', 'date'),
                    $this->col('days_left', 'Days left (from today)', 'number'), $this->col('salary', 'Base salary', 'text'),
                ],
                'rows' => $rows->all(),
                'totals' => ['employee' => $rows->count().' contracts', 'ending_90' => $rows->sum('ending_90')],
            ];
        }

        $label = ['type' => 'Contract type', 'department' => 'Department', 'status' => 'Status'][$groupBy] ?? 'Group';
        $out = $rows->groupBy($groupBy)->map(fn ($g, $k) => [
            'group' => $k, 'contracts' => $g->count(), 'ending_90' => $g->sum('ending_90'), 'open_ended' => $g->sum('open_ended'),
        ])->sortByDesc('contracts')->values();

        return [
            'columns' => [$this->col('group', $label, 'text'), $this->col('contracts', 'Contracts', 'number'), $this->col('ending_90', 'Ending in the next 90 days', 'number'), $this->col('open_ended', 'No end date', 'number')],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['contracts', 'ending_90', 'open_ended']),
        ];
    }

    // ── Logistics ───────────────────────────────────────────────────────────

    /** Dispatches in the period: by vehicle, status or where they came from, with their latest tracking. */
    protected function dispatches(int $companyId, array $f): array
    {
        $groupBy = $f['group_by'] ?? 'vehicle';
        $dispatches = DB::table('dispatches')
            ->leftJoin('vehicles', 'vehicles.id', '=', 'dispatches.vehicle_id')
            ->leftJoin('users', 'users.id', '=', 'dispatches.dispatched_by')
            ->where('dispatches.company_id', $companyId)
            ->whereBetween(DB::raw('CAST(dispatches.dispatch_date AS DATE)'), [$f['from'], $f['to']])
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('dispatches.branch_id', $b))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('dispatches.status', $s))
            ->get(['dispatches.id', 'dispatches.dispatch_date', 'dispatches.reference_number', 'dispatches.source_module', 'dispatches.status', 'vehicles.registration_number', 'vehicles.make', 'vehicles.model', 'users.name AS staff']);

        $items = DB::table('dispatch_items')->whereIn('dispatch_id', $dispatches->pluck('id'))
            ->selectRaw('dispatch_id, COUNT(*) AS n, SUM(quantity) AS qty')->groupBy('dispatch_id')->get()->keyBy('dispatch_id');
        $latest = DB::table('delivery_tracking')->whereIn('dispatch_id', $dispatches->pluck('id'))
            ->orderBy('recorded_at')->get(['dispatch_id', 'status', 'location'])->groupBy('dispatch_id')->map->last();

        $rows = $dispatches->map(fn ($d) => [
            'date' => substr((string) $d->dispatch_date, 0, 10), 'reference' => $d->reference_number,
            'vehicle' => $d->registration_number ? trim($d->registration_number.' '.$d->make.' '.$d->model) : 'No vehicle',
            'source' => $d->source_module ? ucfirst(str_replace('_', ' ', $d->source_module)) : 'Manual',
            'status' => str_replace('_', ' ', $d->status), 'staff' => $d->staff ?: '—',
            'last_seen' => ($t = $latest->get($d->id)) ? trim(str_replace('_', ' ', (string) $t->status).($t->location ? ' — '.$t->location : '')) : '',
            'items' => (int) ($items[$d->id]->n ?? 0), 'quantity' => round((float) ($items[$d->id]->qty ?? 0), 2),
            'delivered' => $d->status === 'delivered' ? 1 : 0,
        ])->sortByDesc('date')->values();

        if ($groupBy === 'document') {
            return [
                'columns' => [
                    $this->col('date', 'Date', 'date'), $this->col('reference', 'Reference', 'text'), $this->col('vehicle', 'Vehicle', 'text'),
                    $this->col('source', 'For', 'text'), $this->col('status', 'Status', 'text'), $this->col('last_seen', 'Latest tracking', 'text'),
                    $this->col('staff', 'Dispatched by', 'text'), $this->col('items', 'Items', 'number'), $this->col('quantity', 'Quantity', 'number'),
                ],
                'rows' => $rows->all(),
                'totals' => $this->sumColumns($rows, ['items', 'quantity']),
            ];
        }

        $label = ['vehicle' => 'Vehicle', 'status' => 'Status', 'source' => 'For', 'month' => 'Month'][$groupBy] ?? 'Group';
        $keyOf = fn ($r) => $groupBy === 'month' ? substr($r['date'], 0, 7) : ($r[$groupBy] ?? '—');
        $out = $rows->groupBy($keyOf)->map(fn ($g, $k) => [
            'group' => $k, 'dispatches' => $g->count(), 'delivered' => $g->sum('delivered'), 'items' => $g->sum('items'), 'quantity' => round($g->sum('quantity'), 2),
        ]);
        $out = ($groupBy === 'month' ? $out->sortKeysDesc() : $out->sortByDesc('dispatches'))->values();

        return [
            'columns' => [$this->col('group', $label, 'text'), $this->col('dispatches', 'Dispatches', 'number'), $this->col('delivered', 'Delivered', 'number'), $this->col('items', 'Items', 'number'), $this->col('quantity', 'Quantity', 'number')],
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, ['dispatches', 'delivered', 'items', 'quantity']),
        ];
    }

    // ── Budgets & grants ────────────────────────────────────────────────────

    /**
     * Budget vs actual for one budget period (ref_id; the latest period when
     * none is chosen). Actuals come from the ledger over the period's own dates.
     */
    protected function budgetVsActual(int $companyId, array $f): array
    {
        $period = BudgetPeriod::query()->where('company_id', $companyId)
            ->when($f['ref_id'] ?? null, fn ($q, $id) => $q->whereKey($id), fn ($q) => $q->orderByDesc('start_date'))
            ->first();
        $columns = [
            $this->col('code', 'Code', 'text'), $this->col('account', 'Account', 'text'), $this->col('grant', 'SOF', 'text'),
            $this->col('project', 'Project', 'text'), $this->col('cost_centre', 'Cost centre', 'text'),
            $this->col('budgeted', 'Budget', 'money'), $this->col('actual', 'Actual', 'money'), $this->col('variance', 'Remaining', 'money'), $this->col('used', 'Used', 'percent'),
        ];
        if (! $period) {
            return ['columns' => $columns, 'rows' => [], 'totals' => [], 'note' => 'No budget periods yet. Set one up under Budgeting.'];
        }

        $lines = collect(app(BudgetVsActualService::class)->compare($period))->map(fn ($l) => [
            'code' => $l['account_code'], 'account' => $l['account_name'], 'grant' => $l['grant_code'] ?: '—',
            'project' => $l['project_code'] ?: '—', 'cost_centre' => $l['cost_centre_code'] ?: '—',
            'budgeted' => round((float) $l['budgeted_amount'], 2), 'actual' => round((float) $l['actual_amount'], 2),
            'variance' => round((float) $l['variance'], 2), 'used' => $l['utilization_percent'],
        ]);

        if (($f['group_by'] ?? 'line') === 'account') {
            $lines = $lines->groupBy(fn ($l) => $l['code'].'|'.$l['account'])->map(function ($g) {
                $budgeted = $g->sum('budgeted');
                $actual = $g->sum('actual');

                return [
                    'code' => $g->first()['code'], 'account' => $g->first()['account'], 'grant' => '', 'project' => '', 'cost_centre' => '',
                    'budgeted' => round($budgeted, 2), 'actual' => round($actual, 2), 'variance' => round($budgeted - $actual, 2),
                    'used' => $budgeted > 0 ? round($actual / $budgeted * 100, 2) : null,
                ];
            })->values();
            $columns = array_values(array_filter($columns, fn ($c) => ! in_array($c['key'], ['grant', 'project', 'cost_centre'], true)));
        }

        $lines = $lines->sortBy('code')->values();
        $budgeted = $lines->sum('budgeted');

        return [
            'columns' => $columns,
            'rows' => $lines->all(),
            'totals' => $this->sumColumns($lines, ['budgeted', 'actual', 'variance']) + ['used' => $budgeted > 0 ? round($lines->sum('actual') / $budgeted * 100, 2) : 0.0],
            'note' => "{$period->name}: {$period->start_date->toDateString()} to {$period->end_date->toDateString()}",
        ];
    }

    /** Every SOF: award, spend to date and what is left, in the SOF's own currency, with spend in base too. */
    protected function grants(int $companyId, array $f): array
    {
        $service = app(GrantReportService::class);
        $rows = Grant::query()->where('company_id', $companyId)->with('donor')
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderBy('code')->get()
            ->map(function (Grant $grant) use ($service) {
                $t = $service->generate($grant)['totals'];

                return [
                    'code' => $grant->code, 'name' => $grant->name, 'donor' => $grant->donor?->name ?: '—', 'currency' => $grant->currency_code,
                    'start' => $grant->start_date->toDateString(), 'end' => $grant->end_date->toDateString(), 'status' => $grant->status,
                    'award' => $t['award_sof'], 'spent' => $t['actual_sof'], 'remaining' => $t['remaining_award_sof'],
                    'burn' => $t['burn_percent'], 'time' => $t['time_elapsed_percent'], 'spent_base' => $t['actual_base'],
                ];
            });

        return [
            'columns' => [
                $this->col('code', 'SOF', 'text'), $this->col('name', 'Name', 'text'), $this->col('donor', 'Donor', 'text'), $this->col('status', 'Status', 'text'),
                $this->col('start', 'Start', 'date'), $this->col('end', 'End', 'date'), $this->col('currency', 'Currency', 'text'),
                $this->col('award', 'Award (SOF currency)', 'number'), $this->col('spent', 'Spent (SOF currency)', 'number'),
                $this->col('remaining', 'Remaining (SOF currency)', 'number'), $this->col('burn', 'Spent %', 'percent'),
                $this->col('time', 'Time elapsed %', 'percent'), $this->col('spent_base', 'Spent (base)', 'money'),
            ],
            'rows' => $rows->values()->all(),
            // SOFs can be in different currencies, so only the base column is totalled.
            'totals' => $this->sumColumns($rows, ['spent_base']),
        ];
    }

    // ── Shared ──────────────────────────────────────────────────────────────

    /** Group rows by a field (or month/day of their date), summing several money columns. */
    protected function summed(Collection $rows, string $groupBy, array $labels, string $countLabel, array $keys, array $moneyCols, string $sortKey): array
    {
        $label = ($labels + ['month' => 'Month', 'day' => 'Day'])[$groupBy] ?? 'Group';
        $keyOf = fn ($r) => match ($groupBy) {
            'month' => substr((string) ($r['date'] ?? $r['purchased'] ?? ''), 0, 7) ?: '—',
            'day' => (string) ($r['date'] ?? '—'),
            default => $r[$groupBy] ?? '—',
        };
        $out = $rows->groupBy($keyOf)->map(function ($g, $k) use ($keys) {
            $row = ['group' => $k, 'count' => $g->count()];
            foreach ($keys as $key) {
                $row[$key] = round($g->sum($key), 2);
            }

            return $row;
        });
        $out = (in_array($groupBy, ['month', 'day'], true) ? $out->sortKeysDesc() : $out->sortByDesc($sortKey))->values();

        return [
            'columns' => array_merge([$this->col('group', $label, 'text'), $this->col('count', $countLabel, 'number')], $moneyCols),
            'rows' => $out->all(),
            'totals' => $this->sumColumns($out, array_merge(['count'], $keys)),
        ];
    }
}
