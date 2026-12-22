import { isRestrictedPeriodPermission } from '@/features/roles/data/restricted-permissions'
import type { AuthUser } from '@/types/auth'
import type { Permission, Role } from '@/types/rbac'
import {
  getPermissionMetadata,
  NAV_CATEGORIES,
  type NavCategoryDefinition,
  type RiskLevel,
} from '../../data/permission-metadata'

export interface ActiveModuleGroup {
  moduleName: string
  permissions: Permission[]
}

export interface CategorizedModuleGroup extends NavCategoryDefinition {
  activeModules: ActiveModuleGroup[]
}

export function isOwnRoleForUser(
  role: Role,
  isSuperadmin: boolean | undefined,
  currentUser: AuthUser | null
): boolean {
  if (isSuperadmin || !currentUser) return false
  return (
    role.name === currentUser.role ||
    Boolean(currentUser.roles?.includes(role.name))
  )
}

export function sortRolesForViewer(
  roles: Role[],
  isSuperadmin: boolean | undefined,
  currentUser: AuthUser | null,
  selectedRoleIds: string[]
): Role[] {
  let baseRoles = roles
  if (!isSuperadmin && currentUser) {
    const ownRoleName = currentUser.role || currentUser.roles?.[0]
    const ownRole = roles.find(
      (r) => r.name === ownRoleName || currentUser.roles?.includes(r.name)
    )
    if (ownRole) {
      const otherRoles = roles.filter((r) => r.id !== ownRole.id)
      baseRoles = [ownRole, ...otherRoles]
    }
  }

  if (selectedRoleIds.length > 0) {
    return baseRoles.filter((r) => selectedRoleIds.includes(r.id))
  }

  return baseRoles
}

export function isRoleEditableByUser(
  role: Role,
  canEditPermissions: boolean,
  isSuperadmin: boolean | undefined,
  currentUser: AuthUser | null
): boolean {
  if (!canEditPermissions) return false
  if (role.name === 'Superadmin') return false
  if (isOwnRoleForUser(role, isSuperadmin, currentUser)) return false
  return true
}

export function computeDirtyRoleIds(
  roles: Role[],
  matrixState: Record<string, Set<string>>,
  canEditRole: (role: Role) => boolean
): Set<string> {
  const dirty = new Set<string>()
  roles.forEach((r) => {
    if (!canEditRole(r)) return

    const currentSet = matrixState[r.id]
    if (!currentSet) return

    const initialPerms = new Set((r.permissions || []).map((p) => p.name))

    if (currentSet.size !== initialPerms.size) {
      dirty.add(r.id)
      return
    }

    for (const p of currentSet) {
      if (!initialPerms.has(p)) {
        dirty.add(r.id)
        return
      }
    }
  })
  return dirty
}

export function filterGroupedPermissions(params: {
  groupedPermissions: Record<string, Permission[]>
  searchQuery: string
  riskFilter: RiskLevel[]
  selectedModules: string[]
  isSuperadmin: boolean | undefined
  canEditPermissions: boolean
}): Record<string, Permission[]> {
  const {
    groupedPermissions,
    searchQuery,
    riskFilter,
    selectedModules,
    isSuperadmin,
    canEditPermissions,
  } = params
  const result: Record<string, Permission[]> = {}

  Object.entries(groupedPermissions).forEach(([groupName, perms]) => {
    if (
      (groupName === 'Manajemen Hak Akses' ||
        groupName === 'Manajemen Peran & Izin' ||
        groupName === 'Peran & Izin') &&
      !isSuperadmin &&
      !canEditPermissions
    ) {
      return
    }

    if (selectedModules.length > 0 && !selectedModules.includes(groupName)) {
      return
    }

    const filtered = perms.filter((perm) => {
      if (!isSuperadmin && (isRestrictedPeriodPermission(perm.name) || (perm.name.startsWith('roles.') && !canEditPermissions))) {
        return false
      }

      const meta = getPermissionMetadata(perm.name)

      if (riskFilter.length > 0 && !riskFilter.includes(meta.risk)) {
        return false
      }

      if (searchQuery.trim()) {
        const q = searchQuery.toLowerCase()
        return (
          perm.name.toLowerCase().includes(q) ||
          meta.label.toLowerCase().includes(q) ||
          groupName.toLowerCase().includes(q) ||
          meta.description.toLowerCase().includes(q)
        )
      }

      return true
    })

    if (filtered.length > 0) {
      result[groupName] = filtered
    }
  })

  return result
}

export function categorizeFilteredModules(
  filteredGroupedPermissions: Record<string, Permission[]>
): CategorizedModuleGroup[] {
  const categorized: CategorizedModuleGroup[] = NAV_CATEGORIES.map((cat) => {
    const activeModules = cat.modules
      .filter((mod) => filteredGroupedPermissions[mod]?.length > 0)
      .map((mod) => ({
        moduleName: mod,
        permissions: filteredGroupedPermissions[mod],
      }))

    return {
      ...cat,
      activeModules,
    }
  }).filter((cat) => cat.activeModules.length > 0)

  const allKnownModules = new Set(NAV_CATEGORIES.flatMap((c) => c.modules))
  const orphanModules = Object.keys(filteredGroupedPermissions)
    .filter((mod) => !allKnownModules.has(mod))
    .map((mod) => ({
      moduleName: mod,
      permissions: filteredGroupedPermissions[mod],
    }))

  if (orphanModules.length > 0) {
    categorized.push({
      id: 'lainnya',
      name: 'Modul Lainnya',
      sortOrder: 99,
      modules: orphanModules.map((m) => m.moduleName),
      activeModules: orphanModules,
    })
  }

  return categorized
}
