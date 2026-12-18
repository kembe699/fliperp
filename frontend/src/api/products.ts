import { api } from '@/lib/api'
import type { PaginatedResponse } from '@/types/api'
import type { Product, StockLevel } from '@/types/product'

/** Every page of a list endpoint (the till needs the whole catalogue, not the first page). */
async function fetchAllPages<T>(url: string, params: Record<string, unknown>, perPage = 200): Promise<T[]> {
  const rows: T[] = []
  for (let page = 1; page <= 50; page++) {
    const { data } = await api.get<PaginatedResponse<T>>(url, { params: { ...params, per_page: perPage, page } })
    rows.push(...data.data)
    if (page >= (data.meta?.last_page ?? 1)) break
  }
  return rows
}

export async function fetchActiveProducts(params: { category_id?: number; search?: string } = {}): Promise<Product[]> {
  return fetchAllPages<Product>('/products', { ...params, is_active: true })
}

export async function fetchStockLevels(warehouseId?: number): Promise<StockLevel[]> {
  return fetchAllPages<StockLevel>('/stock-levels', { warehouse_id: warehouseId })
}

export interface Category {
  id: number
  company_id: number
  name: string
  parent_id: number | null
  is_active: boolean
}

export async function fetchCategories(): Promise<Category[]> {
  const { data } = await api.get<PaginatedResponse<Category>>('/categories', { params: { per_page: 100 } })
  return data.data
}
