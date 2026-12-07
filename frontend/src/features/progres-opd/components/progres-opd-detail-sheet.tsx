import { Link } from '@tanstack/react-router'
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  ExternalLink,
  XCircle,
} from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet'
import { usePermissions } from '@/hooks/use-permissions'
import type { ProgresOpdFormStatus, ProgresOpdItem } from '@/types/progres-opd'

interface ProgresOpdDetailSheetProps {
  item: ProgresOpdItem | null
  onClose: () => void
}

function renderStatusIcon(status: ProgresOpdFormStatus['pill_status']) {
  switch (status) {
    case 'disetujui':
    case 'lengkap':
      return <CheckCircle2 className='h-4 w-4 text-emerald-600 shrink-0' />
    case 'review':
      return <Clock className='h-4 w-4 text-blue-600 shrink-0' />
    case 'revisi':
      return <AlertCircle className='h-4 w-4 text-rose-600 shrink-0' />
    default:
      return <XCircle className='h-4 w-4 text-muted-foreground/60 shrink-0' />
  }
}

export function ProgresOpdDetailSheet({
  item,
  onClose,
}: ProgresOpdDetailSheetProps) {
  const { hasPermission, isSuperadmin, canAccessReviewRisiko } =
    usePermissions()

  const canOpenLaporan = isSuperadmin || hasPermission('laporan.view')
  const canOpenReview =
    Boolean(item?.submission_id) && (isSuperadmin || canAccessReviewRisiko)

  return (
    <Sheet open={Boolean(item)} onOpenChange={(open) => !open && onClose()}>
      <SheetContent className='w-full sm:max-w-lg overflow-y-auto'>
        {item && (
          <div className='space-y-5'>
            <SheetHeader className='space-y-1.5 text-start'>
              <div className='flex items-center gap-2'>
                <Badge variant='outline' className='font-mono text-[10px]'>
                  {item.kode_opd}
                </Badge>
                <Badge variant='secondary' className='text-[10px]'>
                  {item.kategori_opd}
                </Badge>
              </div>
              <SheetTitle className='text-base leading-snug'>
                {item.nama_opd}
              </SheetTitle>
              <SheetDescription className='text-xs'>
                Evaluator:{' '}
                {item.evaluator_names.length > 0
                  ? item.evaluator_names.join(', ')
                  : 'Belum ditugaskan'}
              </SheetDescription>
            </SheetHeader>

            {/* Ringkasan 15 langkah */}
            <div className='rounded-lg border border-border/80 bg-muted/20 p-3.5 space-y-2'>
              <div className='flex items-center justify-between text-xs'>
                <span className='font-semibold text-foreground'>
                  {item.audit_status_label}
                </span>
                <span className='text-sm font-bold text-foreground'>
                  {item.progress_percent}% ({item.completed_steps}/
                  {item.total_steps})
                </span>
              </div>
              <div className='h-2.5 w-full rounded-full bg-muted overflow-hidden'>
                <div
                  className='h-full rounded-full bg-primary transition-all'
                  style={{ width: `${item.progress_percent}%` }}
                />
              </div>
              <div className='flex justify-between text-[11px] text-muted-foreground'>
                <span>
                  Kelengkapan Form: {item.completed_forms_count}/
                  {item.total_forms}
                </span>
                <span>
                  Tahap Approval: {item.approval_stage}/4 (
                  {item.approval_stage_label})
                </span>
              </div>
            </div>

            {/* Rincian 11 Formulir */}
            <div className='space-y-2'>
              <h4 className='text-xs font-semibold uppercase tracking-wider text-muted-foreground'>
                Rincian 11 Formulir Pengelolaan Risiko
              </h4>
              <div className='divide-y divide-border/60 rounded-lg border border-border/80 overflow-hidden'>
                {item.forms.map((form) => (
                  <div key={form.code} className='p-3 bg-card space-y-1'>
                    <div className='flex items-center justify-between gap-2'>
                      <div className='flex items-center gap-2 min-w-0'>
                        {renderStatusIcon(form.pill_status)}
                        <div className='min-w-0'>
                          <p className='text-xs font-semibold text-foreground truncate'>
                            {form.name}
                          </p>
                        </div>
                      </div>
                      <Badge
                        variant='outline'
                        className='text-[10px] shrink-0'
                      >
                        {form.status_label}
                      </Badge>
                    </div>

                    {form.revision_note && (
                      <p className='text-[11px] text-rose-600 dark:text-rose-400 ps-6'>
                        Catatan Revisi: {form.revision_note}
                      </p>
                    )}

                    {!form.is_complete && form.incomplete_message && (
                      <p className='text-[11px] text-muted-foreground ps-6'>
                        {form.incomplete_message}
                      </p>
                    )}
                  </div>
                ))}
              </div>
            </div>

            {/* Pintasan Halaman Terkait */}
            {(canOpenLaporan || canOpenReview) && (
              <div className='flex flex-wrap gap-2 pt-1'>
                {canOpenLaporan && (
                  <Button
                    asChild
                    variant='outline'
                    size='sm'
                    className='text-xs gap-1.5'
                  >
                    <Link to='/laporan'>
                      <ExternalLink className='h-3.5 w-3.5' />
                      Buka Laporan Risiko OPD
                    </Link>
                  </Button>
                )}
                {canOpenReview && (
                  <Button
                    asChild
                    variant='default'
                    size='sm'
                    className='text-xs gap-1.5'
                  >
                    <Link to='/pengawasan/review-risiko'>
                      <ExternalLink className='h-3.5 w-3.5' />
                      Buka Review Risiko
                    </Link>
                  </Button>
                )}
              </div>
            )}
          </div>
        )}
      </SheetContent>
    </Sheet>
  )
}
