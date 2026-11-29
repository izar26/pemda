import { AlertTriangle, CheckCircle2, ClipboardList, ShieldCheck } from 'lucide-react'
import { Card, CardContent } from '@/components/ui/card'
import type { LaporanIkuSummary } from '@/types/laporan-iku'

interface LaporanIkuKpiCardsProps {
  summary: LaporanIkuSummary
}

export function LaporanIkuKpiCards({ summary }: LaporanIkuKpiCardsProps) {
  const cards = [
    {
      label: 'Jumlah IKU dipantau',
      value: summary.total_iku,
      icon: ClipboardList,
      tone: 'text-primary bg-primary/10',
    },
    {
      label: 'IKU tercapai (≥100%)',
      value: summary.iku_tercapai,
      icon: CheckCircle2,
      tone: 'text-emerald-700 bg-emerald-500/10 dark:text-emerald-400',
    },
    {
      label: 'Risiko terjadi',
      value: summary.risiko_terjadi,
      icon: AlertTriangle,
      tone: 'text-rose-700 bg-rose-500/10 dark:text-rose-400',
    },
    {
      label: 'Risiko tidak terjadi',
      value: summary.risiko_tidak_terjadi,
      icon: ShieldCheck,
      tone: 'text-blue-700 bg-blue-500/10 dark:text-blue-400',
    },
  ]

  return (
    <div className='grid grid-cols-2 lg:grid-cols-4 gap-3'>
      {cards.map((card) => {
        const Icon = card.icon
        return (
          <Card key={card.label} className='border-border/80 shadow-2xs'>
            <CardContent className='p-4 flex items-center justify-between gap-3'>
              <div className='space-y-1 min-w-0'>
                <p className='text-[11px] font-medium text-muted-foreground truncate'>
                  {card.label}
                </p>
                <p className='text-2xl font-bold tracking-tight text-foreground'>
                  {card.value}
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
