import { Building2, CheckCircle2, ClipboardCheck, ShieldAlert } from 'lucide-react'
import { Card, CardContent } from '@/components/ui/card'
import type { LaporanRisikoPemdaData } from '@/types/laporan-risiko-pemda'

interface LaporanRisikoPemdaKpiCardsProps {
  summary: LaporanRisikoPemdaData['summary']
}

export function LaporanRisikoPemdaKpiCards({
  summary,
}: LaporanRisikoPemdaKpiCardsProps) {
  const cards = [
    {
      label: 'Total Risiko Strategis',
      value: summary.total_risiko,
      icon: ShieldAlert,
      tone: 'text-primary bg-primary/10',
    },
    {
      label: 'SKPD Pengampu Tercakup',
      value: summary.total_opd,
      icon: Building2,
      tone: 'text-blue-700 bg-blue-500/10 dark:text-blue-400',
    },
    {
      label: 'OPD Approved Inspektorat',
      value: summary.opd_approved,
      icon: CheckCircle2,
      tone: 'text-emerald-700 bg-emerald-500/10 dark:text-emerald-400',
    },
    {
      label: 'Sudah Dianalisis (Form 4)',
      value: summary.sudah_dianalisis,
      icon: ClipboardCheck,
      tone: 'text-amber-700 bg-amber-500/10 dark:text-amber-400',
    },
  ]

  return (
    <div className='grid grid-cols-2 lg:grid-cols-4 gap-3 print:hidden'>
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
