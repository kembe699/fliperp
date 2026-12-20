import { useQuery } from '@tanstack/react-query'

import { fetchSecondCurrency } from '@/api/exchangeRates'
import { formatCurrency } from '@/lib/currency'

/**
 * The second currency for POS prices: the company's other currency with a
 * rate set (today's rate). `format` is null when there is none, so callers
 * can simply skip the second price.
 */
export function useSecondCurrency() {
  const { data } = useQuery({
    queryKey: ['exchange-rates', 'second'],
    queryFn: () => fetchSecondCurrency(),
    staleTime: 5 * 60 * 1000,
  })

  const second = data ?? null
  const format = second ? (amount: number) => formatCurrency(amount * second.rate, second.currency_code) : null

  return { second, format }
}
