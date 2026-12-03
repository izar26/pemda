import { Link } from '@tanstack/react-router'
import { AlertTriangle, CalendarClock, ExternalLink, Lock } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { usePermissions } from '@/hooks/use-permissions'
import {
  formatPeriodeDateId,
  usePeriodeStatus,
} from '@/hooks/use-periode-status'
import type { PeriodePenilaianItem } from '@/types/perencanaan'

interface PeriodeStatusBannerProps {
  periode?: PeriodePenilaianItem | null
  className?: string
}

export function PeriodeStatusBanner({
  periode,
  className = '',
}: PeriodeStatusBannerProps) {
  const { hasPermission } = usePermissions()
  const canManagePeriode =
    hasPermission('periode.view') || hasPermission('periode.edit')
  const {
    activePeriode,
    isTolerance,
    isExpired,
    effectiveDeadline,
    sisaHariEfektif,
  } = usePeriodeStatus(periode)

  if (!activePeriode || (!isTolerance && !isExpired)) {
    return null
  }

  if (isTolerance) {
    return (
      <div
        role='status'
        className={`flex flex-col gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-amber-950 shadow-xs sm:flex-row sm:items-center sm:justify-between dark:text-amber-100 ${className}`}
      >
        <div className='flex items-start gap-3'>
          <div className='mt-0.5 rounded-lg bg-amber-500/20 p-2 text-amber-700 dark:text-amber-300 shrink-0'>
            <AlertTriangle className='h-4 w-4' />
          </div>
          <div className='space-y-1 text-xs'>
            <div className='flex flex-wrap items-center gap-2'>
              <span className='inline-flex items-center rounded-md bg-amber-600 px-2 py-0.5 text-[10px] font-bold tracking-wider text-white uppercase'>
                PERIODE TOLERANSI
              </span>
              <span className='font-bold text-sm text-amber-900 dark:text-amber-200'>
                Masa Perpanjangan Pengisian Periode {activePeriode.tahun_penilaian}
              </span>
            </div>
            <p className='leading-relaxed text-amber-900/90 dark:text-amber-200/90'>
              Batas resmi ({formatPeriodeDateId(activePeriode.tanggal_akhir)}) telah terlewati. Anda berada pada <strong>masa toleransi</strong> hingga{' '}
              <strong>{formatPeriodeDateId(effectiveDeadline)}</strong>
              {sisaHariEfektif !== null && sisaHariEfektif !== undefined
                ? ` (${sisaHariEfektif === 0 ? 'berakhir hari ini' : `tersisa ${sisaHariEfektif} hari`})`
                : ''}
              . Segera selesaikan pengisian atau peninjauan sebelum sistem terkunci otomatis.
            </p>
            {activePeriode.catatan_perpanjangan && (
              <p className='text-[11px] italic text-amber-800 dark:text-amber-300'>
                Catatan perpanjangan: &ldquo;{activePeriode.catatan_perpanjangan}&rdquo;
              </p>
            )}
          </div>
        </div>
        {canManagePeriode && (
          <Button
            asChild
            size='sm'
            variant='outline'
            className='shrink-0 gap-1.5 border-amber-600/40 bg-background/70 text-xs hover:bg-amber-500/15'
          >
            <Link to='/perencanaan/periode'>
              <CalendarClock className='h-3.5 w-3.5' />
              <span>Kelola Perpanjangan</span>
            </Link>
          </Button>
        )}
      </div>
    )
  }

  return (
    <div
      role='alert'
      className={`flex flex-col gap-3 rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-destructive shadow-xs sm:flex-row sm:items-center sm:justify-between ${className}`}
    >
      <div className='flex items-start gap-3'>
        <div className='mt-0.5 rounded-lg bg-destructive/20 p-2 text-destructive shrink-0'>
          <Lock className='h-4 w-4' />
        </div>
        <div className='space-y-1 text-xs'>
          <div className='flex flex-wrap items-center gap-2'>
            <span className='inline-flex items-center rounded-md bg-destructive px-2 py-0.5 text-[10px] font-bold tracking-wider text-white uppercase'>
              PERIODE KADALUARSA
            </span>
            <span className='font-bold text-sm'>
              Formulir Terkunci (Mode Baca Saja / Read-Only)
            </span>
          </div>
          <p className='leading-relaxed text-destructive/90'>
            Periode Penilaian {activePeriode.nama_periode} (Tahun {activePeriode.tahun_penilaian}) telah melewati batas akhir efektif ({formatPeriodeDateId(effectiveDeadline)}). Seluruh pengisian, perubahan, pengiriman, dan review dinonaktifkan sampai Administrator atau Bapperida menetapkan perpanjangan. Cetak &amp; ekspor laporan tetap tersedia.
          </p>
        </div>
      </div>
      {canManagePeriode && (
        <Button
          asChild
          size='sm'
          variant='destructive'
          className='shrink-0 gap-1.5 text-xs'
        >
          <Link to='/perencanaan/periode'>
            <span>Atur Perpanjangan</span>
            <ExternalLink className='h-3.5 w-3.5' />
          </Link>
        </Button>
      )}
    </div>
  )
}
