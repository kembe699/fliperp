export interface CartLine {
  /** Product + pack size: the same medicine can be on the cart by the tablet and by the box. */
  key: string
  productId: number
  productName: string
  sku: string
  unitPrice: number
  quantity: number
  taxRateId: number | null
  taxRatePercent: number
  /** Pack size sold in (null = the product's own unit). */
  unitId: number | null
  unitName: string | null
  /** Money off this line. */
  discount: number
  /** Pharmacy: how to take it, printed on the dosage label. */
  dosage: string
  requiresPrescription: boolean
  isControlled: boolean
}

export function lineKey(productId: number, unitId: number | null): string {
  return `${productId}:${unitId ?? 'base'}`
}

/** Line amount after its discount, before tax (matches the server). */
export function lineTotal(line: CartLine): number {
  return round2(line.unitPrice * line.quantity - (line.discount || 0))
}

export function lineTax(line: CartLine): number {
  return round2(lineTotal(line) * (line.taxRatePercent / 100))
}

export function round2(value: number): number {
  return Math.round(value * 100) / 100
}

export function cartSubtotal(lines: CartLine[]): number {
  return round2(lines.reduce((sum, line) => sum + lineTotal(line), 0))
}

export function cartTax(lines: CartLine[]): number {
  return round2(lines.reduce((sum, line) => sum + lineTax(line), 0))
}

export function cartTotal(lines: CartLine[]): number {
  return round2(cartSubtotal(lines) + cartTax(lines))
}
