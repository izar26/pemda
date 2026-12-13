import type { ReactNode } from 'react'
import { Building2, CalendarRange, Lock } from 'lucide-react'
import { SearchableSelect } from '@/components/searchable-select'
import { Badge } from '@/components/ui/badge'
import { useSurveiContext } from './use-survei-context'

interface SurveiContextBarProps {
  extraField?: ReactNode
}

export function SurveiContextBar({ extraField }: SurveiContextBarProps) {
  const {
    isScopedPengawas,
    isAssignmentScoped,
    isOpdLocked,
    opds,
    effectiveOpdId,
    effectiveOpdName,
    setSelectedOpdId,
    activePeriode,
    isLoadingOpds,
  } = useSurveiContext()

  const scopedLabel = isScopedPengawas
    ? `OPD Penugasan (${opds.length})`
    : `OPD Binaan Anda (${opds.length})`
  const emptyScopedMessage = isScopedPengawas
    ? 'Belum ada penugasan OPD tim'
    : 'Belum ada penugasan OPD binaan'
  const scopedPlaceholder = isScopedPengawas
    ? 'Pilih OPD penugasan...'
    : 'Pilih OPD binaan...'

  return (
    <div className='flex flex-col gap-3 rounded-xl border bg-card p-4 shadow-xs sm:flex-row sm:items-end sm:justify-between'>
      <div
        className={`grid flex-1 gap-3 ${extraField ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}
      >
        <div className='space-y-1.5'>
          <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
            Periode Penilaian
          </p>
          <div className='flex min-h-9 items-center gap-2 rounded-md border bg-muted/30 px-3 text-sm'>
            <CalendarRange className='h-4 w-4 text-muted-foreground' />
            <span className='truncate font-medium'>
              {activePeriode
                ? `${activePeriode.nama_periode} (${activePeriode.tahun_penilaian})`
                : 'Belum ada periode aktif'}
            </span>
            {activePeriode?.status ? (
              <Badge variant='outline' className='ml-auto text-[10px]'>
                {activePeriode.status}
              </Badge>
            ) : null}
          </div>
        </div>

        <div className='space-y-1.5'>
          <div className='flex items-center justify-between gap-2'>
            <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
              Perangkat Daerah (OPD)
            </p>
            {!isOpdLocked && isAssignmentScoped ? (
              <span className='text-[10px] font-medium text-blue-600 dark:text-blue-400'>
                {scopedLabel}
              </span>
            ) : null}
          </div>
          {isOpdLocked ? (
            <div className='flex min-h-9 items-center gap-2 rounded-md border bg-muted/30 px-3 text-sm'>
              <Building2 className='h-4 w-4 text-muted-foreground' />
              <span className='truncate font-medium'>{effectiveOpdName}</span>
              <Lock className='ml-auto h-3.5 w-3.5 text-muted-foreground' />
            </div>
          ) : isAssignmentScoped && !isLoadingOpds && opds.length === 0 ? (
            <div className='flex min-h-9 items-center rounded-md border border-amber-500/30 bg-amber-500/10 px-3 text-xs font-medium text-amber-700 dark:text-amber-400'>
              {emptyScopedMessage}
            </div>
          ) : (
            <SearchableSelect
              options={opds.map((opd) => ({
                value: String(opd.id),
                label: opd.kode ? `${opd.kode} - ${opd.nama}` : opd.nama,
              }))}
              value={effectiveOpdId ?? undefined}
              onValueChange={(value) => setSelectedOpdId(value)}
              allowClear={false}
              placeholder={
                isLoadingOpds
                  ? 'Memuat daftar OPD...'
                  : isAssignmentScoped
                    ? scopedPlaceholder
                    : 'Pilih perangkat daerah...'
              }
              searchPlaceholder='Cari OPD...'
              emptyMessage='OPD tidak ditemukan.'
              disabled={isLoadingOpds || opds.length === 0}
            />
          )}
        </div>
        {extraField ?? null}
      </div>
    </div>
  )
}
