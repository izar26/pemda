import { Badge } from '@/components/ui/badge'
import { cn } from '@/lib/utils'

interface SurveiStatusBadgeProps {
  value: string | null | undefined
  className?: string
}

const STATUS_CLASSES: Record<string, string> = {
  Memadai:
    'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-300',
  'Tidak Memadai':
    'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/30 dark:text-rose-300',
  'Kurang Memadai':
    'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/30 dark:text-rose-300',
  'Belum Lengkap':
    'border-amber-300 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-300',
}

export function SurveiStatusBadge({ value, className }: SurveiStatusBadgeProps) {
  const label = value ?? '-'
  const badgeClass = value
    ? (STATUS_CLASSES[value] ??
      'border-muted-foreground/30 bg-muted/40 text-muted-foreground')
    : 'border-muted-foreground/30 bg-muted/40 text-muted-foreground'

  return (
    <Badge
      variant='outline'
      className={cn('whitespace-nowrap px-2 py-0.5 text-[11px] font-medium', badgeClass, className)}
    >
      {label}
    </Badge>
  )
}
