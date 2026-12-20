import { useState } from 'react'
import { ChevronDown, ChevronUp, FileText, History, Minus, Paperclip, Plus, ShoppingCart, Stethoscope, Trash2 } from 'lucide-react'

import { formatCurrency } from '@/lib/currency'
import { useSecondCurrency } from '@/lib/second-currency'
import { cn } from '@/lib/utils'
import type { Customer } from '@/types/customer'
import type { PatientDetails } from '@/types/sale'
import { cartSubtotal, cartTax, cartTotal, lineTotal, round2, type CartLine } from '@/pages/pos/types'

import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { EmptyState } from '@/components/shared/EmptyState'
import { SearchableSelect } from '@/components/shared/SearchableSelect'

export interface UnitOption {
  /** null = the product's own (base) unit. */
  id: number | null
  name: string
  price: number
}

interface CartPanelProps {
  lines: CartLine[]
  onUpdateLine: (key: string, patch: Partial<CartLine>) => void
  onChangeUnit: (key: string, unitId: number | null) => void
  onRemove: (key: string) => void
  unitOptions: (productId: number) => UnitOption[]
  customers: Customer[]
  customerId: number | null
  onCustomerChange: (customerId: number | null) => void
  onHold: () => void
  onPay: () => void
  isBusy: boolean
  resumingReference: string | null
  /** Pharmacy module: patient, prescription and dosage fields. */
  pharmacy?: boolean
  patient?: PatientDetails
  onPatientChange?: (patch: PatientDetails) => void
  prescriptionFile?: File | null
  onPrescriptionFile?: (file: File | null) => void
  hasSavedPrescription?: boolean
  onShowHistory?: () => void
}

function qtyLabel(value: number): string {
  return Number.isInteger(value) ? String(value) : String(round2(value))
}

export function CartPanel({
  lines,
  onUpdateLine,
  onChangeUnit,
  onRemove,
  unitOptions,
  customers,
  customerId,
  onCustomerChange,
  onHold,
  onPay,
  isBusy,
  resumingReference,
  pharmacy = false,
  patient = {},
  onPatientChange,
  prescriptionFile,
  onPrescriptionFile,
  hasSavedPrescription,
  onShowHistory,
}: CartPanelProps) {
  const { second, format: formatSecond } = useSecondCurrency()
  const [openLine, setOpenLine] = useState<string | null>(null)
  const [patientOpen, setPatientOpen] = useState(false)
  const subtotal = cartSubtotal(lines)
  const tax = cartTax(lines)
  const total = cartTotal(lines)

  const needsPrescription = lines.some((line) => line.requiresPrescription || line.isControlled)
  const needsControlled = lines.some((line) => line.isControlled)
  const missing: string[] = []
  if (needsPrescription) {
    if (!patient.patient_name) missing.push('patient name')
    if (!patient.prescriber_name) missing.push('prescriber')
  }
  if (needsControlled) {
    if (!patient.prescription_number) missing.push('prescription number')
    if (!patient.patient_phone) missing.push('patient phone')
  }
  const showPatient = patientOpen || missing.length > 0

  const setPatient = (patch: PatientDetails) => onPatientChange?.(patch)

  return (
    <div className="flex h-full flex-col">
      <div className="mb-3">
        <p className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Customer</p>
        <SearchableSelect
          options={customers.map((customer) => ({ value: String(customer.id), label: customer.name, sublabel: customer.phone }))}
          value={customerId ? String(customerId) : null}
          onChange={(value) => onCustomerChange(value ? Number(value) : null)}
          placeholder="Walk-in customer"
          searchPlaceholder="Search customers…"
        />
      </div>

      {pharmacy && (
        <div className={cn('mb-3 rounded-xl border bg-card', missing.length > 0 ? 'border-warning' : 'border-border')}>
          <button
            type="button"
            onClick={() => setPatientOpen((open) => !open)}
            className="flex w-full items-center gap-2 px-3 py-2.5 text-left text-sm font-medium text-foreground"
            aria-expanded={showPatient}
          >
            <Stethoscope className="h-4 w-4 text-primary" />
            <span className="flex-1">
              Patient & prescription
              {patient.patient_name ? <span className="ml-1 font-normal text-muted-foreground">· {patient.patient_name}</span> : null}
            </span>
            {needsPrescription && (
              <span className={cn('rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase', missing.length > 0 ? 'bg-warning-bg text-warning' : 'bg-success-bg text-success')}>
                {missing.length > 0 ? 'Required' : 'Done'}
              </span>
            )}
            {showPatient ? <ChevronUp className="h-4 w-4 text-muted-foreground" /> : <ChevronDown className="h-4 w-4 text-muted-foreground" />}
          </button>
          {showPatient && (
            <div className="grid grid-cols-2 gap-2 border-t border-border px-3 pb-3 pt-2.5">
              <div className="col-span-2 space-y-1">
                <Label htmlFor="patient_name" className="text-xs">Patient name</Label>
                <Input id="patient_name" className="h-9" value={patient.patient_name ?? ''} onChange={(e) => setPatient({ patient_name: e.target.value })} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="patient_phone" className="text-xs">Phone</Label>
                <div className="flex gap-1">
                  <Input id="patient_phone" className="h-9" inputMode="tel" value={patient.patient_phone ?? ''} onChange={(e) => setPatient({ patient_phone: e.target.value })} />
                  {onShowHistory && (
                    <Button type="button" variant="outline" size="sm" className="h-9 px-2" disabled={(patient.patient_phone ?? '').trim().length < 3} onClick={onShowHistory} title="Medicine history">
                      <History className="h-4 w-4" />
                    </Button>
                  )}
                </div>
              </div>
              <div className="space-y-1">
                <Label htmlFor="patient_age" className="text-xs">Age</Label>
                <Input id="patient_age" className="h-9" value={patient.patient_age ?? ''} onChange={(e) => setPatient({ patient_age: e.target.value })} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="prescriber_name" className="text-xs">Prescriber</Label>
                <Input id="prescriber_name" className="h-9" placeholder="Doctor / clinic" value={patient.prescriber_name ?? ''} onChange={(e) => setPatient({ prescriber_name: e.target.value })} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="prescription_number" className="text-xs">Prescription no.</Label>
                <Input id="prescription_number" className="h-9" value={patient.prescription_number ?? ''} onChange={(e) => setPatient({ prescription_number: e.target.value })} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="insurance_member_number" className="text-xs">Insurance member no.</Label>
                <Input id="insurance_member_number" className="h-9" value={patient.insurance_member_number ?? ''} onChange={(e) => setPatient({ insurance_member_number: e.target.value })} />
              </div>
              <div className="space-y-1">
                <Label className="text-xs">Prescription copy</Label>
                <label className="flex h-9 cursor-pointer items-center gap-1.5 truncate rounded-md border border-input px-2 text-xs text-muted-foreground hover:bg-accent">
                  {prescriptionFile ? <FileText className="h-3.5 w-3.5 shrink-0 text-primary" /> : <Paperclip className="h-3.5 w-3.5 shrink-0" />}
                  <span className="truncate">{prescriptionFile ? prescriptionFile.name : hasSavedPrescription ? 'Attached ✓ (replace)' : 'Photo or PDF'}</span>
                  <input
                    type="file"
                    accept="image/*,application/pdf"
                    capture="environment"
                    className="hidden"
                    onChange={(e) => onPrescriptionFile?.(e.target.files?.[0] ?? null)}
                  />
                </label>
              </div>
              {missing.length > 0 && (
                <p className="col-span-2 text-xs text-warning">Prescription medicine in the cart: enter the {missing.join(', ')}.</p>
              )}
            </div>
          )}
        </div>
      )}

      {resumingReference && (
        <div className="mb-3 rounded-lg bg-info-bg px-3 py-2 text-xs font-medium text-info">
          Resuming held sale {resumingReference}
        </div>
      )}

      <div className="flex-1 overflow-y-auto rounded-xl border border-border bg-card">
        {lines.length === 0 ? (
          <EmptyState icon={ShoppingCart} title="Cart is empty" subtext="Tap a product or scan a barcode to add it to the sale." />
        ) : (
          <ul className="divide-y divide-border">
            {lines.map((line) => {
              const options = unitOptions(line.productId)
              const expanded = openLine === line.key
              return (
                <li key={line.key} className="p-3">
                  <div className="flex items-start gap-2">
                    <button
                      type="button"
                      className="min-w-0 flex-1 text-left"
                      onClick={() => setOpenLine(expanded ? null : line.key)}
                      aria-expanded={expanded}
                      title="Pack size, discount and dosage"
                    >
                      <p className="text-sm font-medium leading-snug text-foreground [overflow-wrap:anywhere]">
                        {line.productName}
                        {pharmacy && (line.requiresPrescription || line.isControlled) && (
                          <span className={cn('ml-1 inline-block rounded px-1 align-middle text-[9px] font-bold uppercase', line.isControlled ? 'bg-danger-bg text-danger' : 'bg-warning-bg text-warning')}>Rx</span>
                        )}
                        {expanded ? <ChevronUp className="ml-1 inline h-3.5 w-3.5 align-middle text-muted-foreground" /> : <ChevronDown className="ml-1 inline h-3.5 w-3.5 align-middle text-muted-foreground" />}
                      </p>
                    </button>
                    <button
                      type="button"
                      onClick={() => onRemove(line.key)}
                      className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:bg-danger-bg hover:text-danger"
                      aria-label="Remove item"
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </button>
                  </div>
                  <div className="mt-1.5 flex items-center justify-between gap-3">
                    <div className="min-w-0 text-xs text-muted-foreground">
                      <p>
                        {formatCurrency(line.unitPrice)} {line.unitName ? `per ${line.unitName}` : 'each'}
                      </p>
                      {line.discount > 0 && <p>Discount −{formatCurrency(line.discount)}</p>}
                    </div>
                    <div className="flex shrink-0 items-center gap-3">
                      <div className="flex shrink-0 items-center gap-1">
                        <button
                          type="button"
                          onClick={() => onUpdateLine(line.key, { quantity: Math.max(1, line.quantity - 1) })}
                          className="flex h-7 w-7 items-center justify-center rounded-md border border-border hover:bg-accent"
                          aria-label="Less"
                        >
                          <Minus className="h-3.5 w-3.5" />
                        </button>
                        <input
                          type="number"
                          inputMode="decimal"
                          min="0.01"
                          step="any"
                          aria-label="Quantity"
                          className="h-7 w-11 rounded-md border border-border bg-transparent text-center text-sm font-medium"
                          value={qtyLabel(line.quantity)}
                          onChange={(e) => {
                            const value = Number(e.target.value)
                            if (value > 0) onUpdateLine(line.key, { quantity: value })
                          }}
                        />
                        <button
                          type="button"
                          onClick={() => onUpdateLine(line.key, { quantity: line.quantity + 1 })}
                          className="flex h-7 w-7 items-center justify-center rounded-md border border-border hover:bg-accent"
                          aria-label="More"
                        >
                          <Plus className="h-3.5 w-3.5" />
                        </button>
                      </div>
                      <div className="min-w-[5.5rem] text-right">
                        <p className="text-sm font-semibold tabular-nums text-foreground">{formatCurrency(lineTotal(line))}</p>
                        {formatSecond && <p className="text-xs tabular-nums text-muted-foreground">{formatSecond(lineTotal(line))}</p>}
                      </div>
                    </div>
                  </div>

                  {expanded && (
                    <div className="mt-2 grid grid-cols-2 gap-2 rounded-lg bg-muted/40 p-2">
                      {options.length > 1 && (
                        <div className="space-y-1">
                          <Label className="text-xs">Sold as</Label>
                          <select
                            className="h-8 w-full rounded-md border border-input bg-card px-2 text-sm"
                            value={line.unitId ?? ''}
                            onChange={(e) => onChangeUnit(line.key, e.target.value ? Number(e.target.value) : null)}
                          >
                            {options.map((option) => (
                              <option key={option.id ?? 'base'} value={option.id ?? ''}>
                                {option.name} · {formatCurrency(option.price)}
                              </option>
                            ))}
                          </select>
                        </div>
                      )}
                      <div className="space-y-1">
                        <Label className="text-xs">Discount (amount)</Label>
                        <Input
                          type="number"
                          inputMode="decimal"
                          min="0"
                          step="0.01"
                          className="h-8"
                          value={line.discount || ''}
                          placeholder="0.00"
                          onChange={(e) => {
                            const value = Math.max(0, Number(e.target.value) || 0)
                            onUpdateLine(line.key, { discount: Math.min(value, round2(line.unitPrice * line.quantity)) })
                          }}
                        />
                      </div>
                      {pharmacy && (
                        <div className="col-span-2 space-y-1">
                          <Label className="text-xs">Dosage (printed on the label)</Label>
                          <Input
                            className="h-8"
                            placeholder="e.g. 1 tablet 3 times a day after meals"
                            value={line.dosage}
                            onChange={(e) => onUpdateLine(line.key, { dosage: e.target.value })}
                          />
                        </div>
                      )}
                    </div>
                  )}
                </li>
              )
            })}
          </ul>
        )}
      </div>

      <div className="mt-3 space-y-1.5 rounded-xl border border-border bg-card p-4">
        <div className="flex justify-between text-sm text-muted-foreground">
          <span>Subtotal</span>
          <span>{formatCurrency(subtotal)}</span>
        </div>
        <div className="flex justify-between text-sm text-muted-foreground">
          <span>Tax</span>
          <span>{formatCurrency(tax)}</span>
        </div>
        <div className="flex justify-between border-t border-border pt-1.5 text-base font-bold text-foreground">
          <span>Total</span>
          <span>{formatCurrency(total)}</span>
        </div>
        {second && formatSecond && (
          <div className="flex justify-between text-sm font-semibold text-muted-foreground">
            <span>Total in {second.currency_code}</span>
            <span>{formatSecond(total)}</span>
          </div>
        )}
      </div>

      <div className="mt-3 grid grid-cols-2 gap-2">
        <Button variant="outline" onClick={onHold} disabled={lines.length === 0 || isBusy}>
          Hold Sale
        </Button>
        <Button onClick={onPay} disabled={lines.length === 0 || isBusy || (pharmacy && missing.length > 0)}>
          Pay
        </Button>
      </div>
    </div>
  )
}
