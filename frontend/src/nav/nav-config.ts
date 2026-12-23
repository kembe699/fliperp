import {
  LayoutDashboard,
  ShoppingCart,
  Package,
  Truck,
  Users,
  Boxes,
  Route,
  PiggyBank,
  BarChart3,
  Calculator,
  Settings,
  Contact,
  HandCoins,
  FileBarChart,
  type LucideIcon,
} from 'lucide-react'

export interface NavChild {
  label: string
  path: string
  /** Matches the Spatie permission name each page's backend policy actually
   *  checks for viewAny() — e.g. "sales.view" for SalePolicy. Absent means
   *  always visible (no policy gate, e.g. Dashboard's own summary widgets
   *  are permission-gated per-widget rather than as a whole page). */
  requiredPermission?: string
  /** One line shown under the label on the section landing page. */
  description?: string
  /** Only shown when the platform has switched this module on (e.g. 'pharmacy'). */
  requiredModule?: string
}

export interface NavItem {
  label: string
  path: string
  icon: LucideIcon
  /** Only meaningful for leaf items (no children) — parent items with
   *  children are never directly clickable in the sidebar (they only
   *  expand/collapse), so their own visibility is derived from whether any
   *  child is visible, not from a permission on the parent itself. */
  requiredPermission?: string
  children?: NavChild[]
}

export const navConfig: NavItem[] = [
  // Grouped by function: selling, buying and stock, finance, people and
  // resources, then reports. Settings always stays last.
  { label: 'Dashboard', path: '/dashboard', icon: LayoutDashboard, requiredPermission: 'dashboard.view' },
  {
    label: 'CRM',
    path: '/crm',
    icon: Contact,
    children: [
      { label: 'Dashboard', path: '/crm', requiredPermission: 'crm-reports.view' },
      { label: 'Leads', path: '/crm/leads', requiredPermission: 'crm-leads.view' },
      { label: 'Pipeline', path: '/crm/pipeline', requiredPermission: 'crm-deals.view' },
      { label: 'Calendar', path: '/crm/calendar', requiredPermission: 'crm-meetings.view' },
      { label: 'Emails', path: '/crm/emails', requiredPermission: 'crm-emails.view' },
      { label: 'Campaigns', path: '/crm/campaigns', requiredPermission: 'crm-campaigns.view' },
      { label: 'Lead Magnets', path: '/crm/lead-magnets', requiredPermission: 'crm-lead-magnets.view' },
      { label: 'Customers', path: '/crm/customers', requiredPermission: 'crm-customer-services.view' },
      { label: 'Services', path: '/crm/services', requiredPermission: 'crm-services.view' },
      { label: 'Staff', path: '/crm/staff', requiredPermission: 'crm-reports.view' },
      { label: 'Analytics', path: '/crm/analytics', requiredPermission: 'crm-reports.view' },
      { label: 'Reports', path: '/crm/reports', requiredPermission: 'crm-reports.view' },
    ],
  },
  {
    label: 'Sales',
    path: '/sales',
    icon: ShoppingCart,
    children: [
      { label: 'POS', path: '/pos', requiredPermission: 'sales.create', description: 'Ring up sales at the till' },
      { label: 'Receipts', path: '/receipts', requiredPermission: 'sales.view', description: 'Completed till sales, voids and refunds' },
      { label: 'Invoices', path: '/invoices', requiredPermission: 'invoices.view', description: 'Bill customers and record their payments' },
      { label: 'Quotations', path: '/quotations', requiredPermission: 'quotations.view', description: 'Price offers to customers' },
      { label: 'Customers', path: '/customers', requiredPermission: 'customers.view', description: 'Who you sell to, and their statements' },
    ],
  },
  {
    label: 'Procurement',
    path: '/procurement',
    icon: Truck,
    children: [
      { label: 'Suppliers', path: '/suppliers', requiredPermission: 'suppliers.view', description: 'Who you buy from, and their statements' },
      { label: 'Requests for Quotation', path: '/rfqs', requiredPermission: 'purchase-orders.view', description: 'Ask suppliers for prices and compare quotes' },
      { label: 'Purchase Orders', path: '/purchase-orders', requiredPermission: 'purchase-orders.view', description: 'Raise, submit and approve orders' },
      { label: 'Goods Received Notes', path: '/goods-received-notes', requiredPermission: 'goods-received-notes.view', description: 'Record goods as they arrive' },
      { label: 'Supplier Bills', path: '/supplier-bills', requiredPermission: 'supplier-bills.view', description: 'Bills from suppliers and their payments' },
    ],
  },
  {
    label: 'Inventory',
    path: '/inventory',
    icon: Package,
    children: [
      { label: 'Products', path: '/products', requiredPermission: 'products.view' },
      { label: 'Categories', path: '/categories', requiredPermission: 'categories.view' },
      { label: 'Units of Measure', path: '/units-of-measure', requiredPermission: 'units-of-measure.view' },
      { label: 'Stock Transfers', path: '/stock-transfers', requiredPermission: 'stock-transfers.view' },
      { label: 'Stock Adjustments', path: '/stock-adjustments', requiredPermission: 'stock-adjustments.view' },
      { label: 'Expiry & Batches', path: '/pharmacy/expiry', requiredPermission: 'products.view', requiredModule: 'pharmacy' },
      { label: 'Warehouses', path: '/warehouses', requiredPermission: 'warehouses.view' },
    ],
  },
  {
    label: 'Logistics',
    path: '/logistics',
    icon: Route,
    children: [
      { label: 'Vehicles', path: '/vehicles', requiredPermission: 'vehicles.view' },
      { label: 'Dispatches', path: '/dispatches', requiredPermission: 'dispatches.view' },
    ],
  },
  {
    label: 'Accounting',
    path: '/accounting',
    icon: Calculator,
    children: [
      // In the order of the accounting cycle: set up, record, sub-ledgers,
      // ledgers, trial balance, financial statements, then period close.
      { label: 'Chart of Accounts', path: '/chart-of-accounts', requiredPermission: 'chart-of-accounts.view' },
      { label: 'Exchange Rates', path: '/exchange-rates', requiredPermission: 'exchange-rates.view' },
      { label: 'FX Revaluation', path: '/fx-revaluation', requiredPermission: 'journal-entries.view' },
      { label: 'Payment Requests', path: '/payment-requests', requiredPermission: 'payment-requests.view' },
      { label: 'Journal Entries', path: '/journal-entries', requiredPermission: 'journal-entries.view' },
      { label: 'Accounts Receivable', path: '/reports/receivables', requiredPermission: 'reports.view' },
      { label: 'Accounts Payable', path: '/reports/payables', requiredPermission: 'reports.view' },
      { label: 'General Ledger', path: '/reports/general-ledger', requiredPermission: 'reports.view' },
      { label: 'Trial Balance', path: '/reports/trial-balance', requiredPermission: 'reports.view' },
      { label: 'Profit & Loss', path: '/reports/profit-and-loss', requiredPermission: 'reports.view' },
      { label: 'Balance Sheet', path: '/reports/balance-sheet', requiredPermission: 'reports.view' },
      { label: 'Cash Flow', path: '/reports/cash-flow', requiredPermission: 'reports.view' },
      { label: 'Shift Report', path: '/reports/shift-report', requiredPermission: 'cash-drawer-sessions.view' },
      { label: 'Cash In / Out', path: '/reports/cash-in-out', requiredPermission: 'cash-drawer-sessions.view' },
      { label: 'Accounting Periods', path: '/accounting-periods', requiredPermission: 'accounting-periods.view' },
    ],
  },
  { label: 'Budgeting', path: '/budget-periods', icon: PiggyBank, requiredPermission: 'budget-periods.view' },
  {
    label: 'Grants',
    path: '/grants',
    icon: HandCoins,
    children: [
      { label: 'SOFs', path: '/grants', requiredPermission: 'grants.view' },
      { label: 'Donors', path: '/donors', requiredPermission: 'donors.view' },
      { label: 'Cost Centres', path: '/cost-centres', requiredPermission: 'cost-centres.view' },
    ],
  },
  { label: 'M&E', path: '/me-projects', icon: BarChart3, requiredPermission: 'me-projects.view' },
  {
    label: 'HR & Payroll',
    path: '/hr',
    icon: Users,
    children: [
      { label: 'Departments', path: '/departments', requiredPermission: 'departments.view' },
      { label: 'Employees', path: '/employees', requiredPermission: 'employees.view' },
      { label: 'Attendance', path: '/attendance', requiredPermission: 'attendance.view' },
      { label: 'Leave Requests', path: '/leave-requests', requiredPermission: 'leave-requests.view' },
      { label: 'Payroll Runs', path: '/payroll-runs', requiredPermission: 'payroll-runs.view' },
      { label: 'Salary Structures', path: '/salary-structures', requiredPermission: 'salary-structures.view' },
      { label: 'Statutory Deduction Rules', path: '/statutory-deduction-rules', requiredPermission: 'statutory-deduction-rules.view' },
    ],
  },
  {
    label: 'Assets',
    path: '/assets',
    icon: Boxes,
    children: [{ label: 'Asset Categories', path: '/asset-categories', requiredPermission: 'asset-categories.view' }],
  },
  // Every report in one full-screen place (sidebar of reports, filters, CSV/PDF/print).
  { label: 'Reports Center', path: '/reports-center', icon: FileBarChart, requiredPermission: 'reports.view' },
  {
    label: 'Settings',
    path: '/settings',
    icon: Settings,
    children: [
      { label: 'Company', path: '/settings/company', requiredPermission: 'companies.view' },
      { label: 'Branches', path: '/settings/branches', requiredPermission: 'branches.view' },
      { label: 'Users', path: '/settings/users', requiredPermission: 'users.view' },
      { label: 'Roles', path: '/settings/roles', requiredPermission: 'roles.view' },
      { label: 'Tax Rates', path: '/settings/tax-rates', requiredPermission: 'tax-rates.view' },
      { label: 'Payment Types', path: '/settings/payment-types', requiredPermission: 'payment-types.view' },
      { label: 'Payment Approvals', path: '/settings/payment-approvals', requiredPermission: 'payment-approval-rules.view' },
      { label: 'Support Tickets', path: '/settings/support-tickets', requiredPermission: 'support-tickets.view' },
    ],
  },
]
