import { isAxiosError } from 'axios'
import { AlertTriangle } from 'lucide-react'
import { ConfirmDialog } from '@/components/confirm-dialog'

export interface RiskItemDeleteSummary {
  kode_risiko: string
  pernyataan_risiko?: string | null
  has_rca?: boolean
  has_analisis?: boolean
  has_rtp?: boolean
  has_komunikasi?: boolean
  has_pemantauan?: boolean
}

interface RiskItemDeleteDialogProps {
  item: RiskItemDeleteSummary | null
  title: string
  confirmText?: string
  isLoading: boolean
  onClose: () => void
  onConfirm: () => void
}

export function extractRiskApiErrorMessage(err: unknown, fallback: string): string {
  if (isAxiosError<{ message?: string }>(err) && err.response?.data?.message) {
    return err.response.data.message
  }
  if (err instanceof Error && err.message) {
    return err.message
  }
  return fallback
}

function getDownstreamFormLabels(item: RiskItemDeleteSummary): string[] {
  const forms: string[] = []
  if (item.has_rca) {
    forms.push('Form 4 (Analisis Sebab / RCA)')
  }
  if (item.has_analisis) {
    forms.push('Form 5 (Analisis Risiko)')
  }
  if (item.has_rtp) {
    forms.push('Form 6 (Rencana Tindak Pengendalian / RTP)')
  }
  if (item.has_komunikasi) {
    forms.push('Form 7 (Komunikasi Pengendalian)')
  }
  if (item.has_pemantauan) {
    forms.push('Form 8 (Pemantauan Pengendalian)')
  }
  return forms
}

export function RiskItemDeleteDialog({
  item,
  title,
  confirmText = 'Ya, Hapus Risiko',
  isLoading,
  onClose,
  onConfirm,
}: RiskItemDeleteDialogProps) {
  const downstreamForms = item ? getDownstreamFormLabels(item) : []
  const hasAdvancedForms = Boolean(
    item && (item.has_analisis || item.has_rtp || item.has_komunikasi || item.has_pemantauan)
  )

  return (
    <ConfirmDialog
      open={Boolean(item)}
      onOpenChange={(open) => {
        if (!open) onClose()
      }}
      title={title}
      desc={
        item ? (
          <div className='space-y-3 text-xs leading-relaxed'>
            <p>
              Apakah Anda yakin ingin menghapus risiko{' '}
              <strong className='font-mono text-foreground'>{item.kode_risiko}</strong>
              {item.pernyataan_risiko ? (
                <>
                  {' '}
                  (<em>{item.pernyataan_risiko}</em>)
                </>
              ) : null}
              ? Tindakan ini tidak dapat dibatalkan.
            </p>
            {downstreamForms.length > 0 && (
              <div
                className={
                  hasAdvancedForms
                    ? 'rounded-md border border-destructive/40 bg-destructive/10 p-2.5 text-destructive'
                    : 'rounded-md border border-amber-500/30 bg-amber-500/10 p-2.5 text-amber-800 dark:text-amber-300'
                }
              >
                <div className='flex items-start gap-2'>
                  <AlertTriangle className='h-4 w-4 shrink-0 mt-0.5' />
                  <div className='space-y-1'>
                    <p className='font-semibold'>
                      Peringatan: Data lanjutan berikut sudah terisi dan akan ikut terhapus permanen:
                    </p>
                    <ul className='list-disc pl-4 space-y-0.5'>
                      {downstreamForms.map((label) => (
                        <li key={label}>{label}</li>
                      ))}
                    </ul>
                  </div>
                </div>
              </div>
            )}
          </div>
        ) : (
          ''
        )
      }
      confirmText={confirmText}
      cancelBtnText='Batal'
      destructive
      isLoading={isLoading}
      handleConfirm={onConfirm}
    />
  )
}
