import { Loader2, Sparkles, Target } from 'lucide-react'
import { Badge } from '@/components/ui/badge'

export interface TujuanIndikatorReviewItem {
  id?: string | number
  tujuan_penilaian_id?: string | number
  indikator?: string
  target?: string | number | null
  satuan?: string | null
  urutan?: number
}

export interface SasaranIndikatorItem {
  id?: string | number
  sasaran_id?: string | number
  sasaran_penilaian_id?: string | number
  sasaran?: string | null
  indikator?: string
  nama?: string
  target?: string | number | null
  satuan?: string | null
  jenis?: string
  polaritas?: string
}

export interface SasaranItem {
  id?: string | number
  sasaran?: string
  nama?: string
}

export interface Konteks2BData {
  informasi_lain?: string | null
  sumber_data?: { nama?: string } | null
  tujuan?: { tujuan?: string } | null
  tujuan_indikators?: TujuanIndikatorReviewItem[]
  sasarans?: SasaranItem[]
  indikators?: SasaranIndikatorItem[]
}

interface ReviewStep2BProps {
  konteks2B?: Konteks2BData | null
  isLoading: boolean
}

function formatTargetSatuan(
  target?: string | number | null,
  satuan?: string | null
): string {
  const t = target !== undefined && target !== null ? String(target).trim() : ''
  const s = satuan ? String(satuan).trim() : ''
  const parts = [t, s].filter(Boolean)
  return parts.length > 0 ? parts.join(' / ') : '-'
}

export function ReviewStep2B({ konteks2B, isLoading }: ReviewStep2BProps) {
  const tujuanIndikators = konteks2B?.tujuan_indikators || []
  const indikators = konteks2B?.indikators || []
  const sasaranMap = new Map(
    (konteks2B?.sasarans || []).map((s) => [String(s.id || ''), s.sasaran || s.nama || '-'])
  )

  return (
    <div className='space-y-4'>
      {konteks2B?.informasi_lain && (
        <div className='rounded-lg border bg-muted/20 p-3 text-xs'>
          <span className='font-semibold'>Informasi lain:</span>{' '}
          {konteks2B.informasi_lain}
        </div>
      )}

      <div className='grid grid-cols-1 gap-3 sm:grid-cols-3'>
        <div className='space-y-1 rounded-lg border bg-muted/20 p-3'>
          <span className='block text-[11px] font-medium text-muted-foreground'>
            Sumber Data:
          </span>
          <p className='text-xs font-bold text-foreground'>
            {isLoading ? (
              <span className='flex items-center gap-1.5 text-muted-foreground'>
                <Loader2 className='h-3.5 w-3.5 animate-spin text-primary' />
                Memuat...
              </span>
            ) : (
              konteks2B?.sumber_data?.nama || '-'
            )}
          </p>
        </div>
        <div className='space-y-1 rounded-lg border bg-muted/20 p-3 sm:col-span-2'>
          <span className='block text-[11px] font-medium text-muted-foreground'>
            Tujuan Strategis:
          </span>
          <p className='text-xs font-bold text-foreground'>
            {isLoading ? (
              <span className='flex items-center gap-1.5 text-muted-foreground'>
                <Loader2 className='h-3.5 w-3.5 animate-spin text-primary' />
                Memuat...
              </span>
            ) : konteks2B?.tujuan ? (
              konteks2B.tujuan.tujuan
            ) : (
              '-'
            )}
          </p>
        </div>
      </div>

      {/* Indikator Tujuan Table */}
      <div className='space-y-2'>
        <h4 className='flex items-center gap-1.5 text-xs font-bold tracking-wider text-muted-foreground uppercase'>
          <Sparkles className='h-3.5 w-3.5 text-primary' />
          Indikator Tujuan ({tujuanIndikators.length})
        </h4>
        {isLoading ? (
          <div className='py-6 text-center text-xs text-muted-foreground'>
            <Loader2 className='mx-auto mb-2 h-5 w-5 animate-spin text-primary' />
            Memuat Indikator Tujuan...
          </div>
        ) : (
          <div className='overflow-x-auto rounded-lg border'>
            <table className='w-full text-xs'>
              <thead>
                <tr className='border-b bg-muted/40 text-left text-[10px] font-semibold uppercase tracking-wider text-muted-foreground'>
                  <th className='px-3 py-2 w-10 text-center'>NO</th>
                  <th className='px-3 py-2'>IK</th>
                  <th className='px-3 py-2 w-28'>Target</th>
                  <th className='px-3 py-2 w-28'>Satuan</th>
                </tr>
              </thead>
              <tbody className='divide-y'>
                {tujuanIndikators.length > 0 ? (
                  tujuanIndikators.map((ti, idx) => (
                    <tr key={ti.id || idx} className='bg-card'>
                      <td className='px-3 py-2 text-center font-medium text-muted-foreground'>
                        {idx + 1}
                      </td>
                      <td className='px-3 py-2 font-medium text-foreground'>
                        {ti.indikator || '-'}
                      </td>
                      <td className='px-3 py-2 text-muted-foreground'>
                        {ti.target ?? '-'}
                      </td>
                      <td className='px-3 py-2 text-muted-foreground'>
                        {ti.satuan || '-'}
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={4} className='px-3 py-3 text-center text-xs italic text-muted-foreground'>
                      Tidak ada Indikator Tujuan yang dipilih.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* IKU Renstra OPD Table */}
      <div className='space-y-2'>
        <h4 className='flex items-center gap-1.5 text-xs font-bold tracking-wider text-muted-foreground uppercase'>
          <Target className='h-3.5 w-3.5 text-primary' />
          IKU Renstra OPD yang Akan Dilakukan Penilaian ({indikators.length})
        </h4>

        {isLoading ? (
          <div className='py-8 text-center text-xs text-muted-foreground'>
            <Loader2 className='mx-auto mb-2 h-5 w-5 animate-spin text-primary' />
            Memuat data Form 2B...
          </div>
        ) : indikators.length > 0 ? (
          <div className='overflow-x-auto rounded-lg border'>
            <table className='w-full text-xs'>
              <thead>
                <tr className='border-b bg-muted/40 text-left text-[10px] font-semibold uppercase tracking-wider text-muted-foreground'>
                  <th className='px-3 py-2 w-10 text-center'>NO</th>
                  <th className='px-3 py-2 w-1/3'>Sasaran</th>
                  <th className='px-3 py-2'>IK</th>
                  <th className='px-3 py-2 w-36'>Target / Satuan</th>
                </tr>
              </thead>
              <tbody className='divide-y'>
                {indikators.map((ind, iIdx) => {
                  const sasaranKey = String(
                    ind.sasaran_penilaian_id || ind.sasaran_id || ''
                  )
                  const sasaranLabel = ind.sasaran || sasaranMap.get(sasaranKey) || '-'
                  return (
                    <tr key={ind.id || iIdx} className='bg-card'>
                      <td className='px-3 py-2 text-center font-medium text-muted-foreground'>
                        {iIdx + 1}
                      </td>
                      <td className='px-3 py-2 text-foreground'>{sasaranLabel}</td>
                      <td className='px-3 py-2 font-medium text-foreground'>
                        <div className='flex items-start justify-between gap-2'>
                          <span>
                            {ind.indikator || ind.nama || `Indikator #${iIdx + 1}`}
                          </span>
                          {ind.jenis && (
                            <Badge
                              variant={ind.jenis === 'IKU' ? 'default' : 'secondary'}
                              className='shrink-0 px-1.5 py-0 text-[9px]'
                            >
                              {ind.jenis}
                            </Badge>
                          )}
                        </div>
                      </td>
                      <td className='px-3 py-2 font-mono text-[11px] text-muted-foreground'>
                        {formatTargetSatuan(ind.target, ind.satuan)}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        ) : (
          <div className='rounded-xl border border-dashed p-6 text-center text-xs text-muted-foreground'>
            OPD belum mengisi sasaran dan indikator Form 2B.
          </div>
        )}
      </div>
    </div>
  )
}
