import { Columns3, LayoutList, Search, X } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'

export type LaporanIkuViewMode = 'compact' | 'full'
export type LaporanIkuStatusFilter =
  | 'all'
  | 'unfilled'
  | 'unachieved'
  | 'risk_occurred'

export interface LaporanIkuFilterCounts {
  all: number
  unfilled: number
  unachieved: number
  risk_occurred: number
  filled: number
}

interface LaporanIkuToolbarProps {
  searchQuery: string
  onSearchChange: (val: string) => void
  statusFilter: LaporanIkuStatusFilter
  onStatusFilterChange: (filter: LaporanIkuStatusFilter) => void
  viewMode: LaporanIkuViewMode
  onViewModeChange: (mode: LaporanIkuViewMode) => void
  counts: LaporanIkuFilterCounts
}

const FILTER_OPTIONS: Array<{
  id: LaporanIkuStatusFilter
  label: string
}> = [
  { id: 'all', label: 'Semua' },
  { id: 'unfilled', label: 'Belum Diisi' },
  { id: 'unachieved', label: 'Belum Tercapai' },
  { id: 'risk_occurred', label: 'Risiko Terjadi' },
]

export function LaporanIkuToolbar({
  searchQuery,
  onSearchChange,
  statusFilter,
  onStatusFilterChange,
  viewMode,
  onViewModeChange,
  counts,
}: LaporanIkuToolbarProps) {
  const completionPct =
    counts.all > 0 ? Math.round((counts.filled / counts.all) * 100) : 0

  return (
    <div className='print:hidden rounded-lg border border-border/80 bg-card p-3.5 shadow-2xs space-y-3'>
      <div className='flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3'>
        <div className='relative flex-1 max-w-md'>
          <Search className='h-3.5 w-3.5 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none' />
          <Input
            value={searchQuery}
            onChange={(e) => onSearchChange(e.target.value)}
            placeholder='Cari nama IKU, kode, sasaran, atau risiko...'
            className='h-8.5 pl-8 pr-8 text-xs'
            aria-label='Cari IKU'
          />
          {searchQuery && (
            <button
              type='button'
              onClick={() => onSearchChange('')}
              className='absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground'
              aria-label='Hapus pencarian'
            >
              <X className='h-3.5 w-3.5' />
            </button>
          )}
        </div>

        <div className='flex items-center justify-between lg:justify-end gap-3 flex-wrap'>
          <div className='flex items-center gap-2 text-xs'>
            <span className='text-muted-foreground'>Kelengkapan Realisasi:</span>
            <Badge
              variant={
                counts.all > 0 && counts.filled === counts.all
                  ? 'default'
                  : 'secondary'
              }
              className='font-mono text-[11px]'
            >
              {counts.filled}/{counts.all} ({completionPct}%)
            </Badge>
          </div>

          <div
            role='group'
            aria-label='Mode Tampilan Tabel'
            className='inline-flex items-center rounded-md border bg-muted/40 p-0.5'
          >
            <Button
              type='button'
              variant={viewMode === 'compact' ? 'secondary' : 'ghost'}
              size='sm'
              onClick={() => onViewModeChange('compact')}
              className={cn(
                'h-7 px-2.5 text-xs gap-1.5',
                viewMode === 'compact' && 'bg-background shadow-2xs font-semibold'
              )}
            >
              <LayoutList className='h-3.5 w-3.5' />
              Mode Ringkas
            </Button>
            <Button
              type='button'
              variant={viewMode === 'full' ? 'secondary' : 'ghost'}
              size='sm'
              onClick={() => onViewModeChange('full')}
              className={cn(
                'h-7 px-2.5 text-xs gap-1.5',
                viewMode === 'full' && 'bg-background shadow-2xs font-semibold'
              )}
            >
              <Columns3 className='h-3.5 w-3.5' />
              Tabel 16 Kolom
            </Button>
          </div>
        </div>
      </div>

      <div className='flex items-center gap-1.5 flex-wrap'>
        {FILTER_OPTIONS.map((opt) => {
          const isActive = statusFilter === opt.id
          const countVal = counts[opt.id]
          return (
            <button
              key={opt.id}
              type='button'
              onClick={() => onStatusFilterChange(opt.id)}
              className={cn(
                'inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs transition-colors',
                isActive
                  ? 'border-primary bg-primary/10 text-primary font-semibold'
                  : 'border-border/70 bg-background text-muted-foreground hover:bg-muted/50 hover:text-foreground'
              )}
            >
              <span>{opt.label}</span>
              <span
                className={cn(
                  'rounded px-1.5 py-0.2 text-[10px] font-mono',
                  isActive ? 'bg-primary/15 text-primary' : 'bg-muted text-muted-foreground'
                )}
              >
                {countVal}
              </span>
            </button>
          )
        })}
      </div>
    </div>
  )
}
