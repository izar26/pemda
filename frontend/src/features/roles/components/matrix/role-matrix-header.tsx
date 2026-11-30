import {
  CheckCheck,
  ChevronDown,
  Edit,
  KeyRound,
  Lock,
  RotateCcw,
  ShieldCheck,
  Trash2,
  Users,
} from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from '@/components/ui/tooltip'
import type { AuthUser } from '@/types/auth'
import type { Role } from '@/types/rbac'
import { isOwnRoleForUser } from './role-matrix-helpers'

interface RoleMatrixHeaderProps {
  sortedRoles: Role[]
  matrixState: Record<string, Set<string>>
  dirtyRoleIds: Set<string>
  totalVisiblePermissions: number
  totalMasterPermissions: number
  isSuperadmin: boolean | undefined
  currentUser: AuthUser | null
  isRoleEditable: (role: Role) => boolean
  onGrantAll: (roleId: string) => void
  onSetReadOnly: (roleId: string) => void
  onClearAll: (roleId: string) => void
  onEditRoleInfo?: (role: Role) => void
  onManageRolePermissions?: (role: Role) => void
  onDeleteRole?: (role: Role) => void
}

export function RoleMatrixHeader({
  sortedRoles,
  matrixState,
  dirtyRoleIds,
  totalVisiblePermissions,
  totalMasterPermissions,
  isSuperadmin,
  currentUser,
  isRoleEditable,
  onGrantAll,
  onSetReadOnly,
  onClearAll,
  onEditRoleInfo,
  onManageRolePermissions,
  onDeleteRole,
}: RoleMatrixHeaderProps) {
  return (
    <thead>
      <tr>
        <th className='sticky top-0 left-0 z-30 min-w-[260px] max-w-[300px] bg-muted/95 p-3 font-semibold text-foreground backdrop-blur-md border-b border-r shadow-2xs'>
          <div className='flex items-center justify-between'>
            <span className='font-bold uppercase tracking-wider text-[11px] text-muted-foreground'>
              Modul & Hak Akses
            </span>
            <Badge
              variant='secondary'
              className='text-[10px] font-mono px-1.5 py-0'
            >
              {totalVisiblePermissions} Izin
            </Badge>
          </div>
        </th>

        {sortedRoles.map((role) => {
          const isSuper = role.name === 'Superadmin'
          const isSystem = role.is_system
          const isOwnRole = isOwnRoleForUser(role, isSuperadmin, currentUser)
          const isEditable = isRoleEditable(role)
          const isDirty = dirtyRoleIds.has(role.id)
          const activeCount = matrixState[role.id]?.size || 0

          return (
            <th
              key={role.id}
              className={`sticky top-0 z-20 min-w-[148px] max-w-[180px] py-2.5 px-2.5 text-center border-b border-r last:border-r-0 backdrop-blur-md transition-colors ${
                isDirty
                  ? 'bg-amber-50/95 dark:bg-amber-950/90'
                  : isOwnRole
                    ? 'bg-primary/10 dark:bg-primary/20'
                    : 'bg-muted/95'
              }`}
            >
              <div className='flex flex-col items-center gap-1'>
                <div className='flex items-center gap-1.5 max-w-full'>
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <span className='font-bold text-xs text-foreground truncate max-w-[105px] cursor-default'>
                        {role.name}
                      </span>
                    </TooltipTrigger>
                    <TooltipContent>
                      <p className='font-semibold text-xs text-foreground'>
                        {role.name}
                      </p>
                      {role.description && (
                        <p className='text-[11px] text-muted-foreground max-w-xs'>
                          {role.description}
                        </p>
                      )}
                    </TooltipContent>
                  </Tooltip>

                  {isSuper ? (
                    <Badge
                      variant='outline'
                      className='text-[9px] py-0 px-1 text-blue-600 border-blue-200 dark:border-blue-800 bg-blue-50/60 dark:bg-blue-950/30 shrink-0'
                    >
                      Penuh
                    </Badge>
                  ) : isOwnRole ? (
                    <Badge
                      variant='outline'
                      className='text-[9px] py-0 px-1 font-semibold text-primary border-primary/30 bg-primary/15 shrink-0'
                    >
                      Anda
                    </Badge>
                  ) : isSystem ? (
                    <Badge
                      variant='outline'
                      className='text-[9px] py-0 px-1 text-blue-600 border-blue-200 dark:border-blue-800 bg-blue-50/60 dark:bg-blue-950/30 shrink-0'
                    >
                      Sistem
                    </Badge>
                  ) : (
                    <Badge
                      variant='outline'
                      className='text-[9px] py-0 px-1 text-emerald-600 border-emerald-200 dark:border-emerald-800 bg-emerald-50/60 dark:bg-emerald-950/30 shrink-0'
                    >
                      Kustom
                    </Badge>
                  )}
                </div>

                <div className='flex items-center gap-1 text-[10px] text-muted-foreground'>
                  <span className='flex items-center gap-0.5'>
                    <Users className='h-2.5 w-2.5' />
                    {role.users_count ?? 0}
                  </span>
                  <span>•</span>
                  <span className='font-mono'>
                    {isSuper ? 'Semua' : `${activeCount}/${totalMasterPermissions}`}
                  </span>
                </div>

                {isDirty && (
                  <span className='inline-flex items-center text-[9px] font-semibold text-amber-600 dark:text-amber-400 bg-amber-100 dark:bg-amber-950/60 px-1.5 rounded'>
                    Belum disimpan
                  </span>
                )}

                <div className='pt-0.5'>
                  {isSuper ? (
                    <div className='flex items-center gap-1 text-[10px] text-muted-foreground font-medium'>
                      <Lock className='h-2.5 w-2.5' />
                      Akses Penuh
                    </div>
                  ) : isOwnRole ? (
                    <div className='flex items-center gap-1 text-[10px] text-primary/80 font-medium'>
                      <Lock className='h-2.5 w-2.5' />
                      Akun Anda
                    </div>
                  ) : isEditable ? (
                    <DropdownMenu>
                      <DropdownMenuTrigger asChild>
                        <Button
                          variant='ghost'
                          size='sm'
                          className='h-5 px-1.5 text-[10px] text-muted-foreground hover:text-foreground gap-0.5'
                        >
                          Atur Peran
                          <ChevronDown className='h-2.5 w-2.5' />
                        </Button>
                      </DropdownMenuTrigger>
                      <DropdownMenuContent align='center' className='w-48 text-xs'>
                        {onManageRolePermissions && (
                          <>
                            <DropdownMenuItem
                              onClick={() => onManageRolePermissions(role)}
                            >
                              <KeyRound className='mr-2 h-3.5 w-3.5 text-primary' />
                              Hak Akses
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                          </>
                        )}
                        <DropdownMenuItem onClick={() => onGrantAll(role.id)}>
                          <CheckCheck className='mr-2 h-3.5 w-3.5 text-primary' />
                          Beri Semua Izin
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={() => onSetReadOnly(role.id)}>
                          <ShieldCheck className='mr-2 h-3.5 w-3.5 text-blue-600' />
                          Setel Hanya-Lihat
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={() => onClearAll(role.id)}>
                          <RotateCcw className='mr-2 h-3.5 w-3.5 text-muted-foreground' />
                          Kosongkan Izin
                        </DropdownMenuItem>

                        {(onEditRoleInfo || onDeleteRole) && (
                          <DropdownMenuSeparator />
                        )}

                        {onEditRoleInfo && (
                          <DropdownMenuItem onClick={() => onEditRoleInfo(role)}>
                            <Edit className='mr-2 h-3.5 w-3.5' />
                            Ubah Peran
                          </DropdownMenuItem>
                        )}

                        {!isSystem && onDeleteRole && (
                          <DropdownMenuItem
                            onClick={() => onDeleteRole(role)}
                            className='text-destructive focus:text-destructive'
                          >
                            <Trash2 className='mr-2 h-3.5 w-3.5' />
                            Hapus Peran
                          </DropdownMenuItem>
                        )}
                      </DropdownMenuContent>
                    </DropdownMenu>
                  ) : onManageRolePermissions ? (
                    <Button
                      variant='ghost'
                      size='sm'
                      className='h-5 px-1.5 text-[10px] text-muted-foreground hover:text-foreground gap-0.5'
                      onClick={() => onManageRolePermissions(role)}
                    >
                      Lihat Detail
                    </Button>
                  ) : (
                    <span className='text-[10px] text-muted-foreground font-mono select-none'>
                      —
                    </span>
                  )}
                </div>
              </div>
            </th>
          )
        })}
      </tr>
    </thead>
  )
}
