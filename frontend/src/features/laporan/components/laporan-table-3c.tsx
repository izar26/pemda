import { Badge } from '@/components/ui/badge'
import { LaporanRiskCodeBadge } from './laporan-risk-code-badge'
import type {
  IdentifikasiRisikoOpdOperasional,
  IdentifikasiRisikoOpdOperasionalItem,
} from '@/types/risiko'

interface LaporanTable3CProps {
  data: IdentifikasiRisikoOpdOperasional | null
}

export function LaporanTable3C({ data }: LaporanTable3CProps) {
  if (!data) {
    return (
      <div className='p-8 text-center text-xs text-muted-foreground border rounded-lg'>
        Data Identifikasi Risiko Operasional OPD (Form 3C) belum terisi untuk periode ini.
      </div>
    )
  }

  const items = data.items || []

// Urutkan berdasarkan kode hierarki:
// A → A.1 → A.1.1 → A.1.2 → B → B.1 → B.1.1
const sortedItems = [...items].sort((a, b) => {
  const kodeA = a.konteks_item_kode || ''
  const kodeB = b.konteks_item_kode || ''

  return kodeA.localeCompare(kodeB, 'id', {
    numeric: true,
    sensitivity: 'base',
  })
})

// Penomoran Sub-Kegiatan berdasarkan induk Kegiatan
const nomorPerKegiatan = new Map<string, number>()
const nomorPerSubKegiatan = new Map<string, number>()

const displayItems = sortedItems.map((item) => {
  const jenis = item.konteks_item_jenis
  const kode = item.konteks_item_kode || ''

  let nomorTampilan = '-'

  if (jenis === 'program') {
    nomorTampilan = 'Program'
  } else if (jenis === 'kegiatan') {
    nomorTampilan = 'Kegiatan'
  } else if (jenis === 'sub_kegiatan') {
    const bagianKode = kode.split('.').filter(Boolean)

    // Ambil kode induk Kegiatan.
    // Contoh A.1.1 → A.1
    const kodeInduk =
      bagianKode.length > 1
        ? bagianKode.slice(0, -1).join('.')
        : 'tanpa-induk'

    // Hindari nomor berbeda jika satu Sub-Kegiatan
    // memiliki lebih dari satu butir risiko.
    const kodeUnik = kode || item.id

    if (!nomorPerSubKegiatan.has(kodeUnik)) {
      const nomorBaru = (nomorPerKegiatan.get(kodeInduk) || 0) + 1

      nomorPerKegiatan.set(kodeInduk, nomorBaru)
      nomorPerSubKegiatan.set(kodeUnik, nomorBaru)
    }

    nomorTampilan = String(nomorPerSubKegiatan.get(kodeUnik))
  } else {
    nomorTampilan = String(item.nomor_urut ?? '-')
  }

  return {
    item,
    nomorTampilan,
  }
})

  const urusanText = data.urusan_pemerintahan
    ? `${data.urusan_pemerintahan.kode} - ${data.urusan_pemerintahan.nama}`
    : 'Urusan Pemerintahan Daerah'

  return (
    <div className='space-y-6 text-xs sm:text-sm text-foreground'>
      {/* 1. Header Parameter Urusan & Jumlah Risiko */}
      <div className='grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-lg bg-muted/20 border border-border/60 text-xs'>
        <div className='flex gap-2'>
          <span className='w-40 shrink-0 text-muted-foreground font-medium'>
            Urusan Pemerintahan:
          </span>
          <span className='font-semibold text-foreground'>{urusanText}</span>
        </div>
        <div className='flex gap-2'>
          <span className='w-40 shrink-0 text-muted-foreground font-medium'>
            Total Risiko Operasional:
          </span>
          <span className='font-bold text-foreground'>{items.length} Butir Risiko</span>
        </div>
      </div>

      {/* 2. Tabel Formal Identifikasi Risiko Operasional OPD */}
      <div className='overflow-hidden rounded-lg border bg-card shadow-2xs print:border'>
        <div className='overflow-x-auto'>
          <table className='w-full text-start text-xs print:table-fixed'>
            <thead className='border-b bg-muted/50 font-semibold text-muted-foreground print:bg-slate-100 print:text-black'>
              <tr>
                <th className='w-10 p-2.5 text-center print:w-[3%]'>No</th>
                <th className='min-w-[190px] p-2.5 text-start print:w-[15%]'>
                  Program / Kegiatan / Sub-Kegiatan
                </th>
                <th className='min-w-[100px] p-2.5 text-start print:w-[9%]'>PROBIS</th>
                <th className='min-w-[130px] p-2.5 text-start print:w-[12%]'>Kategori &amp; Kode</th>
                <th className='min-w-[190px] p-2.5 text-start print:w-[17%]'>Pernyataan Risiko</th>
                <th className='min-w-[110px] p-2.5 text-start print:w-[10%]'>Pemilik Risiko</th>
                <th className='min-w-[160px] border-x border-amber-500/20 bg-amber-500/5 p-2.5 text-start dark:bg-amber-500/10 print:bg-transparent print:w-[15%]'>
                  Sebab &amp; Sumber Risiko
                </th>
                <th className='w-14 p-2.5 text-center print:w-[4%]'>C/UC</th>
                <th className='min-w-[150px] p-2.5 text-start print:w-[9%]'>Uraian Dampak</th>
                <th className='min-w-[110px] p-2.5 text-start print:w-[6%]'>Pihak Terkena</th>
              </tr>
            </thead>
            <tbody className='divide-y divide-border/60'>
              {items.length === 0 ? (
                <tr>
                  <td colSpan={10} className='p-8 text-center text-muted-foreground'>
                    Tidak ada butir risiko operasional OPD yang tercatat pada periode ini.
                  </td>
                </tr>
              ) : (
                displayItems.map(({ item, nomorTampilan }) => {
                  const targetName =
                    item.konteks_item_nama ||
                    item.resolved_sub_kegiatan ||
                    item.resolved_kegiatan ||
                    item.resolved_program ||
                    item.sub_kegiatan?.nama ||
                    '-'

                  return (
                    <tr key={item.id} className='hover:bg-muted/20'>
                      <td className='p-2.5 text-center font-mono text-muted-foreground'>
                        {nomorTampilan}
                      </td>
                      <td className='space-y-1 p-2.5 align-top'>
                        <span className='block leading-tight font-semibold text-foreground print:text-black'>
                          {targetName}
                        </span>
                      </td>
                      <td className='p-2.5 align-top text-foreground font-mono print:font-sans text-[11px] print:text-black'>
                        {item.probis || '-'}
                      </td>
                      <td className='p-2.5 align-top'>
                        <LaporanRiskCodeBadge
                          sourceLabel={item.kategori_risiko}
                          code={item.kode_risiko}
                        />
                      </td>
                      <td className='p-2.5 align-top leading-snug font-medium text-foreground print:text-black'>
                        {item.pernyataan_risiko}
                      </td>
                      <td className='p-2.5 align-top text-foreground print:text-black'>
                        {item.pemilik_risiko || '-'}
                      </td>
                      <td className='space-y-1 border-x border-amber-500/20 bg-amber-500/5 p-2.5 align-top dark:bg-amber-500/10 print:bg-transparent'>
                        {item.uraian_sebab || item.sumber_risiko ? (
                          <>
                            {item.sumber_risiko && (
                              <Badge variant='outline' className='bg-background font-mono text-[9px]'>
                                {item.sumber_risiko}
                              </Badge>
                            )}
                            {item.uraian_sebab && (
                              <p className='leading-tight text-foreground print:text-black'>
                                {item.uraian_sebab}
                              </p>
                            )}
                          </>
                        ) : (
                          <span className='italic text-muted-foreground'>Belum diisi</span>
                        )}
                      </td>
                      <td className='p-2.5 text-center align-top font-mono text-xs'>
                        <Badge
                          variant={item.sifat_risiko === 'C' ? 'default' : 'secondary'}
                          className='text-[9px]'
                        >
                          {item.sifat_risiko || 'C'}
                        </Badge>
                      </td>
                      <td className='p-2.5 align-top leading-snug text-foreground print:text-black'>
                        {item.uraian_dampak || '-'}
                      </td>
                      <td className='p-2.5 align-top text-foreground print:text-black'>
                        {item.pihak_terkena || '-'}
                      </td>
                    </tr>
                  )
                })
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}
