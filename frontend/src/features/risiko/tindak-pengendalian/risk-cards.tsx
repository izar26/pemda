import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import type { TindakRow } from './api'
import { RiskAnalysis, RiskContext } from './priority-details'

interface Props {
  items: TindakRow[]
  form: '5' | '6'
  onOpen?: (row: TindakRow) => void
  canEdit?: (row: TindakRow) => boolean
  onRemoveManual?: (row: TindakRow) => void
  canToggleManual?: (row: TindakRow) => boolean
}

export function RiskCards({
  items,
  form,
  onOpen,
  canEdit,
  onRemoveManual,
  canToggleManual,
}: Props) {
  if (!items.length)
    return (
      <p className='rounded-lg border bg-card p-6 text-center text-sm text-muted-foreground'>
        Tidak ada risiko prioritas yang sesuai. Risiko diterima tidak
        ditampilkan.
      </p>
    )
  return (
    <ul className='space-y-3'>
      {items.map((row) => (
        <li
          key={`${row.source}-${row.id}`}
          className='space-y-3 rounded-lg border bg-card p-4'
        >
          <div className='flex flex-wrap items-center gap-2'>
            <Badge variant='outline'>
              {row.source === '3b' ? 'Strategis OPD' : 'Operasional OPD'} (
              {row.source.toUpperCase()})
            </Badge>
            <span className='font-mono text-xs'>{row.kode_risiko}</span>
            {row.skala_residual <= 9 && row.is_prioritas_manual && (
              <Badge variant='secondary'>Prioritas Manual</Badge>
            )}
            {form === '6' && (
              <Badge variant='outline'>
                {row.complete ? 'Lengkap' : 'Belum lengkap'}
              </Badge>
            )}
          </div>
          <p className='text-sm font-semibold'>{row.pernyataan_risiko}</p>
          <RiskContext row={row} />
          {form === '5' && (
            <div className='flex flex-wrap gap-3 text-xs'>
              <Badge variant='outline'>
                Skala inheren {row.skala_inheren ?? '—'}
              </Badge>
              {row.skala_residual > 9 && (
                <Badge variant='secondary'>Memerlukan Mitigasi</Badge>
              )}
            </div>
          )}
          <dl className='grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-3'>
            <div>
              <dt className='text-muted-foreground'>Kategori</dt>
              <dd>{row.kategori_risiko}</dd>
            </div>
            <div>
              <dt className='text-muted-foreground'>Skala residual</dt>
              <dd>{row.skala_residual}</dd>
            </div>
            <div>
              <dt className='text-muted-foreground'>Pemilik risiko</dt>
              <dd>{row.pemilik_risiko || '—'}</dd>
            </div>
            <div>
              <dt className='text-muted-foreground'>Penyebab (Akar Masalah)</dt>
              <dd className='whitespace-pre-wrap'>
                {row.akar_penyebab || row.uraian_sebab || '—'}
              </dd>
            </div>
            <div>
              <dt className='text-muted-foreground'>Sumber Risiko (RCA)</dt>
              <dd>{row.rca_sumber_risiko || row.sumber_risiko || '—'}</dd>
            </div>
            <div>
              <dt className='text-muted-foreground'>Dampak</dt>
              <dd className='whitespace-pre-wrap'>
                {row.uraian_dampak || '—'}
              </dd>
            </div>
            {form === '6' && (
              <>
                <div>
                  <dt className='text-muted-foreground'>
                    Pengendalian yang ada
                  </dt>
                  <dd className='whitespace-pre-wrap'>
                    {row.pengendalian_uraian || 'Belum ada'}
                  </dd>
                </div>
                <div>
                  <dt className='text-muted-foreground'>Celah pengendalian</dt>
                  <dd className='whitespace-pre-wrap'>
                    {row.celah_pengendalian || '—'}
                  </dd>
                </div>
                <div>
                  <dt className='text-muted-foreground'>Rencana tindak</dt>
                  <dd className='whitespace-pre-wrap'>
                    {row.rencana_tindak || '—'}
                  </dd>
                </div>
                <div>
                  <dt className='text-muted-foreground'>Penanggung jawab</dt>
                  <dd>{row.penanggung_jawab || '—'}</dd>
                </div>
                <div>
                  <dt className='text-muted-foreground'>Target waktu</dt>
                  <dd>{row.target_waktu || '—'}</dd>
                </div>
                <div>
                  <dt className='text-muted-foreground'>
                    Treated risk (kemungkinan / dampak → skala)
                  </dt>
                  <dd>
                    {row.treated_kemungkinan ?? '—'} /{' '}
                    {row.treated_dampak ?? '—'} → {row.skala_treated ?? '—'}
                  </dd>
                </div>
              </>
            )}
          </dl>
          {form === '5' && <RiskAnalysis row={row} />}
          {form === '5' &&
            onRemoveManual &&
            row.skala_residual <= 9 &&
            row.is_prioritas_manual &&
            canToggleManual?.(row) && (
              <Button
                type='button'
                size='sm'
                variant='outline'
                onClick={() => onRemoveManual(row)}
              >
                Hapus dari Prioritas
              </Button>
            )}
          {onOpen && form === '6' && (
            <Button
              type='button'
              size='sm'
              variant='outline'
              onClick={() => onOpen(row)}
            >
              {canEdit?.(row) ? 'Isi / Ubah Rencana' : 'Lihat Rencana'}
            </Button>
          )}
        </li>
      ))}
    </ul>
  )
}
