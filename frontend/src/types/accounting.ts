import type { ReportCurrencyInfo } from '@/types/exchangeRate'

export type ChartOfAccountType = 'asset' | 'liability' | 'equity' | 'revenue' | 'expense'

export interface ChartOfAccount {
  id: number
  company_id: number
  code: string
  name: string
  type: ChartOfAccountType
  parent_id: number | null
  is_active: boolean
  /** false for a heading: it groups other accounts and takes no postings. */
  is_postable?: boolean
  opening_balance?: number
  opening_balance_date?: string | null
  opening_balance_entry_id?: number | null
  balance?: number
  /** The one currency the account is held in (e.g. an SSP bank account); null = any. */
  currency_code?: string | null
  /** For an account held in a currency: its balance in that currency. */
  currency_balance?: number
}

export interface FxRevaluationRow {
  account_id: number
  code: string
  name: string
  type: ChartOfAccountType
  currency_code: string
  currency_balance: number
  book_value: number
  rate: number | null
  rate_date: string | null
  revalued_value: number | null
  /** Positive is a gain, negative a loss (base currency). */
  gain: number | null
}

export interface FxRevaluationPreview {
  date: string
  base_currency: string
  rows: FxRevaluationRow[]
  total_gain: number
  missing_rates: string[]
}

export type JournalEntryStatus = 'draft' | 'posted' | 'reversed'

export interface JournalEntryLine {
  id: number
  account_id: number
  account_code: string | null
  account_name: string | null
  /** Base-currency amounts (what every report uses). */
  debit: number
  credit: number
  /** Amounts in the entry's own currency. */
  transaction_debit: number
  transaction_credit: number
  description: string | null
  grant_id?: number | null
  grant_code?: string | null
  dea_id?: number | null
  dea_code?: string | null
  project_id?: number | null
  project_code?: string | null
  cost_centre_id?: number | null
  cost_centre_code?: string | null
}

export interface JournalEntry {
  id: number
  company_id: number
  branch_id: number | null
  reference_number: string
  entry_date: string
  description: string | null
  source_module: string | null
  source_id: number | null
  posted_by: number | null
  status: JournalEntryStatus
  currency_code: string
  /** Units of currency_code per 1 base unit. */
  exchange_rate: number
  lines: JournalEntryLine[]
  total_debit: number | null
  total_credit: number | null
  total_transaction_debit: number | null
  total_transaction_credit: number | null
}

export type AccountingPeriodStatus = 'open' | 'closed'

export interface AccountingPeriod {
  id: number
  company_id: number
  name: string
  start_date: string
  end_date: string
  status: AccountingPeriodStatus
  closed_by: number | null
  closed_at: string | null
}

export interface ReportAccountLine {
  account_id: number
  code: string
  name: string
  amount: number
}

export interface TrialBalanceReport {
  currency?: ReportCurrencyInfo
  from: string
  to: string
  accounts: { account_id: number; code: string; name: string; type: string; debit: number; credit: number; balance: number }[]
  total_debit: number
  total_credit: number
}

/** A heading of the chart with its accounts and sub-headings (not-for-profit statements). */
export interface StatementGroup {
  code: string
  name: string
  total: number
  accounts: ReportAccountLine[]
  groups: StatementGroup[]
}

export interface StatementSection {
  label: string
  total_label: string
  total: number
  groups: StatementGroup[]
}

/** Present only for a company whose reporting_mode is 'nonprofit'. */
export interface IncomeAndExpensesPresentation {
  mode: 'nonprofit'
  title: string
  show_cost_of_sales: boolean
  income: StatementSection
  cost_of_sales?: StatementSection
  gross_label?: string
  expenditure: StatementSection
  result_label: string
}

export interface FinancialPositionPresentation {
  mode: 'nonprofit'
  title: string
  assets: StatementSection
  liabilities: StatementSection
  net_assets: StatementSection
  surplus_label: string
  total_label: string
}

export interface ProfitAndLossReport {
  currency?: ReportCurrencyInfo
  from: string
  to: string
  revenue: { total: number; accounts: ReportAccountLine[] }
  cogs: { total: number; accounts: ReportAccountLine[] }
  gross_profit: number
  operating_expenses: { total: number; accounts: ReportAccountLine[] }
  net_profit: number
  presentation?: IncomeAndExpensesPresentation
}

export interface BalanceSheetReport {
  currency?: ReportCurrencyInfo
  as_of: string
  assets: { total: number; accounts: ReportAccountLine[] }
  liabilities: { total: number; accounts: ReportAccountLine[] }
  equity: { total: number; accounts: ReportAccountLine[]; net_income: number }
  total_liabilities_and_equity: number
  presentation?: FinancialPositionPresentation
}

export interface CashFlowReport {
  currency?: ReportCurrencyInfo
  from: string
  to: string
  categories: { source_module: string; cash_in: number; cash_out: number; net: number }[]
  net_cash_movement: number
}

export type ReportSnapshotType = 'trial-balance' | 'profit-and-loss' | 'balance-sheet' | 'general-ledger' | 'cash-flow'

export interface ReportSnapshot {
  id: number
  company_id: number
  report_type: ReportSnapshotType
  period_start: string
  period_end: string
  generated_by: number | null
  data: unknown
  generated_at: string
}

/** An automatic-posting function and the account the company uses for it (Accounting > System accounts). */
export interface SystemAccount {
  function: SystemAccountFunction
  label: string
  default_code: string
  account: Pick<ChartOfAccount, 'id' | 'code' | 'name' | 'type'> | null
}

export type SystemAccountFunction =
  | 'cash' | 'accounts_receivable' | 'inventory' | 'accumulated_depreciation' | 'accounts_payable'
  | 'statutory_deductions_payable' | 'net_salaries_payable' | 'tax_payable' | 'opening_balance_equity'
  | 'sales_revenue' | 'salary_expense' | 'depreciation_expense' | 'default_expense' | 'cost_of_sales'
  | 'cash_short_over' | 'fx_gain' | 'fx_loss'
