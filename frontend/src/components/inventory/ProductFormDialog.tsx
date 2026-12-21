import { useEffect, useRef, useState } from 'react'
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
  fetchUnitsOfMeasure,
  fetchWarehouses,
  updateProduct,
  uploadProductImage,
} from '@/api/inventory'
import { fetchDepartments } from '@/api/hr'
import { fetchTaxRates } from '@/api/pos'
import { applyFieldErrors, getApiErrorInfo } from '@/lib/api-errors'
import { formatCurrency } from '@/lib/currency'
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

  const form = (
        <form onSubmit={handleSubmit((values) => mutation.mutate(values))} className="space-y-4">
          <div className="grid grid-cols-2 gap-4">
            <div className="space-y-1.5">
              <Label htmlFor="name" required>Name</Label>
              <Input id="name" {...register('name')} />
              {errors.name && <p className="text-xs text-destructive">{errors.name.message}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="sku">SKU</Label>
              <Input id="sku" {...register('sku')} />
              {errors.sku && <p className="text-xs text-destructive">{errors.sku.message}</p>}
            </div>
          </div>

          <div className="space-y-2">
            <Label>Product Image</Label>
            <div className="flex items-start gap-4">
              <ProductImage
                src={removeExistingImage ? null : imageMode === 'upload' ? (imageFilePreview ?? product?.image_url) : imageUrlInput}
                alt={product?.name ?? 'Product'}
                className="h-20 w-20"
              />
              <div className="flex-1 space-y-2">
                <div className="flex gap-1.5">
                  <Button
                    type="button"
                    size="sm"
                    variant={imageMode === 'url' ? 'default' : 'outline'}
                    onClick={() => setImageMode('url')}
                  >
                    Image URL
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant={imageMode === 'upload' ? 'default' : 'outline'}
                    onClick={() => setImageMode('upload')}
                  >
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
                  <div className="flex items-center gap-2">
                    <input
                      ref={fileInputRef}
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      className="hidden"
                      onChange={(event) => handleFileSelect(event.target.files?.[0] ?? null)}
                    />
                    <Button type="button" variant="outline" size="sm" onClick={() => fileInputRef.current?.click()}>
                      <Upload className="h-4 w-4" />
                      Choose File
                    </Button>
                    {imageFile && <span className="truncate text-xs text-muted-foreground">{imageFile.name}</span>}
                    <span className="text-xs text-muted-foreground">JPG, PNG or WEBP, max 2MB</span>
                  </div>
                )}

                {!removeExistingImage && (imageFilePreview || imageUrlInput || product?.image_url) && (
                  <button
                    type="button"
                    onClick={clearImage}
                    className={cn('flex items-center gap-1 text-xs text-muted-foreground hover:text-destructive')}
                  >
                    <X className="h-3 w-3" />
                    Remove image
                  </button>
                )}
              </div>
            </div>
          </div>

          <div className="grid grid-cols-3 gap-4">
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
                  <Select value={field.value} onValueChange={field.onChange}>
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
              {errors.category_id && <p className="text-xs text-destructive">{errors.category_id.message}</p>}
            </div>
            <div className="space-y-1.5">
              <Label required>Department</Label>
              <Controller
                control={control}
                name="department_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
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
              {errors.department_id && <p className="text-xs text-destructive">{errors.department_id.message}</p>}
              {departments?.length === 0 && <p className="text-xs text-muted-foreground">Add departments under HR & Payroll → Departments first.</p>}
            </div>
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="description">Description</Label>
            <Textarea id="description" {...register('description')} />
          </div>

          <div className="grid grid-cols-3 gap-4">
            <div className="space-y-1.5">
              <Label required>Unit of Measure</Label>
              <Controller
                control={control}
                name="unit_of_measure_id"
                render={({ field }) => (
                  <Select value={field.value} onValueChange={field.onChange}>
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
              {errors.unit_of_measure_id && <p className="text-xs text-destructive">{errors.unit_of_measure_id.message}</p>}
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

          <div className="grid grid-cols-2 gap-4">
            <div className="space-y-1.5">
              <Label htmlFor="cost_price" required>Cost Price</Label>
              <Input id="cost_price" type="number" step="0.01" min="0" {...register('cost_price', { valueAsNumber: true })} />
              {errors.cost_price && <p className="text-xs text-destructive">{errors.cost_price.message}</p>}
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="selling_price" required>Selling Price</Label>
              <Input id="selling_price" type="number" step="0.01" min="0" {...register('selling_price', { valueAsNumber: true })} />
              {errors.selling_price && <p className="text-xs text-destructive">{errors.selling_price.message}</p>}
            </div>
          </div>

          <div className="flex items-center gap-6">
            <label className="flex items-center gap-2 text-sm text-foreground">
              <input type="checkbox" {...register('track_inventory')} className="h-4 w-4 rounded border-input" />
              Track Inventory
            </label>
            <label className="flex items-center gap-2 text-sm text-foreground">
              <input type="checkbox" {...register('is_active')} className="h-4 w-4 rounded border-input" />
              Active
            </label>
          </div>

          {showOpening && (
            <div className="space-y-3 rounded-xl border border-border p-4">
              <div>
                <p className="text-sm font-semibold text-foreground">Opening stock</p>
                <p className="text-xs text-muted-foreground">Stock you already have. Leave at 0 if none.</p>
              </div>
              <div className="grid grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <Label htmlFor="opening_stock">Quantity on hand</Label>
                  <Input id="opening_stock" type="number" step="0.01" min="0" {...register('opening_stock', { valueAsNumber: true })} />
                  {errors.opening_stock && <p className="text-xs text-destructive">{errors.opening_stock.message}</p>}
                </div>
                <div className="space-y-1.5">
                  <Label>Warehouse</Label>
                  <Controller
                    control={control}
                    name="opening_warehouse_id"
                    render={({ field }) => (
                      <Select value={field.value} onValueChange={field.onChange}>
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
                  {errors.opening_warehouse_id && <p className="text-xs text-destructive">{errors.opening_warehouse_id.message}</p>}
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
                <p className="text-xs text-muted-foreground">
                  Value at cost: {formatCurrency(openingStock * costPrice)}. Posted to Inventory against Opening Balance Equity.
                </p>
              )}
            </div>
          )}

          {pharmacy && (
            <div className="space-y-4 rounded-xl border border-border p-4">
              <p className="text-sm font-semibold text-foreground">Medicine details</p>
              <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div className="col-span-2 space-y-1.5">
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
                <div className="col-span-2 space-y-1.5">
                  <Label htmlFor="manufacturer">Manufacturer</Label>
                  <Input id="manufacturer" {...register('manufacturer')} />
                </div>
                <div className="col-span-2 space-y-1.5">
                  <Label htmlFor="default_dosage">Usual dosage (label)</Label>
                  <Input id="default_dosage" placeholder="e.g. 1 capsule 3 times a day" {...register('default_dosage')} />
                </div>
              </div>
              <div className="flex flex-wrap gap-x-6 gap-y-2">
                <label className="flex items-center gap-2 text-sm text-foreground">
                  <input type="checkbox" {...register('track_batches')} className="h-4 w-4 rounded border-input" />
                  Track batches & expiry
                </label>
                <label className="flex items-center gap-2 text-sm text-foreground">
                  <input type="checkbox" {...register('requires_prescription')} className="h-4 w-4 rounded border-input" />
                  Prescription only (Rx)
                </label>
                <label className="flex items-center gap-2 text-sm text-foreground">
                  <input type="checkbox" {...register('is_controlled')} className="h-4 w-4 rounded border-input" />
                  Controlled drug (register)
                </label>
              </div>
              {errors.track_batches && <p className="text-xs text-destructive">{errors.track_batches.message}</p>}

              <div>
                <p className="mb-1 text-sm font-medium text-foreground">Pack sizes</p>
                <p className="mb-2 text-xs text-muted-foreground">
                  Sell the same medicine by the strip or box as well as singly. "Contains" is how many single units are in the pack; stock is always counted in singles.
                </p>
                {packs.length > 0 && (
                  <div className="mb-2 space-y-2">
                    {packs.map((pack) => {
                      const update = (patch: Partial<PackRow>) => setPacks((prev) => prev.map((row) => (row.key === pack.key ? { ...row, ...patch } : row)))
                      return (
                        <div key={pack.key} className="grid grid-cols-[1fr_80px_100px_1fr_auto] items-center gap-2">
                          <Input className="h-9" placeholder="Name (e.g. Strip of 10)" value={pack.name} onChange={(e) => update({ name: e.target.value })} />
                          <Input className="h-9" type="number" min="0.0001" step="any" placeholder="Contains" value={pack.factor} onChange={(e) => update({ factor: e.target.value })} />
                          <Input className="h-9" type="number" min="0" step="0.01" placeholder="Price" value={pack.selling_price} onChange={(e) => update({ selling_price: e.target.value })} />
                          <Input className="h-9" placeholder="Barcode (optional)" value={pack.barcode} onChange={(e) => update({ barcode: e.target.value })} />
                          <button
                            type="button"
                            onClick={() => setPacks((prev) => prev.filter((row) => row.key !== pack.key))}
                            className="text-muted-foreground hover:text-destructive"
                            aria-label="Remove pack size"
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                          </button>
                        </div>
                      )
                    })}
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
            </div>
          )}

          {isEdit && (
            <div className="rounded-xl border border-border p-4">
              <p className="mb-2 text-sm font-semibold text-foreground">Variants</p>
              {product?.variants && product.variants.length > 0 && (
                <ul className="mb-3 space-y-1.5">
                  {product.variants.map((variant) => (
                    <li key={variant.id} className="flex items-center justify-between rounded-lg bg-muted px-3 py-1.5 text-sm">
                      <span>
                        {variant.name} · {variant.sku} · {formatCurrency(variant.price_adjustment)}
                      </span>
                      <button
                        type="button"
                        onClick={() => removeVariantMutation.mutate(variant.id)}
                        className="text-muted-foreground hover:text-destructive"
                      >
                        <Trash2 className="h-3.5 w-3.5" />
                      </button>
                    </li>
                  ))}
                </ul>
              )}
              <div className="flex items-end gap-2">
                <Input placeholder="Name" value={variantName} onChange={(event) => setVariantName(event.target.value)} className="h-9" />
                <Input placeholder="SKU" value={variantSku} onChange={(event) => setVariantSku(event.target.value)} className="h-9" />
                <Input
                  placeholder="Price adj."
                  type="number"
                  step="0.01"
                  value={variantAdjustment}
                  onChange={(event) => setVariantAdjustment(event.target.value)}
                  className="h-9 w-28"
                />
                <Button
                  type="button"
                  size="sm"
                  variant="outline"
                  disabled={!variantName || !variantSku || addVariantMutation.isPending}
                  onClick={() => addVariantMutation.mutate()}
                >
                  <Plus className="h-4 w-4" />
                </Button>
              </div>
            </div>
          )}
          {!isEdit && <p className="text-xs text-muted-foreground">Save the product first to add variants.</p>}

          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Cancel
            </Button>
            <Button type="submit" disabled={isSubmitting}>
              {isEdit ? 'Save Changes' : 'Create Product'}
            </Button>
          </DialogFooter>
        </form>
  )

  if (asPage) return form

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[92dvh] max-w-4xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{isEdit ? 'Edit Product' : 'New Product'}</DialogTitle>
        </DialogHeader>
        {form}
      </DialogContent>
    </Dialog>
  )
}
