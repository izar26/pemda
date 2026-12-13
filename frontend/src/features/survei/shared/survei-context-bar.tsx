import type { ReactNode } from 'react'
import { Building2, CalendarRange, Lock } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { useSurveiContext } from './use-survei-context'

interface SurveiContextBarProps {
  extraField?: ReactNode
}

export function SurveiContextBar({ extraField }: SurveiContextBarProps) {
  const {
    isSuperadmin,
    isOpdLocked,
    opds,
    effectiveOpdId,
    effectiveOpdName,
    setSelectedOpdId,
    activePeriode,
    isLoadingOpds,
  } = useSurveiContext()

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
          <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
            Perangkat Daerah (OPD)
          </p>
          {isOpdLocked ? (
            <div className='flex min-h-9 items-center gap-2 rounded-md border bg-muted/30 px-3 text-sm'>
              <Building2 className='h-4 w-4 text-muted-foreground' />
              <span className='truncate font-medium'>{effectiveOpdName}</span>
              <Lock className='ml-auto h-3.5 w-3.5 text-muted-foreground' />
            </div>
          ) : (
            <Select
              value={effectiveOpdId ?? undefined}
              onValueChange={(value) => setSelectedOpdId(value)}
              disabled={isLoadingOpds || opds.length === 0}
            >
              <SelectTrigger className='w-full'>
                <SelectValue placeholder='Pilih perangkat daerah' />
              </SelectTrigger>
              <SelectContent>
                {opds.map((opd) => (
                  <SelectItem key={String(opd.id)} value={String(opd.id)}>
                    {opd.kode} - {opd.nama}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        </div>
        {extraField ?? null}
      </div>
    </div>
  )
}
