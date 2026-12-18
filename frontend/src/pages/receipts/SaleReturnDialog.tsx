import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'

import { returnSaleItems } from '@/api/sales'
import { fetchPaymentTypes } from '@/api/pos'
import { getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
import type { Sale } from '@/types/sale'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

interface SaleReturnDialogProps {
  sale: Sale | null
  productName: (productId: number) => string
  onOpenChange: (open: boolean) => void
}

/** Return some of a sale's items: refund them and (optionally) put them back on the shelf. */
export function SaleReturnDialog({ sale, productName, onOpenChange }: SaleReturnDialogProps) {
  const queryClient = useQueryClient()
  const { data: paymentTypes } = useQuery({ queryKey: ['payment-types'], queryFn: fetchPaymentTypes, enabled: !!sale })
  const [quantities, setQuantities] = useState<Record<number, string>>({})
  const [restock, setRestock] = useState(true)
  const [reason, setReason] = useState('')
  const [paymentTypeId, setPaymentTypeId] = useState<number | null>(null)

  const refundTypes = useMemo(() => (paymentTypes ?? []).filter((t) => t.is_active !== false && t.type !== 'credit'), [paymentTypes])

  useEffect(() => {
    if (!sale) return
    setQuantities({})
    setRestock(true)
    setReason('')
    setPaymentTypeId(null)
  }, [sale])

  useEffect(() => {
    if (sale && paymentTypeId === null && refundTypes.length > 0) {
      setPaymentTypeId((refundTypes.find((t) => t.type === 'cash') ?? refundTypes[0]).id)
    }
  }, [sale, refundTypes, paymentTypeId])

  const lines = (sale?.items ?? []).map((item) => {
    const returnable = Math.max(0, Number(item.quantity) - Number(item.returned_quantity ?? 0))
    const qty = Math.min(Number(quantities[item.id] ?? 0) || 0, returnable)
    // Estimate: the line (already net of its own discount) scaled by the sale's
    // total/subtotal for sale-level discount and tax. The server works out the exact figure.
    const scale = Number(sale?.subtotal) > 0 ? Number(sale?.total_amount) / Number(sale?.subtotal) : 1
    const perUnit = Number(item.quantity) > 0 ? (Number(item.line_total) * scale) / Number(item.quantity) : 0
    return { item, returnable, qty, estimate: Math.round(perUnit * qty * 100) / 100 }
  })
  const chosen = lines.filter((line) => line.qty > 0)
  const estimate = chosen.reduce((sum, line) => sum + line.estimate, 0)

  const mutation = useMutation({
    mutationFn: () =>
      returnSaleItems(sale!.id, {
        items: chosen.map((line) => ({ sale_item_id: line.item.id, quantity: line.qty })),
        reason: reason || undefined,
        restock,
        payment_type_id: paymentTypeId!,
      }),
    onSuccess: (result) => {
      toast.success(`Return ${result.reference_number} recorded — refund ${formatCurrency(result.refund_amount)}`)
      queryClient.invalidateQueries({ queryKey: ['sales'] })
      queryClient.invalidateQueries({ queryKey: ['sale', sale!.id] })
      queryClient.invalidateQueries({ queryKey: ['pos-stock-levels'] })
      onOpenChange(false)
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  return (
    <Dialog open={!!sale} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>Return items · {sale?.reference_number}</DialogTitle>
          <DialogDescription>Enter how many of each item came back. The refund is worked out from what the customer paid for them.</DialogDescription>
        </DialogHeader>

        <div className="space-y-2">
          {lines.map(({ item, returnable, estimate: lineEstimate }) => (
            <div key={item.id} className="flex items-center gap-3 rounded-lg border border-border px-3 py-2">
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium">{productName(item.product_id)}</p>
                <p className="text-xs text-muted-foreground">
                  Sold {Number(item.quantity)} {item.unit_name ?? ''}
                  {Number(item.returned_quantity ?? 0) > 0 ? ` · ${Number(item.returned_quantity)} already returned` : ''}
                  {lineEstimate > 0 ? ` · refund ${formatCurrency(lineEstimate)}` : ''}
                </p>
              </div>
              <Input
                type="number"
                min="0"
                max={returnable}
                step="any"
                className="h-9 w-20"
                disabled={returnable === 0}
                placeholder="0"
                aria-label={`Quantity of ${productName(item.product_id)} to return`}
                value={quantities[item.id] ?? ''}
                onChange={(e) => setQuantities((prev) => ({ ...prev, [item.id]: e.target.value }))}
              />
            </div>
          ))}
        </div>

        <div className="grid grid-cols-2 gap-3">
          <div className="space-y-1.5">
            <Label>Refund by</Label>
            <select
              className="h-9 w-full rounded-md border border-input bg-card px-2 text-sm"
              value={paymentTypeId ?? ''}
              onChange={(e) => setPaymentTypeId(Number(e.target.value))}
            >
              {refundTypes.map((t) => (
                <option key={t.id} value={t.id}>
                  {t.name}
                </option>
              ))}
            </select>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="return-reason">Reason</Label>
            <Input id="return-reason" className="h-9" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Wrong item, reaction…" />
          </div>
        </div>
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={restock} onChange={(e) => setRestock(e.target.checked)} className="h-4 w-4 rounded border-input" />
          Put the items back in stock (untick for damaged or opened medicine)
        </label>

        <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3">
          <span className="text-sm text-muted-foreground">Refund to customer (approx.)</span>
          <span className="text-lg font-bold tabular-nums">{formatCurrency(estimate)}</span>
        </div>

        <DialogFooter>
          <Button variant="outline" onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button disabled={chosen.length === 0 || !paymentTypeId || mutation.isPending} onClick={() => mutation.mutate()}>
            {mutation.isPending ? 'Recording…' : 'Record return'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
