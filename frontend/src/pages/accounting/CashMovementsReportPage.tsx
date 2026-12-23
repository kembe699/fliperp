import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'

import { fetchCashMovements } from '@/api/pos'
import { fetchBranches } from '@/api/branches'
import { fetchUsers } from '@/api/settings'
import { formatCurrency } from '@/lib/currency'
import { cn } from '@/lib/utils'
import type { CashDrawerMovement } from '@/types/pos'

import { PageHeader } from '@/components/layout/PageHeader'
import { DataTable, type DataTableColumn } from '@/components/shared/DataTable'
import { StatusBadge } from '@/components/shared/StatusBadge'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Input } from '@/components/ui/input'

const pillTrigger = 'h-8 w-auto gap-1.5 rounded-full border-border bg-card px-3.5 text-sm text-muted-foreground'

/** Daily cash taken from or put into the tills (breakfast, transport, float top-ups…). */
export function CashMovementsReportPage() {
  const today = new Date().toISOString().slice(0, 10)
  const [page, setPage] = useState(1)
  const [type, setType] = useState<'all' | 'in' | 'out'>('all')
  const [userId, setUserId] = useState('all')
  const [branchId, setBranchId] = useState('all')
  const [from, setFrom] = useState(today.slice(0, 8) + '01')
  const [to, setTo] = useState(today)
  const [search, setSearch] = useState('')

  const { data: branches } = useQuery({ queryKey: ['branches'], queryFn: fetchBranches })
  const { data: usersPage } = useQuery({ queryKey: ['users-all'], queryFn: () => fetchUsers({ per_page: 100 }) })

  const { data, isLoading, isError } = useQuery({
    queryKey: ['cash-movements-report', page, type, userId, branchId, from, to, search],
    queryFn: () =>
      fetchCashMovements({
        page,
        per_page: 25,
        type: type === 'all' ? undefined : type,
        user_id: userId === 'all' ? undefined : Number(userId),
        branch_id: branchId === 'all' ? undefined : Number(branchId),
        from: from || undefined,
        to: to || undefined,
        search: search.trim() || undefined,
      }),
  })

  const branchName = (id: number | null) => (id ? branches?.find((b) => b.id === id)?.name ?? `#${id}` : '—')
  const totals = data?.totals ?? { cash_in: 0, cash_out: 0 }

  const filters = (
    <>
      <Select value={type} onValueChange={(value) => { setType(value as 'all' | 'in' | 'out'); setPage(1) }}>
        <SelectTrigger className={pillTrigger}>
          <SelectValue placeholder="Type" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="all">Cash in and out</SelectItem>
          <SelectItem value="out">Cash out only</SelectItem>
          <SelectItem value="in">Cash in only</SelectItem>
        </SelectContent>
      </Select>

      <Select value={userId} onValueChange={(value) => { setUserId(value); setPage(1) }}>
        <SelectTrigger className={pillTrigger}>
          <SelectValue placeholder="Recorded by" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="all">Everyone</SelectItem>
          {usersPage?.data.map((user) => (
            <SelectItem key={user.id} value={String(user.id)}>
              {user.name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <Select value={branchId} onValueChange={(value) => { setBranchId(value); setPage(1) }}>
        <SelectTrigger className={pillTrigger}>
          <SelectValue placeholder="Branch" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="all">All branches</SelectItem>
          {branches?.map((branch) => (
            <SelectItem key={branch.id} value={String(branch.id)}>
              {branch.name}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <Input type="date" value={from} onChange={(event) => { setFrom(event.target.value); setPage(1) }} className="h-8 w-40 rounded-full text-sm" />
      <Input type="date" value={to} onChange={(event) => { setTo(event.target.value); setPage(1) }} className="h-8 w-40 rounded-full text-sm" />
    </>
  )

  const columns: DataTableColumn<CashDrawerMovement>[] = [
    { key: 'created_at', header: 'Date', render: (row) => new Date(row.created_at).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) },
    { key: 'type', header: 'Type', render: (row) => <StatusBadge label={row.type === 'out' ? 'Cash Out' : 'Cash In'} variant={row.type === 'out' ? 'danger' : 'success'} /> },
    {
      key: 'reason',
      header: 'For',
      render: (row) => (
        <div className="min-w-0">
          <p className="font-medium text-foreground">{row.reason}</p>
          {row.notes && <p className="text-xs text-muted-foreground">{row.notes}</p>}
        </div>
      ),
    },
    { key: 'account', header: 'Account', render: (row) => (row.account_code ? `${row.account_code} ${row.account_name ?? ''}` : '—') },
    { key: 'recorded_by', header: 'Recorded By', render: (row) => row.recorded_by_name ?? `#${row.recorded_by}` },
    { key: 'branch', header: 'Branch', render: (row) => branchName(row.branch_id) },
    { key: 'shift', header: 'Shift', render: (row) => `#${row.cash_drawer_session_id}` },
    { key: 'journal', header: 'Journal', render: (row) => row.journal_reference ?? '—' },
    {
      key: 'amount',
      header: 'Amount',
      render: (row) => (
        <div className="flex flex-col">
          <span className={cn('font-semibold tabular-nums', row.type === 'out' ? 'text-danger' : 'text-success')}>
            {row.type === 'out' ? '−' : '+'}
            {formatCurrency(row.amount)}
          </span>
          {row.currency_code && row.foreign_amount !== null && (
            <span className="text-xs text-muted-foreground tabular-nums">
              {formatCurrency(row.foreign_amount, row.currency_code)} at {row.exchange_rate?.toLocaleString('en-US', { maximumFractionDigits: 6 })}
            </span>
          )}
        </div>
      ),
    },
  ]

  return (
    <div>
      <PageHeader parent="Accounting" title="Cash In / Out" />

      <div className="mb-4 grid gap-3 sm:grid-cols-3">
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs font-semibold uppercase text-muted-foreground">Cash Out</p>
          <p className="text-xl font-bold text-danger">{formatCurrency(totals.cash_out)}</p>
        </div>
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs font-semibold uppercase text-muted-foreground">Cash In</p>
          <p className="text-xl font-bold text-success">{formatCurrency(totals.cash_in)}</p>
        </div>
        <div className="rounded-xl border border-border bg-card p-4">
          <p className="text-xs font-semibold uppercase text-muted-foreground">Net from Drawers</p>
          <p className="text-xl font-bold text-foreground">{formatCurrency(totals.cash_in - totals.cash_out)}</p>
        </div>
      </div>


      {isError ? (
        <p className="rounded-xl border border-border bg-card p-6 text-sm text-destructive">Could not load cash in / out. Please try again.</p>
      ) : (
        <DataTable
          columns={columns}
          data={data?.data ?? []}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          emptyTitle="No cash in or out"
          emptySubtext="Money taken from or put into a till from the POS (Cash In / Out) shows here."
          page={data?.meta.current_page}
          pageCount={data?.meta.last_page}
          totalRows={data?.meta.total}
          onPageChange={setPage}
          toolbarExtra={filters}
          searchSlot={
            <Input value={search} onChange={(event) => { setSearch(event.target.value); setPage(1) }} placeholder="Search, e.g. transport" className="h-8 w-48 rounded-full text-sm" />
          }
          exportFileName="cash-in-out"
        />
      )}
    </div>
  )
}
