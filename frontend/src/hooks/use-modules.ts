import { useAuthStore } from '@/lib/auth-store'

/**
 * The modules the platform has switched on for the signed-in company. Menus
 * and pages already follow permissions (a switched-off module's permissions
 * are withheld); this is for pieces of other screens that belong to a
 * module, like the SOF and cost centre fields on a purchase order line.
 */
/** Off unless the platform switched them on for the company. */
const OPT_IN_MODULES = ['pharmacy']

export function useModules() {
  const enabled = useAuthStore((state) => state.company?.enabled_modules)

  // No list (not signed in yet, or a session from before modules existed):
  // everything on except the opt-in modules, which a company only has when
  // the platform switched them on (same rule as the server's Modules::OPT_IN).
  const hasModule = (key: string) => (enabled ? enabled.includes(key) : !OPT_IN_MODULES.includes(key))

  return { enabledModules: enabled, hasModule }
}
