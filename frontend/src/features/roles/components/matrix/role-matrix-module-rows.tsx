import { Fragment } from 'react'
import { Check, ChevronDown, ChevronRight, FolderKanban } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Switch } from '@/components/ui/switch'
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from '@/components/ui/tooltip'
import type { AuthUser } from '@/types/auth'
import type { Permission, Role } from '@/types/rbac'
import { getPermissionMetadata } from '../../data/permission-metadata'
import {
  type CategorizedModuleGroup,
  isOwnRoleForUser,
} from './role-matrix-helpers'

interface RoleMatrixModuleRowsProps {
  categorizedModules: CategorizedModuleGroup[]
  sortedRoles: Role[]
  matrixState: Record<string, Set<string>>
  collapsedModules: Set<string>
  isSuperadmin: boolean | undefined
  currentUser: AuthUser | null
  isRoleEditable: (role: Role) => boolean
  onToggleModuleCollapse: (moduleName: string) => void
  onToggleModulePermissions: (roleId: string, perms: Permission[]) => void
  onTogglePermission: (roleId: string, permName: string) => void
}

export function RoleMatrixModuleRows({
  categorizedModules,
  sortedRoles,
  matrixState,
  collapsedModules,
  isSuperadmin,
  currentUser,
  isRoleEditable,
  onToggleModuleCollapse,
  onToggleModulePermissions,
  onTogglePermission,
}: RoleMatrixModuleRowsProps) {
  return (
    <tbody>
      {categorizedModules.map((category) => (
        <Fragment key={category.id}>
          <tr className='bg-primary/10 border-t border-b border-primary/20'>
            <td className='sticky left-0 z-10 bg-primary/10 backdrop-blur-md py-2 px-3 font-semibold text-xs text-primary border-r border-primary/20'>
              <div className='flex items-center justify-between gap-1.5'>
                <div className='flex items-center gap-1.5 min-w-0'>
                  <FolderKanban className='h-3.5 w-3.5 text-primary shrink-0' />
                  <span className='font-bold uppercase tracking-wider text-[11px] text-primary truncate'>
                    {category.name}
                  </span>
                </div>
                <Badge
                  variant='secondary'
                  className='text-[9px] px-1.5 py-0 font-medium bg-background/80 text-foreground shrink-0'
                >
                  {category.activeModules.length} Modul
                </Badge>
              </div>
            </td>
            <td
              colSpan={sortedRoles.length}
              className='py-2 px-3 text-[10px] text-muted-foreground/80 font-medium bg-primary/5 select-none'
            >
              <span className='font-medium text-foreground/70'>
                Kategori Navigasi: {category.name}
              </span>
            </td>
          </tr>

          {category.activeModules.map(({ moduleName, permissions: groupPerms }) => {
            const isCollapsed = collapsedModules.has(moduleName)
            const isCompositeRisk =
              moduleName === 'Identifikasi OPD (3B - 10 & FRA)'

            return (
              <Fragment key={moduleName}>
                <tr className='bg-muted/30 hover:bg-muted/40 transition-colors'>
                  <td className='sticky left-0 z-10 bg-card/95 backdrop-blur-md py-2 px-3 font-semibold text-xs text-foreground border-b border-r'>
                    <button
                      type='button'
                      onClick={() => onToggleModuleCollapse(moduleName)}
                      className='flex items-center justify-between gap-1.5 w-full text-left group'
                    >
                      <div className='flex items-center gap-1.5 min-w-0'>
                        {isCollapsed ? (
                          <ChevronRight className='h-3.5 w-3.5 text-muted-foreground group-hover:text-foreground shrink-0' />
                        ) : (
                          <ChevronDown className='h-3.5 w-3.5 text-muted-foreground group-hover:text-foreground shrink-0' />
                        )}
                        <div className='h-2 w-2 rounded-full bg-primary/70 shrink-0' />
                        <span className='tracking-wide text-[11px] font-semibold text-foreground truncate'>
                          {moduleName}
                        </span>
                      </div>

                      <div className='flex items-center gap-1 shrink-0'>
                        {isCompositeRisk && (
                          <Tooltip>
                            <TooltipTrigger asChild>
                              <Badge
                                variant='outline'
                                className='text-[9px] py-0 px-1 font-normal text-amber-700 dark:text-amber-400 bg-amber-500/10 border-amber-500/20'
                              >
                                Form 3B-10
                              </Badge>
                            </TooltipTrigger>
                            <TooltipContent className='text-xs max-w-xs'>
                              Izin ini mengendalikan hak akses Formulir 3B serta
                              seluruh rangkaian Formulir 4, 5, 6, 7, 8, 9, 10,
                              dan FRA.
                            </TooltipContent>
                          </Tooltip>
                        )}
                        <span className='text-[10px] text-muted-foreground font-mono'>
                          ({groupPerms.length})
                        </span>
                      </div>
                    </button>
                  </td>

                  {sortedRoles.map((role) => {
                    const isSuper = role.name === 'Superadmin'
                    const isEditable = isRoleEditable(role)

                    if (isSuper) {
                      return (
                        <td
                          key={`mod-${moduleName}-${role.id}`}
                          className='py-1.5 px-2 text-center border-b border-r last:border-r-0 bg-muted/20 text-[10px] text-muted-foreground font-medium'
                        >
                          Semua ({groupPerms.length})
                        </td>
                      )
                    }

                    const modulePermNames = groupPerms.map((p) => p.name)
                    const rolePerms = matrixState[role.id] || new Set()
                    const activeCountInModule = modulePermNames.filter((n) =>
                      rolePerms.has(n)
                    ).length
                    const allSelected =
                      modulePermNames.length > 0 &&
                      activeCountInModule === modulePermNames.length

                    if (!isEditable) {
                      return (
                        <td
                          key={`mod-${moduleName}-${role.id}`}
                          className='py-1.5 px-2 text-center border-b border-r last:border-r-0 bg-muted/20 text-[10px] text-muted-foreground font-mono'
                        >
                          {activeCountInModule === 0 ? (
                            <span className='text-muted-foreground/40'>—</span>
                          ) : (
                            <span className='font-medium text-foreground/80'>
                              {activeCountInModule}/{modulePermNames.length}
                            </span>
                          )}
                        </td>
                      )
                    }

                    return (
                      <td
                        key={`mod-${moduleName}-${role.id}`}
                        className='py-1 px-2 text-center border-b border-r last:border-r-0 bg-muted/20'
                      >
                        <div className='flex items-center justify-center gap-1'>
                          <Button
                            type='button'
                            variant='ghost'
                            size='sm'
                            className='h-5 px-1.5 text-[10px] text-muted-foreground hover:text-foreground'
                            onClick={() =>
                              onToggleModulePermissions(role.id, groupPerms)
                            }
                          >
                            {allSelected
                              ? `Batal (${activeCountInModule}/${modulePermNames.length})`
                              : activeCountInModule > 0
                                ? `Pilih (${activeCountInModule}/${modulePermNames.length})`
                                : 'Pilih Semua'}
                          </Button>
                        </div>
                      </td>
                    )
                  })}
                </tr>

                {!isCollapsed &&
                  groupPerms.map((perm) => {
                    const meta = getPermissionMetadata(perm.name)
                    const isCritical = meta.risk === 'critical'

                    return (
                      <tr
                        key={perm.name}
                        className='group/matrix-row hover:bg-muted/25 transition-colors h-9'
                      >
                        <td className='sticky left-0 z-10 bg-card group-hover/matrix-row:bg-muted/60 py-1.5 px-3 border-b border-r backdrop-blur-md transition-colors'>
                          <div className='flex items-center justify-between gap-2'>
                            <div className='flex items-center gap-1.5 min-w-0'>
                              <span className='font-medium text-xs text-foreground truncate'>
                                {meta.label}
                              </span>
                              {isCritical && (
                                <span className='inline-flex items-center px-1 rounded text-[9px] font-medium bg-rose-500/10 text-rose-600 dark:text-rose-400 shrink-0'>
                                  Kritis
                                </span>
                              )}
                            </div>

                            <Tooltip>
                              <TooltipTrigger asChild>
                                <span className='cursor-help font-mono text-[9px] text-muted-foreground/60 hover:text-muted-foreground hidden sm:inline shrink-0 select-none'>
                                  {perm.name}
                                </span>
                              </TooltipTrigger>
                              <TooltipContent
                                side='right'
                                className='text-xs max-w-xs'
                              >
                                <p className='font-semibold text-foreground'>
                                  {meta.label} ({perm.name})
                                </p>
                                <p className='text-muted-foreground mt-0.5'>
                                  {meta.description}
                                </p>
                              </TooltipContent>
                            </Tooltip>
                          </div>
                        </td>

                        {sortedRoles.map((role) => {
                          const isSuper = role.name === 'Superadmin'
                          const isEditable = isRoleEditable(role)
                          const isOwnRole = isOwnRoleForUser(
                            role,
                            isSuperadmin,
                            currentUser
                          )
                          const isChecked = isSuper
                            ? true
                            : matrixState[role.id]?.has(perm.name) || false

                          const serverHasPerm = (role.permissions || []).some(
                            (p) => p.name === perm.name
                          )
                          const isCellDirty =
                            !isSuper &&
                            isEditable &&
                            isChecked !== serverHasPerm

                          return (
                            <td
                              key={`${role.id}-${perm.name}`}
                              className={`py-1.5 px-2 text-center border-b border-r last:border-r-0 transition-colors ${
                                isOwnRole ? 'bg-primary/2 dark:bg-primary/5' : ''
                              } ${isCellDirty ? 'bg-amber-500/10' : ''}`}
                            >
                              <div className='flex items-center justify-center'>
                                {isSuper ? (
                                  <Tooltip>
                                    <TooltipTrigger asChild>
                                      <div className='inline-flex items-center justify-center text-emerald-600 dark:text-emerald-400'>
                                        <Check className='h-4 w-4 stroke-[2.5]' />
                                      </div>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                      <p className='text-xs'>
                                        <strong>{role.name}</strong> —{' '}
                                        {meta.label} (Akses Penuh)
                                      </p>
                                    </TooltipContent>
                                  </Tooltip>
                                ) : !isEditable ? (
                                  isChecked ? (
                                    <Tooltip>
                                      <TooltipTrigger asChild>
                                        <div className='inline-flex items-center justify-center text-emerald-600 dark:text-emerald-400 p-0.5 rounded'>
                                          <Check className='h-4 w-4 stroke-[2.5]' />
                                        </div>
                                      </TooltipTrigger>
                                      <TooltipContent>
                                        <p className='text-xs'>
                                          <strong>{role.name}</strong> —{' '}
                                          {meta.label} (Aktif)
                                        </p>
                                      </TooltipContent>
                                    </Tooltip>
                                  ) : (
                                    <span className='text-muted-foreground/30 text-xs font-mono select-none leading-none'>
                                      —
                                    </span>
                                  )
                                ) : (
                                  <Tooltip>
                                    <TooltipTrigger asChild>
                                      <div>
                                        <Switch
                                          checked={isChecked}
                                          onCheckedChange={() =>
                                            onTogglePermission(role.id, perm.name)
                                          }
                                          className={
                                            isCellDirty
                                              ? 'ring-2 ring-amber-500'
                                              : ''
                                          }
                                        />
                                      </div>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                      <p className='text-xs font-medium'>
                                        {role.name} • {meta.label}
                                      </p>
                                      <p className='text-[11px] text-muted-foreground'>
                                        {isCellDirty
                                          ? 'Perubahan belum disimpan'
                                          : isChecked
                                            ? 'Izin aktif'
                                            : 'Izin nonaktif'}
                                      </p>
                                    </TooltipContent>
                                  </Tooltip>
                                )}
                              </div>
                            </td>
                          )
                        })}
                      </tr>
                    )
                  })}
              </Fragment>
            )
          })}
        </Fragment>
      ))}
    </tbody>
  )
}
