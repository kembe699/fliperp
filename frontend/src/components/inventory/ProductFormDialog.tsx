import { useEffect, useRef, useState, type ReactNode } from 'react'
import { useForm, Controller } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Plus, Trash2, Upload, X } from 'lucide-react'

import {
  createProduct,
  createProductVariant,
  deleteProductImage,
  deleteProductVariant,
  fetchCategories,
  fetchStockLevels,
  fetchUnitsOfMeasure,
  fetchWarehouses,
  updateProduct,
  uploadProductImage,
} from '@/api/inventory'
import { fetchDepartments } from '@/api/hr'
import { fetchTaxRates } from '@/api/pos'
import { applyFieldErrors, getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
import { useSecondCurrency } from '@/lib/second-currency'
import { cn } from '@/lib/utils'
import { useModules } from '@/hooks/use-modules'
import type { Product } from '@/types/inventory'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { ProductImage } from '@/components/inventory/ProductImage'

const productSchema = z.object({
  name: z.string().min(1, 'Name is required'),
  sku: z.string(),
  barcode: z.string().optional().or(z.literal('')),
  description: z.string().optional().or(z.literal('')),
  category_id: z.string().min(1, 'Category is required'),
  department_id: z.string().min(1, 'Department is required'),
  unit_of_measure_id: z.string().min(1, 'Unit of measure is required'),
  tax_rate_id: z.string().optional(),
  cost_price: z.number().min(0),
  selling_price: z.number().min(0),
  reorder_level: z.number().min(0),
  track_inventory: z.boolean(),
  is_active: z.boolean(),
  generic_name: z.string().optional(),
  strength: z.string().optional(),
  dosage_form: z.string().optional(),
  manufacturer: z.string().optional(),
  default_dosage: z.string().optional(),
  requires_prescription: z.boolean(),
  is_controlled: z.boolean(),
  track_batches: z.boolean(),
  opening_stock: z.number({ error: 'Enter a number (0 if none)' }).min(0, 'Cannot be negative'),
  opening_warehouse_id: z.string(),
  opening_batch_number: z.string(),
  opening_expiry_date: z.string(),
})

interface PackRow {
  key: string
  name: string
  factor: string
  selling_price: string
  barcode: string
}

const DOSAGE_FORMS = ['Tablet', 'Capsule', 'Syrup', 'Suspension', 'Injection', 'Cream', 'Ointment', 'Drops', 'Inhaler', 'Suppository', 'Sachet', 'Other']

type ProductFormSchema = z.infer<typeof productSchema>

interface ProductFormDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  product?: Product | null
  /** Prefills a new product's name, e.g. what was typed into an item search. */
  initialName?: string
  /** Called with the saved product, e.g. to add a just-created item to an order. */
  onSaved?: (product: Product) => void
  /** Render the form on its own page instead of in a pop-up. */
  asPage?: boolean
}

export function ProductFormDialog({ open, onOpenChange, product, initialName, onSaved, asPage = false }: ProductFormDialogProps) {
  const queryClient = useQueryClient()
  const isEdit = !!product
  const { hasModule } = useModules()
  const pharmacy = hasModule('pharmacy')
  const [packs, setPacks] = useState<PackRow[]>([])

  const { data: categories } = useQuery({ queryKey: ['categories'], queryFn: fetchCategories, enabled: open })
  const { data: departments } = useQuery({ queryKey: ['departments'], queryFn: fetchDepartments, enabled: open })
  const { data: units } = useQuery({ queryKey: ['units-of-measure'], queryFn: fetchUnitsOfMeasure, enabled: open })
  const { data: taxRates } = useQuery({ queryKey: ['tax-rates'], queryFn: fetchTaxRates, enabled: open })
  const { data: warehouses } = useQuery({ queryKey: ['warehouses'], queryFn: fetchWarehouses, enabled: open && !isEdit })
  // Editing: the stock the system holds now, per warehouse (read-only here; change it with a stock adjustment)
  const { data: stockLevels } = useQuery({
    queryKey: ['stock-levels-product', product?.id],
    queryFn: () => fetchStockLevels({ product_id: product!.id }),
    enabled: open && isEdit && !!product?.track_inventory,
  })
  const systemQty = stockLevels?.reduce((sum, level) => sum + Number(level.quantity_on_hand), 0) ?? 0
  // The company's other currency at today's rate (e.g. SSP when the base is USD); null when none is set
  const { format: formatSecond } = useSecondCurrency()
  const inSecond = (amount: number) => (formatSecond && Number.isFinite(amount) && amount > 0 ? <p className="text-xs text-muted-foreground">≈ {formatSecond(amount)}</p> : null)

  const {
    register,
    handleSubmit,
    control,
    reset,
    setError,
    setValue,
    watch,
    formState: { errors, isSubmitting },
  } = useForm<ProductFormSchema>({
    resolver: zodResolver(productSchema),
    defaultValues: {
      name: '', sku: '', barcode: '', description: '', category_id: '', department_id: '', unit_of_measure_id: '',
      tax_rate_id: undefined, cost_price: 0, selling_price: 0, reorder_level: 0, track_inventory: true, is_active: true,
      generic_name: '', strength: '', dosage_form: '', manufacturer: '', default_dosage: '',
      requires_prescription: false, is_controlled: false, track_batches: false,
      opening_stock: 0, opening_warehouse_id: '', opening_batch_number: '', opening_expiry_date: '',
    },
  })

  // Image
  const fileInputRef = useRef<HTMLInputElement>(null)
  const [imageMode, setImageMode] = useState<'upload' | 'url'>('url')
  const [imageFile, setImageFile] = useState<File | null>(null)
  const [imageFilePreview, setImageFilePreview] = useState<string | null>(null)
  const [imageUrlInput, setImageUrlInput] = useState('')
  const [removeExistingImage, setRemoveExistingImage] = useState(false)

  useEffect(() => {
    if (!open) return
    reset({
      name: product?.name ?? initialName ?? '',
      sku: product?.sku ?? '',
      barcode: product?.barcode ?? '',
      description: product?.description ?? '',
      category_id: product ? String(product.category_id) : '',
      department_id: product?.department_id ? String(product.department_id) : '',
      unit_of_measure_id: product ? String(product.unit_of_measure_id) : '',
      tax_rate_id: product?.tax_rate_id ? String(product.tax_rate_id) : undefined,
      cost_price: product?.cost_price ?? 0,
      selling_price: product?.selling_price ?? 0,
      reorder_level: product?.reorder_level ?? 0,
      track_inventory: product?.track_inventory ?? true,
      is_active: product?.is_active ?? true,
      generic_name: product?.generic_name ?? '',
      strength: product?.strength ?? '',
      dosage_form: product?.dosage_form ?? '',
      manufacturer: product?.manufacturer ?? '',
      default_dosage: product?.default_dosage ?? '',
      requires_prescription: product?.requires_prescription ?? false,
      is_controlled: product?.is_controlled ?? false,
      track_batches: product?.track_batches ?? false,
      opening_stock: 0,
      opening_warehouse_id: '',
      opening_batch_number: '',
      opening_expiry_date: '',
    })
    setPacks(
      (product?.units ?? []).map((unit) => ({
        key: crypto.randomUUID(),
        name: unit.name,
        factor: String(Number(unit.factor)),
        selling_price: String(Number(unit.selling_price)),
        barcode: unit.barcode ?? '',
      })),
    )
    setImageMode('url')
    setImageFile(null)
    setImageFilePreview(null)
    setImageUrlInput(product?.image_url ?? '')
    setRemoveExistingImage(false)
  }, [open, product, initialName, reset])

  // Opening stock goes into the default warehouse unless another is picked.
  const openingWarehouseId = watch('opening_warehouse_id')
  useEffect(() => {
    if (!open || isEdit || openingWarehouseId || !warehouses?.length) return
    const preferred = warehouses.find((w) => w.is_default) ?? warehouses[0]
    setValue('opening_warehouse_id', String(preferred.id))
  }, [open, isEdit, openingWarehouseId, warehouses, setValue])
  const trackInventory = watch('track_inventory')
  const trackBatches = watch('track_batches')
  const openingStock = watch('opening_stock')
  const costPrice = watch('cost_price')
  const showOpening = !isEdit && trackInventory

  const handleFileSelect = (file: File | null) => {
    setImageFile(file)
    setImageFilePreview(file ? URL.createObjectURL(file) : null)
    setRemoveExistingImage(false)
  }

  const clearImage = () => {
    setImageFile(null)
    setImageFilePreview(null)
    setImageUrlInput('')
    if (fileInputRef.current) fileInputRef.current.value = ''
    setRemoveExistingImage(true)
  }

  const mutation = useMutation({
    mutationFn: async (values: ProductFormSchema) => {
      const payload = {
        name: values.name,
        sku: values.sku.trim() || null,
        barcode: values.barcode || null,
        description: values.description || null,
        category_id: Number(values.category_id),
        department_id: Number(values.department_id),
        unit_of_measure_id: Number(values.unit_of_measure_id),
        tax_rate_id: values.tax_rate_id ? Number(values.tax_rate_id) : null,
        cost_price: values.cost_price,
        selling_price: values.selling_price,
        reorder_level: values.reorder_level,
        track_inventory: values.track_inventory,
        is_active: values.is_active,
        ...(imageMode === 'url' ? { image_url: imageUrlInput || null } : {}),
        ...(pharmacy
          ? {
              generic_name: values.generic_name || null,
              strength: values.strength || null,
              dosage_form: values.dosage_form || null,
              manufacturer: values.manufacturer || null,
              default_dosage: values.default_dosage || null,
              requires_prescription: values.requires_prescription,
              is_controlled: values.is_controlled,
              track_batches: values.track_batches,
              units: packs
                .filter((pack) => pack.name.trim() !== '')
                .map((pack) => ({
                  name: pack.name.trim(),
                  factor: Number(pack.factor) || 0,
                  selling_price: Number(pack.selling_price) || 0,
                  barcode: pack.barcode.trim() || null,
                })),
            }
          : {}),
      }
      if (showOpening && values.opening_stock > 0) {
        Object.assign(payload, {
          opening_stock: values.opening_stock,
          opening_warehouse_id: values.opening_warehouse_id ? Number(values.opening_warehouse_id) : null,
          ...(pharmacy && values.track_batches
            ? {
                opening_batch_number: values.opening_batch_number.trim() || null,
                opening_expiry_date: values.opening_expiry_date || null,
              }
            : {}),
        })
      }
      const saved = isEdit ? await updateProduct(product!.id, payload) : await createProduct(payload)

      if (imageMode === 'upload' && imageFile) {
        return uploadProductImage(saved.id, imageFile)
      }
      if (imageMode === 'upload' && removeExistingImage && isEdit) {
        return deleteProductImage(saved.id)
      }

      return saved
    },
    onSuccess: (saved) => {
      toast.success(isEdit ? 'Product updated' : 'Product created')
      queryClient.invalidateQueries({ queryKey: ['products'] })
      onSaved?.(saved)
      if (!asPage) onOpenChange(false)
    },
    onError: (error) => {
      const info = getApiErrorInfo(error)
      if (info.errors) {
        applyFieldErrors(info.errors, setError).forEach((message) => toast.error(message))
      } else {
        toast.error(info.message)
      }
    },
  })

  // Variants
  const queryClientForVariants = useQueryClient()
  const [variantName, setVariantName] = useState('')
  const [variantSku, setVariantSku] = useState('')
  const [variantAdjustment, setVariantAdjustment] = useState('0')

  const addVariantMutation = useMutation({
    mutationFn: () =>
      createProductVariant(product!.id, { name: variantName, sku: variantSku, price_adjustment: Number(variantAdjustment) || 0 }),
    onSuccess: () => {
      toast.success('Variant added')
      setVariantName('')
      setVariantSku('')
      setVariantAdjustment('0')
      queryClientForVariants.invalidateQueries({ queryKey: ['products'] })
      queryClientForVariants.invalidateQueries({ queryKey: ['product', product?.id] })
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const removeVariantMutation = useMutation({
    mutationFn: (variantId: number) => deleteProductVariant(product!.id, variantId),
    onSuccess: () => {
      toast.success('Variant removed')
      queryClientForVariants.invalidateQueries({ queryKey: ['products'] })
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const fieldError = (message?: string) => (message ? <p className="text-xs text-destructive">{message}</p> : null)
  const sellingPrice = watch('selling_price')
  // Margin is counted on the cost (markup), so any percentage works:
  // selling price = cost x (1 + margin/100).
  const margin = costPrice > 0 && sellingPrice >= 0 ? ((sellingPrice - costPrice) / costPrice) * 100 : null

  // Typing a margin sets the selling price from the cost. While it's being
  // typed it isn't overwritten.
  const [marginInput, setMarginInput] = useState('')
  const [editingMargin, setEditingMargin] = useState(false)
  useEffect(() => {
    if (!editingMargin) setMarginInput(margin === null || !Number.isFinite(margin) ? '' : String(Math.round(margin * 100) / 100))
  }, [margin, editingMargin])
  const applyMargin = (text: string) => {
    setMarginInput(text)
    const percent = Number(text)
    if (text.trim() === '' || !Number.isFinite(percent) || percent < -100 || !(costPrice > 0)) return
    const price = Math.round(costPrice * (1 + percent / 100) * 100) / 100
    setValue('selling_price', price, { shouldValidate: true, shouldDirty: true })
  }

  const generalFields = (
    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <div className="space-y-1.5 sm:col-span-2">
        <Label htmlFor="name" required>Name</Label>
        <Input id="name" {...register('name')} />
        {fieldError(errors.name?.message)}
      </div>
      <div className="space-y-1.5">
        <Label htmlFor="sku">SKU</Label>
        <Input id="sku" {...register('sku')} />
        {fieldError(errors.sku?.message)}
      </div>
      <div className="space-y-1.5">
        <Label htmlFor="barcode">Barcode</Label>
        <Input id="barcode" {...register('barcode')} />
      </div>
      <div className="space-y-1.5">
        <Label required>Category</Label>
        <Controller
          control={control}
          name="category_id"
          render={({ field }) => (
            <Select value={field.value} onValueChange={(value) => value && field.onChange(value)}>
              <SelectTrigger>
                <SelectValue placeholder="Select category" />
              </SelectTrigger>
              <SelectContent>
                {categories?.map((category) => (
                  <SelectItem key={category.id} value={String(category.id)}>
                    {category.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        />
        {fieldError(errors.category_id?.message)}
      </div>
      <div className="space-y-1.5">
        <Label required>Department</Label>
        <Controller
          control={control}
          name="department_id"
          render={({ field }) => (
            <Select value={field.value} onValueChange={(value) => value && field.onChange(value)}>
              <SelectTrigger>
                <SelectValue placeholder="Select department" />
              </SelectTrigger>
              <SelectContent>
                {departments?.map((department) => (
                  <SelectItem key={department.id} value={String(department.id)}>
                    {department.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        />
        {fieldError(errors.department_id?.message)}
        {departments?.length === 0 && <p className="text-xs text-muted-foreground">Add departments under HR & Payroll → Departments first.</p>}
      </div>
      <div className="space-y-1.5 sm:col-span-2 xl:col-span-3">
        <Label htmlFor="description">Description</Label>
        <Textarea id="description" rows={3} {...register('description')} />
      </div>
    </div>
  )

  const pricingFields = (
    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <div className="space-y-1.5">
        <Label htmlFor="cost_price" required>Cost Price</Label>
        <Input id="cost_price" type="number" step="0.01" min="0" {...register('cost_price', { valueAsNumber: true })} />
        {inSecond(costPrice)}
        {fieldError(errors.cost_price?.message)}
      </div>
      <div className="space-y-1.5">
        <Label htmlFor="selling_price" required>Selling Price</Label>
        <Input id="selling_price" type="number" step="0.01" min="0" {...register('selling_price', { valueAsNumber: true })} />
        {inSecond(sellingPrice)}
        {fieldError(errors.selling_price?.message)}
      </div>
      <div className="space-y-1.5">
        <Label htmlFor="margin_percent">Margin % (on cost)</Label>
        <div className="relative">
          <Input
            id="margin_percent"
            type="number"
            step="0.01"
            placeholder="e.g. 30"
            className="pr-8"
            value={marginInput}
            onFocus={() => setEditingMargin(true)}
            onBlur={() => setEditingMargin(false)}
            onChange={(event) => applyMargin(event.target.value)}
          />
          <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted-foreground">%</span>
        </div>
        <p className="text-xs text-muted-foreground">
          {editingMargin && !(costPrice > 0)
            ? 'Enter the cost price first.'
            : margin !== null
                ? `Profit ${formatCurrency(sellingPrice - costPrice)}${formatSecond ? ` (≈ ${formatSecond(sellingPrice - costPrice)})` : ''} per unit`
                : 'Type a margin to work out the selling price.'}
        </p>
      </div>
      <div className="space-y-1.5">
        <Label required>Unit of Measure</Label>
        <Controller
          control={control}
          name="unit_of_measure_id"
          render={({ field }) => (
            <Select value={field.value} onValueChange={(value) => value && field.onChange(value)}>
              <SelectTrigger>
                <SelectValue placeholder="Select unit" />
              </SelectTrigger>
              <SelectContent>
                {units?.map((unit) => (
                  <SelectItem key={unit.id} value={String(unit.id)}>
                    {unit.name} ({unit.abbreviation})
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        />
        {fieldError(errors.unit_of_measure_id?.message)}
      </div>
      <div className="space-y-1.5">
        <Label>Tax Rate</Label>
        <Controller
          control={control}
          name="tax_rate_id"
          render={({ field }) => (
            <Select value={field.value ?? 'none'} onValueChange={(value) => field.onChange(value === 'none' ? undefined : value)}>
              <SelectTrigger>
                <SelectValue placeholder="None" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="none">None</SelectItem>
                {taxRates?.map((rate) => (
                  <SelectItem key={rate.id} value={String(rate.id)}>
                    {rate.name} ({Number(rate.rate)}%)
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        />
      </div>
      <div className="space-y-1.5">
        <Label htmlFor="reorder_level">Reorder Level</Label>
        <Input id="reorder_level" type="number" step="0.01" min="0" {...register('reorder_level', { valueAsNumber: true })} />
      </div>
    </div>
  )

  const imageField = (
    <div className={cn('flex gap-4', asPage ? 'flex-col items-center' : 'items-start')}>
      <ProductImage
        src={removeExistingImage ? null : imageMode === 'upload' ? (imageFilePreview ?? product?.image_url) : imageUrlInput}
        alt={product?.name ?? 'Product'}
        className={asPage ? 'h-40 w-40' : 'h-20 w-20'}
      />
      <div className="w-full flex-1 space-y-2">
        <div className="grid grid-cols-2 gap-1.5">
          <Button type="button" size="sm" variant={imageMode === 'url' ? 'default' : 'outline'} onClick={() => setImageMode('url')}>
            Image URL
          </Button>
          <Button type="button" size="sm" variant={imageMode === 'upload' ? 'default' : 'outline'} onClick={() => setImageMode('upload')}>
            Upload Image
          </Button>
        </div>

        {imageMode === 'url' ? (
          <Input
            type="url"
            placeholder="https://example.com/photo.jpg"
            value={imageUrlInput}
            onChange={(event) => {
              setImageUrlInput(event.target.value)
              setRemoveExistingImage(false)
            }}
          />
        ) : (
          <div className="space-y-1">
            <input
              ref={fileInputRef}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              className="hidden"
              onChange={(event) => handleFileSelect(event.target.files?.[0] ?? null)}
            />
            <Button type="button" variant="outline" size="sm" className="w-full" onClick={() => fileInputRef.current?.click()}>
              <Upload className="h-4 w-4" />
              Choose File
            </Button>
            <p className="truncate text-xs text-muted-foreground">{imageFile ? imageFile.name : 'JPG, PNG or WEBP, max 2MB'}</p>
          </div>
        )}

        {!removeExistingImage && (imageFilePreview || imageUrlInput || product?.image_url) && (
          <button type="button" onClick={clearImage} className="flex items-center gap-1 text-xs text-muted-foreground hover:text-destructive">
            <X className="h-3 w-3" />
            Remove image
          </button>
        )}
      </div>
    </div>
  )

  const toggle = (name: 'track_inventory' | 'is_active' | 'track_batches' | 'requires_prescription' | 'is_controlled', title: string, hint: string) => (
    <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-border p-3 hover:bg-muted/50">
      <input type="checkbox" {...register(name)} className="mt-0.5 h-4 w-4 rounded border-input" />
      <span>
        <span className="block text-sm font-medium text-foreground">{title}</span>
        <span className="block text-xs text-muted-foreground">{hint}</span>
      </span>
    </label>
  )

  const statusFields = (
    <div className="space-y-2">
      {toggle('is_active', 'Active', 'Shown in POS, orders and invoices.')}
      {toggle('track_inventory', 'Track inventory', 'Keep stock levels for this item.')}
    </div>
  )

  const openingFields = (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-4">
        <div className="space-y-1.5">
          <Label htmlFor="opening_stock">Quantity on hand</Label>
          <Input id="opening_stock" type="number" step="0.01" min="0" {...register('opening_stock', { valueAsNumber: true })} />
          {fieldError(errors.opening_stock?.message)}
        </div>
        <div className="space-y-1.5">
          <Label>Warehouse</Label>
          <Controller
            control={control}
            name="opening_warehouse_id"
            render={({ field }) => (
              <Select value={field.value} onValueChange={(value) => value && field.onChange(value)}>
                <SelectTrigger>
                  <SelectValue placeholder="Select warehouse" />
                </SelectTrigger>
                <SelectContent>
                  {warehouses?.map((w) => (
                    <SelectItem key={w.id} value={String(w.id)}>
                      {w.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            )}
          />
          {fieldError(errors.opening_warehouse_id?.message)}
        </div>
        {pharmacy && trackBatches && (
          <>
            <div className="space-y-1.5">
              <Label htmlFor="opening_batch_number">Batch number</Label>
              <Input id="opening_batch_number" {...register('opening_batch_number')} />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="opening_expiry_date">Expiry date</Label>
              <Input id="opening_expiry_date" type="date" {...register('opening_expiry_date')} />
            </div>
          </>
        )}
      </div>
      {openingStock > 0 && costPrice > 0 && (
        <div className="rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">
          Value at cost: <span className="font-semibold text-foreground">{formatCurrency(openingStock * costPrice)}</span>, posted to Inventory against Opening Balance Equity.
        </div>
      )}
    </div>
  )

  const medicineFields = (
    <div className="space-y-4">
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div className="space-y-1.5 sm:col-span-2">
          <Label htmlFor="generic_name">Generic name</Label>
          <Input id="generic_name" placeholder="e.g. Amoxicillin" {...register('generic_name')} />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="strength">Strength</Label>
          <Input id="strength" placeholder="e.g. 500mg" {...register('strength')} />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="dosage_form">Form</Label>
          <Input id="dosage_form" list="dosage-forms" {...register('dosage_form')} />
          <datalist id="dosage-forms">
            {DOSAGE_FORMS.map((form) => <option key={form} value={form} />)}
          </datalist>
        </div>
        <div className="space-y-1.5 sm:col-span-2">
          <Label htmlFor="manufacturer">Manufacturer</Label>
          <Input id="manufacturer" {...register('manufacturer')} />
        </div>
        <div className="space-y-1.5 sm:col-span-2">
          <Label htmlFor="default_dosage">Usual dosage (label)</Label>
          <Input id="default_dosage" placeholder="e.g. 1 capsule 3 times a day" {...register('default_dosage')} />
        </div>
      </div>
      <div className="grid gap-2 sm:grid-cols-3">
        {toggle('track_batches', 'Batches & expiry', 'Batch numbers and expiry dates.')}
        {toggle('requires_prescription', 'Prescription only (Rx)', 'Needs a prescription to sell.')}
        {toggle('is_controlled', 'Controlled drug', 'Logged in the controlled register.')}
      </div>
      {fieldError(errors.track_batches?.message)}
    </div>
  )

  const packFields = (
    <div className="space-y-3">
      {packs.length > 0 && (
        <div className="overflow-x-auto">
          <div className="min-w-[560px] space-y-2">
            <div className="grid grid-cols-[1fr_100px_120px_1fr_32px] gap-2 px-1 text-xs font-medium text-muted-foreground">
              <span>Pack name</span>
              <span>Contains</span>
              <span>Price</span>
              <span>Barcode</span>
              <span />
            </div>
            {packs.map((pack) => {
              const update = (patch: Partial<PackRow>) => setPacks((prev) => prev.map((row) => (row.key === pack.key ? { ...row, ...patch } : row)))
              return (
                <div key={pack.key} className="grid grid-cols-[1fr_100px_120px_1fr_32px] items-center gap-2">
                  <Input className="h-9" placeholder="e.g. Strip of 10" value={pack.name} onChange={(e) => update({ name: e.target.value })} />
                  <Input className="h-9" type="number" min="0.0001" step="any" placeholder="10" value={pack.factor} onChange={(e) => update({ factor: e.target.value })} />
                  <Input className="h-9" type="number" min="0" step="0.01" placeholder="0.00" value={pack.selling_price} onChange={(e) => update({ selling_price: e.target.value })} />
                  <Input className="h-9" placeholder="Optional" value={pack.barcode} onChange={(e) => update({ barcode: e.target.value })} />
                  <button
                    type="button"
                    onClick={() => setPacks((prev) => prev.filter((row) => row.key !== pack.key))}
                    className="flex h-9 w-8 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-destructive"
                    aria-label="Remove pack size"
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </button>
                </div>
              )
            })}
          </div>
        </div>
      )}
      <Button
        type="button"
        size="sm"
        variant="outline"
        onClick={() => setPacks((prev) => [...prev, { key: crypto.randomUUID(), name: '', factor: '', selling_price: '', barcode: '' }])}
      >
        <Plus className="h-4 w-4" />
        Add pack size
      </Button>
    </div>
  )

  const systemStockFields = (
    <div className="space-y-3">
      <div>
        <p className="text-xs text-muted-foreground">System quantity</p>
        <p className="text-2xl font-semibold text-foreground">{stockLevels ? systemQty.toLocaleString('en-US', { maximumFractionDigits: 2 }) : '…'}</p>
      </div>
      {stockLevels && stockLevels.length > 1 && (
        <ul className="space-y-1 text-sm">
          {stockLevels.map((level) => (
            <li key={level.id} className="flex justify-between gap-3">
              <span className="text-muted-foreground">{level.warehouse_name}</span>
              <span className="font-medium text-foreground">{Number(level.quantity_on_hand).toLocaleString('en-US', { maximumFractionDigits: 2 })}</span>
            </li>
          ))}
        </ul>
      )}
      <p className="text-xs text-muted-foreground">To change it, make a stock adjustment.</p>
    </div>
  )
  const showSystemStock = isEdit && !!product?.track_inventory

  const variantFields = isEdit ? (
    <div className="space-y-3">
      {product?.variants && product.variants.length > 0 && (
        <ul className="space-y-1.5">
          {product.variants.map((variant) => (
            <li key={variant.id} className="flex items-center justify-between rounded-lg bg-muted px-3 py-2 text-sm">
              <span>
                {variant.name} · {variant.sku} · {formatCurrency(variant.price_adjustment)}
              </span>
              <button type="button" onClick={() => removeVariantMutation.mutate(variant.id)} className="text-muted-foreground hover:text-destructive" aria-label="Remove variant">
                <Trash2 className="h-3.5 w-3.5" />
              </button>
            </li>
          ))}
        </ul>
      )}
      <div className="flex flex-wrap items-end gap-2">
        <Input placeholder="Name" value={variantName} onChange={(event) => setVariantName(event.target.value)} className="h-9 min-w-[140px] flex-1" />
        <Input placeholder="SKU" value={variantSku} onChange={(event) => setVariantSku(event.target.value)} className="h-9 min-w-[120px] flex-1" />
        <Input
          placeholder="Price adj."
          type="number"
          step="0.01"
          value={variantAdjustment}
          onChange={(event) => setVariantAdjustment(event.target.value)}
          className="h-9 w-32"
        />
        <Button
          type="button"
          size="sm"
          variant="outline"
          disabled={!variantName || !variantSku || addVariantMutation.isPending}
          onClick={() => addVariantMutation.mutate()}
        >
          <Plus className="h-4 w-4" />
          Add
        </Button>
      </div>
    </div>
  ) : (
    <p className="text-sm text-muted-foreground">Save the product first to add variants.</p>
  )

  const actions = (
    <>
      <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
        Cancel
      </Button>
      <Button type="submit" disabled={isSubmitting || mutation.isPending}>
        {mutation.isPending ? 'Saving…' : isEdit ? 'Save Changes' : 'Create Product'}
      </Button>
    </>
  )

  const submit = handleSubmit((values) => mutation.mutate(values))

  if (asPage) {
    return (
      <form onSubmit={submit}>
        <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px] 2xl:grid-cols-[minmax(0,1fr)_380px]">
          <div className="space-y-6">
            <FormSection title="General" description="What the product is called and where it belongs.">
              {generalFields}
            </FormSection>
            <FormSection title="Pricing & units" description="What it costs you, what you sell it for, and how it is counted.">
              {pricingFields}
            </FormSection>
            {pharmacy && (
              <FormSection title="Medicine details" description="Shown on labels and used for prescription checks.">
                {medicineFields}
              </FormSection>
            )}
            {pharmacy && (
              <FormSection title="Pack sizes" description="Sell by the strip or box as well as singly. Stock is always counted in singles.">
                {packFields}
              </FormSection>
            )}
            <FormSection title="Variants">{variantFields}</FormSection>
          </div>
          <div className="space-y-6">
            <FormSection title="Product image">{imageField}</FormSection>
            <FormSection title="Status">{statusFields}</FormSection>
            {showOpening && (
              <FormSection title="Opening stock" description="Stock you already have. Leave at 0 if none.">
                {openingFields}
              </FormSection>
            )}
            {showSystemStock && <FormSection title="Stock on hand">{systemStockFields}</FormSection>}
          </div>
        </div>
        <div className="sticky bottom-0 z-10 -mx-4 -mb-4 mt-6 flex justify-end gap-3 border-t border-border bg-background/95 py-3 pl-4 pr-20 backdrop-blur sm:-mx-6 sm:-mb-6 sm:pl-6 sm:pr-24">
          {actions}
        </div>
      </form>
    )
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[92dvh] max-w-4xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{isEdit ? 'Edit Product' : 'New Product'}</DialogTitle>
        </DialogHeader>
        <form onSubmit={submit} className="space-y-4">
          <FormSection title="General">{generalFields}</FormSection>
          <FormSection title="Product image">{imageField}</FormSection>
          <FormSection title="Pricing & units">{pricingFields}</FormSection>
          <FormSection title="Status">{statusFields}</FormSection>
          {showSystemStock && <FormSection title="Stock on hand">{systemStockFields}</FormSection>}
          {showOpening && (
            <FormSection title="Opening stock" description="Stock you already have. Leave at 0 if none.">
              {openingFields}
            </FormSection>
          )}
          {pharmacy && <FormSection title="Medicine details">{medicineFields}</FormSection>}
          {pharmacy && (
            <FormSection title="Pack sizes" description="Sell by the strip or box as well as singly. Stock is always counted in singles.">
              {packFields}
            </FormSection>
          )}
          <FormSection title="Variants">{variantFields}</FormSection>
          <DialogFooter>{actions}</DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function FormSection({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
  return (
    <section className="rounded-xl border border-border bg-card">
      <header className="border-b border-border px-4 py-3 sm:px-5">
        <h2 className="text-sm font-semibold text-foreground">{title}</h2>
        {description && <p className="mt-0.5 text-xs text-muted-foreground">{description}</p>}
      </header>
      <div className="p-4 sm:p-5">{children}</div>
    </section>
  )
}
