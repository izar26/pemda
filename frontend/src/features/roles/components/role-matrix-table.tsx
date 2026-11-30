import { Shield } from 'lucide-react'
import { TooltipProvider } from '@/components/ui/tooltip'
import type { Permission, Role } from '@/types/rbac'
import type { RiskLevel } from '../data/permission-metadata'
import { RoleMatrixBanner } from './matrix/role-matrix-banner'
import { RoleMatrixHeader } from './matrix/role-matrix-header'
import { RoleMatrixModuleRows } from './matrix/role-matrix-module-rows'
import { useRoleMatrix } from './matrix/use-role-matrix'

interface RoleMatrixTableProps {
  roles: Role[]
  groupedPermissions: Record<string, Permission[]>
  searchQuery: string
  riskFilter: RiskLevel[]
  selectedRoleIds?: string[]
  selectedModules?: string[]
  onEditRoleInfo?: (role: Role) => void
  onManageRolePermissions?: (role: Role) => void
  onDeleteRole?: (role: Role) => void
  onSuccess: () => void
  /** When false, all switch toggles are disabled (read-only mode) */
  canEditPermissions?: boolean
}

export function RoleMatrixTable({
  roles,
  groupedPermissions,
  searchQuery,
  riskFilter,
  selectedRoleIds = [],
  selectedModules = [],
  onEditRoleInfo,
  onManageRolePermissions,
  onDeleteRole,
  onSuccess,
  canEditPermissions = true,
}: RoleMatrixTableProps) {
  const {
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
  } = useRoleMatrix({
    roles,
    groupedPermissions,
    searchQuery,
    riskFilter,
    selectedRoleIds,
    selectedModules,
    canEditPermissions,
    onSuccess,
  })

  return (
    <TooltipProvider delayDuration={150}>
      <div className='relative flex flex-col gap-3'>
        <RoleMatrixBanner
          dirtyCount={dirtyRoleIds.size}
          isSaving={isSaving}
          rolesCount={sortedRoles.length}
          visiblePermissionsCount={totalVisiblePermissions}
          visibleModulesCount={visibleModuleNames.length}
          areAllCollapsed={areAllCollapsed}
          onResetChanges={handleResetChanges}
          onSaveChanges={handleSaveChanges}
          onToggleCollapseAll={toggleCollapseAll}
        />

        {sortedRoles.length === 0 || visibleModuleNames.length === 0 ? (
          <div className='flex flex-col items-center justify-center py-16 rounded-xl border bg-card text-center'>
            <Shield className='h-9 w-9 text-muted-foreground/40 mb-2' />
            <p className='text-sm font-medium text-foreground'>
              Tidak ada data matriks yang sesuai dengan filter.
            </p>
            <p className='text-xs text-muted-foreground mt-1'>
              Coba sesuaikan pencarian atau filter peran, modul, dan tingkat
              risiko.
            </p>
          </div>
        ) : (
          <div className='overflow-hidden rounded-xl border bg-card shadow-xs'>
            <div className='max-h-[calc(100vh-260px)] min-h-[420px] overflow-auto relative'>
              <table className='w-full border-separate border-spacing-0 text-left text-xs'>
                <RoleMatrixHeader
                  sortedRoles={sortedRoles}
                  matrixState={matrixState}
                  dirtyRoleIds={dirtyRoleIds}
                  totalVisiblePermissions={totalVisiblePermissions}
                  totalMasterPermissions={totalMasterPermissions}
                  isSuperadmin={isSuperadmin}
                  currentUser={currentUser}
                  isRoleEditable={isRoleEditable}
                  onGrantAll={handleGrantAll}
                  onSetReadOnly={handleSetReadOnly}
                  onClearAll={handleClearAll}
                  onEditRoleInfo={onEditRoleInfo}
                  onManageRolePermissions={onManageRolePermissions}
                  onDeleteRole={onDeleteRole}
                />
                <RoleMatrixModuleRows
                  categorizedModules={categorizedModules}
                  sortedRoles={sortedRoles}
                  matrixState={matrixState}
                  collapsedModules={collapsedModules}
                  isSuperadmin={isSuperadmin}
                  currentUser={currentUser}
                  isRoleEditable={isRoleEditable}
                  onToggleModuleCollapse={toggleModuleCollapse}
                  onToggleModulePermissions={toggleModulePermissions}
                  onTogglePermission={togglePermission}
                />
              </table>
            </div>
          </div>
        )}
      </div>
    </TooltipProvider>
  )
}
