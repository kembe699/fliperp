import { api } from '@/lib/api'
import type { ApiResponse, PaginatedResponse } from '@/types/api'
import type { CreateSaleInput, Sale, SalePayment, SaleStatus } from '@/types/sale'

export interface SaleFilters {
  page?: number
  per_page?: number
  status?: SaleStatus
  branch_id?: number
  served_by?: number
  payment_type_id?: number
  search?: string
  from?: string
  to?: string
  cash_drawer_session_id?: number
}

export async function fetchSales(filters: SaleFilters): Promise<PaginatedResponse<Sale>> {
  const { data } = await api.get<PaginatedResponse<Sale>>('/sales', { params: filters })
  return data
}

export async function createSale(input: CreateSaleInput): Promise<Sale> {
  const { data } = await api.post<ApiResponse<Sale>>('/sales', input)
  return data.data
}

export async function updateSale(id: number, input: Partial<CreateSaleInput>): Promise<Sale> {
  const { data } = await api.put<ApiResponse<Sale>>(`/sales/${id}`, input)
  return data.data
}

export async function fetchHeldSales(): Promise<Sale[]> {
  const { data } = await api.get<ApiResponse<Sale[]>>('/sales/held')
  return data.data
}

export async function fetchSale(id: number): Promise<Sale> {
  const { data } = await api.get<ApiResponse<Sale>>(`/sales/${id}`)
  return data.data
}

export async function addSalePayment(
  saleId: number,
  input: { payment_type_id: number; amount: number; reference_number?: string },
): Promise<SalePayment> {
  const { data } = await api.post<ApiResponse<SalePayment>>(`/sales/${saleId}/payments`, input)
  return data.data
}

/** Completes a held sale. Payments sent here replace any the sale already has, in one step on the server. */
export async function completeSale(saleId: number, payments?: { payment_type_id: number; amount: number }[]): Promise<Sale> {
  const { data } = await api.post<ApiResponse<Sale>>(`/sales/${saleId}/complete`, payments ? { payments } : undefined)
  return data.data
}

/** Cancels a held (parked) sale: nothing was taken for it, so it just leaves the held list. */
export async function cancelHeldSale(saleId: number): Promise<Sale> {
  const { data } = await api.post<ApiResponse<Sale>>(`/sales/${saleId}/cancel`)
  return data.data
}

export async function voidSale(saleId: number): Promise<Sale> {
  const { data } = await api.post<ApiResponse<Sale>>(`/sales/${saleId}/void`)
  return data.data
}

export async function refundSale(saleId: number): Promise<Sale> {
  const { data } = await api.post<ApiResponse<Sale>>(`/sales/${saleId}/refund`)
  return data.data
}

export async function deleteSale(saleId: number): Promise<void> {
  await api.delete(`/sales/${saleId}`)
}

export interface PublicSaleVerification {
  reference_number: string
  sale_date: string
  total_amount: number
  currency_code: string
  status: string
  company_name: string | null
}

/** Unauthenticated — backs the receipt QR code, scanned with no login. */
export async function verifySalePublic(saleId: number): Promise<PublicSaleVerification> {
  const { data } = await api.get<ApiResponse<PublicSaleVerification>>(`/public/sales/${saleId}/verify`)
  return data.data
}

export interface SaleReturnInput {
  items: { sale_item_id: number; quantity: number }[]
  reason?: string
  restock: boolean
  payment_type_id: number
}

export interface SaleReturnRecord {
  id: number
  reference_number: string
  return_date: string
  reason: string | null
  restock: boolean
  refund_amount: number
  payment_type: string | null
  processed_by: string | null
  items: { sale_item_id: number; product_name: string | null; quantity: number; amount: number }[]
}

/** Returns part of a completed sale and refunds it. */
export async function returnSaleItems(saleId: number, input: SaleReturnInput): Promise<{ reference_number: string; refund_amount: number; sale: Sale }> {
  const { data } = await api.post<ApiResponse<{ reference_number: string; refund_amount: number; sale: Sale }>>(`/sales/${saleId}/returns`, input)
  return data.data
}

export async function fetchSaleReturns(saleId: number): Promise<SaleReturnRecord[]> {
  const { data } = await api.get<ApiResponse<SaleReturnRecord[]>>(`/sales/${saleId}/returns`)
  return data.data
}
