import { Card, CardContent } from '@/components/ui/card'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { SearchableSelect } from '@/components/searchable-select'
import { TahunPenilaianSelect } from '@/components/tahun-penilaian-select'
import type { PeriodeOptionItem } from '@/types/perencanaan'

const TRIWULAN_OPTIONS = [
  { value: '1', label: 'Triwulan I' },
  { value: '2', label: 'Triwulan II' },
  { value: '3', label: 'Triwulan III' },
  { value: '4', label: 'Triwulan IV' },
]

interface LaporanIkuFilterBarProps {
  effectiveOpdId: string
  onSelectOpdId: (id: string) => void
  opdOptions: Array<{ value: string; label: string }>
  actualOpdCount?: number
  isLoadingOpds: boolean
  isOpdLocked: boolean
  isScopedAuditor: boolean
  triwulan: number
  onSelectTriwulan: (val: number) => void
  penanggungJawab: string
  penanggungJawabNip?: string | null
  activeTahun?: number
  selectedTahun?: number
  onSelectTahun?: (tahun: number) => void
  periodeOptions?: PeriodeOptionItem[]
  isLoadingPeriodes?: boolean
}

export function LaporanIkuFilterBar({
  effectiveOpdId,
  onSelectOpdId,
  opdOptions,
  actualOpdCount,
  isLoadingOpds,
  isOpdLocked,
  isScopedAuditor,
  triwulan,
  onSelectTriwulan,
  penanggungJawab,
  penanggungJawabNip,
  activeTahun,
  selectedTahun,
  onSelectTahun,
  periodeOptions = [],
  isLoadingPeriodes = false,
}: LaporanIkuFilterBarProps) {
  const displayOpdCount =
    actualOpdCount ?? opdOptions.filter((opt) => opt.value !== 'all').length
  const pjText =
    penanggungJawab && penanggungJawabNip
      ? `${penanggungJawab} (NIP. ${penanggungJawabNip})`
      : penanggungJawab || '-'

  return (
    <Card className='print:hidden border-border/80 shadow-xs'>
      <CardContent className='p-4'>
        <div
          className={`grid grid-cols-1 sm:grid-cols-2 ${
            isOpdLocked ? 'lg:grid-cols-3' : 'lg:grid-cols-4'
          } gap-4 items-end`}
        >
          {!isOpdLocked && (
            <div className='space-y-1.5 min-w-0'>
              <label className='text-xs font-semibold text-foreground flex items-center justify-between gap-2'>
                <span>Perangkat Daerah (OPD)</span>
                {isScopedAuditor && (
                  <span className='text-[10px] text-blue-600 dark:text-blue-400 font-medium'>
                    OPD Binaan Anda ({displayOpdCount})
                  </span>
                )}
              </label>
              {isScopedAuditor && !isLoadingOpds && displayOpdCount === 0 ? (
                <div className='h-9 px-3 flex items-center rounded-md border border-amber-500/30 bg-amber-500/10 text-xs font-medium text-amber-700 dark:text-amber-400 truncate'>
                  Belum ada penugasan OPD binaan
                </div>
              ) : (
                <SearchableSelect
                  options={opdOptions}
                  value={effectiveOpdId}
                  onValueChange={onSelectOpdId}
                  placeholder={isLoadingOpds ? 'Memuat OPD...' : 'Pilih Perangkat Daerah...'}
                  allowClear={false}
                  disabled={isLoadingOpds}
                />
              )}
            </div>
          )}

          <TahunPenilaianSelect
            periodes={periodeOptions}
            value={selectedTahun ?? activeTahun}
            activeTahun={activeTahun}
            onValueChange={(tahun) => onSelectTahun?.(tahun)}
            isLoading={isLoadingPeriodes}
          />

          <div className='space-y-1.5 min-w-0'>
            <label className='text-xs font-semibold text-foreground block'>
              Triwulan
            </label>
            <Select
              value={String(triwulan)}
              onValueChange={(val) => onSelectTriwulan(Number(val))}
            >
              <SelectTrigger className='h-9 text-xs font-medium w-full'>
                <SelectValue placeholder='Pilih Triwulan...' />
              </SelectTrigger>
              <SelectContent>
                {TRIWULAN_OPTIONS.map((opt) => (
                  <SelectItem key={opt.value} value={opt.value} className='text-xs'>
                    {opt.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>

          <div className='space-y-1.5 min-w-0'>
            <label className='text-xs font-semibold text-foreground block'>
              Penanggung Jawab
            </label>
            <div
              className='h-9 px-3 flex items-center rounded-md border bg-muted/40 text-xs font-medium text-foreground truncate'
              title={pjText}
            >
              {pjText}
            </div>
          </div>
        </div>
      </CardContent>
    </Card>
  )
}
