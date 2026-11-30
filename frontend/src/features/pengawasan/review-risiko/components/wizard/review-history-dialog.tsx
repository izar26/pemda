import { format, parseISO } from 'date-fns'
import { id as idLocale } from 'date-fns/locale'
import { History } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import type { SubmissionHistory } from '@/services/pengajuan-risiko-service'

interface ReviewHistoryDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  histories?: SubmissionHistory[]
}

export function ReviewHistoryDialog({
  open,
  onOpenChange,
  histories,
}: ReviewHistoryDialogProps) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='flex max-h-[90dvh] flex-col gap-0 overflow-hidden p-0 shadow-2xl sm:max-w-lg'>
        <DialogHeader className='shrink-0 border-b px-4 py-4 sm:px-6'>
          <DialogTitle className='flex items-center gap-2 text-sm font-bold sm:text-base'>
            <History className='h-4.5 w-4.5 text-primary' />
            <span>Jejak Audit & Riwayat Verifikasi Berjenjang</span>
          </DialogTitle>
          <DialogDescription className='text-xs'>
            Histori kronologis pengajuan, catatan revisi per-form, dan keputusan
            persetujuan berkas ini.
          </DialogDescription>
        </DialogHeader>

        <div className='min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-4 text-xs sm:px-6'>
          {histories && histories.length > 0 ? (
            <div className='relative space-y-4 pl-6 before:absolute before:top-2 before:bottom-2 before:left-2 before:w-[2px] before:bg-border'>
              {histories.map((hist) => {
                let dateFormatted: string
                try {
                  dateFormatted = format(
                    parseISO(hist.created_at),
                    'dd MMM yyyy, HH:mm',
                    { locale: idLocale }
                  )
                } catch {
                  dateFormatted = hist.created_at
                }

                return (
                  <div key={hist.id} className='relative space-y-1 text-xs'>
                    <span className='absolute top-0.5 -left-6 flex h-4 w-4 items-center justify-center rounded-full border border-background bg-primary/20 text-primary'>
                      <span className='h-1.5 w-1.5 rounded-full bg-primary' />
                    </span>
                    <div className='flex flex-wrap items-center gap-2'>
                      <span className='font-bold text-foreground'>
                        {hist.user?.name || 'Sistem'}
                      </span>
                      {hist.form_code && (
                        <Badge
                          variant='secondary'
                          className='font-mono text-[10px]'
                        >
                          Form {hist.form_code.toUpperCase()}
                        </Badge>
                      )}
                      <Badge
                        variant='outline'
                        className='font-mono text-[10px]'
                      >
                        {hist.action}
                      </Badge>
                      <span className='text-[10px] text-muted-foreground'>
                        {dateFormatted}
                      </span>
                    </div>
                    {hist.catatan && (
                      <p className='rounded border border-border/40 bg-muted/40 p-2 text-[11px] text-muted-foreground italic'>
                        &ldquo;{hist.catatan}&rdquo;
                      </p>
                    )}
                  </div>
                )
              })}
            </div>
          ) : (
            <div className='rounded-lg border border-dashed p-8 text-center text-xs text-muted-foreground'>
              Belum ada jejak audit atau riwayat revisi pada pengajuan ini.
            </div>
          )}
        </div>

        <DialogFooter className='flex shrink-0 items-center justify-end gap-2 border-t bg-muted/10 px-4 py-3 sm:px-6'>
          <Button
            type='button'
            variant='outline'
            size='sm'
            className='text-xs'
            onClick={() => onOpenChange(false)}
          >
            Tutup
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
