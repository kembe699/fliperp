import { useNavigate, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'

import { fetchProduct } from '@/api/inventory'
import { PageHeader } from '@/components/layout/PageHeader'
import { Card, CardContent } from '@/components/ui/card'
import { FlipLoaderBlock } from '@/components/brand/FlipLoader'
import { ProductFormDialog } from '@/components/inventory/ProductFormDialog'

/** New product (/products/new) and edit product (/products/:id/edit), on a full page. */
export function ProductFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const productId = id ? Number(id) : null

  const { data: product, isLoading, isError } = useQuery({
    queryKey: ['products', productId],
    queryFn: () => fetchProduct(productId!),
    enabled: productId !== null,
  })

  const title = productId ? 'Edit Product' : 'New Product'

  return (
    <div className="mx-auto w-full max-w-5xl">
      <PageHeader parent="Products" title={title} />
      {productId !== null && isLoading ? (
        <FlipLoaderBlock />
      ) : productId !== null && (isError || !product) ? (
        <p className="text-sm text-destructive">This product could not be loaded.</p>
      ) : (
        <Card>
          <CardContent className="p-4 sm:p-6">
            <ProductFormDialog
              asPage
              open
              product={product ?? null}
              onOpenChange={(open) => {
                if (!open) navigate(-1)
              }}
              onSaved={(saved) => {
                queryClient.invalidateQueries({ queryKey: ['product', saved.id] })
                navigate(`/products/${saved.id}`, { replace: true })
              }}
            />
          </CardContent>
        </Card>
      )}
    </div>
  )
}
