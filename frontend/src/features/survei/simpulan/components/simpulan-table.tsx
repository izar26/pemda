import { Link } from '@tanstack/react-router'
import { AlertTriangle, ExternalLink, Loader2 } from 'lucide-react'
import { Textarea } from '@/components/ui/textarea'
import { SurveiStatusBadge } from '@/features/survei/shared/survei-status-badge'
import type { SurveiSimpulanItem } from '@/types/survei'

export interface SimpulanDraft {
  uraian_survei_persepsi: string
  penjelasan: string
}

interface SimpulanTableProps {
  items: SurveiSimpulanItem[]
  drafts: Record<string, SimpulanDraft>
  canEdit: boolean
  onChange: (subUnsur: string, field: keyof SimpulanDraft, value: string) => void
}

export function SimpulanTable({
  items,
  drafts,
  canEdit,
  onChange,
}: SimpulanTableProps) {
  return (
    <div className='space-y-3'>
      {items.map((item) => {
        const draft = drafts[item.sub_unsur] ?? {
          uraian_survei_persepsi: '',
          penjelasan: '',
        }

        return (
          <div
            key={item.sub_unsur}
            className='space-y-4 rounded-xl border bg-card p-4 shadow-xs'
          >
            <div className='flex flex-wrap items-center justify-between gap-2'>
              <div>
                <p className='text-[10px] font-bold uppercase tracking-wide text-muted-foreground'>
                  Sub Unsur {item.sub_unsur}
                </p>
                <p className='text-sm font-semibold'>{item.label}</p>
              </div>
              <div className='flex items-center gap-2 text-[11px]'>
                <span className='text-muted-foreground'>Simpulan:</span>
                <SurveiStatusBadge value={item.simpulan} />
              </div>
            </div>

            <div className='grid gap-3 md:grid-cols-2'>
              <div className='space-y-1.5 rounded-lg border bg-muted/20 p-3'>
                <div className='flex items-center justify-between gap-2'>
                  <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
                    C. Reviu Dokumen
                  </p>
                  <SurveiStatusBadge value={item.has_reviu_dokumen ? item.hasil_reviu_dokumen : null} />
                </div>
                {item.uraian_reviu_dokumen ? (
                  <p className='whitespace-pre-line text-xs leading-relaxed text-foreground/90'>
                    {item.uraian_reviu_dokumen}
                  </p>
                ) : (
                  <p className='text-xs text-muted-foreground'>
                    {item.has_reviu_dokumen
                      ? 'Tidak ditemukan kelemahan pada sub unsur ini.'
                      : 'Form 1B belum diisi.'}
                  </p>
                )}
              </div>

              <div className='space-y-1.5 rounded-lg border bg-muted/20 p-3'>
                <div className='flex items-center justify-between gap-2'>
                  <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
                    E. Survei Persepsi
                  </p>
                  <SurveiStatusBadge
                    value={
                      item.has_survei_persepsi
                        ? item.hasil_survei_persepsi
                        : null
                    }
                  />
                </div>
                <p className='text-xs text-muted-foreground'>
                  {item.has_survei_persepsi
                    ? 'Dihitung dari hasil modus Form 1A.'
                    : 'Form 1A belum lengkap untuk sub unsur ini.'}
                </p>
              </div>
            </div>

            <div className='grid gap-3 md:grid-cols-2'>
              <div className='space-y-1.5'>
                <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
                  F. Uraian Survei Persepsi
                </p>
                <Textarea
                  value={draft.uraian_survei_persepsi}
                  placeholder='Uraikan hasil survei persepsi yang relevan...'
                  rows={3}
                  disabled={!canEdit}
                  onChange={(event) =>
                    onChange(
                      item.sub_unsur,
                      'uraian_survei_persepsi',
                      event.target.value
                    )
                  }
                />
              </div>
              <div className='space-y-1.5'>
                <p className='text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
                  H. Penjelasan
                </p>
                <Textarea
                  value={draft.penjelasan}
                  placeholder='Penjelasan tambahan atau rencana tindak lanjut...'
                  rows={3}
                  disabled={!canEdit}
                  onChange={(event) =>
                    onChange(item.sub_unsur, 'penjelasan', event.target.value)
                  }
                />
              </div>
            </div>
          </div>
        )
      })}
    </div>
  )
}

interface SimpulanSourceWarningProps {
  hasCee: boolean
  hasKelemahan: boolean
  isSyncing: boolean
}

export function SimpulanSourceWarning({
  hasCee,
  hasKelemahan,
  isSyncing,
}: SimpulanSourceWarningProps) {
  if (hasCee && hasKelemahan) return null

  return (
    <div className='flex items-start gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4 text-amber-900 dark:text-amber-200'>
      {isSyncing ? (
        <Loader2 className='mt-0.5 h-5 w-5 shrink-0 animate-spin' />
      ) : (
        <AlertTriangle className='mt-0.5 h-5 w-5 shrink-0' />
      )}
      <div className='space-y-1.5 text-xs'>
        <p className='text-sm font-bold'>Sumber data belum lengkap</p>
        <ul className='list-disc space-y-1 pl-4'>
          {!hasCee ? (
            <li>
              Form 1A (CEE) belum lengkap.{' '}
              <Link
                to='/survei/cee'
                className='inline-flex items-center gap-1 font-semibold underline underline-offset-2'
              >
                Isi Form 1A <ExternalLink className='h-3 w-3' />
              </Link>
            </li>
          ) : null}
          {!hasKelemahan ? (
            <li>
              Form 1B (Kelemahan Berdasarkan Dokumen) belum diisi.{' '}
              <Link
                to='/survei/kelemahan'
                className='inline-flex items-center gap-1 font-semibold underline underline-offset-2'
              >
                Isi Form 1B <ExternalLink className='h-3 w-3' />
              </Link>
            </li>
          ) : null}
        </ul>
        <p className='text-amber-900/80 dark:text-amber-200/80'>
          Kolom C, D, E, dan G akan otomatis terisi setelah kedua sumber data
          tersedia.
        </p>
      </div>
    </div>
  )
}
