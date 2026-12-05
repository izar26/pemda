import type { NavItem } from './types'

const REGIONAL_LEADER_ALLOWED_URLS = new Set([
  '/',
  '/laporan',
  '/laporan-iku',
])

export interface NavAccessContext {
  hasPermission: (permission: string) => boolean
  hasRole: (role: string) => boolean
  isSuperadmin: boolean
  isPimpinanDaerah?: boolean
  canAccessReviewRisiko: boolean
  opdId?: string | number | null
}

type AccessCheckableItem = Pick<
  NavItem,
  'requiredPermission' | 'requiredRole' | 'requiresOpd'
> & {
  url?: string
  items?: NavItem[]
}

export function canAccessNavItem(
  item: AccessCheckableItem,
  ctx: NavAccessContext
): boolean {
  if (ctx.isPimpinanDaerah && !ctx.isSuperadmin) {
    if (item.url && !REGIONAL_LEADER_ALLOWED_URLS.has(item.url)) {
      return false
    }
    if (!item.url && item.items && item.items.length === 0) {
      return false
    }
  }
  if (item.url === '/pengawasan/review-risiko' && !ctx.canAccessReviewRisiko) {
    return false
  }
  if (item.requiredPermission && !ctx.hasPermission(item.requiredPermission)) {
    return false
  }
  if (item.requiredRole) {
    const roles = Array.isArray(item.requiredRole)
      ? item.requiredRole
      : [item.requiredRole]
    const matchesRole = roles.some((role) => ctx.hasRole(role))
    if (!matchesRole && !ctx.isSuperadmin) {
      return false
    }
  }
  if (item.requiresOpd && !ctx.isSuperadmin && !ctx.opdId) {
    return false
  }
  return true
}

export function filterAuthorizedNavItems(
  items: NavItem[],
  ctx: NavAccessContext
): NavItem[] {
  return items
    .map((item) => {
      if (item.items) {
        return {
          ...item,
          items: item.items.filter((sub) => canAccessNavItem(sub, ctx)),
        }
      }
      return item
    })
    .filter((item) => {
      if (!canAccessNavItem(item, ctx)) {
        return false
      }
      if (item.items && item.items.length === 0 && !item.url) {
        return false
      }
      return true
    })
}
