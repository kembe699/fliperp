import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Check, Copy } from 'lucide-react'

import { createPlatformClient, fetchPlatformModules } from '@/api/platform'
import { getApiErrorInfo } from '@/lib/api-errors'
import type { CreatePlatformClientInput, CreatePlatformClientResult } from '@/types/platform'

import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ModuleToggleList } from '@/pages/platform/ModuleToggleList'

const emptyForm: CreatePlatformClientInput = {
  company_name: '',
  client_code: '',
  admin_name: '',
  admin_email: '',
  branch_name: '',
  billing_phone: '',
}

interface PlatformClientFormDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
}

export function PlatformClientFormDialog({ open, onOpenChange }: PlatformClientFormDialogProps) {
  const queryClient = useQueryClient()
  const [form, setForm] = useState<CreatePlatformClientInput>(emptyForm)
  const [result, setResult] = useState<CreatePlatformClientResult | null>(null)
  const [copied, setCopied] = useState<'code' | 'password' | null>(null)
  const { data: modules = [] } = useQuery({ queryKey: ['platform-modules'], queryFn: fetchPlatformModules, enabled: open })
  // Every module starts on except the opt-in ones (Pharmacy), which the
  // business type switches on; switch off what this client shouldn't have.
  const [enabledModules, setEnabledModules] = useState<string[]>([])

  useEffect(() => {
    if (open) setEnabledModules(modules.filter((module) => !module.opt_in).map((module) => module.key))
  }, [open, modules])

  const isPharmacy = enabledModules.includes('pharmacy')
  const hasPharmacyModule = modules.some((module) => module.key === 'pharmacy')
  const setBusinessType = (pharmacy: boolean) =>
    setEnabledModules((prev) => {
      // A pharmacy sells at the till from stock: POS and Inventory come with it.
      const wanted = pharmacy ? new Set([...prev, 'pharmacy', 'sales', 'inventory']) : new Set(prev.filter((key) => key !== 'pharmacy'))
      return modules.map((module) => module.key).filter((key) => wanted.has(key))
    })

  const createMutation = useMutation({
    mutationFn: () => createPlatformClient({ ...form, enabled_modules: enabledModules }),
    onSuccess: (data) => {
      setResult(data)
      queryClient.invalidateQueries({ queryKey: ['platform-clients'] })
    },
    onError: (error) => toast.error(getApiErrorInfo(error).message),
  })

  const handleClose = (nextOpen: boolean) => {
    if (!nextOpen) {
      setForm(emptyForm)
      setResult(null)
      setCopied(null)
    }
    onOpenChange(nextOpen)
  }

  const copy = (value: string, which: 'code' | 'password') => {
    navigator.clipboard.writeText(value)
    setCopied(which)
    setTimeout(() => setCopied(null), 1500)
  }

  return (
    <Dialog open={open} onOpenChange={handleClose}>
      <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto">
        {result ? (
          <div className="space-y-4">
            <DialogHeader>
              <DialogTitle>Client Onboarded</DialogTitle>
            </DialogHeader>
            <p className="text-sm text-muted-foreground">
              Share these credentials with <strong className="text-foreground">{result.admin_user.name}</strong> — they
              won't be shown again. A welcome email has also been sent to {result.admin_user.email}.
            </p>

            <div className="space-y-1">
              <Label>Client Code</Label>
              <div className="flex items-center gap-2">
                <Input readOnly value={result.company.client_code} className="font-mono" />
                <Button type="button" variant="outline" size="icon" onClick={() => copy(result.company.client_code, 'code')}>
                  {copied === 'code' ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                </Button>
              </div>
            </div>

            <div className="space-y-1">
              <Label>Temporary Password</Label>
              <div className="flex items-center gap-2">
                <Input readOnly value={result.temp_password} className="font-mono" />
                <Button type="button" variant="outline" size="icon" onClick={() => copy(result.temp_password, 'password')}>
                  {copied === 'password' ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
                </Button>
              </div>
            </div>

            <DialogFooter>
              <Button className="w-full" onClick={() => handleClose(false)}>
                Done
              </Button>
            </DialogFooter>
          </div>
        ) : (
          <>
            <DialogHeader>
              <DialogTitle>Onboard New Client</DialogTitle>
            </DialogHeader>
            <form
              className="space-y-4"
              onSubmit={(event) => {
                event.preventDefault()
                createMutation.mutate()
              }}
            >
              <div className="space-y-1">
                <Label htmlFor="company_name" required>Company Name</Label>
                <Input
                  id="company_name"
                  required
                  value={form.company_name}
                  onChange={(event) => setForm({ ...form, company_name: event.target.value })}
                />
              </div>
              <div className="space-y-1">
                <Label htmlFor="client_code">Client Code</Label>
                <Input
                  id="client_code"
                  required
                  minLength={3}
                  maxLength={32}
                  pattern="[A-Za-z0-9]+(-[A-Za-z0-9]+)*"
                  title="Letters, numbers and single hyphens, e.g. NHC-SOBKH"
                  placeholder="e.g. NHC-SOBKH"
                  className="font-mono uppercase"
                  value={form.client_code}
                  onChange={(event) => setForm({ ...form, client_code: event.target.value.toUpperCase().replace(/\s/g, '') })}
                />
                <p className="text-xs text-muted-foreground">The client's users type this at login. It can't be reused.</p>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div className="space-y-1">
                  <Label htmlFor="admin_name" required>Admin Name</Label>
                  <Input
                    id="admin_name"
                    required
                    value={form.admin_name}
                    onChange={(event) => setForm({ ...form, admin_name: event.target.value })}
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="admin_email" required>Admin Email</Label>
                  <Input
                    id="admin_email"
                    type="email"
                    required
                    value={form.admin_email}
                    onChange={(event) => setForm({ ...form, admin_email: event.target.value })}
                  />
                </div>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div className="space-y-1">
                  <Label htmlFor="branch_name">Main Branch Name</Label>
                  <Input
                    id="branch_name"
                    placeholder="Main Branch"
                    value={form.branch_name}
                    onChange={(event) => setForm({ ...form, branch_name: event.target.value })}
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="billing_phone">Billing Phone</Label>
                  <Input
                    id="billing_phone"
                    value={form.billing_phone}
                    onChange={(event) => setForm({ ...form, billing_phone: event.target.value })}
                  />
                </div>
              </div>

              {hasPharmacyModule && (
                <div className="space-y-1">
                  <Label>Business type</Label>
                  <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Business type">
                    {[
                      { pharmacy: false, label: 'General business', hint: 'Shop, restaurant, NGO, services…' },
                      { pharmacy: true, label: 'Pharmacy', hint: 'Batches & expiry, prescriptions, dosage labels' },
                    ].map((option) => {
                      const selected = isPharmacy === option.pharmacy
                      return (
                        <button
                          key={option.label}
                          type="button"
                          role="radio"
                          aria-checked={selected}
                          onClick={() => setBusinessType(option.pharmacy)}
                          className={
                            'rounded-lg border px-3 py-2 text-left transition-colors ' +
                            (selected ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'border-border hover:border-primary/50')
                          }
                        >
                          <span className="block text-sm font-medium text-foreground">{option.label}</span>
                          <span className="block text-xs text-muted-foreground">{option.hint}</span>
                        </button>
                      )
                    })}
                  </div>
                </div>
              )}

              <div className="space-y-1">
                <Label>Modules</Label>
                <p className="text-xs text-muted-foreground">
                  {enabledModules.length} of {modules.length} on. The client only sees these; you can change them later from the client's page.
                </p>
                <ModuleToggleList modules={modules} value={enabledModules} onChange={setEnabledModules} />
              </div>

              <DialogFooter>
                <Button type="submit" className="w-full" disabled={createMutation.isPending}>
                  {createMutation.isPending ? 'Onboarding…' : 'Onboard Client'}
                </Button>
              </DialogFooter>
            </form>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}
