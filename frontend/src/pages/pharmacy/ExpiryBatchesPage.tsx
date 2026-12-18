import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'

import { fetchBatches, writeOffBatch, type StockBatchRow } from '@/api/pharmacy'
import { fetchWarehouses } from '@/api/inventory'
import { getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
import { formatDate } from '@/lib/format'
import { usePermissions } from '@/hooks/use-permissions'
import { useModules } from '@/hooks/use-modules'

import { PageHeader } from '@/components/layout/PageHeader'
import { DataTable, type DataTableColumn } from '@/components/shared/DataTable'
import { StatusBadge, type StatusVariant } from '@/components/shared/StatusBadge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'

const pillTrigger = 'h-8 w-44 text-sm'

const STATUS: Record<StockBatchRow['status'], { label: string; variant: StatusVariant }> = {
  expired: { label: 'Expired', variant: 'danger' },
  expiring: { label: 'Expiring soon', variant: 'warning' },
  in_date: { label: 'In date', variant: 'success' },
  no_expiry: { label: 'No expiry', variant: 'neutral' },
}

/** Pharmacy: stock by batch with expiry dates; expired or damaged stock is written off from here. */
export function ExpiryBatchesPage() {
  const { can } = usePermissions()
  const { hasModule } = useModules()
  const queryClient = useQueryClient()
  const [status, setStatus] = useState<'all' | 'expired' | 'expiring' | 'in_date'>('all')
  const [warehouseId, setWarehouseId] = useState('all')
  const [search, setSearch] = useState('')
  const [writeOff, setWriteOff] = useState<StockBatchRow | null>(null)

  const { data: warehouses } = useQuery({ queryKey: ['warehouses'], queryFn: fetchWarehouses })
  const { data, isLoading, isError } = useQuery({
    queryKey: ['pharmacy-batches', status, warehouseId],
    queryFn: () =>
      fetchBatches({
        status: status === 'all' ? undefined : status,
        warehouse_id: warehouseId === 'all' ? undefined : Number(warehouseId),
      }),
    enabled: hasModule('pharmacy'),
  })

  const rows = useMemo(() => {
    const term = search.trim().toLowerCase()
    return (data ?? []).filter(
      (row) =>
        !term ||
        [row.product_name, row.generic_name, row.batch_number].some((value) => (value ?? '').toLowerCase().includes(term)),
    )
  }, [data, search])

  const expiredValue = (data ?? []).filter((row) => row.status === 'expired').reduce((sum, row) => sum + row.value, 0)
  const expiringValue = (data ?? []).filter((row) => row.status === 'expiring').reduce((sum, row) => sum + row.value, 0)

  const columns: DataTableColumn<StockBatchRow>[] = [
    {
      key: 'product_name',
      header: 'Medicine',
      accessor: (row) => row.product_name,
      sortable: true,
      render: (row) => (
        <div>
          <p className="font-medium">
            {row.product_name}
            {row.strength ? ` ${row.strength}` : ''}
          </p>
          {row.generic_name && <p className="text-xs text-muted-foreground">{row.generic_name}</p>}
        </div>
      ),
    },
    { key: 'batch_number', header: 'Batch', accessor: (row) => row.batch_number, sortable: true },
    { key: 'warehouse_name', header: 'Warehouse', accessor: (row) => row.warehouse_name },
    {
      key: 'expiry_date',
      header: 'Expiry',
      accessor: (row) => row.expiry_date,
      sortable: true,
      render: (row) =>
        row.expiry_date ? (
          <div>
            {formatDate(row.expiry_date)}
            {row.days_left !== null && (
              <p className="text-xs text-muted-foreground">{row.days_left < 0 ? `${-row.days_left} days ago` : `${row.days_left} days left`}</p>
            )}
          </div>
        ) : (
          '—'
        ),
    },
    {
      key: 'status',
      header: 'Status',
      accessor: (row) => STATUS[row.status].label,
      render: (row) => <StatusBadge label={STATUS[row.status].label} variant={STATUS[row.status].variant} />,
    },
    { key: 'quantity_on_hand', header: 'Qty', accessor: (row) => row.quantity_on_hand, sortable: true, className: 'text-right' },
    { key: 'value', header: 'Value', accessor: (row) => row.value, sortable: true, className: 'text-right', render: (row) => formatCurrency(row.value) },
  ]

  if (!hasModule('pharmacy')) {
    return <p className="rounded-xl border border-border bg-card p-6 text-sm text-muted-foreground">The Pharmacy module is not switched on for this company.</p>
  }

  return (
    <div>
      <PageHeader parent="Inventory" title="Expiry & Batches" />

      <div className="mb-4 grid gap-3 sm:grid-cols-2">
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs text-muted-foreground">Expired stock (value at cost)</p>
          <p className="text-xl font-bold text-danger">{formatCurrency(expiredValue)}</p>
        </div>
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs text-muted-foreground">Expiring in the next 90 days</p>
          <p className="text-xl font-bold text-warning">{formatCurrency(expiringValue)}</p>
        </div>
      </div>

      {isError ? (
        <p className="rounded-xl border border-border bg-card p-6 text-sm text-destructive">Could not load batches. Please try again.</p>
      ) : (
        <DataTable
          onSearchChange={setSearch}
          toolbarExtra={
            <>
              <Select value={status} onValueChange={(value) => setStatus(value as typeof status)}>
                <SelectTrigger className={pillTrigger}>
                  <SelectValue placeholder="Status" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All batches</SelectItem>
                  <SelectItem value="expired">Expired</SelectItem>
                  <SelectItem value="expiring">Expiring soon</SelectItem>
                  <SelectItem value="in_date">In date</SelectItem>
                </SelectContent>
              </Select>
              <Select value={warehouseId} onValueChange={setWarehouseId}>
                <SelectTrigger className={pillTrigger}>
                  <SelectValue placeholder="Warehouse" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All warehouses</SelectItem>
                  {warehouses?.map((w) => (
                    <SelectItem key={w.id} value={String(w.id)}>
                      {w.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </>
          }
          columns={columns}
          data={rows}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          rowActions={(row) =>
            can('stock-adjustments.approve') && row.quantity_on_hand > 0 ? [{ label: 'Write off…', destructive: true, onClick: () => setWriteOff(row) }] : []
          }
          emptyTitle="No batches"
          emptySubtext="Batches appear when you receive goods for medicines with batch tracking turned on."
        />
      )}

      <WriteOffDialog
        batch={writeOff}
        onClose={() => setWriteOff(null)}
        onDone={() => {
          queryClient.invalidateQueries({ queryKey: ['pharmacy-batches'] })
          queryClient.invalidateQueries({ queryKey: ['stock-levels'] })
        }}
      />
    </div>
  )
}

function WriteOffDialog({ batch, onClose, onDone }: { batch: StockBatchRow | null; onClose: () => void; onDone: () => void }) {
  const [quantity, setQuantity] = useState('')
  const [reason, setReason] = useState('')

  useEffect(() => {
    if (batch) {
      setQuantity(String(batch.quantity_on_hand))
      setReason(batch.status === 'expired' ? 'Expired' : '')
    }
  }, [batch])

  const mutation = useMutation({
    mutationFn: () => writeOffBatch(batch!.id, { quantity: Number(quantity), reason }),
    onSuccess: () => {
      toast.success('Stock written off and posted to Expired & Damaged Stock')
      onDone()
      onClose()
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const qty = Number(quantity)
  const valid = !!batch && qty > 0 && qty <= batch.quantity_on_hand && reason.trim() !== ''

  return (
    <Dialog open={!!batch} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>Write off stock</DialogTitle>
          <DialogDescription>
            {batch?.product_name} · batch {batch?.batch_number} ({batch?.quantity_on_hand} on hand). The cost is booked as an expense and the stock is removed.
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-3">
          <div className="space-y-1.5">
            <Label htmlFor="wo-qty" required>Quantity</Label>
            <Input id="wo-qty" type="number" min="0.01" step="any" value={quantity} onChange={(e) => setQuantity(e.target.value)} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="wo-reason" required>Reason</Label>
            <Input id="wo-reason" placeholder="Expired, damaged, recalled…" value={reason} onChange={(e) => setReason(e.target.value)} />
          </div>
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>
            Cancel
          </Button>
          <Button variant="destructive" disabled={!valid || mutation.isPending} onClick={() => mutation.mutate()}>
            {mutation.isPending ? 'Writing off…' : 'Write off'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
