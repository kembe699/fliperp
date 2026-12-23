import { api } from '@/lib/api'
import type { ApiResponse, PaginatedResponse } from '@/types/api'
import type { CashDrawerMovement, CashDrawerSession, CashDrawerVarianceRecovery, CashMovementAccounts, PaymentType, PriceList, PriceListItem, TaxRate, Warehouse } from '@/types/pos'

export async function fetchPaymentTypes(): Promise<PaymentType[]> {
  const { data } = await api.get<PaginatedResponse<PaymentType>>('/payment-types', { params: { per_page: 50 } })
  return data.data
}

export async function fetchTaxRates(): Promise<TaxRate[]> {
  const { data } = await api.get<PaginatedResponse<TaxRate>>('/tax-rates', { params: { per_page: 50 } })
  return data.data
}

export async function fetchPriceLists(): Promise<PriceList[]> {
  const { data } = await api.get<PaginatedResponse<PriceList>>('/price-lists', { params: { per_page: 50 } })
  return data.data
}

export async function fetchPriceListItems(priceListId: number): Promise<PriceListItem[]> {
  const { data } = await api.get<ApiResponse<PriceListItem[]>>(`/price-lists/${priceListId}/items`)
  return data.data
}

export async function fetchWarehouses(): Promise<Warehouse[]> {
  const { data } = await api.get<PaginatedResponse<Warehouse>>('/warehouses', { params: { per_page: 50 } })
  return data.data
}

export async function fetchCurrentCashDrawerSession(): Promise<CashDrawerSession | null> {
  const { data } = await api.get<ApiResponse<CashDrawerSession | null>>('/cash-drawer/current')
  return data.data
}

export async function openCashDrawer(input: { branch_id?: number; opening_float: number }): Promise<CashDrawerSession> {
  const { data } = await api.post<ApiResponse<CashDrawerSession>>('/cash-drawer/open', input)
  return data.data
}

export async function closeCashDrawer(input: { closing_float: number }): Promise<CashDrawerSession> {
  const { data } = await api.post<ApiResponse<CashDrawerSession>>('/cash-drawer/close', input)
  return data.data
}

export interface CashDrawerSessionFilters {
  page?: number
  per_page?: number
  user_id?: number
  branch_id?: number
  status?: 'open' | 'closed'
  from?: string
  to?: string
}

export async function fetchCashDrawerSessions(filters: CashDrawerSessionFilters = {}): Promise<PaginatedResponse<CashDrawerSession>> {
  const { data } = await api.get<PaginatedResponse<CashDrawerSession>>('/cash-drawer-sessions', { params: filters })
  return data
}

export async function recordCashDrawerRecovery(
  sessionId: number,
  input: { amount: number; notes?: string },
): Promise<CashDrawerVarianceRecovery> {
  const { data } = await api.post<ApiResponse<CashDrawerVarianceRecovery>>(`/cash-drawer-sessions/${sessionId}/recoveries`, input)
  return data.data
}

export async function fetchCashMovementAccounts(): Promise<CashMovementAccounts> {
  const { data } = await api.get<ApiResponse<CashMovementAccounts>>('/cash-drawer/movement-accounts')
  return data.data
}

export async function fetchCurrentCashMovements(): Promise<CashDrawerMovement[]> {
  const { data } = await api.get<ApiResponse<CashDrawerMovement[]>>('/cash-drawer/movements')
  return data.data
}

export async function recordCashMovement(input: {
  type: 'in' | 'out'
  amount: number
  /** The currency the amount was counted in; base when left out. */
  currency_code?: string
  reason: string
  notes?: string
  account_id?: number | null
}): Promise<CashDrawerMovement> {
  const { data } = await api.post<ApiResponse<CashDrawerMovement>>('/cash-drawer/movements', input)
  return data.data
}

export interface CashMovementFilters {
  page?: number
  per_page?: number
  type?: 'in' | 'out'
  user_id?: number
  branch_id?: number
  from?: string
  to?: string
  search?: string
}

export type CashMovementReport = PaginatedResponse<CashDrawerMovement> & { totals: { cash_in: number; cash_out: number } }

export async function fetchCashMovements(filters: CashMovementFilters = {}): Promise<CashMovementReport> {
  const { data } = await api.get<CashMovementReport>('/cash-drawer-movements', { params: filters })
  return data
}
