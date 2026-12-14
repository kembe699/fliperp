import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'

import { fetchGrants } from '@/api/grants'
import { GrantReportPage } from '@/pages/grants/GrantReportPage'
import { Card, CardContent } from '@/components/ui/card'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'

/**
 * Reports Center > SOF Grant Report: pick a SOF, then the same report as
 * SOFs > (a SOF) > Report — donor budget against spend, per account and DEA.
 */
export function SofGrantReportPage() {
  const { data, isLoading } = useQuery({ queryKey: ['grants', 'reports-center'], queryFn: () => fetchGrants() })
  const grants = data?.data ?? []
  const [picked, setPicked] = useState<string>('')
  const grantId = picked ? Number(picked) : grants[0]?.id

  return (
    <div className="space-y-4">
      <Card className="print:hidden">
        <CardContent className="flex flex-wrap items-end gap-3 p-4">
          <div className="space-y-1">
            <p className="text-xs font-medium text-muted-foreground">SOF</p>
            <Select value={grantId ? String(grantId) : ''} onValueChange={setPicked} disabled={grants.length === 0}>
              <SelectTrigger className="h-9 w-[280px]">
                <SelectValue placeholder={isLoading ? 'Loading…' : 'No SOFs yet'} />
              </SelectTrigger>
              <SelectContent>
                {grants.map((g) => (
                  <SelectItem key={g.id} value={String(g.id)}>
                    {g.code} — {g.name}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </CardContent>
      </Card>
      {grantId ? (
        <GrantReportPage key={grantId} grantId={grantId} />
      ) : (
        !isLoading && <p className="text-sm text-muted-foreground">No SOFs yet. Add one under Grants › SOFs.</p>
      )}
    </div>
  )
}
