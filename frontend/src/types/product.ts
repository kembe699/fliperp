export interface Product {
  id: number
  company_id: number
  category_id: number
  name: string
  sku: string | null
  barcode: string | null
  description: string | null
  unit_of_measure_id: number
  /** The base unit's name (e.g. "Tablet"), when the list loaded it. */
  unit_of_measure_name?: string | null
  cost_price: number
  selling_price: number
  tax_rate_id: number | null
  reorder_level: number
  is_active: boolean
  image_url: string | null
  track_inventory: boolean
  // Pharmacy module
  generic_name?: string | null
  strength?: string | null
  dosage_form?: string | null
  manufacturer?: string | null
  requires_prescription?: boolean
  is_controlled?: boolean
  track_batches?: boolean
  default_dosage?: string | null
  /** Pack sizes the product is also sold in (factor = base units per pack). */
  units?: ProductUnit[]
  created_at: string
  updated_at: string
}

export interface ProductUnit {
  id?: number
  name: string
  factor: number
  selling_price: number
  barcode: string | null
}

export interface StockLevel {
  id: number
  product_id: number
  product_name: string
  product_sku: string | null
  reorder_level: number
  product_variant_id: number | null
  warehouse_id: number
  warehouse_name: string
  quantity_on_hand: number
  quantity_reserved: number
  is_low_stock: boolean
  updated_at: string
}
