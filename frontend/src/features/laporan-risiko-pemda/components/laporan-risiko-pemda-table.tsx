import { Badge } from '@/components/ui/badge'
import { LaporanRiskCodeBadge } from '@/features/laporan/components/laporan-risk-code-badge'
import type { LaporanRisikoPemdaData } from '@/types/laporan-risiko-pemda'

interface LaporanRisikoPemdaTableProps {
  data: LaporanRisikoPemdaData
}

function getResiduBadgeClass(zona: string | null): string {
  switch (zona) {
    case 'merah':
      return 'bg-red-600 text-white border-red-700 print:bg-red-100 print:text-red-900'
    case 'oranye':
      return 'bg-amber-500 text-white border-amber-600 print:bg-amber-100 print:text-amber-900'
    case 'kuning':
      return 'bg-yellow-400 text-neutral-900 border-yellow-500 print:bg-yellow-100 print:text-neutral-900'
    case 'hijau_muda':
      return 'bg-lime-500 text-neutral-900 border-lime-600 print:bg-lime-100 print:text-neutral-900'
    case 'hijau_tua':
      return 'bg-emerald-600 text-white border-emerald-700 print:bg-emerald-100 print:text-emerald-900'
    default:
      return 'bg-muted text-muted-foreground border-border'
  }
}

export function LaporanRisikoPemdaTable({ data }: LaporanRisikoPemdaTableProps) {
  const { meta, items } = data

  return (
    <div className='laporan-sheet-container relative mx-auto w-full bg-card rounded-xl border border-border shadow-md print:shadow-none print:border-none print:m-0 print:p-0 print:w-full overflow-hidden text-foreground font-sans'>
      {/* 1. Header Kertas Kerja Pemda sesuai format lampiran Excel */}
      <div className='border-b border-border/80 bg-muted/20 px-5 sm:px-6 py-4 print:bg-white print:px-0 print:py-2 print:border-black'>
        <div className='space-y-2'>
          <div>
            <p className='text-[11px] font-bold uppercase tracking-wider text-muted-foreground print:text-black'>
              Kertas Kerja
            </p>
            <h3 className='text-base font-bold text-foreground print:text-black'>
              Identifikasi Pemerintah Daerah
            </h3>
          </div>
          <div className='grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs pt-1'>
            <div className='flex gap-2'>
              <span className='font-semibold text-muted-foreground print:text-black shrink-0'>
                Nama Pemda:
              </span>
              <span className='font-bold text-foreground print:text-black'>
                {meta.nama_pemda}
              </span>
            </div>
            <div className='flex gap-2'>
              <span className='font-semibold text-muted-foreground print:text-black shrink-0'>
                Tahun Penilaian:
              </span>
              <span className='font-bold text-foreground print:text-black'>
                {meta.periode.tahun_penilaian} ({meta.periode.tahun_kode})
              </span>
            </div>
            <div className='flex gap-2'>
              <span className='font-semibold text-muted-foreground print:text-black shrink-0'>
                Periode yang Dinilai:
              </span>
              <span className='font-bold text-foreground print:text-black'>
                {meta.periode.rentang_tahun}
              </span>
            </div>
          </div>
        </div>
      </div>

      {/* 2. Tabel 18 Kolom dengan Header Grup 2 Baris */}
      <div className='overflow-x-auto'>
        <table className='w-full text-start text-[11px] border-collapse'>
          <thead className='bg-muted/60 font-semibold text-foreground print:bg-slate-100 print:text-black'>
            <tr className='border-b border-border'>
              <th
                rowSpan={2}
                className='w-9 p-2 text-center border-r border-border align-middle'
              >
                No
              </th>
              <th
                rowSpan={2}
                className='min-w-[160px] p-2 text-start border-r border-border align-middle'
              >
                Tujuan/Sasaran Strategis
              </th>
              <th
                rowSpan={2}
                className='min-w-[150px] p-2 text-start border-r border-border align-middle'
              >
                Indikator Kinerja
              </th>
              <th
                rowSpan={2}
                className='min-w-[150px] p-2 text-start border-r border-border align-middle'
              >
                SKPD Pengampu
              </th>
              <th
                colSpan={4}
                className='p-2 text-center border-r border-border bg-muted/40'
              >
                Risiko
              </th>
              <th
                colSpan={2}
                className='p-2 text-center border-r border-border bg-amber-500/10 print:bg-slate-100'
              >
                Sebab
              </th>
              <th
                rowSpan={2}
                className='w-14 p-2 text-center border-r border-border align-middle'
              >
                C/UC
              </th>
              <th
                colSpan={2}
                className='p-2 text-center border-r border-border bg-muted/40'
              >
                Dampak
              </th>
              <th
                colSpan={4}
                className='p-2 text-center border-r border-border bg-blue-500/10 print:bg-slate-100'
              >
                Existing control / Pengendalian yang Ada
              </th>
              <th
                rowSpan={2}
                className='min-w-[110px] p-2 text-center align-middle bg-emerald-500/10 print:bg-slate-100'
              >
                NILAI RISIKO RESIDU
              </th>
            </tr>
            <tr className='border-b border-border text-[10px] bg-muted/40'>
              <th className='min-w-[115px] p-1.5 text-start border-r border-border'>
                Kategori Risiko
              </th>
              <th className='min-w-[170px] p-1.5 text-start border-r border-border'>
                Uraian
              </th>
              <th className='min-w-[125px] p-1.5 text-start border-r border-border'>
                Kode Risiko
              </th>
              <th className='min-w-[110px] p-1.5 text-start border-r border-border'>
                Pemilik
              </th>
              <th className='min-w-[150px] p-1.5 text-start border-r border-border bg-amber-500/5 print:bg-transparent'>
                Uraian
              </th>
              <th className='min-w-[95px] p-1.5 text-start border-r border-border bg-amber-500/5 print:bg-transparent'>
                Sumber
              </th>
              <th className='min-w-[150px] p-1.5 text-start border-r border-border'>
                Uraian
              </th>
              <th className='min-w-[115px] p-1.5 text-start border-r border-border'>
                Pihak yang Terkena
              </th>
              <th className='min-w-[90px] p-1.5 text-center border-r border-border bg-blue-500/5 print:bg-transparent'>
                Ada / Belum Ada
              </th>
              <th className='min-w-[160px] p-1.5 text-start border-r border-border bg-blue-500/5 print:bg-transparent'>
                Uraian
              </th>
              <th className='min-w-[130px] p-1.5 text-start border-r border-border bg-blue-500/5 print:bg-transparent'>
                Klasifikasi Sub Unsur SPIP
              </th>
              <th className='min-w-[95px] p-1.5 text-center border-r border-border bg-blue-500/5 print:bg-transparent'>
                Memadai / Belum
              </th>
            </tr>
            <tr className='border-b border-border bg-muted/30 text-[10px] italic text-muted-foreground print:text-black'>
              {['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r'].map(
                (letter) => (
                  <th
                    key={letter}
                    className='p-1 text-center font-medium border-r last:border-r-0 border-border'
                  >
                    {letter}
                  </th>
                )
              )}
            </tr>
          </thead>

          <tbody className='divide-y divide-border/70'>
            {items.length === 0 ? (
              <tr>
                <td
                  colSpan={18}
                  className='p-10 text-center text-xs text-muted-foreground'
                >
                  Belum ada data Risiko Strategis OPD (Form 3B) yang sesuai dengan filter pada periode ini.
                </td>
              </tr>
            ) : (
              items.map((item) => (
                <tr key={item.id} className='hover:bg-muted/20 align-top'>
                  <td className='p-2 text-center font-mono text-muted-foreground border-r border-border/60'>
                    {item.no}
                  </td>
                  <td className='p-2 border-r border-border/60 font-medium text-foreground print:text-black'>
                    {item.sasaran_strategis}
                  </td>
                  <td className='p-2 border-r border-border/60 text-muted-foreground print:text-black'>
                    {item.indikator_kinerja}
                  </td>
                  <td className='p-2 border-r border-border/60 space-y-1'>
                    <span className='block font-semibold text-foreground print:text-black'>
                      {item.skpd_pengampu}
                    </span>
                    <Badge
                      variant={
                        item.audit_status === 'approved' ? 'default' : 'outline'
                      }
                      className={`text-[9px] font-medium ${
                        item.audit_status === 'approved'
                          ? 'bg-emerald-600/15 text-emerald-700 border-emerald-600/30 dark:text-emerald-300'
                          : 'text-muted-foreground'
                      } print:hidden`}
                    >
                      {item.audit_status_label}
                    </Badge>
                  </td>
                  <td className='p-2 border-r border-border/60 text-foreground print:text-black'>
                    {item.kategori_risiko}
                  </td>
                  <td className='p-2 border-r border-border/60 font-medium text-foreground print:text-black'>
                    {item.uraian_risiko}
                  </td>
                  <td className='p-2 border-r border-border/60'>
                    <LaporanRiskCodeBadge code={item.kode_risiko} />
                  </td>
                  <td className='p-2 border-r border-border/60 text-foreground print:text-black'>
                    {item.pemilik_risiko}
                  </td>
                  <td className='p-2 border-r border-border/60 bg-amber-500/5 print:bg-transparent'>
                    {item.sebab_uraian}
                  </td>
                  <td className='p-2 border-r border-border/60 bg-amber-500/5 print:bg-transparent'>
                    {item.sebab_sumber}
                  </td>
                  <td className='p-2 text-center font-semibold border-r border-border/60'>
                    {item.sifat_risiko}
                  </td>
                  <td className='p-2 border-r border-border/60'>
                    {item.dampak_uraian}
                  </td>
                  <td className='p-2 border-r border-border/60'>
                    {item.pihak_terkena}
                  </td>
                  <td className='p-2 text-center border-r border-border/60 bg-blue-500/5 print:bg-transparent'>
                    {item.existing_control.ada_label}
                  </td>
                  <td className='p-2 border-r border-border/60 bg-blue-500/5 print:bg-transparent'>
                    {item.existing_control.uraian}
                  </td>
                  <td className='p-2 border-r border-border/60 bg-blue-500/5 print:bg-transparent'>
                    {item.existing_control.sub_unsur_spip}
                  </td>
                  <td className='p-2 text-center border-r border-border/60 bg-blue-500/5 print:bg-transparent'>
                    {item.existing_control.memadai_label}
                  </td>
                  <td className='p-2 text-center'>
                    {item.nilai_risiko_residu.skor !== null ? (
                      <Badge
                        variant='outline'
                        className={`text-[10px] font-bold whitespace-nowrap ${getResiduBadgeClass(
                          item.nilai_risiko_residu.zona
                        )}`}
                      >
                        {item.nilai_risiko_residu.display}
                      </Badge>
                    ) : (
                      <span className='text-muted-foreground'>-</span>
                    )}
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {/* 3. Keterangan & Catatan bawah tabel */}
      <div className='border-t border-border/80 bg-muted/15 px-5 sm:px-6 py-4 text-[11px] text-muted-foreground space-y-2 print:bg-white print:text-black print:px-0 print:py-2'>
        <div>
          <p className='font-semibold text-foreground print:text-black mb-1'>
            Keterangan:
          </p>
          <ul className='grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-0.5 list-disc ps-4'>
            <li>Kolom a–c: Nomor urut, Sasaran Strategis, dan Indikator Kinerja (Form 3B OPD).</li>
            <li>Kolom d: SKPD Pengampu (Perangkat Daerah pemilik risiko).</li>
            <li>Kolom e–h: Kategori, Uraian Peristiwa, Kode Risiko asli OPD, dan Pemilik Risiko.</li>
            <li>Kolom i–j: Penyebab dan Sumber Risiko (prioritas RCA, fallback Form 3B).</li>
            <li>Kolom k–m: Sifat Risiko (C/UC), Uraian Dampak, dan Pihak yang Terkena.</li>
            <li>Kolom n–r: Existing Control (SPIP) dan Nilai Risiko Residu dari Analisis Risiko (Form 4).</li>
          </ul>
        </div>
        <div className='pt-1 flex flex-wrap gap-4'>
          <span className='font-semibold text-foreground print:text-black'>
            Catatan:
          </span>
          <span>C = Controllable (Dapat Dikendalikan)</span>
          <span>UC = Uncontrollable (Tidak Dapat Dikendalikan)</span>
        </div>
      </div>
    </div>
  )
}
