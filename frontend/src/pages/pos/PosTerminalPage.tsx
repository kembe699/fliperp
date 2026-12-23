import { useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { ArrowLeftRight, History, Lock, PauseCircle, Printer, ShoppingCart } from 'lucide-react'

import { fetchCurrentCashDrawerSession, fetchPaymentTypes, fetchTaxRates, fetchWarehouses } from '@/api/pos'
import { fetchActiveProducts } from '@/api/products'
import { fetchCustomers } from '@/api/customers'
import { completeSale, createSale, fetchHeldSales, updateSale } from '@/api/sales'
import { uploadPrescription } from '@/api/pharmacy'
import { useModules } from '@/hooks/use-modules'
import { getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
import { useSecondCurrency } from '@/lib/second-currency'
import { useAuthStore } from '@/lib/auth-store'
import { printPdf } from '@/lib/pdf-print'
import type { PatientDetails, Sale } from '@/types/sale'
import { type CartLine, cartTotal, lineKey } from '@/pages/pos/types'

import { PageHeader } from '@/components/layout/PageHeader'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { ProductGrid } from '@/pages/pos/ProductGrid'
import { CartPanel, type UnitOption } from '@/pages/pos/CartPanel'
import { PatientHistoryDialog } from '@/pages/pos/PatientHistoryDialog'
import { PaymentDialog } from '@/pages/pos/PaymentDialog'
import { HeldSalesDialog } from '@/pages/pos/HeldSalesDialog'
import { OpenDrawerDialog } from '@/pages/pos/OpenDrawerDialog'
import { CloseDrawerDialog } from '@/pages/pos/CloseDrawerDialog'
import { CashMovementDialog } from '@/pages/pos/CashMovementDialog'
import { FlipLoaderBlock } from '@/components/brand/FlipLoader'

export function PosTerminalPage() {
  const { format: formatSecond } = useSecondCurrency()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const user = useAuthStore((state) => state.user)
  const { hasModule } = useModules()
  const pharmacy = hasModule('pharmacy')

  const { data: drawerSession, isLoading: drawerLoading } = useQuery({
    queryKey: ['cash-drawer-current'],
    queryFn: fetchCurrentCashDrawerSession,
  })

  const { data: warehouses } = useQuery({ queryKey: ['warehouses'], queryFn: fetchWarehouses })
  const { data: paymentTypes } = useQuery({ queryKey: ['payment-types'], queryFn: fetchPaymentTypes })
  const { data: taxRates } = useQuery({ queryKey: ['tax-rates'], queryFn: fetchTaxRates })
  const { data: products } = useQuery({ queryKey: ['pos-products'], queryFn: () => fetchActiveProducts() })
  const { data: customersPage } = useQuery({
    queryKey: ['pos-customers'],
    queryFn: () => fetchCustomers({ per_page: 100, is_active: true }),
  })
  const customers = customersPage?.data ?? []

  const warehouseId = useMemo(() => {
    if (!warehouses || warehouses.length === 0) return null
    return warehouses.find((warehouse) => warehouse.is_default)?.id ?? warehouses[0].id
  }, [warehouses])

  const [cart, setCart] = useState<CartLine[]>([])
  const cartRef = useRef<HTMLDivElement>(null)
  const cartItemCount = cart.reduce((sum, line) => sum + line.quantity, 0)
  const [customerId, setCustomerId] = useState<number | null>(null)
  const [activeSaleId, setActiveSaleId] = useState<number | null>(null)
  const [resumingReference, setResumingReference] = useState<string | null>(null)
  const [paymentDialogOpen, setPaymentDialogOpen] = useState(false)
  const [heldSalesOpen, setHeldSalesOpen] = useState(false)
  const [closeDrawerOpen, setCloseDrawerOpen] = useState(false)
  const [cashMovementOpen, setCashMovementOpen] = useState(false)
  const [patient, setPatient] = useState<PatientDetails>({})
  const [prescriptionFile, setPrescriptionFile] = useState<File | null>(null)
  const [hasSavedPrescription, setHasSavedPrescription] = useState(false)
  const [historyOpen, setHistoryOpen] = useState(false)
  // Just-held sale: asks whether to print its unpaid order slip.
  const [heldForPrint, setHeldForPrint] = useState<Sale | null>(null)

  const { data: heldSales } = useQuery({ queryKey: ['held-sales'], queryFn: fetchHeldSales })

  const resetCart = () => {
    setCart([])
    setCustomerId(null)
    setActiveSaleId(null)
    setResumingReference(null)
    setPatient({})
    setPrescriptionFile(null)
    setHasSavedPrescription(false)
  }

  /** The product's own unit first, then its pack sizes. */
  const unitOptions = (productId: number): UnitOption[] => {
    const product = products?.find((p) => p.id === productId)
    if (!product) return []
    return [
      { id: null, name: 'Single', price: Number(product.selling_price) },
      ...(product.units ?? []).filter((unit) => unit.id).map((unit) => ({ id: unit.id!, name: unit.name, price: Number(unit.selling_price) })),
    ]
  }

  const handleAddProduct = (productId: number, unitId: number | null = null) => {
    const product = products?.find((p) => p.id === productId)
    if (!product) return
    const unit = unitId ? product.units?.find((u) => u.id === unitId) : undefined
    const key = lineKey(productId, unit?.id ?? null)

    setCart((prev) => {
      const existing = prev.find((line) => line.key === key)
      if (existing) {
        return prev.map((line) => (line.key === key ? { ...line, quantity: line.quantity + 1 } : line))
      }
      const taxRate = taxRates?.find((rate) => rate.id === product.tax_rate_id)
      return [
        ...prev,
        {
          key,
          productId: product.id,
          productName: product.name + (pharmacy && product.strength ? ` ${product.strength}` : ''),
          sku: product.sku ?? "",
          unitPrice: Number(unit ? unit.selling_price : product.selling_price),
          quantity: 1,
          taxRateId: product.tax_rate_id,
          taxRatePercent: taxRate ? Number(taxRate.rate) : 0,
          unitId: unit?.id ?? null,
          unitName: unit?.name ?? null,
          discount: 0,
          dosage: product.default_dosage ?? '',
          requiresPrescription: !!product.requires_prescription,
          isControlled: !!product.is_controlled,
        },
      ]
    })
  }

  const handleUpdateLine = (key: string, patch: Partial<CartLine>) => {
    setCart((prev) => prev.map((line) => (line.key === key ? { ...line, ...patch } : line)))
  }

  /** Switch a line to another pack size; merges into a line already on that size. */
  const handleChangeUnit = (key: string, unitId: number | null) => {
    setCart((prev) => {
      const line = prev.find((l) => l.key === key)
      if (!line) return prev
      const option = unitOptions(line.productId).find((o) => o.id === unitId)
      if (!option) return prev
      const newKey = lineKey(line.productId, unitId)
      const updated: CartLine = { ...line, key: newKey, unitId, unitName: unitId ? option.name : null, unitPrice: option.price, discount: 0 }
      const other = prev.find((l) => l.key === newKey && l.key !== key)
      if (other) {
        return prev
          .filter((l) => l.key !== key)
          .map((l) => (l.key === newKey ? { ...l, quantity: l.quantity + line.quantity } : l))
      }
      return prev.map((l) => (l.key === key ? updated : l))
    })
  }

  const handleRemove = (key: string) => {
    setCart((prev) => prev.filter((line) => line.key !== key))
  }

  const persistMutation = useMutation({
    mutationFn: async (): Promise<Sale> => {
      const items = cart.map((line) => ({
        product_id: line.productId,
        quantity: line.quantity,
        unit_price: line.unitPrice,
        tax_rate_id: line.taxRateId,
        product_unit_id: line.unitId,
        discount_amount: line.discount || 0,
        dosage_instructions: pharmacy && line.dosage ? line.dosage : null,
      }))
      const patientFields: PatientDetails = pharmacy ? patient : {}

      let sale: Sale
      if (activeSaleId) {
        sale = await updateSale(activeSaleId, { customer_id: customerId, items, ...patientFields })
      } else {
        if (!warehouseId) {
          throw new Error('No warehouse is configured for this branch yet.')
        }
        sale = await createSale({
          branch_id: user?.branch_id ?? undefined,
          warehouse_id: warehouseId,
          customer_id: customerId,
          sale_type: 'pos',
          items,
          ...patientFields,
        })
      }

      if (pharmacy && prescriptionFile) {
        await uploadPrescription(sale.id, prescriptionFile)
        setPrescriptionFile(null)
        setHasSavedPrescription(true)
      }
      return sale
    },
  })

  const handleHold = async () => {
    try {
      const sale = await persistMutation.mutateAsync()
      toast.success('Sale held')
      setHeldForPrint(sale)
      resetCart()
      queryClient.invalidateQueries({ queryKey: ['held-sales'] })
    } catch (error) {
      toast.error(getApiErrorInfo(error).message)
    }
  }

  const handlePayClick = async () => {
    try {
      const sale = await persistMutation.mutateAsync()
      setActiveSaleId(sale.id)
      setPaymentDialogOpen(true)
    } catch (error) {
      toast.error(getApiErrorInfo(error).message)
    }
  }

  const completeMutation = useMutation({
    mutationFn: async (rows: { paymentTypeId: number; amount: number }[]) => {
      if (!activeSaleId) throw new Error('No active sale')
      // One request: if completing fails nothing is saved, so pressing Pay again
      // can't add the same payment a second time.
      return completeSale(
        activeSaleId,
        rows.map((row) => ({ payment_type_id: row.paymentTypeId, amount: row.amount })),
      )
    },
    onSuccess: (sale) => {
      toast.success('Sale completed', {
        action: { label: 'Print Receipt', onClick: () => printPdf(`/sales/${sale.id}/receipt`) },
      })
      printPdf(`/sales/${sale.id}/receipt`).catch(() => {
        toast.error('Could not auto-print the receipt. Use "Print Receipt" to try again.')
      })
      if (pharmacy && cart.some((line) => line.dosage.trim() !== '')) {
        toast('Dosage labels', {
          description: 'Print the labels for the medicine bottles/packs.',
          duration: 15_000,
          action: { label: 'Print labels', onClick: () => printPdf(`/sales/${sale.id}/labels`) },
        })
      }
      setPaymentDialogOpen(false)
      resetCart()
      queryClient.invalidateQueries({ queryKey: ['held-sales'] })
      queryClient.invalidateQueries({ queryKey: ['pos-stock-levels'] })
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const handleResume = (sale: Sale) => {
    const lines: CartLine[] = sale.items.map((item) => {
      const product = products?.find((p) => p.id === item.product_id)
      const taxRate = taxRates?.find((rate) => rate.id === item.tax_rate_id)
      const unitId = item.product_unit_id ?? null
      return {
        key: lineKey(item.product_id, unitId),
        productId: item.product_id,
        productName: (product?.name ?? `Product #${item.product_id}`) + (pharmacy && product?.strength ? ` ${product.strength}` : ''),
        sku: product?.sku ?? '',
        unitPrice: Number(item.unit_price),
        quantity: Number(item.quantity),
        taxRateId: item.tax_rate_id,
        taxRatePercent: taxRate ? Number(taxRate.rate) : 0,
        unitId,
        unitName: unitId ? (item.unit_name ?? null) : null,
        discount: Number(item.discount_amount) || 0,
        dosage: item.dosage_instructions ?? '',
        requiresPrescription: !!product?.requires_prescription,
        isControlled: !!product?.is_controlled,
      }
    })
    setCart(lines)
    setCustomerId(sale.customer_id)
    setActiveSaleId(sale.id)
    setResumingReference(sale.reference_number)
    setPatient({
      patient_name: sale.patient_name ?? null,
      patient_phone: sale.patient_phone ?? null,
      patient_age: sale.patient_age ?? null,
      prescriber_name: sale.prescriber_name ?? null,
      prescription_number: sale.prescription_number ?? null,
      insurance_member_number: sale.insurance_member_number ?? null,
    })
    setPrescriptionFile(null)
    setHasSavedPrescription(!!sale.has_prescription_file)
    setHeldSalesOpen(false)
  }

  const selectedCustomer = customers.find((customer) => customer.id === customerId)
  const allowPartial = selectedCustomer?.customer_type === 'credit'

  if (drawerLoading) {
    return <FlipLoaderBlock label="Loading terminal…" />
  }

  if (!drawerSession) {
    return <OpenDrawerDialog branchId={user?.branch_id ?? undefined} />
  }

  return (
    <div className="flex flex-col lg:h-full">
      <PageHeader
        title="POS Terminal"
        action={
          <div className="flex gap-2">
            <Button variant="outline" onClick={() => navigate('/receipts')} className="gap-2">
              <History className="h-4 w-4" />
              Sales History
            </Button>
            <Button variant="outline" onClick={() => setHeldSalesOpen(true)} className="gap-2">
              <PauseCircle className="h-4 w-4" />
              Held Sales
              {heldSales && heldSales.length > 0 && (
                <span className="ml-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-xs text-primary-foreground">
                  {heldSales.length}
                </span>
              )}
            </Button>
            <Button variant="outline" onClick={() => setCashMovementOpen(true)} className="gap-2">
              <ArrowLeftRight className="h-4 w-4" />
              Cash In / Out
            </Button>
            <Button variant="outline" onClick={() => setCloseDrawerOpen(true)} className="gap-2">
              <Lock className="h-4 w-4" />
              Close Shift
            </Button>
          </div>
        }
      />

      {/* Phones: products (two-thirds of the screen, scrolling inside) then the cart below. */}
      <div className="grid grid-cols-1 gap-4 lg:min-h-0 lg:flex-1 lg:grid-cols-[1fr_380px] lg:gap-6">
        <div className="h-[65dvh] min-h-0 rounded-xl border border-border bg-card p-3 sm:p-4 lg:h-auto">
          <ProductGrid warehouseId={warehouseId} onAddProduct={handleAddProduct} pharmacy={pharmacy} />
        </div>
        <div ref={cartRef} className="min-h-0 scroll-mt-3">
          <CartPanel
            lines={cart}
            onUpdateLine={handleUpdateLine}
            onChangeUnit={handleChangeUnit}
            onRemove={handleRemove}
            unitOptions={unitOptions}
            customers={customers}
            customerId={customerId}
            onCustomerChange={setCustomerId}
            onHold={handleHold}
            onPay={handlePayClick}
            isBusy={persistMutation.isPending}
            resumingReference={resumingReference}
            pharmacy={pharmacy}
            patient={patient}
            onPatientChange={(patch) => setPatient((prev) => ({ ...prev, ...patch }))}
            prescriptionFile={prescriptionFile}
            onPrescriptionFile={setPrescriptionFile}
            hasSavedPrescription={hasSavedPrescription}
            onShowHistory={() => setHistoryOpen(true)}
          />
        </div>
      </div>

      {/* Phones: the cart sits below the products, so keep the total in view and jump to it. */}
      {cart.length > 0 && (
        <div className="fixed inset-x-0 bottom-0 z-30 flex items-center justify-between gap-3 border-t border-border bg-card px-4 py-3 shadow-[0_-4px_12px_rgba(0,0,0,0.06)] lg:hidden">
          <div className="min-w-0">
            <p className="text-xs text-muted-foreground">
              {cartItemCount} {cartItemCount === 1 ? 'item' : 'items'}
            </p>
            <p className="text-lg font-bold tabular-nums text-foreground">{formatCurrency(cartTotal(cart))}</p>
            {formatSecond && <p className="text-xs tabular-nums text-muted-foreground">{formatSecond(cartTotal(cart))}</p>}
          </div>
          <Button onClick={() => cartRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })} className="gap-1.5">
            <ShoppingCart className="h-4 w-4" />
            View cart
          </Button>
        </div>
      )}
      {cart.length > 0 && <div className="h-20 lg:hidden" aria-hidden />}

      <Dialog open={heldForPrint !== null} onOpenChange={(open) => !open && setHeldForPrint(null)}>
        <DialogContent className="max-w-sm">
          <DialogHeader>
            <DialogTitle>Print unpaid order?</DialogTitle>
            <DialogDescription>
              Sale {heldForPrint?.reference_number} is on hold. Print an unpaid order slip for the customer?
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setHeldForPrint(null)}>
              No
            </Button>
            <Button
              autoFocus
              onClick={() => {
                const sale = heldForPrint
                setHeldForPrint(null)
                if (sale) {
                  printPdf(`/sales/${sale.id}/receipt`).catch(() => toast.error('Could not print the unpaid order.'))
                }
              }}
            >
              <Printer className="h-4 w-4" />
              Yes, print
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <PaymentDialog
        open={paymentDialogOpen}
        onOpenChange={setPaymentDialogOpen}
        totalDue={cartTotal(cart)}
        paymentTypes={paymentTypes ?? []}
        allowPartial={allowPartial}
        isSubmitting={completeMutation.isPending}
        onComplete={(rows) => completeMutation.mutate(rows)}
      />

      {pharmacy && <PatientHistoryDialog open={historyOpen} onOpenChange={setHistoryOpen} phone={patient.patient_phone ?? ''} />}

      <HeldSalesDialog
        open={heldSalesOpen}
        onOpenChange={setHeldSalesOpen}
        onResume={handleResume}
        onCancelled={(sale) => {
          if (sale.id === activeSaleId) resetCart()
        }}
      />

      <CashMovementDialog
        open={cashMovementOpen}
        onOpenChange={setCashMovementOpen}
        expectedInDrawer={drawerSession?.expected_closing ?? null}
      />

      {drawerSession && (
        <CloseDrawerDialog open={closeDrawerOpen} onOpenChange={setCloseDrawerOpen} session={drawerSession} />
      )}
    </div>
  )
}
