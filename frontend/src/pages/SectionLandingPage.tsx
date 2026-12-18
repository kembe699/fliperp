import { PageHeader } from '@/components/layout/PageHeader'
import { QuickActionCard } from '@/components/shared/QuickActionCard'
import { usePermissions } from '@/hooks/use-permissions'
import { useModules } from '@/hooks/use-modules'
import { navConfig } from '@/nav/nav-config'

/**
 * Landing page for a sidebar section (e.g. /procurement, /sales): one card per
 * screen in that section the user may open. Sidebar parents only expand, but
 * the Dashboard's quick-action cards link to these section paths directly.
 */
export function SectionLandingPage({ path }: { path: string }) {
  const { can } = usePermissions()
  const { hasModule } = useModules()
  const section = navConfig.find((item) => item.path === path)
  if (!section) return null

  const children = (section.children ?? []).filter((child) => (!child.requiredPermission || can(child.requiredPermission)) && (!child.requiredModule || hasModule(child.requiredModule)))

  return (
    <div>
      <PageHeader title={section.label} />
      {children.length === 0 ? (
        <div className="rounded-xl border border-border bg-card px-6 py-16 text-center text-sm text-muted-foreground">
          You don't have access to any {section.label} screens. Ask your administrator if you need one.
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {children.map((child) => (
            <QuickActionCard
              key={child.path}
              icon={section.icon}
              title={child.label}
              subtitle={child.description ?? `Open ${child.label}`}
              to={child.path}
            />
          ))}
        </div>
      )}
    </div>
  )
}
