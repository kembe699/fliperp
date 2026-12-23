import type { ComponentType } from 'react'
import type { LucideIcon } from 'lucide-react'
import {
  Activity,
  BadgePercent,
  CalendarX,
  PackageX,
  ShieldAlert,
  Stethoscope,
  ArrowLeftRight,
  BookOpen,
  Boxes,
  Building2,
  CalendarDays,
  ClipboardCheck,
  ClipboardList,
  Clock,
  Coins,
  FileBarChart,
  FileSignature,
  FileText,
  HandCoins,
  Handshake,
  LayoutDashboard,
  Landmark,
  ListChecks,
  PackageSearch,
  Percent,
  PieChart,
  PiggyBank,
  Receipt,
  Scale,
  ShoppingCart,
  Target,
  TrendingDown,
  TrendingUp,
  Truck,
  UserCheck,
  Users,
  Wallet,
  Waves,
} from 'lucide-react'

import { TrialBalanceReportPage } from '@/pages/accounting/TrialBalanceReportPage'
import { ProfitAndLossReportPage } from '@/pages/accounting/ProfitAndLossReportPage'
import { BalanceSheetReportPage } from '@/pages/accounting/BalanceSheetReportPage'
import { CashFlowReportPage } from '@/pages/accounting/CashFlowReportPage'
import { ShiftReportPage } from '@/pages/accounting/ShiftReportPage'
import { CashMovementsReportPage } from '@/pages/accounting/CashMovementsReportPage'
import { ReceivablesPage } from '@/pages/accounting/ReceivablesPage'
import { PayablesPage } from '@/pages/accounting/PayablesPage'
import { CrmReportsPage } from '@/pages/crm/CrmReportsPage'
import { fetchBudgetPeriods } from '@/api/budgeting'
import { SofGrantReportPage } from './SofGrantReportPage'


export interface Option {
  value: string
  label: string
}

interface Base {
  id: string
  label: string
  desc: string
  group: string
  icon: LucideIcon
  /** Permission needed to see it in the sidebar (reports.view when not set). */
  permission?: string
}

/** A report served by /reports/center/{report}: filters plus one table. */
export interface CenterEntry extends Base {
  kind: 'center'
  report: string
  groupBy?: Option[]
  source?: Option[]
  /** allLabel names the default (no filter) choice, "All" when not set. */
  status?: { label: string; options: Option[]; allLabel?: string }
  /** Stock on hand is "as at now": no date range. */
  noDates?: boolean
  /** Offer an account type filter (asset, liability, …). */
  accountType?: boolean
  /** Pick the one record the report is about (sent as ref_id); latestLabel names "let the server choose". */
  picker?: { label: string; latestLabel: string; load: () => Promise<Option[]> }
}

/** An existing accounting report page, shown inside the Reports Center. */
export interface PageEntry extends Base {
  kind: 'page'
  component: ComponentType
}

export type CatalogEntry = CenterEntry | PageEntry

export const GROUPS = [
  'Overview', 'Accounting', 'Revenue & Sales', 'Expenses & Purchases', 'Budgets & Grants', 'Inventory', 'Pharmacy', 'Assets & Logistics', 'Human Resources', 'CRM', 'Administration',
]

const SOURCES: Option[] = [
  { value: 'all', label: 'POS sales and invoices' },
  { value: 'pos', label: 'POS sales only' },
  { value: 'invoice', label: 'Invoices only' },
]

/**
 * The general ledger (every journal entry, opening to its lines). The same
 * report as Accounting > General Ledger, listed in the Reports Center too.
 */
export const GENERAL_LEDGER: CenterEntry = {
    kind: 'center', id: 'general-ledger', report: 'general-ledger', label: 'General Ledger', desc: 'Every journal entry — open a line to see its accounts', group: 'Accounting', icon: BookOpen,
    accountType: true,
    status: { label: 'Status', allLabel: 'Posted & reversed', options: [{ value: 'posted', label: 'Posted' }, { value: 'reversed', label: 'Reversed' }, { value: 'draft', label: 'Draft' }, { value: 'all', label: 'Every status' }] },
  }


export const CATALOG: CatalogEntry[] = [
  { kind: 'center', id: 'overview', report: 'overview', label: 'Business Overview', desc: 'Revenue, profit, cash, what is owed, and the trend', group: 'Overview', icon: LayoutDashboard },

  // The financial statements and ledgers — the same pages as the Accounting menu.
  { kind: 'page', id: 'trial-balance', label: 'Trial Balance', desc: 'Every account\'s debit and credit balance', group: 'Accounting', icon: Scale, component: TrialBalanceReportPage },
  { kind: 'page', id: 'profit-and-loss', label: 'Profit & Loss', desc: 'Income, cost of sales, expenses and profit', group: 'Accounting', icon: FileBarChart, component: ProfitAndLossReportPage },
  { kind: 'page', id: 'balance-sheet', label: 'Balance Sheet', desc: 'Assets, liabilities and equity at a date', group: 'Accounting', icon: Landmark, component: BalanceSheetReportPage },
  { kind: 'page', id: 'cash-flow', label: 'Cash Flow', desc: 'Cash in and out: operating, investing, financing', group: 'Accounting', icon: Waves, component: CashFlowReportPage },
  GENERAL_LEDGER,
  { kind: 'page', id: 'receivables', label: 'Accounts Receivable', desc: 'What customers owe, aged', group: 'Accounting', icon: Receipt, component: ReceivablesPage },
  { kind: 'page', id: 'payables', label: 'Accounts Payable', desc: 'What we owe suppliers, aged', group: 'Accounting', icon: Wallet, component: PayablesPage },
  {
    kind: 'center', id: 'tax', report: 'tax', label: 'Tax / VAT', desc: 'Tax charged on sales against tax paid on purchases', group: 'Accounting', icon: Percent,
    groupBy: [{ value: 'month', label: 'By month' }, { value: 'type', label: 'By type' }, { value: 'party', label: 'By customer / supplier' }, { value: 'document', label: 'Every document' }],
  },

  {
    kind: 'center', id: 'revenue-accounts', report: 'revenue-accounts', label: 'Revenue by Account', desc: 'Every revenue account in the chart of accounts and what it earned', group: 'Revenue & Sales', icon: Landmark,
    groupBy: [{ value: 'account', label: 'By account' }, { value: 'month', label: 'By account and month' }],
  },
  {
    kind: 'center', id: 'revenue', report: 'revenue', label: 'Sales & Revenue', desc: 'Revenue earned from POS sales and invoices, net of tax', group: 'Revenue & Sales', icon: TrendingUp,
    groupBy: [
      { value: 'customer', label: 'By customer' }, { value: 'product', label: 'By product' }, { value: 'category', label: 'By category' },
      { value: 'branch', label: 'By branch' }, { value: 'staff', label: 'By staff member' }, { value: 'day', label: 'By day' },
      { value: 'month', label: 'By month' }, { value: 'document', label: 'Every sale and invoice' },
    ],
    source: SOURCES,
  },
  {
    kind: 'center', id: 'collections', report: 'collections', label: 'Collections', desc: 'Money received from POS sales and invoice payments', group: 'Revenue & Sales', icon: HandCoins,
    groupBy: [
      { value: 'method', label: 'By payment method' }, { value: 'staff', label: 'By staff member' }, { value: 'customer', label: 'By customer' },
      { value: 'day', label: 'By day' }, { value: 'month', label: 'By month' }, { value: 'document', label: 'Every payment' },
    ],
    source: SOURCES,
  },
  {
    kind: 'center', id: 'quotations', report: 'quotations', label: 'Quotations', desc: 'Quotations issued and how many became invoices', group: 'Revenue & Sales', icon: FileText, permission: 'quotations.view',
    groupBy: [{ value: 'customer', label: 'By customer' }, { value: 'status', label: 'By status' }, { value: 'staff', label: 'By staff member' }, { value: 'month', label: 'By month' }, { value: 'document', label: 'Every quotation' }],
    status: { label: 'Status', options: [{ value: 'draft', label: 'Draft' }, { value: 'sent', label: 'Sent' }, { value: 'accepted', label: 'Accepted' }, { value: 'rejected', label: 'Rejected' }, { value: 'expired', label: 'Expired' }, { value: 'converted', label: 'Converted' }] },
  },
  { kind: 'page', id: 'shift-report', label: 'Shift Report', desc: 'One cash drawer shift: sales, payments and the count', group: 'Revenue & Sales', icon: Clock, component: ShiftReportPage, permission: 'cash-drawer-sessions.view' },
  { kind: 'page', id: 'cash-in-out', label: 'Cash In / Out', desc: 'Daily expenses taken from the tills (breakfast, transport…) and cash put in', group: 'Revenue & Sales', icon: Coins, component: CashMovementsReportPage, permission: 'cash-drawer-sessions.view' },
  {
    kind: 'center', id: 'cash-drawers', report: 'cash-drawers', label: 'Cash Drawer Variances', desc: 'Shortages and overages per shift, and what was recovered', group: 'Revenue & Sales', icon: Coins, permission: 'cash-drawer-sessions.view',
    groupBy: [{ value: 'cashier', label: 'By cashier' }, { value: 'branch', label: 'By branch' }, { value: 'month', label: 'By month' }, { value: 'document', label: 'Every shift' }],
    status: { label: 'Status', options: [{ value: 'open', label: 'Open' }, { value: 'closed', label: 'Closed' }] },
  },

  {
    kind: 'center', id: 'expense-accounts', report: 'expense-accounts', label: 'Expenses by Account', desc: 'Every expense account, cost of sales and operating costs', group: 'Expenses & Purchases', icon: TrendingDown,
    groupBy: [{ value: 'account', label: 'By account' }, { value: 'month', label: 'By account and month' }],
  },
  {
    kind: 'center', id: 'purchase-orders', report: 'purchase-orders', label: 'Purchase Orders', desc: 'Ordered, received, still to receive, and billed', group: 'Expenses & Purchases', icon: ClipboardList, permission: 'purchase-orders.view',
    groupBy: [{ value: 'supplier', label: 'By supplier' }, { value: 'status', label: 'By status' }, { value: 'month', label: 'By month' }, { value: 'document', label: 'Every order' }],
    status: { label: 'Status', options: [{ value: 'draft', label: 'Draft' }, { value: 'submitted', label: 'Submitted' }, { value: 'approved', label: 'Approved' }, { value: 'partially_received', label: 'Partly received' }, { value: 'received', label: 'Received' }, { value: 'cancelled', label: 'Cancelled' }] },
  },
  {
    kind: 'center', id: 'purchases', report: 'purchases', label: 'Purchases (Supplier Bills)', desc: 'What was bought, from whom, and what is still owed', group: 'Expenses & Purchases', icon: ShoppingCart,
    groupBy: [{ value: 'supplier', label: 'By supplier' }, { value: 'status', label: 'By status' }, { value: 'month', label: 'By month' }, { value: 'document', label: 'Every bill' }],
    status: { label: 'Status', options: [{ value: 'unpaid', label: 'Unpaid' }, { value: 'partially_paid', label: 'Partly paid' }, { value: 'paid', label: 'Paid' }, { value: 'overdue', label: 'Overdue' }] },
  },
  {
    kind: 'center', id: 'supplier-payments', report: 'supplier-payments', label: 'Supplier Payments', desc: 'Money paid to suppliers', group: 'Expenses & Purchases', icon: Coins,
    groupBy: [{ value: 'supplier', label: 'By supplier' }, { value: 'method', label: 'By payment method' }, { value: 'staff', label: 'By staff member' }, { value: 'month', label: 'By month' }, { value: 'document', label: 'Every payment' }],
  },
  {
    kind: 'center', id: 'payment-requests', report: 'payment-requests', label: 'Payment Requests', desc: 'Every request, where it is in approval, and how long approval took', group: 'Expenses & Purchases', icon: ClipboardCheck, permission: 'payment-requests.view',
    groupBy: [{ value: 'document', label: 'Every request' }, { value: 'status', label: 'By status' }, { value: 'payee', label: 'By payee' }, { value: 'requester', label: 'By who raised it' }, { value: 'grant', label: 'By SOF' }, { value: 'month', label: 'By month' }],
    status: {
      label: 'Status',
      options: [
        { value: 'draft', label: 'Draft' }, { value: 'submitted', label: 'Submitted' }, { value: 'partially_approved', label: 'Partly approved' },
        { value: 'approved', label: 'Approved (to pay)' }, { value: 'paid', label: 'Paid' }, { value: 'rejected', label: 'Rejected' }, { value: 'cancelled', label: 'Cancelled' },
      ],
    },
  },

  {
    kind: 'center', id: 'budget-vs-actual', report: 'budget-vs-actual', label: 'Budget vs Actual', desc: 'Each budget line against what the ledger shows was spent', group: 'Budgets & Grants', icon: Target, permission: 'budget-periods.view', noDates: true,
    groupBy: [{ value: 'line', label: 'Every budget line' }, { value: 'account', label: 'By account' }],
    picker: {
      label: 'Budget period',
      latestLabel: 'Latest budget period',
      load: async () => (await fetchBudgetPeriods({ per_page: 100 })).data.map((p) => ({ value: String(p.id), label: `${p.name} (${p.start_date} – ${p.end_date})` })),
    },
  },
  {
    kind: 'center', id: 'grants', report: 'grants', label: 'Grants (SOF) Summary', desc: 'Every SOF: award, spend to date, what is left', group: 'Budgets & Grants', icon: PiggyBank, permission: 'grants.view', noDates: true,
    status: { label: 'Status', options: [{ value: 'active', label: 'Active' }, { value: 'closed', label: 'Closed' }] },
  },
  { kind: 'page', id: 'sof-report', label: 'SOF Grant Report', desc: 'One SOF: donor budget against spend, per account and DEA', group: 'Budgets & Grants', icon: PieChart, component: SofGrantReportPage, permission: 'grants.view' },

  {
    kind: 'center', id: 'stock', report: 'stock', label: 'Stock on Hand & Valuation', desc: 'What is in stock now, at cost and at selling price', group: 'Inventory', icon: Boxes, noDates: true,
    groupBy: [{ value: 'product', label: 'By product' }, { value: 'warehouse', label: 'By warehouse' }, { value: 'category', label: 'By category' }],
    status: { label: 'Show', options: [{ value: 'low', label: 'At or below reorder level' }] },
  },
  {
    kind: 'center', id: 'stock-movements', report: 'stock-movements', label: 'Stock Movements', desc: 'Stock in and out: purchases, sales, adjustments, transfers', group: 'Inventory', icon: PackageSearch,
    groupBy: [{ value: 'product', label: 'By product' }, { value: 'type', label: 'By movement type' }, { value: 'warehouse', label: 'By warehouse' }, { value: 'document', label: 'Every movement' }],
    status: {
      label: 'Movement',
      options: [
        { value: 'purchase', label: 'Purchase' }, { value: 'sale', label: 'Sale' }, { value: 'adjustment', label: 'Adjustment' },
        { value: 'transfer_in', label: 'Transfer in' }, { value: 'transfer_out', label: 'Transfer out' }, { value: 'return', label: 'Return' },
      ],
    },
  },
  {
    kind: 'center', id: 'stock-adjustments', report: 'stock-adjustments', label: 'Stock Adjustments', desc: 'Counted vs system stock: what was found and what was lost', group: 'Inventory', icon: ListChecks, permission: 'stock-adjustments.view',
    groupBy: [{ value: 'document', label: 'Every line' }, { value: 'reason', label: 'By reason' }, { value: 'product', label: 'By product' }, { value: 'warehouse', label: 'By warehouse' }],
    status: { label: 'Status', options: [{ value: 'draft', label: 'Draft' }, { value: 'approved', label: 'Approved' }] },
  },
  {
    kind: 'center', id: 'stock-transfers', report: 'stock-transfers', label: 'Stock Transfers', desc: 'Stock moved between warehouses, at cost', group: 'Inventory', icon: ArrowLeftRight, permission: 'stock-transfers.view',
    groupBy: [{ value: 'route', label: 'By route (from → to)' }, { value: 'product', label: 'By product' }, { value: 'status', label: 'By status' }, { value: 'document', label: 'Every line' }],
    status: { label: 'Status', options: [{ value: 'pending', label: 'Pending' }, { value: 'in_transit', label: 'In transit' }, { value: 'completed', label: 'Completed' }, { value: 'cancelled', label: 'Cancelled' }] },
  },

  {
    kind: 'center', id: 'expiry', report: 'expiry', label: 'Stock Expiry', desc: 'Every batch with its expiry date, value at cost and days left', group: 'Pharmacy', icon: CalendarX, permission: 'products.view', noDates: true,
    groupBy: [{ value: 'document', label: 'Every batch' }, { value: 'status', label: 'By status' }, { value: 'product', label: 'By medicine' }, { value: 'warehouse', label: 'By warehouse' }, { value: 'month', label: 'By expiry month' }],
    status: { label: 'Show', options: [{ value: 'expired', label: 'Expired' }, { value: 'expiring', label: 'Expiring within 90 days' }, { value: 'in_date', label: 'In date' }] },
  },
  {
    kind: 'center', id: 'controlled-drugs', report: 'controlled-drugs', label: 'Controlled Drugs Register', desc: 'Every controlled medicine sold: patient, prescriber and prescription number', group: 'Pharmacy', icon: ShieldAlert, permission: 'sales.view',
    groupBy: [{ value: 'document', label: 'Every sale line' }, { value: 'product', label: 'By medicine' }, { value: 'prescriber', label: 'By prescriber' }, { value: 'patient', label: 'By patient' }, { value: 'staff', label: 'By staff member' }],
  },
  {
    kind: 'center', id: 'prescriptions', report: 'prescriptions', label: 'Prescription Sales', desc: 'Prescription-only medicine sold, with the prescriber', group: 'Pharmacy', icon: Stethoscope, permission: 'sales.view',
    groupBy: [{ value: 'document', label: 'Every sale line' }, { value: 'product', label: 'By medicine' }, { value: 'prescriber', label: 'By prescriber' }, { value: 'patient', label: 'By patient' }, { value: 'staff', label: 'By staff member' }],
  },
  {
    kind: 'center', id: 'margins', report: 'margins', label: 'Margin per Medicine', desc: 'Sales, cost and profit per medicine, net of returns', group: 'Pharmacy', icon: BadgePercent, permission: 'sales.view',
    groupBy: [{ value: 'product', label: 'By medicine' }, { value: 'category', label: 'By category' }],
  },
  {
    kind: 'center', id: 'dead-stock', report: 'dead-stock', label: 'Dead Stock', desc: 'Medicine in stock that did not sell in the period', group: 'Pharmacy', icon: PackageX, permission: 'products.view',
  },

  {
    kind: 'center', id: 'assets', report: 'assets', label: 'Fixed Asset Register', desc: 'Cost, depreciation and book value as at the To date', group: 'Assets & Logistics', icon: Building2, permission: 'assets.view',
    groupBy: [{ value: 'document', label: 'Every asset' }, { value: 'category', label: 'By category' }, { value: 'branch', label: 'By branch' }, { value: 'status', label: 'By status' }],
    status: { label: 'Status', options: [{ value: 'in_use', label: 'In use' }, { value: 'in_storage', label: 'In storage' }, { value: 'under_maintenance', label: 'Under maintenance' }, { value: 'disposed', label: 'Disposed' }] },
  },
  {
    kind: 'center', id: 'dispatches', report: 'dispatches', label: 'Dispatches', desc: 'Deliveries by vehicle and status, with the latest tracking', group: 'Assets & Logistics', icon: Truck, permission: 'dispatches.view',
    groupBy: [{ value: 'vehicle', label: 'By vehicle' }, { value: 'status', label: 'By status' }, { value: 'source', label: 'By what it was for' }, { value: 'month', label: 'By month' }, { value: 'document', label: 'Every dispatch' }],
    status: { label: 'Status', options: [{ value: 'pending', label: 'Pending' }, { value: 'in_transit', label: 'In transit' }, { value: 'delivered', label: 'Delivered' }, { value: 'cancelled', label: 'Cancelled' }] },
  },


  {
    kind: 'center', id: 'payroll', report: 'payroll', label: 'Payroll Summary', desc: 'Gross pay, deductions and net pay of processed payroll runs', group: 'Human Resources', icon: Users,
    groupBy: [{ value: 'employee', label: 'By employee' }, { value: 'department', label: 'By department' }, { value: 'run', label: 'By payroll run' }],
  },
  {
    kind: 'center', id: 'employees', report: 'employees', label: 'Employees & Headcount', desc: 'Who works here now, by department, branch or type', group: 'Human Resources', icon: UserCheck, permission: 'employees.view', noDates: true,
    groupBy: [
      { value: 'department', label: 'By department' }, { value: 'branch', label: 'By branch' }, { value: 'position', label: 'By position' },
      { value: 'type', label: 'By employment type' }, { value: 'status', label: 'By status' }, { value: 'document', label: 'Every employee' },
    ],
    status: { label: 'Status', options: [{ value: 'active', label: 'Active' }, { value: 'on_leave', label: 'On leave' }, { value: 'terminated', label: 'Left' }] },
  },
  {
    kind: 'center', id: 'leave', report: 'leave', label: 'Leave', desc: 'Leave requested and approved in the period', group: 'Human Resources', icon: CalendarDays, permission: 'leave-requests.view',
    groupBy: [{ value: 'employee', label: 'By employee' }, { value: 'type', label: 'By leave type' }, { value: 'department', label: 'By department' }, { value: 'status', label: 'By status' }, { value: 'document', label: 'Every request' }],
    status: { label: 'Status', options: [{ value: 'pending', label: 'Pending' }, { value: 'approved', label: 'Approved' }, { value: 'rejected', label: 'Rejected' }] },
  },
  {
    kind: 'center', id: 'attendance', report: 'attendance', label: 'Attendance', desc: 'Days present, late, absent, and hours worked', group: 'Human Resources', icon: Clock, permission: 'attendance.view',
    groupBy: [{ value: 'employee', label: 'By employee' }, { value: 'department', label: 'By department' }, { value: 'day', label: 'By day' }, { value: 'document', label: 'Every record' }],
    status: { label: 'Status', options: [{ value: 'present', label: 'Present' }, { value: 'late', label: 'Late' }, { value: 'absent', label: 'Absent' }, { value: 'on_leave', label: 'On leave' }] },
  },
  {
    kind: 'center', id: 'contracts', report: 'contracts', label: 'Employment Contracts', desc: 'Contracts in force, soonest ending first', group: 'Human Resources', icon: FileSignature, permission: 'employee-contracts.view',
    groupBy: [{ value: 'document', label: 'Every contract' }, { value: 'type', label: 'By contract type' }, { value: 'department', label: 'By department' }, { value: 'status', label: 'By status' }],
    status: { label: 'Status', options: [{ value: 'draft', label: 'Draft' }, { value: 'generated', label: 'Generated' }, { value: 'signed', label: 'Signed' }] },
  },

  { kind: 'page', id: 'crm-reports', label: 'CRM Reports', desc: 'Leads, deals, staff performance and trends', group: 'CRM', icon: Handshake, component: CrmReportsPage, permission: 'crm-reports.view' },

  {
    kind: 'center', id: 'audit', report: 'audit', label: 'Staff Activity / Audit Log', desc: 'Who did what, and when', group: 'Administration', icon: Activity,
    groupBy: [{ value: 'document', label: 'Every action' }, { value: 'user', label: 'By user' }, { value: 'module', label: 'By module' }, { value: 'action', label: 'By action' }],
  },
]

export const findEntry = (id: string | undefined) => CATALOG.find((entry) => entry.id === id)

/**
 * The module(s) each report belongs to (same list as the server's
 * ReportsCenterService::MODULES): it is listed when at least one is switched
 * on for the company. Reports not listed are for every company.
 */
const ENTRY_MODULES: Record<string, string[]> = {
  'general-ledger': ['accounting'], 'trial-balance': ['accounting'], 'profit-and-loss': ['accounting'], 'balance-sheet': ['accounting'],
  'cash-flow': ['accounting'], tax: ['accounting'], 'revenue-accounts': ['accounting'], 'expense-accounts': ['accounting'], 'payment-requests': ['accounting'],
  receivables: ['sales'], revenue: ['sales'], collections: ['sales'], quotations: ['sales'], 'shift-report': ['sales'], 'cash-in-out': ['sales'], 'cash-drawers': ['sales'],
  payables: ['procurement'], 'purchase-orders': ['procurement'], purchases: ['procurement'], 'supplier-payments': ['procurement'],
  stock: ['inventory'], 'stock-movements': ['inventory'], 'stock-adjustments': ['inventory'], 'stock-transfers': ['inventory'],
  payroll: ['hr'], employees: ['hr'], leave: ['hr'], attendance: ['hr'], contracts: ['hr'],
  assets: ['assets'], dispatches: ['logistics'],
  'budget-vs-actual': ['budgeting'], grants: ['grants'], 'sof-report': ['grants'],
  'crm-reports': ['crm'],
  expiry: ['pharmacy'], 'controlled-drugs': ['pharmacy'], prescriptions: ['pharmacy'], margins: ['pharmacy'], 'dead-stock': ['pharmacy'],
}

/** Whether the company's modules include this report. */
export function entryEnabled(entry: CatalogEntry, hasModule: (key: string) => boolean): boolean {
  const modules = ENTRY_MODULES[entry.id]
  return !modules || modules.some(hasModule)
}
