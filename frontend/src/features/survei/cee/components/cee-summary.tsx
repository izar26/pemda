import { SurveiStatusBadge } from '@/features/survei/shared/survei-status-badge'
import type { SurveiSummaryItem } from '@/types/survei'

interface CeeSummaryProps {
  summary: SurveiSummaryItem[]
}

export function CeeSummary({ summary }: CeeSummaryProps) {
  return (
    <div className='grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4'>
      {summary.map((item) => (
        <div
          key={item.kode}
          className='flex items-center justify-between gap-3 rounded-lg border bg-card px-3 py-2.5 shadow-xs'
        >
          <div className='min-w-0'>
            <p className='text-[10px] font-bold uppercase tracking-wide text-muted-foreground'>
              Sub Unsur {item.kode}
            </p>
            <p className='truncate text-xs font-medium' title={item.label}>
              {item.label}
            </p>
          </div>
          <SurveiStatusBadge value={item.hasil} />
        </div>
      ))}
    </div>
  )
}
