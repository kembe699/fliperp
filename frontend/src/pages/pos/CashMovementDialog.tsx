import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDownLeft, ArrowUpRight } from 'lucide-react'
import { toast } from 'sonner'

import { fetchCashMovementAccounts, fetchCurrentCashMovements, recordCashMovement } from '@/api/pos'
import { getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
import { cn } from '@/lib/utils'

import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { SearchableSelect } from '@/components/shared/SearchableSelect'

const OUT_REASONS = ['Breakfast', 'Lunch', 'Transport', 'Airtime', 'Water', 'Cleaning', 'Repairs']
const IN_REASONS = ['Float top-up', 'Change brought in', 'Money returned']

interface CashMovementDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  /** Cash that should be in the drawer now. */
  expectedInDrawer: number | null
}

/** Daily cash taken from (or put into) the till that isn't a sale: breakfast, transport… */
export function CashMovementDialog({ open, onOpenChange, expectedInDrawer }: CashMovementDialogProps) {
  const queryClient = useQueryClient()
  const [type, setType] = useState<'out' | 'in'>('out')
  const [amount, setAmount] = useState('')
  const [reason, setReason] = useState('')
  const [notes, setNotes] = useState('')
  const [accountId, setAccountId] = useState<string | null>(null)

  const { data: options } = useQuery({ queryKey: ['cash-movement-accounts'], queryFn: fetchCashMovementAccounts, enabled: open })
  const { data: movements } = useQuery({ queryKey: ['cash-drawer-movements'], queryFn: fetchCurrentCashMovements, enabled: open })

  // Start on the usual account for the chosen direction.
  useEffect(() => {
    if (!options) return
    const fallback = type === 'out' ? options.default_out_account_id : options.default_in_account_id
    setAccountId(fallback ? String(fallback) : null)
  }, [options, type])

  const reset = () => {
    setAmount('')
    setReason('')
    setNotes('')
  }

  const mutation = useMutation({
    mutationFn: () =>
      recordCashMovement({
        type,
        amount: Number(amount),
        reason: reason.trim(),
        notes: notes.trim() || undefined,
        account_id: accountId ? Number(accountId) : null,
      }),
    onSuccess: (movement) => {
      toast.success(`${movement.type === 'out' ? 'Cash out' : 'Cash in'} of ${formatCurrency(movement.amount)} recorded`)
      reset()
      queryClient.invalidateQueries({ queryKey: ['cash-drawer-movements'] })
      queryClient.invalidateQueries({ queryKey: ['cash-drawer-current'] })
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const accounts = (options?.accounts ?? [])
    .filter((account) => (type === 'out' ? account.type === 'expense' : true))
    .map((account) => ({ value: String(account.id), label: `${account.code} ${account.name}` }))

  const amountNumber = Number(amount)
  const canSave = amountNumber > 0 && reason.trim() !== '' && (type === 'out' || !!accountId) && !mutation.isPending
  const totalIn = (movements ?? []).filter((m) => m.type === 'in').reduce((sum, m) => sum + m.amount, 0)
  const totalOut = (movements ?? []).filter((m) => m.type === 'out').reduce((sum, m) => sum + m.amount, 0)
  const reasons = type === 'out' ? OUT_REASONS : IN_REASONS

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next) reset()
        onOpenChange(next)
      }}
    >
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Cash In / Out</DialogTitle>
          <DialogDescription>
            Money taken from the drawer for daily expenses, or put into it. It is booked to the accounts and counted when you close the shift.
          </DialogDescription>
        </DialogHeader>

        <div className="grid grid-cols-2 gap-2">
          {(['out', 'in'] as const).map((option) => (
            <button
              key={option}
              type="button"
              onClick={() => setType(option)}
              className={cn(
                'flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-medium transition-colors',
                type === option
                  ? option === 'out'
                    ? 'border-danger bg-danger-bg text-danger'
                    : 'border-success bg-success-bg text-success'
                  : 'border-border bg-card text-muted-foreground hover:border-primary/40',
              )}
            >
              {option === 'out' ? <ArrowUpRight className="h-4 w-4" /> : <ArrowDownLeft className="h-4 w-4" />}
              {option === 'out' ? 'Cash Out' : 'Cash In'}
            </button>
          ))}
        </div>

        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault()
            if (canSave) mutation.mutate()
          }}
        >
          <div className="space-y-1.5">
            <Label htmlFor="cash_amount">Amount</Label>
            <Input id="cash_amount" type="number" inputMode="decimal" min="0" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} autoFocus />
            {type === 'out' && expectedInDrawer !== null && (
              <p className="text-xs text-muted-foreground">About {formatCurrency(expectedInDrawer)} should be in the drawer.</p>
            )}
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="cash_reason">{type === 'out' ? 'What was it for?' : 'Why is it coming in?'}</Label>
            <div className="flex flex-wrap gap-1.5">
              {reasons.map((option) => (
                <button
                  key={option}
                  type="button"
                  onClick={() => setReason(option)}
                  className={cn(
                    'rounded-full border px-3 py-1 text-xs font-medium transition-colors',
                    reason === option ? 'border-primary bg-accent text-primary' : 'border-border bg-card text-muted-foreground hover:border-primary/40',
                  )}
                >
                  {option}
                </button>
              ))}
            </div>
            <Input id="cash_reason" value={reason} maxLength={100} onChange={(e) => setReason(e.target.value)} placeholder="Or type it, e.g. Taxi to the bank" />
          </div>

          <div className="space-y-1.5">
            <Label>{type === 'out' ? 'Expense account' : 'Where did the money come from?'}</Label>
            <SearchableSelect
              options={accounts}
              value={accountId}
              onChange={setAccountId}
              placeholder="Choose an account"
              searchPlaceholder="Search accounts…"
              emptyText="No accounts found"
            />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="cash_notes">Notes (optional)</Label>
            <Input id="cash_notes" value={notes} maxLength={1000} onChange={(e) => setNotes(e.target.value)} placeholder="Who took it, receipt number…" />
          </div>

          <Button type="submit" className="w-full" disabled={!canSave}>
            {mutation.isPending ? 'Saving…' : type === 'out' ? 'Record Cash Out' : 'Record Cash In'}
          </Button>
        </form>

        <div className="space-y-2 border-t border-border pt-4">
          <div className="flex items-center justify-between text-sm">
            <p className="font-semibold text-foreground">This shift</p>
            <p className="text-xs text-muted-foreground">
              In <span className="font-medium text-success">{formatCurrency(totalIn)}</span> · Out{' '}
              <span className="font-medium text-danger">{formatCurrency(totalOut)}</span>
            </p>
          </div>
          {movements && movements.length > 0 ? (
            <ul className="max-h-56 divide-y divide-border overflow-y-auto rounded-lg border border-border">
              {movements.map((movement) => (
                <li key={movement.id} className="flex items-start justify-between gap-3 px-3 py-2 text-sm">
                  <div className="min-w-0">
                    <p className="truncate font-medium text-foreground">{movement.reason}</p>
                    <p className="truncate text-xs text-muted-foreground">
                      {new Date(movement.created_at).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })}
                      {movement.account_name && ` · ${movement.account_name}`}
                      {movement.notes && ` · ${movement.notes}`}
                    </p>
                  </div>
                  <span className={cn('shrink-0 font-semibold tabular-nums', movement.type === 'out' ? 'text-danger' : 'text-success')}>
                    {movement.type === 'out' ? '−' : '+'}
                    {formatCurrency(movement.amount)}
                  </span>
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-xs text-muted-foreground">Nothing recorded yet this shift.</p>
          )}
        </div>
      </DialogContent>
    </Dialog>
  )
}
