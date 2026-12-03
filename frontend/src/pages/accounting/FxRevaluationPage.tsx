import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'

import { fetchFxRevaluationPreview, postFxRevaluation } from '@/api/accounting'
import { getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
import { usePermissions } from '@/hooks/use-permissions'
import type { FxRevaluationRow } from '@/types/accounting'

import { PageHeader } from '@/components/layout/PageHeader'
import { DataTable, type DataTableColumn } from '@/components/shared/DataTable'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

const rateFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 6 })

/** The last day of the previous month, the usual revaluation date. */
function lastMonthEnd(): string {
  const d = new Date()
  const end = new Date(d.getFullYear(), d.getMonth(), 0)
  return `${end.getFullYear()}-${String(end.getMonth() + 1).padStart(2, '0')}-${String(end.getDate()).padStart(2, '0')}`
}

/**
 * Month-end revaluation: each account held in a foreign currency (an SSP bank
 * account in a USD company) is restated at the rate on the chosen date, and
 * the difference is posted as an unrealised exchange gain or loss.
 */
export function FxRevaluationPage() {
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const { can } = usePermissions()
  const [date, setDate] = useState(lastMonthEnd)

  const { data, isLoading, isError, error } = useQuery({
    queryKey: ['fx-revaluation', date],
    queryFn: () => fetchFxRevaluationPreview(date),
    enabled: !!date,
  })

  const base = data?.base_currency
  const rows = data?.rows ?? []
  const hasDifference = rows.some((row) => (row.gain ?? 0) !== 0)
  const missing = data?.missing_rates ?? []

  const postMutation = useMutation({
    mutationFn: () => postFxRevaluation(date),
    onSuccess: (entry) => {
      toast.success(`Revaluation posted as ${entry.reference_number}`)
      queryClient.invalidateQueries({ queryKey: ['fx-revaluation'] })
      queryClient.invalidateQueries({ queryKey: ['chart-of-accounts'] })
      queryClient.invalidateQueries({ queryKey: ['journal-entries'] })
      navigate(`/journal-entries/${entry.id}`)
    },
    onError: (err) => toast.error(getApiErrorInfo(err).message),
  })

  const columns: DataTableColumn<FxRevaluationRow>[] = [
    { key: 'account', header: 'Account', render: (row) => `${row.code} ${row.name}` },
    { key: 'currency_balance', header: 'Balance', render: (row) => formatCurrency(row.currency_balance, row.currency_code) },
    { key: 'book_value', header: `Book value${base ? ` (${base})` : ''}`, render: (row) => formatCurrency(row.book_value, base) },
    {
      key: 'rate',
      header: 'Rate',
      render: (row) =>
        row.rate ? (
          <div className="leading-tight">
            <div>{rateFormat.format(row.rate)}</div>
            <div className="text-xs text-muted-foreground">from {row.rate_date}</div>
          </div>
        ) : (
          <span className="text-destructive">No rate</span>
        ),
    },
    { key: 'revalued_value', header: `Revalued${base ? ` (${base})` : ''}`, render: (row) => (row.revalued_value === null ? '—' : formatCurrency(row.revalued_value, base)) },
    {
      key: 'gain',
      header: 'Gain / (loss)',
      render: (row) =>
        row.gain === null ? '—' : (
          <span className={row.gain < 0 ? 'text-destructive' : row.gain > 0 ? 'text-success' : ''}>{formatCurrency(row.gain, base)}</span>
        ),
    },
  ]

  return (
    <div>
      <PageHeader parent="Accounting" title="FX Revaluation" />

      <div className="mb-4 space-y-3 rounded-xl border border-border bg-card p-4">
        <p className="text-sm text-muted-foreground">
          Restates every account held in a foreign currency (the Currency set on the account in Chart of Accounts) at the exchange rate in force on the date below. The
          difference from its book value is posted as an unrealised exchange gain or loss. Balances in the account's own currency don't change.
        </p>
        <div className="flex flex-wrap items-end gap-3">
          <div className="space-y-1.5">
            <Label>Revalue as at</Label>
            <Input type="date" value={date} onChange={(event) => setDate(event.target.value)} className="w-44" />
          </div>
          {can('journal-entries.post') && (
            <Button disabled={!hasDifference || missing.length > 0 || postMutation.isPending} onClick={() => postMutation.mutate()}>
              {postMutation.isPending ? 'Posting…' : 'Post revaluation'}
            </Button>
          )}
          {data && (
            <p className="text-sm">
              Net {data.total_gain < 0 ? 'loss' : 'gain'}:{' '}
              <span className={data.total_gain < 0 ? 'font-medium text-destructive' : 'font-medium'}>{formatCurrency(Math.abs(data.total_gain), base)}</span>
            </p>
          )}
        </div>
        {missing.length > 0 && (
          <p className="text-sm text-destructive">
            No exchange rate on or before {date} for {missing.join(', ')}. Add it under Exchange Rates before posting.
          </p>
        )}
        {data && rows.length > 0 && !hasDifference && missing.length === 0 && (
          <p className="text-sm text-muted-foreground">Every account is already at this date's rate; there is nothing to post.</p>
        )}
      </div>

      {isError ? (
        <p className="rounded-xl border border-border bg-card p-6 text-sm text-destructive">{getApiErrorInfo(error).message}</p>
      ) : (
        <DataTable
          columns={columns}
          data={rows}
          rowKey={(row) => row.account_id}
          isLoading={isLoading}
          searchable={false}
          dateFilterKey={false}
          emptyTitle="No foreign-currency accounts with a balance"
          emptySubtext="Nothing was posted in a foreign currency on or before this date. Set the Currency on a bank or cash account in Chart of Accounts (add new currencies under Exchange Rates › Currencies), post entries to it in that currency, and revalue as at a date after them."
        />
      )}
    </div>
  )
}
