import { useEffect, useState } from 'react'
import { useMutation } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Plus } from 'lucide-react'

import { createCurrency, deleteCurrency, fetchCurrencies, updateCurrency } from '@/api/settings'
import { getApiErrorInfo } from '@/lib/api-errors'
import { useAuthStore } from '@/lib/auth-store'
import { usePermissions } from '@/hooks/use-permissions'
import type { Currency } from '@/types/auth'

import { DataTable, type DataTableColumn, type DataTableRowAction } from '@/components/shared/DataTable'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

/**
 * The currencies the app knows about: the built-in list (shared by every
 * company, read-only) plus any a company adds here. A currency added here can
 * then be given rates, set on accounts and used on documents.
 */
export function CurrenciesTab({ base }: { base: string }) {
  const { can } = usePermissions()
  const currencies = useAuthStore((state) => state.currencies)
  const setCurrencies = useAuthStore((state) => state.setCurrencies)

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<Currency | null>(null)
  const [code, setCode] = useState('')
  const [name, setName] = useState('')
  const [symbol, setSymbol] = useState('')

  const refresh = () => fetchCurrencies().then(setCurrencies).catch(() => {})

  useEffect(() => {
    fetchCurrencies().then(setCurrencies).catch(() => {})
  }, [setCurrencies])

  useEffect(() => {
    if (!formOpen) return
    setCode(editing?.code ?? '')
    setName(editing?.name ?? '')
    setSymbol(editing?.symbol ?? '')
  }, [formOpen, editing])

  const saveMutation = useMutation({
    mutationFn: () => (editing ? updateCurrency(editing.id, { name, symbol }) : createCurrency({ code, name, symbol })),
    onSuccess: () => {
      toast.success(editing ? 'Currency updated' : 'Currency added')
      refresh()
      setFormOpen(false)
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const deleteMutation = useMutation({
    mutationFn: deleteCurrency,
    onSuccess: () => {
      toast.success('Currency removed')
      refresh()
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const source = (row: Currency) => {
    if (row.code === base) return 'Base currency'
    if (row.is_system !== false) return 'Built-in'
    return row.can_manage ? 'Added by your company' : 'Added by another company'
  }

  const columns: DataTableColumn<Currency>[] = [
    { key: 'code', header: 'Code', accessor: (row) => row.code, sortable: true },
    { key: 'name', header: 'Name', accessor: (row) => row.name, sortable: true },
    { key: 'symbol', header: 'Symbol', accessor: (row) => row.symbol },
    { key: 'source', header: 'Source', accessor: source },
  ]

  const rowActions: (row: Currency) => DataTableRowAction<Currency>[] = (row) =>
    row.can_manage
      ? [
          ...(can('exchange-rates.update') ? [{ label: 'Edit', onClick: (r: Currency) => { setEditing(r); setFormOpen(true) } }] : []),
          ...(can('exchange-rates.delete') ? [{ label: 'Remove', destructive: true, onClick: (r: Currency) => deleteMutation.mutate(r.id) }] : []),
        ]
      : []

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <p className="max-w-3xl text-sm text-muted-foreground">
          Every currency here can be given exchange rates, set on an account in Chart of Accounts, and used on invoices, bills and journal
          entries. Add any currency that's missing. Built-in currencies are shared by all companies and can't be changed; one you add can be
          renamed, or removed while nothing uses it.
        </p>
        {can('exchange-rates.create') && (
          <Button onClick={() => { setEditing(null); setFormOpen(true) }}>
            <Plus className="h-4 w-4" />
            Add Currency
          </Button>
        )}
      </div>

      <DataTable
        columns={columns}
        data={currencies}
        rowKey={(row) => row.id}
        rowActions={rowActions}
        emptyTitle="No currencies yet"
        emptySubtext="Add a currency to start recording rates for it."
      />

      <Dialog open={formOpen} onOpenChange={setFormOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? `Edit ${editing.code}` : 'Add Currency'}</DialogTitle>
          </DialogHeader>
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <Label required>Code</Label>
                <Input
                  value={code}
                  onChange={(event) => setCode(event.target.value.toUpperCase().replace(/[^A-Z]/g, '').slice(0, 3))}
                  placeholder="e.g. CDF"
                  disabled={!!editing}
                />
              </div>
              <div className="space-y-1.5">
                <Label required>Symbol</Label>
                <Input value={symbol} onChange={(event) => setSymbol(event.target.value.slice(0, 8))} placeholder="e.g. FC" />
              </div>
            </div>
            <div className="space-y-1.5">
              <Label required>Name</Label>
              <Input value={name} onChange={(event) => setName(event.target.value)} placeholder="e.g. Congolese Franc" />
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setFormOpen(false)}>
              Cancel
            </Button>
            <Button
              disabled={(!editing && code.length !== 3) || !name.trim() || !symbol.trim() || saveMutation.isPending}
              onClick={() => saveMutation.mutate()}
            >
              {editing ? 'Save Changes' : 'Add Currency'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
