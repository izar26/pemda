import { type ColumnDef } from '@tanstack/react-table'
import {
  Building2,
  Mail,
  User as UserIcon,
  X,
} from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { DataTableColumnHeader } from '@/components/data-table'
import { usePeriodeStatus } from '@/hooks/use-periode-status'
import { usePermissions } from '@/hooks/use-permissions'
import type { AuditorWithAssignments } from '@/services/penugasan-auditor-service'
import { DataTableRowActions } from './data-table-row-actions'
import { usePenugasan } from './penugasan-provider'

function OpdBinaanCell({ row }: { row: { original: AuditorWithAssignments } }) {
  const { hasPermission } = usePermissions()
  const { isExpired } = usePeriodeStatus()
  const { setSelectedAssignment, setOpen } = usePenugasan()
  const canDelete = hasPermission('penugasan_evaluator.delete') && !isExpired

  const assignments = row.original.auditor_assignments || []

  if (assignments.length === 0) {
    return (
      <div className='flex items-center py-1 min-w-0'>
        <Badge
          variant='secondary'
          className='text-[10px] font-medium px-2 py-0.5 bg-muted text-muted-foreground border-border'
        >
          Belum Ditugaskan (0 OPD)
        </Badge>
      </div>
    )
  }

  return (
    <div className='flex flex-col py-1 gap-1.5 min-w-0 max-w-lg'>
      <div className='flex items-center gap-1.5'>
        <Badge
          variant='secondary'
          className='text-[10px] font-semibold px-2 py-0.5 bg-primary/10 text-primary border-primary/20'
        >
          {assignments.length} Perangkat Daerah (OPD)
        </Badge>
      </div>

      <div className='flex flex-wrap gap-1 max-h-28 overflow-y-auto'>
        {assignments.map((assignment) => (
          <Badge
            key={assignment.id}
            variant='outline'
            className='text-[11px] font-normal py-0.5 px-2 gap-1 bg-background text-foreground border-border shadow-2xs hover:border-primary/40 transition-colors'
          >
            <Building2 className='h-3 w-3 text-primary shrink-0' />
            <span className='truncate max-w-[200px]'>
              {assignment.opd?.nama || 'OPD'}
            </span>
            {canDelete && (
              <button
                type='button'
                onClick={() => {
                  setSelectedAssignment(assignment)
                  setOpen('delete-single')
                }}
                title='Cabut penugasan OPD ini'
                className='opacity-50 hover:opacity-100 hover:text-destructive focus:outline-none ml-0.5 transition-opacity'
              >
                <X className='h-3 w-3' />
              </button>
            )}
          </Badge>
        ))}
      </div>
    </div>
  )
}

export const penugasanColumns: ColumnDef<AuditorWithAssignments>[] = [
  {
    accessorKey: 'name',
    header: ({ column }) => (
      <DataTableColumnHeader column={column} title='Evaluator Pengawas' />
    ),
    meta: {
      className: 'min-w-[260px]',
      tdClassName: 'whitespace-normal',
    },
    cell: ({ row }) => {
      const auditor = row.original
      const initials = auditor.name
        .split(' ')
        .map((n) => n[0])
        .slice(0, 2)
        .join('')
        .toUpperCase()

      return (
        <div className='flex items-center gap-3 py-1 min-w-0'>
          <div className='flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary/10 font-bold text-xs text-primary'>
            {initials || <UserIcon className='h-4 w-4' />}
          </div>
          <div className='flex flex-col min-w-0'>
            <span className='font-semibold text-sm text-foreground leading-snug whitespace-normal break-words'>
              {auditor.name}
            </span>
            <span className='text-xs text-muted-foreground font-mono mt-0.5 whitespace-nowrap'>
              {auditor.nip ? `NIP. ${auditor.nip}` : 'NIP belum diisi'}
            </span>
            <span className='inline-flex items-center gap-1 text-[11px] text-muted-foreground mt-0.5 truncate'>
              <Mail className='h-3 w-3 shrink-0' />
              {auditor.email}
            </span>
          </div>
        </div>
      )
    },
    filterFn: (row, _id, value) => {
      const searchStr = String(value || '').toLowerCase()
      const name = (row.original.name || '').toLowerCase()
      const nip = (row.original.nip || '').toLowerCase()
      const email = (row.original.email || '').toLowerCase()
      const matchOpd = row.original.auditor_assignments?.some(
        (a) =>
          a.opd?.nama?.toLowerCase().includes(searchStr) ||
          a.opd?.kode?.toLowerCase().includes(searchStr)
      )
      return (
        name.includes(searchStr) ||
        nip.includes(searchStr) ||
        email.includes(searchStr) ||
        Boolean(matchOpd)
      )
    },
    enableSorting: true,
  },
  {
    id: 'jabatan',
    accessorFn: (row) => row.jabatan || 'Evaluator',
    header: ({ column }) => (
      <DataTableColumnHeader column={column} title='Peran & Jabatan' />
    ),
    meta: {
      className: 'w-48 min-w-[160px]',
      tdClassName: 'whitespace-normal',
    },
    cell: ({ row }) => {
      const auditor = row.original
      const roles = auditor.roles || []

      return (
        <div className='flex flex-col py-1 text-xs gap-1 min-w-0'>
          <div className='flex items-center gap-1 flex-wrap'>
            {roles.map((r) => (
              <Badge
                key={r.id}
                variant='outline'
                className='text-[10px] font-medium px-2 py-0.5 bg-secondary/60 text-secondary-foreground border-border'
              >
                {r.name}
              </Badge>
            ))}
          </div>
          <span className='text-xs text-muted-foreground leading-snug'>
            {auditor.jabatan || 'Evaluator Pengawas'}
          </span>
        </div>
      )
    },
    enableSorting: true,
  },
  {
    id: 'opd_binaan',
    header: () => <div>OPD yang Ditugaskan (Approval)</div>,
    meta: {
      className: 'min-w-[340px]',
      tdClassName: 'whitespace-normal',
    },
    cell: ({ row }) => <OpdBinaanCell row={row} />,
  },
  {
    id: 'status_penugasan',
    accessorFn: (row) =>
      (row.auditor_assignments?.length || 0) > 0 ? 'assigned' : 'unassigned',
    header: ({ column }) => (
      <DataTableColumnHeader column={column} title='Status' />
    ),
    meta: {
      className: 'w-36 min-w-[130px]',
      tdClassName: 'whitespace-nowrap',
    },
    cell: ({ row }) => {
      const isAssigned = (row.original.auditor_assignments?.length || 0) > 0
      return isAssigned ? (
        <Badge
          variant='secondary'
          className='text-[11px] font-medium bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20'
        >
          Ditugaskan
        </Badge>
      ) : (
        <Badge
          variant='outline'
          className='text-[11px] font-medium bg-muted text-muted-foreground border-border'
        >
          Belum Ditugaskan
        </Badge>
      )
    },
    filterFn: (row, id, value) => {
      return Array.isArray(value) ? value.includes(row.getValue(id)) : row.getValue(id) === value
    },
    enableSorting: true,
  },
  {
    id: 'actions',
    header: () => <div className='text-right'>Aksi</div>,
    meta: {
      className: 'w-16 min-w-[60px] text-right',
      thClassName: 'text-right',
      tdClassName: 'text-right',
    },
    cell: ({ row }) => (
      <div className='flex items-center justify-end'>
        <DataTableRowActions row={row} />
      </div>
    ),
  },
]
