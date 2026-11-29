import { Badge } from '@/components/ui/badge'
import type { KonteksPenilaianItem } from '@/types/risiko'

interface LaporanTable2BProps {
  data: KonteksPenilaianItem | null
}

function formatTargetSatuan(target?: string | null, satuan?: string | null): string {
  const parts = [target?.trim(), satuan?.trim()].filter(Boolean)
  return parts.length > 0 ? parts.join(' / ') : '-'
}

export function LaporanTable2B({ data }: LaporanTable2BProps) {
  if (!data) {
    return (
      <div className='p-6 text-center text-xs text-muted-foreground border rounded-lg'>
        Data Konteks Strategis (Form 2B) belum terisi untuk periode ini.
      </div>
    )
  }

  const tujuanIndikators = [...(data.tujuan_indikators || [])].sort(
    (a, b) => a.urutan - b.urutan
  )
  const indikators = [...(data.indikators || [])].sort((a, b) => a.urutan - b.urutan)
  const sasaranMap = new Map(
    (data.sasarans || []).map((sasaran) => [sasaran.id, sasaran.sasaran])
  )

  return (
    <div className='space-y-6 text-xs sm:text-sm text-foreground'>
      {/* 1. Ringkasan Parameter Header Form 2B */}
      <div className='grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-lg bg-muted/20 border border-border/60 text-xs'>
        <div className='flex gap-2'>
          <span className='w-36 shrink-0 text-muted-foreground font-medium'>
            Nama Pemda:
          </span>
          <span className='font-semibold text-foreground'>
            {data.nama_pemda || '-'}
          </span>
        </div>
        <div className='flex gap-2'>
          <span className='w-36 shrink-0 text-muted-foreground font-medium'>
            Tahun Penilaian:
          </span>
          <span className='font-semibold text-foreground'>
            {data.periode?.tahun_penilaian || '-'}
          </span>
        </div>
        <div className='flex gap-2'>
          <span className='w-36 shrink-0 text-muted-foreground font-medium'>
            Periode yang Dinilai:
          </span>
          <span className='font-semibold text-foreground'>
            {data.periode?.rentang_tahun || data.periode?.nama_periode || '-'}
          </span>
        </div>
        <div className='flex gap-2'>
          <span className='w-36 shrink-0 text-muted-foreground font-medium'>
            OPD yang Dinilai:
          </span>
          <span className='font-semibold text-foreground'>
            {data.opd?.nama || '-'}
          </span>
        </div>
        <div className='flex gap-2 sm:col-span-2'>
          <span className='w-36 shrink-0 text-muted-foreground font-medium'>
            Sumber Data:
          </span>
          <span className='font-semibold text-foreground'>
            {data.sumber_data?.nama || 'Renstra SKPD'}
          </span>
        </div>
      </div>

      {/* 2. Tujuan Strategis */}
      <div className='space-y-2'>
        <div className='flex items-center gap-2 font-bold text-sm text-foreground uppercase tracking-wide border-b pb-1'>
          <span className='flex h-5 w-5 items-center justify-center rounded bg-primary text-primary-foreground text-xs'>
            1
          </span>
          Tujuan Strategis
        </div>
        <div className='rounded-md border bg-muted/30 p-3.5 font-medium leading-relaxed'>
          {data.tujuan?.tujuan || 'Belum dipilih tujuan strategis.'}
        </div>
      </div>

      {/* 3. Indikator Tujuan */}
      <div className='space-y-2'>
        <div className='flex items-center justify-between border-b pb-1'>
          <div className='flex items-center gap-2 font-bold text-sm text-foreground uppercase tracking-wide'>
            <span className='flex h-5 w-5 items-center justify-center rounded bg-primary text-primary-foreground text-xs'>
              2
            </span>
            Indikator Tujuan
          </div>
          <span className='text-xs text-muted-foreground font-medium'>
            Total: {tujuanIndikators.length} IK Tujuan
          </span>
        </div>

        <div className='overflow-x-auto rounded-md border'>
          <table className='w-full text-xs'>
            <thead>
              <tr className='border-b bg-muted/40 text-left text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
                <th className='px-3 py-2 w-12 text-center'>NO</th>
                <th className='px-3 py-2'>IK</th>
                <th className='px-3 py-2 w-32'>Target</th>
                <th className='px-3 py-2 w-32'>Satuan</th>
              </tr>
            </thead>
            <tbody className='divide-y'>
              {tujuanIndikators.length > 0 ? (
                tujuanIndikators.map((ti, idx) => (
                  <tr key={ti.id} className='bg-card'>
                    <td className='px-3 py-2.5 text-center font-medium text-muted-foreground'>
                      {idx + 1}
                    </td>
                    <td className='px-3 py-2.5 font-medium text-foreground'>
                      {ti.indikator}
                    </td>
                    <td className='px-3 py-2.5 text-muted-foreground'>
                      {ti.target || '-'}
                    </td>
                    <td className='px-3 py-2.5 text-muted-foreground'>
                      {ti.satuan || '-'}
                    </td>
                  </tr>
                ))
              ) : (
                <tr>
                  <td colSpan={4} className='px-3 py-3 text-center italic text-muted-foreground'>
                    Tidak ada Indikator Tujuan yang dipilih.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* 4. IKU Renstra OPD yang akan dilakukan penilaian */}
      <div className='space-y-2'>
        <div className='flex items-center justify-between border-b pb-1'>
          <div className='flex items-center gap-2 font-bold text-sm text-foreground uppercase tracking-wide'>
            <span className='flex h-5 w-5 items-center justify-center rounded bg-primary text-primary-foreground text-xs'>
              3
            </span>
            IKU Renstra OPD yang akan dilakukan penilaian
          </div>
          <Badge
            variant='outline'
            className='text-[10px] font-mono bg-primary/10 text-primary border-primary/20'
          >
            Total: {indikators.length} Indikator
          </Badge>
        </div>

        <div className='overflow-x-auto rounded-md border'>
          <table className='w-full text-xs'>
            <thead>
              <tr className='border-b bg-muted/40 text-left text-[11px] font-semibold uppercase tracking-wide text-muted-foreground'>
                <th className='px-3 py-2 w-12 text-center'>NO</th>
                <th className='px-3 py-2 w-1/3'>Sasaran</th>
                <th className='px-3 py-2'>IK</th>
                <th className='px-3 py-2 w-40'>Target / Satuan</th>
              </tr>
            </thead>
            <tbody className='divide-y'>
              {indikators.length > 0 ? (
                indikators.map((ind, idx) => {
                  const sasaranName =
                    ind.sasaran || sasaranMap.get(ind.sasaran_penilaian_id) || '-'
                  return (
                    <tr key={ind.id} className='bg-card'>
                      <td className='px-3 py-2.5 text-center font-medium text-muted-foreground'>
                        {idx + 1}
                      </td>
                      <td className='px-3 py-2.5 text-foreground'>
                        {sasaranName}
                      </td>
                      <td className='px-3 py-2.5 font-medium text-foreground'>
                        <div className='flex items-start justify-between gap-2'>
                          <span>{ind.indikator}</span>
                          {ind.jenis && (
                            <Badge
                              variant={ind.jenis === 'IKU' ? 'default' : 'secondary'}
                              className='shrink-0 text-[9px] px-1.5 py-0 h-4'
                            >
                              {ind.jenis}
                            </Badge>
                          )}
                        </div>
                      </td>
                      <td className='px-3 py-2.5 text-muted-foreground'>
                        {formatTargetSatuan(ind.target, ind.satuan)}
                      </td>
                    </tr>
                  )
                })
              ) : (
                <tr>
                  <td colSpan={4} className='px-3 py-3 text-center italic text-muted-foreground'>
                    Belum ada IKU / Indikator Renstra OPD yang dipilih.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* 5. Informasi Lain */}
      <div className='space-y-2'>
        <div className='flex items-center gap-2 font-bold text-sm text-foreground uppercase tracking-wide border-b pb-1'>
          <span className='flex h-5 w-5 items-center justify-center rounded bg-primary text-primary-foreground text-xs'>
            4
          </span>
          Informasi lain
        </div>
        <div className='rounded-md border bg-muted/20 p-3.5 text-muted-foreground italic leading-relaxed'>
          {data.informasi_lain ||
            'Tidak ada catatan informasi tambahan / isu strategis khusus untuk penetapan konteks ini.'}
        </div>
      </div>
    </div>
  )
}
