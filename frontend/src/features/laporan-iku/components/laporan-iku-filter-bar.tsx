import { Card, CardContent } from '@/components/ui/card'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { SearchableSelect } from '@/components/searchable-select'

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
  isLoadingOpds: boolean
  isOpdLocked: boolean
  isScopedAuditor: boolean
  triwulan: number
  onSelectTriwulan: (val: number) => void
  penanggungJawab: string
}

export function LaporanIkuFilterBar({
  effectiveOpdId,
  onSelectOpdId,
  opdOptions,
  isLoadingOpds,
  isOpdLocked,
  isScopedAuditor,
  triwulan,
  onSelectTriwulan,
  penanggungJawab,
}: LaporanIkuFilterBarProps) {
  return (
    <Card className='print:hidden border-border/80 shadow-xs'>
      <CardContent className='p-4'>
        <div
          className={`grid grid-cols-1 sm:grid-cols-2 ${
            isOpdLocked ? 'lg:grid-cols-2' : 'lg:grid-cols-3'
          } gap-4 items-end`}
        >
          {!isOpdLocked && (
            <div className='space-y-1.5 min-w-0'>
              <label className='text-xs font-semibold text-foreground flex items-center justify-between gap-2'>
                <span>Perangkat Daerah (OPD)</span>
                {isScopedAuditor && (
                  <span className='text-[10px] text-blue-600 dark:text-blue-400 font-medium'>
                    OPD Binaan Anda ({opdOptions.length})
                  </span>
                )}
              </label>
              {isScopedAuditor && !isLoadingOpds && opdOptions.length === 0 ? (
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
            <label className='text-xs font-semibold text-foreground flex items-center justify-between gap-2'>
              <span>Penanggung Jawab</span>
              <span className='text-[10px] font-normal text-muted-foreground shrink-0'>
                Otomatis Kepala OPD
              </span>
            </label>
            <div className='h-9 px-3 flex items-center rounded-md border bg-muted/40 text-xs font-medium text-foreground truncate'>
              {penanggungJawab || '-'}
            </div>
          </div>
        </div>
      </CardContent>
    </Card>
  )
}
