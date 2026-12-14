<?php

use App\Models\ChartOfAccount;
use App\Models\Role;
use App\Models\SupplierBill;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

// The Reports Center's operational reports, on top of the January 2026
// reporting fixture (POS sale 10 × 200 + 10% tax, invoice 5 × 200 + 10% tax,
// a purchase order of 50 × 100 received and billed, payroll).
beforeEach(function () {
    [$this->company, $this->branch] = createCompanyWithMainBranch();
    $this->accounts = seedChartOfAccounts($this->company);
    $this->admin = createUserWithRole('company_admin', $this->company, $this->branch);
    Sanctum::actingAs($this->admin, ['*']);
    $this->fixture = seedReportingFixture($this->company, $this->branch);
    $this->product = DB::table('products')->where('company_id', $this->company->id)->first();
    $this->warehouse = DB::table('warehouses')->where('company_id', $this->company->id)->first();
});

function opReport(string $report, array $params = []): array
{
    $query = http_build_query($params + ['from' => '2026-01-01', 'to' => '2026-01-31']);

    return test()->getJson("/api/v1/reports/center/{$report}?{$query}")->assertOk()->json('data');
}

it('tax: output tax from sales and invoices against input tax on bills, net payable', function () {
    SupplierBill::where('company_id', $this->company->id)->update(['subtotal' => 4500, 'tax_amount' => 500]);

    $month = opReport('tax');
    $kpis = collect($month['kpis'])->keyBy('key');
    expect((float) $kpis['output_tax']['value'])->toBe(300.0)
        ->and((float) $kpis['input_tax']['value'])->toBe(500.0)
        ->and((float) $kpis['net']['value'])->toBe(-200.0)
        ->and($month['rows'][0]['group'])->toBe('2026-01')
        ->and((float) $month['totals']['taxable_sales'])->toBe(3000.0);

    $docs = collect(opReport('tax', ['group_by' => 'document'])['rows']);
    expect($docs)->toHaveCount(3)
        ->and($docs->pluck('type')->sort()->values()->all())->toBe(['Input tax — supplier bill', 'Output tax — POS sale', 'Output tax — invoice']);
});

it('purchase orders: ordered, received, still to receive and billed', function () {
    $row = collect(opReport('purchase-orders', ['group_by' => 'document'])['rows'])->firstWhere('reference', 'RPT-PO-0001');

    expect((float) $row['ordered'])->toBe(5000.0)
        ->and((float) $row['received'])->toBe(5000.0)
        ->and((float) $row['to_receive'])->toBe(0.0)
        ->and((float) $row['billed'])->toBe(5000.0);
});

it('payment requests: where each is in approval, how long approval took, by status', function () {
    $insert = fn (array $row) => DB::table('payment_requests')->insertGetId($row + [
        'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'requested_by' => $this->admin->id,
        'description' => 'Office rent', 'currency_code' => 'USD', 'exchange_rate' => 1, 'approval_round' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $waiting = $insert(['reference_number' => 'PR-2026-0001', 'request_date' => '2026-01-05', 'payee_name' => 'Landlord', 'amount' => 800, 'base_amount' => 800, 'status' => 'partially_approved', 'submitted_at' => '2026-01-05 09:00:00']);
    DB::table('payment_request_approvals')->insert([
        ['payment_request_id' => $waiting, 'round' => 1, 'sequence' => 1, 'label' => 'Program Officer', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()],
        ['payment_request_id' => $waiting, 'round' => 1, 'sequence' => 2, 'label' => 'Executive Director', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $insert(['reference_number' => 'PR-2026-0002', 'request_date' => '2026-01-06', 'payee_name' => 'Printer', 'amount' => 200, 'base_amount' => 200, 'status' => 'paid', 'submitted_at' => '2026-01-06 09:00:00', 'approved_at' => '2026-01-08 09:00:00', 'payment_date' => '2026-01-09']);

    $rows = collect(opReport('payment-requests')['rows'])->keyBy('reference');
    expect($rows['PR-2026-0001']['waiting_on'])->toBe('Executive Director')
        ->and($rows['PR-2026-0001']['status'])->toBe('partially approved')
        ->and((float) $rows['PR-2026-0002']['approval_days'])->toBe(2.0)
        ->and($rows['PR-2026-0002']['paid_on'])->toBe('2026-01-09');

    expect(opReport('payment-requests', ['status' => 'paid'])['rows'])->toHaveCount(1);
    $byStatus = opReport('payment-requests', ['group_by' => 'status']);
    expect((float) $byStatus['totals']['amount'])->toBe(1000.0)->and((int) $byStatus['totals']['count'])->toBe(2);
});

it('quotations: conversion to invoices', function () {
    $quote = fn (string $ref) => DB::table('quotations')->insertGetId([
        'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'customer_id' => $this->fixture['customer']->id ?? DB::table('customers')->where('company_id', $this->company->id)->value('id'),
        'reference_number' => $ref, 'quotation_date' => '2026-01-03', 'valid_until' => '2026-02-03', 'status' => 'sent',
        'subtotal' => 1000, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 1000, 'created_by' => $this->admin->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $won = $quote('QT-1');
    $quote('QT-2');
    DB::table('invoices')->where('company_id', $this->company->id)->where('reference_number', 'RPT-INV-0001')->update(['quotation_id' => $won]);

    $data = opReport('quotations', ['group_by' => 'status']);
    expect((int) $data['totals']['quotes'])->toBe(2)
        ->and((int) $data['totals']['converted'])->toBe(1)
        ->and((float) $data['totals']['conversion'])->toBe(50.0)
        ->and((float) $data['totals']['invoiced'])->toBe(1100.0);
});

it('stock adjustments value the difference at cost; transfers value what moved', function () {
    $adj = DB::table('stock_adjustments')->insertGetId([
        'company_id' => $this->company->id, 'warehouse_id' => $this->warehouse->id, 'reference_number' => 'ADJ-1', 'reason' => 'Damaged',
        'adjusted_by' => $this->admin->id, 'status' => 'approved', 'created_at' => '2026-01-20 10:00:00', 'updated_at' => '2026-01-20 10:00:00',
    ]);
    DB::table('stock_adjustment_items')->insert([
        'stock_adjustment_id' => $adj, 'product_id' => $this->product->id, 'system_quantity' => 40, 'counted_quantity' => 38, // variance (−2) is computed by the database
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $byReason = collect(opReport('stock-adjustments', ['group_by' => 'reason'])['rows'])->keyBy('group');
    expect((float) $byReason['Damaged']['loss'])->toBe(200.0)->and((float) $byReason['Damaged']['value'])->toBe(-200.0);

    $other = createWarehouse($this->company, $this->branch, ['name' => 'Store B']);
    $transfer = DB::table('stock_transfers')->insertGetId([
        'company_id' => $this->company->id, 'from_warehouse_id' => $this->warehouse->id, 'to_warehouse_id' => $other->id, 'reference_number' => 'TRF-1',
        'status' => 'completed', 'initiated_by' => $this->admin->id, 'created_at' => '2026-01-21 10:00:00', 'updated_at' => '2026-01-21 10:00:00',
    ]);
    DB::table('stock_transfer_items')->insert(['stock_transfer_id' => $transfer, 'product_id' => $this->product->id, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
    $route = opReport('stock-transfers')['rows'][0];
    expect($route['group'])->toBe($this->warehouse->name.' → Store B')->and((float) $route['value'])->toBe(300.0);
});

it('cash drawers: shortages, recoveries and what is still to recover', function () {
    DB::table('cash_drawer_sessions')->insert([
        'company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'user_id' => $this->admin->id, 'opening_float' => 100,
        'closing_float' => 1050, 'expected_closing' => 1100, 'variance' => -50, 'recovered_amount' => 20, 'status' => 'closed',
        'opened_at' => '2026-01-10 08:00:00', 'closed_at' => '2026-01-10 18:00:00', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $totals = opReport('cash-drawers', ['group_by' => 'document'])['totals'];

    expect((float) $totals['short'])->toBe(50.0)->and((float) $totals['recovered'])->toBe(20.0)->and((float) $totals['unrecovered'])->toBe(30.0);
});

it('HR: headcount, leave, attendance hours and contracts ending soon', function () {
    $employee = createEmployee($this->company, $this->branch, ['hire_date' => '2024-01-01']);
    $leaveType = DB::table('leave_types')->insertGetId(['company_id' => $this->company->id, 'name' => 'Annual', 'days_per_year' => 21, 'is_paid' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('leave_requests')->insert(['employee_id' => $employee->id, 'leave_type_id' => $leaveType, 'start_date' => '2026-01-12', 'end_date' => '2026-01-14', 'days_count' => 3, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('attendance')->insert([
        ['employee_id' => $employee->id, 'date' => '2026-01-05', 'clock_in' => '08:00:00', 'clock_out' => '17:00:00', 'status' => 'present', 'created_at' => now(), 'updated_at' => now()],
        ['employee_id' => $employee->id, 'date' => '2026-01-06', 'clock_in' => '09:30:00', 'clock_out' => '17:00:00', 'status' => 'late', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('employee_contracts')->insert([
        'employee_id' => $employee->id, 'contract_type' => 'fixed_term', 'start_date' => '2025-06-01', 'end_date' => now()->addDays(30)->toDateString(),
        'base_salary' => 1000, 'currency_code' => 'USD', 'status' => 'signed', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $employees = DB::table('employees')->where('company_id', $this->company->id)->whereNull('deleted_at')->count();
    expect((int) opReport('employees')['totals']['headcount'])->toBe($employees);

    expect((float) opReport('leave')['totals']['approved_days'])->toBe(3.0);

    $attendance = opReport('attendance')['totals'];
    expect((int) $attendance['present'])->toBe(1)->and((int) $attendance['late'])->toBe(1)->and((float) $attendance['hours'])->toBe(16.5);

    $contracts = opReport('contracts', ['to' => now()->toDateString()]);
    expect((int) $contracts['totals']['ending_90'])->toBe(1);
});

it('dispatches: by vehicle, delivered and items', function () {
    $vehicle = DB::table('vehicles')->insertGetId(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'registration_number' => 'SSD 123A', 'make' => 'Toyota', 'model' => 'Hilux', 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
    $dispatch = DB::table('dispatches')->insertGetId(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'vehicle_id' => $vehicle, 'reference_number' => 'DSP-1', 'source_module' => 'sales', 'source_id' => 1, 'dispatched_by' => $this->admin->id, 'dispatch_date' => '2026-01-15', 'status' => 'delivered', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('dispatch_items')->insert([
        ['dispatch_id' => $dispatch, 'item_description' => 'Boxes', 'quantity' => 4, 'unit' => 'box', 'created_at' => now(), 'updated_at' => now()],
        ['dispatch_id' => $dispatch, 'item_description' => 'Crates', 'quantity' => 2, 'unit' => 'crate', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $row = opReport('dispatches')['rows'][0];
    expect($row['group'])->toBe('SSD 123A Toyota Hilux')->and((int) $row['delivered'])->toBe(1)->and((int) $row['items'])->toBe(2)->and((float) $row['quantity'])->toBe(6.0);
});

it('fixed assets: cost, depreciation in the period and to date, book value as at the To date', function () {
    $category = DB::table('asset_categories')->insertGetId(['company_id' => $this->company->id, 'name' => 'Vehicles', 'depreciation_method' => 'straight_line', 'useful_life_years' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $asset = DB::table('assets')->insertGetId(['company_id' => $this->company->id, 'branch_id' => $this->branch->id, 'asset_category_id' => $category, 'asset_code' => 'AST-1', 'name' => 'Pickup', 'purchase_date' => '2025-12-01', 'purchase_cost' => 1200, 'current_value' => 1000, 'status' => 'in_use', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('asset_depreciation_schedules')->insert([
        ['asset_id' => $asset, 'period_date' => '2025-12-31', 'depreciation_amount' => 100, 'accumulated_depreciation' => 100, 'book_value' => 1100, 'created_at' => now(), 'updated_at' => now()],
        ['asset_id' => $asset, 'period_date' => '2026-01-31', 'depreciation_amount' => 100, 'accumulated_depreciation' => 200, 'book_value' => 1000, 'created_at' => now(), 'updated_at' => now()],
        ['asset_id' => $asset, 'period_date' => '2026-02-28', 'depreciation_amount' => 100, 'accumulated_depreciation' => 300, 'book_value' => 900, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $row = opReport('assets')['rows'][0];
    expect((float) $row['cost'])->toBe(1200.0)
        ->and((float) $row['period_depreciation'])->toBe(100.0)
        ->and((float) $row['accumulated'])->toBe(200.0)
        ->and((float) $row['book_value'])->toBe(1000.0);
});

it('budget vs actual for the chosen budget period, and the latest when none is chosen', function () {
    $period = DB::table('budget_periods')->insertGetId(['company_id' => $this->company->id, 'name' => 'FY2026 Q1', 'start_date' => '2026-01-01', 'end_date' => '2026-03-31', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $cogs = ChartOfAccount::where('company_id', $this->company->id)->where('code', '5300')->value('id');
    DB::table('budget_lines')->insert(['budget_period_id' => $period, 'account_id' => $cogs, 'budgeted_amount' => 2000, 'created_at' => now(), 'updated_at' => now()]);

    $data = opReport('budget-vs-actual', ['ref_id' => $period]);
    expect((float) $data['totals']['budgeted'])->toBe(2000.0)
        ->and((float) $data['totals']['actual'])->toBe(1000.0)
        ->and((float) $data['totals']['used'])->toBe(50.0)
        ->and($data['note'])->toContain('FY2026 Q1');
    expect(opReport('budget-vs-actual')['note'])->toContain('FY2026 Q1');
});

it('grants summary lists every SOF with its award', function () {
    $donor = DB::table('donors')->insertGetId(['company_id' => $this->company->id, 'name' => 'Donor A', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('grants')->insert(['company_id' => $this->company->id, 'donor_id' => $donor, 'code' => 'SOF-9', 'name' => 'Youth', 'currency_code' => 'USD', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'budget_amount' => 50000, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

    $row = collect(opReport('grants')['rows'])->firstWhere('code', 'SOF-9');
    expect((float) $row['award'])->toBe(50000.0)->and($row['donor'])->toBe('Donor A')->and((float) $row['remaining'])->toBe(50000.0);
});

it('every new report answers for every grouping it offers', function () {
    $groupings = [
        'payment-requests' => ['document', 'status', 'payee', 'requester', 'grant', 'month'],
        'tax' => ['month', 'type', 'party', 'document'],
        'assets' => ['document', 'category', 'branch', 'status'],
        'purchase-orders' => ['supplier', 'status', 'month', 'document'],
        'quotations' => ['customer', 'status', 'staff', 'month', 'document'],
        'stock-adjustments' => ['document', 'reason', 'product', 'warehouse'],
        'stock-transfers' => ['route', 'product', 'status', 'document'],
        'cash-drawers' => ['cashier', 'branch', 'month', 'document'],
        'employees' => ['department', 'branch', 'position', 'type', 'status', 'document'],
        'leave' => ['employee', 'type', 'department', 'status', 'document'],
        'attendance' => ['employee', 'department', 'day', 'document'],
        'contracts' => ['document', 'type', 'department', 'status'],
        'dispatches' => ['vehicle', 'status', 'source', 'month', 'document'],
        'budget-vs-actual' => ['line', 'account'],
        'grants' => [null],
    ];
    foreach ($groupings as $report => $groups) {
        foreach ($groups as $group) {
            $data = opReport($report, array_filter(['group_by' => $group]));
            expect($data)->toHaveKeys(['columns', 'rows', 'totals']);
        }
        // And as a download.
        $this->get("/api/v1/reports/center/{$report}/export?format=csv&from=2026-01-01&to=2026-01-31")->assertOk();
    }
});

it('reports about a module need that module\'s own permission too', function () {
    $role = Role::create(['name' => 'Report reader', 'guard_name' => 'web', 'company_id' => $this->company->id]);
    $role->givePermissionTo(['reports.view']);
    $reader = createUserWithRole('Report reader', $this->company, $this->branch);
    Sanctum::actingAs($reader, ['*']);

    $this->getJson('/api/v1/reports/center/payment-requests?from=2026-01-01&to=2026-01-31')->assertForbidden();
    $this->getJson('/api/v1/reports/center/employees')->assertForbidden();
    $this->getJson('/api/v1/reports/center/tax?from=2026-01-01&to=2026-01-31')->assertOk();

    $role->givePermissionTo('payment-requests.view');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->getJson('/api/v1/reports/center/payment-requests?from=2026-01-01&to=2026-01-31')->assertOk();
});
