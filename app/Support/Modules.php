<?php

namespace App\Support;

/**
 * The modules a client company can be given. Platform staff switch them on
 * and off per client (companies.enabled_modules); a company with the column
 * null has every module, which is what every company had before modules
 * existed.
 *
 * A module is enforced through permissions: each owns permission groups (the
 * part of "grants.view" before the dot), and a group is denied to everyone in
 * a company when every module owning it is off (see User::hasPermissionTo).
 * Policies, routes and the sidebar all already check those permissions, so a
 * switched-off module disappears from the screens and its API refuses access.
 *
 * Some groups are shared: products, categories and warehouses serve POS,
 * Inventory and Procurement alike, so they stay available while any of those
 * is on. Groups owned by no module (users, roles, branches, tax rates,
 * payment types, the dashboard, support tickets) are always available.
 */
class Modules
{
    protected const CATALOGUE_ITEMS = ['categories', 'units-of-measure', 'products', 'warehouses', 'stock-levels', 'departments'];

    /** @var array<string, array{label: string, description: string, groups: array<int, string>}> */
    public const ALL = [
        'sales' => [
            'label' => 'POS & Sales',
            'description' => 'Point of sale, receipts, invoices, quotations, customers, price lists and promotions.',
            'groups' => ['sales', 'cash-drawer-sessions', 'pos-reports', 'restaurant-tables', 'customers', 'customer-payments', 'invoices', 'quotations', 'price-lists', 'promotions', ...self::CATALOGUE_ITEMS],
        ],
        'inventory' => [
            'label' => 'Inventory',
            'description' => 'Products, categories, units, warehouses, stock levels, transfers and adjustments.',
            'groups' => ['stock-movements', 'stock-transfers', 'stock-adjustments', ...self::CATALOGUE_ITEMS],
        ],
        'procurement' => [
            'label' => 'Procurement',
            'description' => 'Suppliers, purchase orders, goods received notes, supplier bills and payments.',
            'groups' => ['suppliers', 'purchase-orders', 'goods-received-notes', 'supplier-bills', 'supplier-payments', ...self::CATALOGUE_ITEMS],
        ],
        'hr' => [
            'label' => 'HR & Payroll',
            'description' => 'Departments, employees, contracts, attendance, leave and payroll.',
            'groups' => ['departments', 'positions', 'employees', 'employee-contracts', 'attendance', 'attendance-geofences', 'leave-types', 'leave-requests', 'payroll-runs', 'salary-structures', 'statutory-deduction-rules'],
        ],
        'assets' => [
            'label' => 'Assets',
            'description' => 'Fixed asset register, assignment, disposal and depreciation.',
            'groups' => ['asset-categories', 'assets'],
        ],
        'logistics' => [
            'label' => 'Logistics',
            'description' => 'Vehicles and dispatch tracking.',
            'groups' => ['vehicles', 'dispatches'],
        ],
        'crm' => [
            'label' => 'CRM',
            'description' => 'Leads, deals pipeline, customer services, activities, meetings, booking pages, lead magnets, email campaigns and CRM reports.',
            'groups' => ['crm-services', 'crm-pipeline-stages', 'crm-leads', 'crm-deals', 'crm-customer-services', 'crm-account-assignments', 'crm-activities', 'crm-meetings', 'crm-emails', 'crm-reports', 'crm-customers', 'crm-booking-pages', 'crm-lead-magnets', 'crm-campaigns'],
        ],
        'budgeting' => [
            'label' => 'Budgeting',
            'description' => 'Budget periods, budget lines and budget vs actual.',
            'groups' => ['budget-periods', 'budget-lines'],
        ],
        'me' => [
            'label' => 'M&E',
            'description' => 'Monitoring & evaluation projects, indicators, activities and results.',
            'groups' => ['me-projects', 'me-indicators', 'me-activities', 'me-results'],
        ],
        'grants' => [
            'label' => 'Grants',
            'description' => 'SOFs (grants), DEAs, donors, cost centres and the grant report.',
            'groups' => ['grants', 'donors', 'cost-centres'],
        ],
        'accounting' => [
            'label' => 'Accounting',
            'description' => 'Chart of accounts, journal entries, periods, exchange rates, payment requests and approvals, and the financial reports.',
            'groups' => ['chart-of-accounts', 'journal-entries', 'exchange-rates', 'accounting-periods', 'reports', 'payment-requests', 'payment-approval-rules'],
        ],
        'pharmacy' => [
            'label' => 'Pharmacy',
            'description' => 'Medicine details, batches and expiry dates, pack sizes, prescriptions and patients at the till, dosage labels and the pharmacy reports. Works with POS & Sales and Inventory.',
            // Adds to other modules' screens rather than owning permissions.
            'groups' => [],
        ],
    ];

    /**
     * Modules a company only has when they are on its list: a company with no
     * list (from before modules existed) does not get them.
     */
    public const OPT_IN = ['pharmacy'];

    /** @return array<int, string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /**
     * The modules a company has: its own list, or every module when it has
     * none set (companies from before modules existed).
     *
     * @return array<int, string>
     */
    public static function enabledFor(?array $enabled): array
    {
        return $enabled === null
            ? array_values(array_diff(self::keys(), self::OPT_IN))
            : array_values(array_intersect(self::keys(), $enabled));
    }

    /**
     * Permission groups switched off for a company with $enabled modules:
     * owned by at least one module, and by no module that is on.
     *
     * @return array<int, string>
     */
    public static function disabledGroups(?array $enabled): array
    {
        if ($enabled === null) {
            return [];
        }

        $on = self::enabledFor($enabled);
        $allowed = collect(self::ALL)->only($on)->pluck('groups')->flatten()->unique();

        return collect(self::ALL)->pluck('groups')->flatten()->unique()->diff($allowed)->values()->all();
    }

    /** @return array<int, array{key: string, label: string, description: string}> */
    public static function catalogue(): array
    {
        return collect(self::ALL)->map(fn (array $module, string $key) => [
            'key' => $key,
            'label' => $module['label'],
            'description' => $module['description'],
            // Off unless chosen (e.g. Pharmacy): a new client starts without it.
            'opt_in' => in_array($key, self::OPT_IN, true),
        ])->values()->all();
    }
}
