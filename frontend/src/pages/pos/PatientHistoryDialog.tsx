import { useQuery } from '@tanstack/react-query'

import { fetchPatientHistory } from '@/api/pharmacy'
import { formatDate } from '@/lib/format'

import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Skeleton } from '@/components/ui/skeleton'

interface PatientHistoryDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  phone: string
}

/** Medicines previously sold to a patient (matched by phone number). */
export function PatientHistoryDialog({ open, onOpenChange, phone }: PatientHistoryDialogProps) {
  const { data, isLoading } = useQuery({
    queryKey: ['patient-history', phone],
    queryFn: () => fetchPatientHistory(phone),
    enabled: open && phone.trim().length >= 3,
  })

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-2xl">
        <DialogHeader>
          <DialogTitle>Medicine history</DialogTitle>
          <DialogDescription>Earlier sales to the patient with phone {phone}.</DialogDescription>
        </DialogHeader>
        <div className="max-h-[60vh] overflow-y-auto">
          {isLoading ? (
            <div className="space-y-2">
              <Skeleton className="h-10 w-full" />
              <Skeleton className="h-10 w-full" />
            </div>
          ) : !data || data.length === 0 ? (
            <p className="py-8 text-center text-sm text-muted-foreground">No earlier sales for this phone number.</p>
          ) : (
            <table className="w-full text-sm">
              <thead className="text-left text-xs uppercase text-muted-foreground">
                <tr>
                  <th className="py-2 pr-2">Date</th>
                  <th className="py-2 pr-2">Medicine</th>
                  <th className="py-2 pr-2 text-right">Qty</th>
                  <th className="py-2">Dosage / prescriber</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {data.map((row, index) => (
                  <tr key={`${row.sale_id}-${index}`}>
                    <td className="py-2 pr-2 align-top whitespace-nowrap">
                      {formatDate(row.sale_date)}
                      <div className="text-xs text-muted-foreground">{row.reference_number}</div>
                    </td>
                    <td className="py-2 pr-2 align-top">
                      {row.product_name}
                      {row.strength ? ` ${row.strength}` : ''}
                      {row.generic_name && <div className="text-xs text-muted-foreground">{row.generic_name}</div>}
                    </td>
                    <td className="py-2 pr-2 text-right align-top tabular-nums">
                      {row.quantity} {row.unit_name ?? ''}
                      {row.returned_quantity > 0 && <div className="text-xs text-danger">{row.returned_quantity} returned</div>}
                    </td>
                    <td className="py-2 align-top text-xs text-muted-foreground">
                      {row.dosage_instructions || '—'}
                      {row.prescriber_name && <div>Dr/clinic: {row.prescriber_name}</div>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      </DialogContent>
    </Dialog>
  )
}
