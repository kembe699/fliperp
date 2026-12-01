import { useEffect, useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Plus } from 'lucide-react'

import { createChartOfAccount, deleteChartOfAccount, updateChartOfAccount } from '@/api/accounting'
import { fetchChartOfAccounts } from '@/api/reports'
import { getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
import { useAuthStore } from '@/lib/auth-store'
import { usePermissions } from '@/hooks/use-permissions'
import { useSystemAccounts } from '@/hooks/use-system-accounts'
import type { ChartOfAccount, ChartOfAccountType } from '@/types/accounting'

import { PageHeader } from '@/components/layout/PageHeader'
import { DataTable, type DataTableColumn, type DataTableRowAction } from '@/components/shared/DataTable'
import { StatusBadge } from '@/components/shared/StatusBadge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { SystemAccountsDialog } from '@/components/accounting/SystemAccountsDialog'

const pillTrigger = 'h-8 w-40 text-sm'
const TYPES: ChartOfAccountType[] = ['asset', 'liability', 'equity', 'revenue', 'expense']
const TYPE_VARIANT: Record<ChartOfAccountType, 'info' | 'warning' | 'neutral' | 'success' | 'danger'> = {
  asset: 'info',
  liability: 'warning',
  equity: 'neutral',
  revenue: 'success',
  expense: 'danger',
}

export function ChartOfAccountsPage() {
  const queryClient = useQueryClient()
  const { can } = usePermissions()

  const { data: accounts, isLoading, isError } = useQuery({ queryKey: ['chart-of-accounts'], queryFn: fetchChartOfAccounts })

  const [typeFilter, setTypeFilter] = useState<string>('all')
  const [search, setSearch] = useState('')

  const filtered = useMemo(() => {
    return [...(accounts ?? [])]
      .filter((row) => typeFilter === 'all' || row.type === typeFilter)
      .filter((row) => !search || row.name.toLowerCase().includes(search.toLowerCase()) || row.code.toLowerCase().includes(search.toLowerCase()))
      .sort((a, b) => a.code.localeCompare(b.code))
  }, [accounts, typeFilter, search])

  const [formOpen, setFormOpen] = useState(false)
  const [editing, setEditing] = useState<ChartOfAccount | null>(null)
  const [code, setCode] = useState('')
  const [name, setName] = useState('')
  const [type, setType] = useState<ChartOfAccountType>('asset')
  const [parentId, setParentId] = useState('none')
  const [isActive, setIsActive] = useState(true)
  const [isPostable, setIsPostable] = useState(true)
  const [systemAccountsOpen, setSystemAccountsOpen] = useState(false)
  const { byFunction: systemAccounts } = useSystemAccounts()
  const [openingBalance, setOpeningBalance] = useState('')
  const [openingDate, setOpeningDate] = useState('')
  const [currencyCode, setCurrencyCode] = useState('none')
  const currencies = useAuthStore((state) => state.currencies)
  const baseCurrency = useAuthStore((state) => state.company?.currency_code) ?? 'USD'

  useEffect(() => {
    if (!formOpen) return
    setCode(editing?.code ?? '')
    setName(editing?.name ?? '')
    setType(editing?.type ?? 'asset')
    setParentId(editing?.parent_id ? String(editing.parent_id) : 'none')
    setIsActive(editing?.is_active ?? true)
    setIsPostable(editing?.is_postable ?? true)
    setOpeningBalance(editing?.opening_balance ? String(editing.opening_balance) : '')
    setOpeningDate(editing?.opening_balance_date?.slice(0, 10) ?? new Date().toISOString().slice(0, 10))
    setCurrencyCode(editing?.currency_code ?? 'none')
  }, [formOpen, editing])

  // The opening balance equity account is the other side of every opening
  // balance, so it can't carry one itself; a heading takes no postings at all.
  const openingEquity = systemAccounts.opening_balance_equity
  const isOpeningEquity = !!editing && editing.id === openingEquity?.id
  const noOpeningBalance = isOpeningEquity || !isPostable

  const saveMutation = useMutation({
    mutationFn: () => {
      const payload = { code, name, type, parent_id: parentId === 'none' ? null : Number(parentId), is_active: isActive, is_postable: isPostable, currency_code: currencyCode === 'none' ? null : currencyCode }
      const withOpening = noOpeningBalance ? payload : { ...payload, opening_balance: openingBalance === '' ? 0 : Number(openingBalance), opening_balance_date: openingDate || null }
      return editing ? updateChartOfAccount(editing.id, withOpening) : createChartOfAccount(withOpening)
    },
    onSuccess: () => {
      toast.success(editing ? 'Account updated' : 'Account created')
      queryClient.invalidateQueries({ queryKey: ['chart-of-accounts'] })
      setFormOpen(false)
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const deleteMutation = useMutation({
    mutationFn: deleteChartOfAccount,
    onSuccess: () => {
      toast.success('Account deleted')
      queryClient.invalidateQueries({ queryKey: ['chart-of-accounts'] })
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const columns: DataTableColumn<ChartOfAccount>[] = [
    { key: 'code', header: 'Code', accessor: (row) => row.code, sortable: true },
    { key: 'name', header: 'Name', accessor: (row) => row.name },
    { key: 'parent_id', header: 'Parent', render: (row) => (row.parent_id ? accounts?.find((a) => a.id === row.parent_id)?.name ?? `#${row.parent_id}` : '—') },
    { key: 'type', header: 'Type', render: (row) => <StatusBadge label={row.type} variant={TYPE_VARIANT[row.type]} /> },
    { key: 'is_postable', header: 'Kind', render: (row) => (row.is_postable === false ? <StatusBadge label="Heading" variant="neutral" /> : 'Posting') },
    { key: 'currency_code', header: 'Currency', render: (row) => row.currency_code ?? baseCurrency },
    { key: 'opening_balance', header: 'Opening Balance', render: (row) => (row.opening_balance ? formatCurrency(row.opening_balance, row.currency_code ?? baseCurrency) : '—') },
    {
      key: 'balance',
      header: 'Balance',
      // An account held in a foreign currency shows its real balance in that
      // currency, with the base-currency value the reports use beneath it.
      render: (row) =>
        row.currency_code && row.currency_code !== baseCurrency ? (
          <div className="leading-tight">
            <div>{formatCurrency(row.currency_balance ?? 0, row.currency_code)}</div>
            <div className="text-xs text-muted-foreground">{formatCurrency(row.balance ?? 0)}</div>
          </div>
        ) : (
          formatCurrency(row.balance ?? 0)
        ),
    },
    { key: 'is_active', header: 'Status', render: (row) => <StatusBadge label={row.is_active ? 'Active' : 'Inactive'} variant={row.is_active ? 'success' : 'neutral'} /> },
  ]

  const rowActions: (row: ChartOfAccount) => DataTableRowAction<ChartOfAccount>[] = (row) => [
    ...(can('chart-of-accounts.update') ? [{ label: 'Edit', onClick: (a: ChartOfAccount) => { setEditing(a); setFormOpen(true) } }] : []),
    ...(can('chart-of-accounts.delete') ? [{ label: 'Delete', destructive: true, onClick: (a: ChartOfAccount) => deleteMutation.mutate(a.id) }] : []),
  ]

  return (
    <div>
      <PageHeader
        parent="Accounting"
        title="Chart of Accounts"
        action={
          <div className="flex gap-2">
            <Button variant="outline" onClick={() => setSystemAccountsOpen(true)}>
              System accounts
            </Button>
            {can('chart-of-accounts.create') && (
              <Button onClick={() => { setEditing(null); setFormOpen(true) }}>
                <Plus className="h-4 w-4" />
                New Account
              </Button>
            )}
          </div>
        }
      />

      {isError ? (
        <p className="rounded-xl border border-border bg-card p-6 text-sm text-destructive">Could not load chart of accounts. Please try again.</p>
      ) : (
        <DataTable
          onSearchChange={setSearch}
          toolbarExtra={
            <>
              <Select value={typeFilter} onValueChange={setTypeFilter}>
                <SelectTrigger className={pillTrigger}>
                  <SelectValue placeholder="Type" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">All types</SelectItem>
                  {TYPES.map((t) => (
                    <SelectItem key={t} value={t}>
                      {t}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </>
          }
          columns={columns}
          data={filtered}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          rowActions={rowActions}
          emptyTitle="No accounts found"
          emptySubtext="Create your first chart of accounts entry to start recording journal entries."
        />
      )}

      <Dialog open={formOpen} onOpenChange={setFormOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{editing ? 'Edit Account' : 'New Account'}</DialogTitle>
          </DialogHeader>
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <Label required>Code</Label>
                <Input value={code} onChange={(event) => setCode(event.target.value)} placeholder="1000" />
              </div>
              <div className="space-y-1.5">
                <Label required>Name</Label>
                <Input value={name} onChange={(event) => setName(event.target.value)} />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <Label required>Type</Label>
                <Select value={type} onValueChange={(value) => setType(value as ChartOfAccountType)}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    {TYPES.map((t) => (
                      <SelectItem key={t} value={t}>
                        {t}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
              <div className="space-y-1.5">
                <Label>Parent Account</Label>
                <Select value={parentId} onValueChange={setParentId}>
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="none">None (top-level)</SelectItem>
                    {accounts?.filter((a) => a.id !== editing?.id).map((account) => (
                      <SelectItem key={account.id} value={String(account.id)}>
                        {account.code} — {account.name}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              </div>
            </div>
            <div className="space-y-1.5">
              <Label>Currency</Label>
              <Select value={currencyCode} onValueChange={setCurrencyCode}>
                <SelectTrigger>
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="none">{baseCurrency} — base currency (default)</SelectItem>
                  {currencies.map((c) => (
                    <SelectItem key={c.code} value={c.code}>
                      {c.code} — {c.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <p className="text-xs text-muted-foreground">
                Left at the default, the account is kept in the base currency ({baseCurrency}): entries in other currencies are converted to {baseCurrency}. Pick a currency for a bank account held in one currency: only entries in that currency can then be posted to it, and its balance is shown in that currency.
              </p>
            </div>
            {!noOpeningBalance && (
              <div className="grid grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <Label>Opening Balance ({currencyCode !== 'none' ? currencyCode : baseCurrency})</Label>
                  <Input type="number" step="0.01" value={openingBalance} onChange={(event) => setOpeningBalance(event.target.value)} placeholder="0.00" />
                </div>
                <div className="space-y-1.5">
                  <Label>As At</Label>
                  <Input type="date" value={openingDate} onChange={(event) => setOpeningDate(event.target.value)} />
                </div>
                <p className="col-span-2 text-xs text-muted-foreground">
                  Posted to the general ledger against {openingEquity ? `${openingEquity.code} ${openingEquity.name}` : 'the opening balance equity account'}
                  {currencyCode !== 'none' && currencyCode !== baseCurrency ? `, converted at the ${currencyCode} exchange rate on that date` : ''}.
                </p>
              </div>
            )}
            <label className="flex items-center gap-2 text-sm text-foreground">
              <input type="checkbox" checked={isActive} onChange={(event) => setIsActive(event.target.checked)} className="h-4 w-4 rounded border-input" />
              Active
            </label>
            <label className="flex items-center gap-2 text-sm text-foreground">
              <input type="checkbox" checked={!isPostable} onChange={(event) => setIsPostable(!event.target.checked)} className="h-4 w-4 rounded border-input" />
              Heading (groups other accounts; takes no postings)
            </label>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setFormOpen(false)}>
              Cancel
            </Button>
            <Button disabled={!code || !name || saveMutation.isPending} onClick={() => saveMutation.mutate()}>
              {editing ? 'Save Changes' : 'Create Account'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <SystemAccountsDialog open={systemAccountsOpen} onOpenChange={setSystemAccountsOpen} accounts={accounts ?? []} canEdit={can('chart-of-accounts.create')} />
    </div>
  )
}
