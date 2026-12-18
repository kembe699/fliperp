export interface Supplier {
  id: number
  company_id: number
  name: string
  contact_person: string | null
  phone: string | null
  email: string | null
  address: string | null
  tax_id: string | null
  payment_terms_days: number
  is_active: boolean
  created_at: string
  updated_at: string
}

export interface SupplierStatementTransaction {
  type: 'bill' | 'payment'
  date: string
  reference_number: string | null
  debit: number
  credit: number
  running_balance: number
}

export interface SupplierStatement {
  supplier_id: number
  supplier_name: string
  closing_balance: number
  transactions: SupplierStatementTransaction[]
}

export type PurchaseOrderStatus = 'draft' | 'submitted' | 'approved' | 'partially_received' | 'received' | 'cancelled'

export interface PurchaseOrderItem {
  id: number
  product_id: number
  product_variant_id: number | null
  quantity_ordered: number
  unit_cost: number
  quantity_received: number
  grant_id?: number | null
  grant_code?: string | null
  dea_id?: number | null
  dea_code?: string | null
  project_id?: number | null
  project_code?: string | null
  cost_centre_id?: number | null
  cost_centre_code?: string | null
}

export interface PurchaseOrder {
  id: number
  company_id: number
  branch_id: number
  warehouse_id: number
  supplier_id: number
  reference_number: string
  order_date: string
  expected_delivery_date: string | null
  status: PurchaseOrderStatus
  notes: string | null
  created_by: number
  approved_by: number | null
  items: PurchaseOrderItem[]
  /** The receipts and supplier bills this order led to (on the detail view). */
  goods_received_notes?: { id: number; reference_number: string; received_date: string | null; status: string }[]
  supplier_bills?: { id: number; reference_number: string; bill_date: string | null; total_amount: number; amount_paid: number; status: string }[]
  created_at: string
  updated_at: string
}

export interface ReceivingStatusItem {
  purchase_order_item_id: number
  product_id: number
  product_variant_id: number | null
  quantity_ordered: number
  quantity_received: number
  quantity_outstanding: number
  fully_received: boolean
}

export interface ReceivingStatus {
  purchase_order_id: number
  status: PurchaseOrderStatus
  items: ReceivingStatusItem[]
}

export type GrnStatus = 'draft' | 'confirmed'
export type GrnItemCondition = 'good' | 'damaged' | 'rejected'

export interface GrnItem {
  id: number
  product_id: number
  product_variant_id: number | null
  purchase_order_item_id: number | null
  quantity_received: number
  unit_cost: number
  condition: GrnItemCondition
  batch_number?: string | null
  expiry_date?: string | null
}

export interface GoodsReceivedNote {
  id: number
  company_id: number
  purchase_order_id: number | null
  warehouse_id: number
  supplier_id: number
  reference_number: string
  received_date: string
  status: GrnStatus
  received_by: number
  notes: string | null
  items: GrnItem[]
  created_at: string
  updated_at: string
}

export type SupplierBillStatus = 'unpaid' | 'partially_paid' | 'paid' | 'overdue'

export interface SupplierBill {
  id: number
  company_id: number
  supplier_id: number
  grn_id: number | null
  purchase_order_id: number | null
  reference_number: string
  bill_date: string
  due_date: string
  subtotal: number
  tax_amount: number
  total_amount: number
  amount_paid: number
  currency_code: string
  exchange_rate: number
  balance_due: number
  status: SupplierBillStatus
  journal_entry_id: number | null
  expense_account_id?: number | null
  grant_id?: number | null
  grant_code?: string | null
  dea_id?: number | null
  dea_code?: string | null
  project_id?: number | null
  project_code?: string | null
  cost_centre_id?: number | null
  cost_centre_code?: string | null
  created_at: string
  updated_at: string
}

export interface SupplierPayment {
  id: number
  company_id: number
  supplier_id: number
  supplier_bill_id: number
  payment_date: string
  amount: number
  currency_code: string
  exchange_rate: number
  payment_type_id: number | null
  /** The cash/bank account the payment was made from. */
  account_id: number | null
  account?: { id: number; code: string; name: string } | null
  reference_number: string | null
  paid_by: number | null
  journal_entry_id: number | null
  created_at: string
  updated_at: string
}
