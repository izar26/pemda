import { CheckCircle2, Clock, Gauge, Hourglass } from 'lucide-react'
import { Card, CardContent } from '@/components/ui/card'
import type { ProgresOpdData } from '@/types/progres-opd'

interface ProgresOpdKpiCardsProps {
  summary: ProgresOpdData['summary']
}

export function ProgresOpdKpiCards({ summary }: ProgresOpdKpiCardsProps) {
  const cards = [
    {
      label: 'Rata-rata Progres Pemda',
      value: `${summary.average_progress}%`,
      subLabel: `Dari ${summary.total_opd} OPD dalam cakupan`,
      icon: Gauge,
      tone: 'text-primary bg-primary/10',
    },
    {
      label: 'OPD Approved (100%)',
      value: summary.approved_count,
      subLabel: 'Selesai seluruh form & disetujui',
      icon: CheckCircle2,
      tone: 'text-emerald-700 bg-emerald-500/10 dark:text-emerald-400',
    },
    {
      label: 'Dalam Proses / Review',
      value: summary.in_progress_or_review_count + summary.revision_count,
      subLabel:
        summary.revision_count > 0
          ? `Termasuk ${summary.revision_count} OPD perlu revisi`
          : 'Pengisian berjalan / review',
      icon: Clock,
      tone: 'text-amber-700 bg-amber-500/10 dark:text-amber-400',
    },
    {
      label: 'Belum Mulai (0%)',
      value: summary.not_started_count,
      subLabel: 'Belum mengisi formulir apa pun',
      icon: Hourglass,
      tone: 'text-slate-700 bg-slate-500/10 dark:text-slate-300',
    },
  ]

  return (
    <div className='grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3'>
      {cards.map((card) => {
        const Icon = card.icon
        return (
          <Card key={card.label} className='border-border/80 shadow-2xs'>
            <CardContent className='p-4 flex items-center justify-between gap-3'>
              <div className='space-y-0.5 min-w-0'>
                <p className='text-[11px] font-medium text-muted-foreground truncate'>
                  {card.label}
                </p>
                <p className='text-2xl font-bold tracking-tight text-foreground'>
                  {card.value}
                </p>
                <p className='text-[10px] text-muted-foreground truncate'>
                  {card.subLabel}
                </p>
              </div>
              <div
                className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${card.tone}`}
              >
                <Icon className='h-4 w-4' />
              </div>
            </CardContent>
          </Card>
        )
      })}
    </div>
  )
}
