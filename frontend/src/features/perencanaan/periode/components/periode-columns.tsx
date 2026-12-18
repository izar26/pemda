import type { ColumnDef } from '@tanstack/react-table'
import {
  CalendarClock,
  CalendarDays,
  Clock,
  MoreHorizontal,
  Pencil,
  Power,
  Trash2,
  CheckCircle2,
  Archive,
  Lock,
} from 'lucide-react'
import type { PeriodePenilaianItem } from '@/types/perencanaan'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { usePermissions } from '@/hooks/use-permissions'
import { usePeriode } from './periode-provider'

interface CellProps {
  row: { original: PeriodePenilaianItem }
}

function PeriodeRowActions({ row }: CellProps) {
  const { setOpen, setCurrentRow, setTargetYear } = usePeriode()
  const { hasPermission } = usePermissions()
  const canEdit = hasPermission('periode.edit')
  const canDelete = hasPermission('periode.delete')
  const item = row.original

  if (!canEdit && !canDelete) {
    return null
  }

  return (
    <div className='flex items-center justify-end gap-1'>
      {canEdit && !item.is_aktif && (
        <Button variant="outline" size="sm" onClick={() => {
          setCurrentRow(item)
          setTargetYear(item.tahun_penilaian)
          setOpen('switch-year')
        }}>
          <Power className="h-4 w-4" />Aktifkan
        </Button>
      )}
      <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant='ghost' size='icon' className='h-8 w-8 p-0'>
            <span className='sr-only'>Buka menu aksi</span>
            <MoreHorizontal className='h-4 w-4' />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align='end' className='w-48'>
          {canEdit && (
            <DropdownMenuItem
              onClick={() => {
                setCurrentRow(item)
                setOpen('edit')
              }}
              className='gap-2'
            >
              <Pencil className='h-4 w-4' />
              <span>Ubah Periode</span>
            </DropdownMenuItem>
          )}
          {canEdit && (
            <DropdownMenuItem
              onClick={() => {
                setCurrentRow(item)
                setOpen('extend')
              }}
              className='gap-2 text-amber-700 focus:text-amber-700 dark:text-amber-400'
            >
              <CalendarClock className='h-4 w-4' />
              <span>Atur Perpanjangan</span>
            </DropdownMenuItem>
          )}
          {canEdit && canDelete && <DropdownMenuSeparator />}
          {canDelete && (
            <DropdownMenuItem
              onClick={() => {
                setCurrentRow(item)
                setOpen('delete')
              }}
              disabled={
                item.is_aktif ||
                Boolean(
                  item.transaction_counts?.has_any_data ??
                  item.has_risiko_transactions ??
                  item.has_transactions
                )
              }
              className='gap-2 text-destructive focus:text-destructive'
            >
              <Trash2 className='h-4 w-4' />
              <span>Hapus Periode</span>
              {Boolean(
                item.transaction_counts?.has_any_data ??
                item.has_risiko_transactions ??
                item.has_transactions
              ) && (
                <Lock className='h-3.5 w-3.5 ml-auto text-muted-foreground' />
              )}
            </DropdownMenuItem>
          )}
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  )
}

export const periodeColumns: ColumnDef<PeriodePenilaianItem>[] = [
  {
    accessorKey: 'nama_periode',
    header: 'Siklus RPJMD',
    meta: {
      className: 'min-w-[240px]',
      tdClassName: 'whitespace-normal',
    },
    cell: ({ row }) => {
      const item = row.original
      return (
        <div className='py-1 min-w-0'>
          <div className='font-semibold text-foreground text-sm leading-snug whitespace-normal break-words'>
            {item.nama_periode}
          </div>
          {item.keterangan ? (
            <div className='text-xs text-muted-foreground mt-0.5 whitespace-normal break-words line-clamp-2'>
              {item.keterangan}
            </div>
          ) : (
            <div className='text-xs text-muted-foreground/60 mt-0.5'>Tanpa catatan kebijakan</div>
          )}
        </div>
      )
    },
  },
  {
    accessorKey: 'tahun_penilaian',
    header: 'Tahun Penilaian',
    cell: ({ row }) => <strong>{row.original.tahun_penilaian}</strong>,
  },
  {
    id: 'rentang_tanggal',
    header: 'Periode Pelaksanaan',
    meta: {
      className: 'w-48 min-w-[180px]',
      tdClassName: 'whitespace-normal',
    },
    cell: ({ row }) => {
      const item = row.original
      const formatDate = (d: string) => {
        try {
          const [year, month, day] = d.split('-')
          const months = [
            'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
          ]
          return `${parseInt(day, 10)} ${months[parseInt(month, 10) - 1]} ${year}`
        } catch {
          return d
        }
      }

      return (
        <div className='space-y-1 text-xs'>
          <div className='flex items-center gap-2'>
            <CalendarDays className='h-4 w-4 text-muted-foreground shrink-0' />
            <span className='font-mono text-[11px] text-muted-foreground'>
              {formatDate(item.tanggal_mulai)} s/d {formatDate(item.tanggal_akhir)}
            </span>
          </div>
          {item.tanggal_perpanjangan && (
            <div className='flex items-center gap-1.5 text-[11px] font-medium text-amber-700 dark:text-amber-300'>
              <CalendarClock className='h-3.5 w-3.5 shrink-0' />
              <span>Toleransi s/d {formatDate(item.tanggal_perpanjangan)}</span>
            </div>
          )}
        </div>
      )
    },
  },
  {
    accessorKey: 'sisa_hari',
    header: () => <div className='text-center'>Sisa Waktu</div>,
    meta: {
      className: 'w-44 min-w-[160px] text-center',
      thClassName: 'text-center',
      tdClassName: 'text-center',
    },
    cell: ({ row }) => {
      const item = row.original
      if (!item.is_aktif || item.sisa_hari === null) {
        return <div className='text-xs text-muted-foreground text-center'>-</div>
      }

      const fase = item.fase_waktu ?? (
        item.is_masa_toleransi
          ? 'toleransi'
          : item.is_kadaluarsa
          ? 'kadaluarsa'
          : item.sisa_hari < 0
          ? item.tanggal_perpanjangan
            ? 'toleransi'
            : 'kadaluarsa'
          : 'normal'
      )
      const sisaEfektif = item.sisa_hari_efektif ?? item.sisa_hari_toleransi ?? item.sisa_hari

      if (fase === 'toleransi') {
        return (
          <div className='flex flex-col items-center gap-1'>
            <Badge variant='outline' className='gap-1 border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300 font-bold'>
              <CalendarClock className='h-3 w-3' />
              <span>PERIODE TOLERANSI</span>
            </Badge>
            {sisaEfektif !== null && sisaEfektif !== undefined && (
              <span className='text-[10px] font-medium text-amber-700 dark:text-amber-300'>
                Sisa {sisaEfektif} hari
              </span>
            )}
          </div>
        )
      }

      if (fase === 'kadaluarsa' || item.sisa_hari < 0) {
        const overdue = Math.abs(sisaEfektif ?? item.sisa_hari)
        return (
          <div className='flex flex-col items-center gap-1'>
            <Badge variant='outline' className='gap-1 border-rose-500/40 bg-rose-500/15 text-rose-700 dark:text-rose-400 font-bold'>
              <Lock className='h-3 w-3' />
              <span>Kadaluarsa (Lewat {overdue} hari)</span>
            </Badge>
          </div>
        )
      }

      if (item.sisa_hari <= 30) {
        return (
          <div className='flex justify-center'>
            <Badge variant='outline' className='gap-1 border-amber-500/30 bg-amber-500/10 text-amber-600 dark:text-amber-400'>
              <Clock className='h-3 w-3' />
              <span>{item.sisa_hari} hari lagi</span>
            </Badge>
          </div>
        )
      }

      return (
        <div className='flex justify-center'>
          <Badge variant='outline' className='gap-1 border-blue-500/30 bg-blue-500/10 text-blue-600 dark:text-blue-400'>
            <Clock className='h-3 w-3' />
            <span>{item.sisa_hari} hari lagi</span>
          </Badge>
        </div>
      )
    },
  },
  {
    accessorKey: 'status',
    header: () => <div className='text-center'>Status</div>,
    meta: {
      className: 'w-36 min-w-[130px] text-center',
      thClassName: 'text-center',
      tdClassName: 'text-center',
    },
    cell: ({ row }) => {
      const item = row.original

      return (
        <div className='flex justify-center'>
          {item.is_aktif ? (
            <Badge className='bg-emerald-600/15 text-emerald-700 hover:bg-emerald-600/20 border-emerald-500/30 dark:bg-emerald-500/20 dark:text-emerald-300 gap-1.5 py-1 px-2.5 font-medium'>
              <CheckCircle2 className='h-3.5 w-3.5' />
              <span>Aktif (Berjalan)</span>
            </Badge>
          ) : item.status === 'arsip' ? (
            <Badge variant='secondary' className='gap-1 py-1 px-2.5 text-muted-foreground'>
              <Archive className='h-3.5 w-3.5' />
              <span>Arsip</span>
            </Badge>
          ) : (
            <Badge variant='outline' className='py-1 px-2.5 text-muted-foreground'>
              <span>Tidak Aktif</span>
            </Badge>
          )}
        </div>
      )
    },
  },
  {
    id: 'actions',
    header: () => <div className='text-right'>Aksi</div>,
    meta: {
      className: 'w-36 min-w-[120px] text-right',
      thClassName: 'text-right',
      tdClassName: 'text-right',
    },
    cell: PeriodeRowActions,
  },
]
