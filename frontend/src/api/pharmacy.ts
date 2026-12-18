import { api } from '@/lib/api'
import type { ApiResponse } from '@/types/api'

export type BatchStatus = 'expired' | 'expiring' | 'in_date' | 'no_expiry'

export interface StockBatchRow {
  id: number
  product_id: number
  product_name: string | null
  generic_name: string | null
  strength: string | null
  warehouse_id: number
  warehouse_name: string | null
  batch_number: string
  expiry_date: string | null
  days_left: number | null
  status: BatchStatus
  quantity_on_hand: number
  value: number
}

export interface BatchFilters {
  product_id?: number
  warehouse_id?: number
  status?: 'expired' | 'expiring' | 'in_date'
  within_days?: number
  search?: string
}

export async function fetchBatches(filters: BatchFilters = {}): Promise<StockBatchRow[]> {
  const { data } = await api.get<ApiResponse<StockBatchRow[]>>('/pharmacy/batches', { params: filters })
  return data.data
}

export async function writeOffBatch(batchId: number, input: { quantity?: number; reason: string }): Promise<StockBatchRow> {
  const { data } = await api.post<ApiResponse<StockBatchRow>>(`/pharmacy/batches/${batchId}/write-off`, input)
  return data.data
}

export interface PatientHistoryRow {
  sale_id: number
  reference_number: string
  sale_date: string
  status: string
  patient_name: string | null
  prescriber_name: string | null
  product_name: string
  generic_name: string | null
  strength: string | null
  quantity: number
  returned_quantity: number
  unit_name: string | null
  dosage_instructions: string | null
}

export async function fetchPatientHistory(phone: string): Promise<PatientHistoryRow[]> {
  const { data } = await api.get<ApiResponse<PatientHistoryRow[]>>('/pharmacy/patient-history', { params: { phone } })
  return data.data
}

export async function uploadPrescription(saleId: number, file: File): Promise<void> {
  const body = new FormData()
  body.append('file', file)
  await api.post(`/sales/${saleId}/prescription`, body, { headers: { 'Content-Type': 'multipart/form-data' } })
}

/** Opens a sale's prescription file (served privately through the API) in a new tab. */
export async function openPrescription(saleId: number): Promise<void> {
  const { data } = await api.get<Blob>(`/sales/${saleId}/prescription`, { responseType: 'blob' })
  const url = URL.createObjectURL(data)
  window.open(url, '_blank', 'noopener')
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}
