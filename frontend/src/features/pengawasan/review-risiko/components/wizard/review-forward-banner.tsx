import { CheckCircle2, Loader2, RefreshCw, Send } from 'lucide-react'
import { Button } from '@/components/ui/button'

interface ReviewForwardBannerProps {
  isReadyToForward: boolean
  isPending: boolean
  requiredStepsCount: number
  approvedCount: number
  inRevisionCount: number
  forwardActionLabel: string
  onOpenForwardConfirm: () => void
}

export function ReviewForwardBanner({
  isReadyToForward,
  isPending,
  requiredStepsCount,
  approvedCount,
  inRevisionCount,
  forwardActionLabel,
  onOpenForwardConfirm,
}: ReviewForwardBannerProps) {
  return (
    <div
      className={
        isReadyToForward
          ? 'flex flex-col justify-between gap-3 rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-3.5 text-emerald-900 sm:flex-row sm:items-center dark:text-emerald-200'
          : 'flex flex-col justify-between gap-3 rounded-xl border border-border bg-muted/40 p-3.5 text-foreground sm:flex-row sm:items-center'
      }
    >
      <div className='flex items-center gap-2.5 text-xs'>
        {isReadyToForward ? (
          <CheckCircle2 className='h-4 w-4 shrink-0 text-emerald-600' />
        ) : (
          <RefreshCw className='h-4 w-4 shrink-0 text-amber-600' />
        )}
        <span>
          {isReadyToForward ? (
            <>
              <strong>Siap Diteruskan (100% Disetujui):</strong> Seluruh{' '}
              {requiredStepsCount} formulir telah disetujui tanpa catatan revisi
              tersisa. Klik tombol di samping untuk meneruskan berkas.
            </>
          ) : (
            <>
              <strong>Progres Penilaian Per-Form:</strong> {approvedCount}/
              {requiredStepsCount} formulir disetujui
              {inRevisionCount > 0 && (
                <span className='font-semibold text-amber-700 dark:text-amber-400'>
                  {' '}
                  • {inRevisionCount} sedang direvisi (kuning)
                </span>
              )}
              . Tombol <strong>{forwardActionLabel}</strong> akan aktif setelah
              seluruh formulir disetujui (100%).
            </>
          )}
        </span>
      </div>
      <Button
        type='button'
        size='sm'
        disabled={!isReadyToForward || isPending}
        onClick={onOpenForwardConfirm}
        className='h-8 shrink-0 gap-1.5 bg-emerald-600 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50'
      >
        {isPending ? (
          <Loader2 className='h-3.5 w-3.5 animate-spin' />
        ) : (
          <Send className='h-3.5 w-3.5' />
        )}
        <span>{forwardActionLabel}</span>
      </Button>
    </div>
  )
}
