import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { FileText, Printer, Undo2 } from 'lucide-react'
import { toast } from 'sonner'

import { fetchSale } from '@/api/sales'
import { fetchActiveProducts } from '@/api/products'
import { fetchCustomers } from '@/api/customers'
import { fetchUsers } from '@/api/settings'
import { fetchPaymentTypes } from '@/api/pos'
import { formatCurrency } from '@/lib/currency'
import { formatDate } from '@/lib/format'
import { printPdf } from '@/lib/pdf-print'
import { openPrescription } from '@/api/pharmacy'
import { usePermissions } from '@/hooks/use-permissions'
import { useModules } from '@/hooks/use-modules'
import { SaleReturnDialog } from '@/pages/receipts/SaleReturnDialog'
import { Button } from '@/components/ui/button'

import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { FlipLoaderBlock } from '@/components/brand/FlipLoader'

interface SaleDetailDialogProps {
  saleId: number | null
  onOpenChange: (open: boolean) => void
}

export function SaleDetailDialog({ saleId, onOpenChange }: SaleDetailDialogProps) {
  const { data: sale, isLoading } = useQuery({ queryKey: ['sale', saleId], queryFn: () => fetchSale(saleId!), enabled: !!saleId })
  const { data: products } = useQuery({ queryKey: ['products-all'], queryFn: () => fetchActiveProducts(), enabled: !!saleId })
  const { data: customersPage } = useQuery({ queryKey: ['customers-all'], queryFn: () => fetchCustomers({ per_page: 100 }), enabled: !!saleId })
  const { data: usersPage } = useQuery({ queryKey: ['users-all'], queryFn: () => fetchUsers({ per_page: 100 }), enabled: !!saleId })
  const { data: paymentTypes } = useQuery({ queryKey: ['payment-types'], queryFn: fetchPaymentTypes, enabled: !!saleId })

  const productName = (id: number) => products?.find((p) => p.id === id)?.name ?? `Product #${id}`
  const customerName = (id: number | null) => (id ? customersPage?.data.find((c) => c.id === id)?.name ?? `#${id}` : 'Walk-in Customer')
  const cashierName = (id: number) => usersPage?.data.find((u) => u.id === id)?.name ?? `#${id}`
  const paymentTypeName = (id: number) => paymentTypes?.find((t) => t.id === id)?.name ?? `#${id}`
  const { can } = usePermissions()
  const { hasModule } = useModules()
  const pharmacy = hasModule('pharmacy')
  const [returnOpen, setReturnOpen] = useState(false)
  const fullyPaid = !!sale && Number(sale.balance_due) <= 0.001
  const canReturn = !!sale && sale.status === 'completed' && fullyPaid && can('sales.refund') && sale.items.some((i) => Number(i.quantity) > Number(i.returned_quantity ?? 0))

  return (
    <>
    <Dialog open={!!saleId} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90dvh] max-w-2xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{sale ? sale.reference_number : 'Receipt'}</DialogTitle>
        </DialogHeader>

        {isLoading || !sale ? (
          <FlipLoaderBlock className="min-h-[200px]" />
        ) : (
          <div className="space-y-4 text-sm">
            <div className="grid grid-cols-2 gap-3">
              <div>
                <p className="text-xs font-semibold uppercase text-muted-foreground">Date</p>
                <p className="text-foreground">{formatDate(sale.sale_date)}</p>
              </div>
              <div>
                <p className="text-xs font-semibold uppercase text-muted-foreground">Customer</p>
                <p className="text-foreground">{customerName(sale.customer_id)}</p>
              </div>
              <div>
                <p className="text-xs font-semibold uppercase text-muted-foreground">Cashier</p>
                <p className="text-foreground">{cashierName(sale.served_by)}</p>
              </div>
              <div>
                <p className="text-xs font-semibold uppercase text-muted-foreground">Status</p>
                <p className="capitalize text-foreground">{sale.status}</p>
              </div>
            </div>

            {pharmacy && (sale.patient_name || sale.prescriber_name || sale.prescription_number) && (
              <div className="grid grid-cols-2 gap-3 rounded-lg bg-muted/40 p-3">
                <div>
                  <p className="text-xs font-semibold uppercase text-muted-foreground">Patient</p>
                  <p className="text-foreground">
                    {sale.patient_name ?? '—'}
                    {sale.patient_age ? `, ${sale.patient_age}` : ''}
                  </p>
                  {sale.patient_phone && <p className="text-xs text-muted-foreground">{sale.patient_phone}</p>}
                </div>
                <div>
                  <p className="text-xs font-semibold uppercase text-muted-foreground">Prescription</p>
                  <p className="text-foreground">{sale.prescriber_name ?? '—'}</p>
                  {sale.prescription_number && <p className="text-xs text-muted-foreground">No. {sale.prescription_number}</p>}
                  {sale.insurance_member_number && <p className="text-xs text-muted-foreground">Insurance {sale.insurance_member_number}</p>}
                </div>
              </div>
            )}

            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-border text-left text-[11px] uppercase tracking-wide text-muted-foreground">
                  <th className="py-1.5">Item</th>
                  <th className="whitespace-nowrap py-1.5 pl-3 text-right">Qty</th>
                  <th className="whitespace-nowrap py-1.5 pl-3 text-right">Unit Price</th>
                  <th className="whitespace-nowrap py-1.5 pl-3 text-right">Total</th>
                </tr>
              </thead>
              <tbody>
                {sale.items.map((item) => (
                  <tr key={item.id} className="border-b border-border last:border-b-0">
                    <td className="py-1.5 text-foreground">
                      {productName(item.product_id)}
                      {item.dosage_instructions && <p className="text-xs text-muted-foreground">{item.dosage_instructions}</p>}
                    </td>
                    <td className="whitespace-nowrap py-1.5 pl-3 text-right align-top text-foreground">
                      {Number(item.quantity)} {item.unit_name ?? ''}
                      {Number(item.returned_quantity ?? 0) > 0 && <p className="text-xs text-danger">{Number(item.returned_quantity)} returned</p>}
                    </td>
                    <td className="whitespace-nowrap py-1.5 pl-3 text-right align-top text-foreground">{formatCurrency(item.unit_price)}</td>
                    <td className="whitespace-nowrap py-1.5 pl-3 text-right align-top font-medium text-foreground">{formatCurrency(item.line_total)}</td>
                  </tr>
                ))}
              </tbody>
            </table>

            <div className="ml-auto w-full max-w-xs space-y-1">
              <div className="flex justify-between text-muted-foreground">
                <span>Subtotal</span>
                <span>{formatCurrency(sale.subtotal)}</span>
              </div>
              {sale.discount_amount > 0 && (
                <div className="flex justify-between text-muted-foreground">
                  <span>Discount</span>
                  <span>-{formatCurrency(sale.discount_amount)}</span>
                </div>
              )}
              {sale.tax_amount > 0 && (
                <div className="flex justify-between text-muted-foreground">
                  <span>Tax</span>
                  <span>{formatCurrency(sale.tax_amount)}</span>
                </div>
              )}
              <div className="flex justify-between border-t border-border pt-1 text-base font-bold text-foreground">
                <span>Total</span>
                <span>{formatCurrency(sale.total_amount)}</span>
              </div>
            </div>

            {Number(sale.refunded_amount ?? 0) > 0 && (
              <p className="text-right text-sm text-danger">Refunded {formatCurrency(Number(sale.refunded_amount))}</p>
            )}

            <div>
              <p className="mb-1.5 text-xs font-semibold uppercase text-muted-foreground">Payments</p>
              {sale.payments.length === 0 ? (
                <p className="text-muted-foreground">No payments recorded</p>
              ) : (
                <div className="space-y-1">
                  {sale.payments.map((payment) => (
                    <div key={payment.id} className="flex justify-between">
                      <span className="text-foreground">{paymentTypeName(payment.payment_type_id)}</span>
                      <span className="text-foreground">{formatCurrency(payment.amount)}</span>
                    </div>
                  ))}
                </div>
              )}
            </div>

            {(canReturn || pharmacy) && (
              <div className="flex flex-wrap justify-end gap-2 border-t border-border pt-3">
                {pharmacy && sale.has_prescription_file && (
                  <Button variant="outline" size="sm" onClick={() => openPrescription(sale.id).catch(() => toast.error('Could not open the prescription.'))}>
                    <FileText className="h-4 w-4" />
                    Prescription
                  </Button>
                )}
                {pharmacy && sale.status !== 'held' && (
                  <Button variant="outline" size="sm" onClick={() => printPdf(`/sales/${sale.id}/labels`).catch(() => toast.error('Could not print the labels.'))}>
                    <Printer className="h-4 w-4" />
                    Dosage labels
                  </Button>
                )}
                {canReturn && (
                  <Button variant="outline" size="sm" onClick={() => setReturnOpen(true)}>
                    <Undo2 className="h-4 w-4" />
                    Return items
                  </Button>
                )}
              </div>
            )}
          </div>
        )}
      </DialogContent>
    </Dialog>
    <SaleReturnDialog sale={returnOpen ? (sale ?? null) : null} productName={productName} onOpenChange={setReturnOpen} />
    </>
  )
}
