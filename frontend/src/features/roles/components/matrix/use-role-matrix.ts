import { isRestrictedPeriodPermission } from '@/features/roles/data/restricted-permissions'
import { useCallback, useMemo, useState } from 'react'
import { isAxiosError } from 'axios'
import { toast } from 'sonner'
import { rbacService } from '@/services/rbac-service'
import { useAuthStore } from '@/stores/auth-store'
import type { Permission, Role } from '@/types/rbac'
import type { RiskLevel } from '../../data/permission-metadata'
import {
  categorizeFilteredModules,
  computeDirtyRoleIds,
  filterGroupedPermissions,
  isRoleEditableByUser,
  sortRolesForViewer,
} from './role-matrix-helpers'

interface UseRoleMatrixOptions {
  roles: Role[]
  groupedPermissions: Record<string, Permission[]>
  searchQuery: string
  riskFilter: RiskLevel[]
  selectedRoleIds: string[]
  selectedModules: string[]
  canEditPermissions: boolean
  onSuccess: () => void
}

interface MatrixEditsState {
  rolesRef: Role[]
  overrides: Record<string, Set<string>>
}

export function useRoleMatrix({
  roles,
  groupedPermissions,
  searchQuery,
  riskFilter,
  selectedRoleIds,
  selectedModules,
  canEditPermissions,
  onSuccess,
}: UseRoleMatrixOptions) {
  const currentUser = useAuthStore((state) => state.auth.user)
  const isSuperadmin =
    currentUser?.role === 'Superadmin' ||
    currentUser?.roles?.includes('Superadmin')

  const [editsState, setEditsState] = useState<MatrixEditsState>(() => ({
    rolesRef: roles,
    overrides: {},
  }))
  const [isSaving, setIsSaving] = useState(false)
  const [collapsedModules, setCollapsedModules] = useState<Set<string>>(
    () => new Set()
  )

  const sortedRoles = useMemo(
    () =>
      sortRolesForViewer(roles, isSuperadmin, currentUser, selectedRoleIds),
    [roles, isSuperadmin, currentUser, selectedRoleIds]
  )

  const isRoleEditable = useCallback(
    (role: Role) =>
      isRoleEditableByUser(role, canEditPermissions, isSuperadmin, currentUser),
    [canEditPermissions, isSuperadmin, currentUser]
  )

  const matrixState = useMemo(() => {
    const activeOverrides =
      editsState.rolesRef === roles ? editsState.overrides : {}
    const state: Record<string, Set<string>> = {}
    roles.forEach((role) => {
      state[role.id] =
        activeOverrides[role.id] ??
        new Set((role.permissions || []).map((p) => p.name))
    })
    return state
  }, [roles, editsState])

  const dirtyRoleIds = useMemo(
    () => computeDirtyRoleIds(roles, matrixState, isRoleEditable),
    [roles, matrixState, isRoleEditable]
  )

  const filteredGroupedPermissions = useMemo(
    () =>
      filterGroupedPermissions({
        groupedPermissions,
        searchQuery,
        riskFilter,
        selectedModules,
        isSuperadmin,
        canEditPermissions,
      }),
    [
      groupedPermissions,
      searchQuery,
      riskFilter,
      selectedModules,
      isSuperadmin,
      canEditPermissions,
    ]
  )

  const categorizedModules = useMemo(
    () => categorizeFilteredModules(filteredGroupedPermissions),
    [filteredGroupedPermissions]
  )

  const visibleModuleNames = useMemo(
    () =>
      categorizedModules.flatMap((c) => c.activeModules.map((m) => m.moduleName)),
    [categorizedModules]
  )

  const areAllCollapsed =
    visibleModuleNames.length > 0 &&
    visibleModuleNames.every((mod) => collapsedModules.has(mod))

  const updateRolePermissions = useCallback(
    (roleId: string, updater: (current: Set<string>) => Set<string>) => {
      setEditsState((prev) => {
        const baseOverrides = prev.rolesRef === roles ? prev.overrides : {}
        const serverPerms = new Set(
          (roles.find((r) => r.id === roleId)?.permissions || []).map(
            (p) => p.name
          )
        )
        const current = new Set(baseOverrides[roleId] ?? serverPerms)
        return {
          rolesRef: roles,
          overrides: {
            ...baseOverrides,
            [roleId]: updater(current),
          },
        }
      })
    },
    [roles]
  )

  function toggleModuleCollapse(groupName: string) {
    setCollapsedModules((prev) => {
      const next = new Set(prev)
      if (next.has(groupName)) {
        next.delete(groupName)
      } else {
        next.add(groupName)
      }
      return next
    })
  }

  function toggleCollapseAll() {
    if (areAllCollapsed) {
      setCollapsedModules(new Set())
    } else {
      setCollapsedModules(new Set(visibleModuleNames))
    }
  }

  function togglePermission(roleId: string, permName: string) {
    const role = roles.find((r) => r.id === roleId)
    if (!role || !isRoleEditable(role)) return
    if (!isSuperadmin && (permName.startsWith('roles.') || isRestrictedPeriodPermission(permName))) return

    updateRolePermissions(roleId, (current) => {
      if (current.has(permName)) {
        current.delete(permName)
      } else {
        current.add(permName)
      }
      return current
    })
  }

  function toggleModulePermissions(roleId: string, modulePerms: Permission[]) {
    const role = roles.find((r) => r.id === roleId)
    if (!role || !isRoleEditable(role)) return

    const modulePermNames = modulePerms
      .map((p) => p.name)
      .filter((name) => isSuperadmin || (!name.startsWith('roles.') && !isRestrictedPeriodPermission(name)))
    if (modulePermNames.length === 0) return

    updateRolePermissions(roleId, (current) => {
      const allSelected = modulePermNames.every((name) => current.has(name))
      if (allSelected) {
        modulePermNames.forEach((n) => current.delete(n))
      } else {
        modulePermNames.forEach((n) => current.add(n))
      }
      return current
    })
  }

  function handleGrantAll(roleId: string) {
    const role = roles.find((r) => r.id === roleId)
    if (!role || !isRoleEditable(role)) return

    const allPermNames = Object.values(groupedPermissions)
      .flat()
      .map((p) => p.name)
      .filter((name) => isSuperadmin || (!name.startsWith('roles.') && !isRestrictedPeriodPermission(name)))

    updateRolePermissions(roleId, () => new Set(allPermNames))
    toast.info('Semua hak akses diberikan ke peran ini (belum disimpan).')
  }

  function handleSetReadOnly(roleId: string) {
    const role = roles.find((r) => r.id === roleId)
    if (!role || !isRoleEditable(role)) return

    const readOnlyPermNames = Object.values(groupedPermissions)
      .flat()
      .filter(
        (p) =>
          p.name.endsWith('.view') &&
          (isSuperadmin || (!p.name.startsWith('roles.') && !isRestrictedPeriodPermission(p.name)))
      )
      .map((p) => p.name)

    updateRolePermissions(roleId, () => new Set(readOnlyPermNames))
    toast.info('Peran disetel ke izin Hanya-Lihat (belum disimpan).')
  }

  function handleClearAll(roleId: string) {
    const role = roles.find((r) => r.id === roleId)
    if (!role || !isRoleEditable(role)) return

    updateRolePermissions(roleId, () => new Set())
    toast.info('Semua hak akses peran dikosongkan (belum disimpan).')
  }

  function handleResetChanges() {
    setEditsState({ rolesRef: roles, overrides: {} })
    toast.info('Perubahan yang belum tersimpan telah dibatalkan.')
  }

  async function handleSaveChanges() {
    if (dirtyRoleIds.size === 0) return

    setIsSaving(true)
    try {
      const promises = Array.from(dirtyRoleIds).map((roleId) => {
        const role = roles.find((r) => r.id === roleId)!
        const perms = Array.from(matrixState[roleId] || []).filter(
          (name) => isSuperadmin || (!name.startsWith('roles.') && !isRestrictedPeriodPermission(name))
        )

        return rbacService.updateRole(role.id, {
          name: role.name,
          description: role.description,
          permissions: perms,
        })
      })

      await Promise.all(promises)
      setEditsState({ rolesRef: roles, overrides: {} })
      toast.success(
        `Berhasil menyimpan perubahan matriks hak akses untuk ${dirtyRoleIds.size} peran!`
      )
      onSuccess()
    } catch (error) {
      const msg =
        isAxiosError(error) && error.response?.data?.message
          ? error.response.data.message
          : 'Terjadi kesalahan saat menyimpan matriks hak akses.'
      toast.error(msg)
    } finally {
      setIsSaving(false)
    }
  }

  const totalVisiblePermissions = Object.values(
    filteredGroupedPermissions
  ).flat().length
  const totalMasterPermissions = Object.values(groupedPermissions).flat().length

  return {
    currentUser,
    isSuperadmin,
    sortedRoles,
    matrixState,
    dirtyRoleIds,
    isSaving,
    collapsedModules,
    categorizedModules,
    visibleModuleNames,
    areAllCollapsed,
    totalVisiblePermissions,
    totalMasterPermissions,
    isRoleEditable,
    toggleModuleCollapse,
    toggleCollapseAll,
    togglePermission,
    toggleModulePermissions,
    handleGrantAll,
    handleSetReadOnly,
    handleClearAll,
    handleResetChanges,
    handleSaveChanges,
  }
}
