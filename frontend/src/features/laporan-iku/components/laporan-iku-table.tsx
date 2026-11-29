import { useMemo } from 'react'
import { AlertCircle, Check, PanelRightOpen, RotateCcw } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { SearchableSelect } from '@/components/searchable-select'
import { cn } from '@/lib/utils'
import type {
  KeterjadianRisikoValue,
  LaporanIkuItemRow,
  LaporanIkuRiskOption,
} from '@/types/laporan-iku'
import {
  HybridRiskField,
  KeterjadianControl,
  ReadOnlyText,
  buildRiskSelectOptions,
  resolveEffectiveLocks,
} from './laporan-iku-shared'
import type { LaporanIkuViewMode } from './laporan-iku-toolbar'

interface LaporanIkuTableProps {
  opdNama: string
  periodeNama: string
  triwulanLabel: string
  penanggungJawab: string
  hasForm2B: boolean
  canEdit: boolean
  viewMode: LaporanIkuViewMode
  rows: LaporanIkuItemRow[]
  allRows: LaporanIkuItemRow[]
  activeDetailId: string | null
  riskOptions: LaporanIkuRiskOption[]
  onOpenDetail: (indikatorId: string) => void
  onResetFilters: () => void
  onUpdateField: <K extends keyof LaporanIkuItemRow>(
    indikatorId: string,
    field: K,
    value: LaporanIkuItemRow[K]
  ) => void
  onSelectRisk: (indikatorId: string, riskKey: string) => void
  onChangeKeterjadian: (
    indikatorId: string,
    value: KeterjadianRisikoValue | ''
  ) => void
}

function formatCapaianText(row: LaporanIkuItemRow): string {
  return row.has_capaian
    ? `${Number(row.capaian_persen).toFixed(2).replace(/\.00$/, '')}%`
    : '0%'
}

export function LaporanIkuTable({
  opdNama,
  periodeNama,
  triwulanLabel,
  penanggungJawab,
  hasForm2B,
  canEdit,
  viewMode,
  rows,
  allRows,
  activeDetailId,
  riskOptions,
  onOpenDetail,
  onResetFilters,
  onUpdateField,
  onSelectRisk,
  onChangeKeterjadian,
}: LaporanIkuTableProps) {
  const buildSelectOptionsForRow = useMemo(() => {
    return (indikatorId: string) =>
      buildRiskSelectOptions(riskOptions, indikatorId)
  }, [riskOptions])

  const renderFullTable = (tableRows: LaporanIkuItemRow[], forPrintOnly: boolean) => (
    <div
      data-testid={
        forPrintOnly ? 'laporan-iku-print-view' : 'laporan-iku-full-view'
      }
      className={cn(
        forPrintOnly
          ? 'hidden print:block'
          : 'overflow-auto max-h-[72vh] print:overflow-visible print:max-h-none'
      )}
    >
      <table className='w-full text-xs border-collapse'>
        <thead className='sticky top-0 z-20 bg-muted shadow-[0_1px_0_0_hsl(var(--border))] print:static'>
          <tr className='border-b bg-muted text-left text-[11px] font-bold text-foreground'>
            <th className='px-3 py-2.5 border-r text-center w-12 min-w-12 sticky left-0 z-30 bg-muted print:static'>
              No.
            </th>
            <th className='px-3 py-2.5 border-r min-w-[220px] max-w-[260px] sticky left-12 z-30 bg-muted shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)] print:static print:shadow-none'>
              Indikator Kinerja Utama (IKU)
            </th>
            <th className='px-3 py-2.5 border-r min-w-[200px]'>
              Sasaran Perangkat Daerah
            </th>
            <th className='px-3 py-2.5 border-r min-w-[90px]'>Satuan</th>
            <th className='px-3 py-2.5 border-r min-w-[90px]'>Target</th>
            <th className='px-3 py-2.5 border-r min-w-[115px]'>Realisasi</th>
            <th className='px-3 py-2.5 border-r min-w-[110px] text-center'>
              Capaian IKU (%)
            </th>
            <th className='px-3 py-2.5 border-r min-w-[135px]'>
              Status Capaian
            </th>
            <th className='px-3 py-2.5 border-r min-w-[200px]'>
              Hambatan/Kendala Pencapaian
            </th>
            <th className='px-3 py-2.5 border-r min-w-[250px]'>
              Risiko Teridentifikasi
            </th>
            <th className='px-3 py-2.5 border-r min-w-[130px]'>
              Keterjadian Risiko? (Ya/Tidak)
            </th>
            <th className='px-3 py-2.5 border-r min-w-[220px]'>
              Uraian Keterjadian Risiko / Kondisi Aktual
            </th>
            <th className='px-3 py-2.5 border-r min-w-[200px]'>
              Dampak terhadap IKU/Tujuan
            </th>
            <th className='px-3 py-2.5 border-r min-w-[220px]'>
              Pengendalian/Mitigasi yang Dilaksanakan
            </th>
            <th className='px-3 py-2.5 border-r min-w-[220px]'>
              Rencana Tindak Lanjut
            </th>
            <th className='px-3 py-2.5 min-w-[180px]'>PIC dan Batas Waktu</th>
          </tr>
        </thead>
        <tbody className='divide-y'>
          {tableRows.map((row) => {
            const selectedRiskKey =
              row.risk_source_type && row.risk_item_id
                ? `${row.risk_source_type}:${row.risk_item_id}`
                : ''
            const selectedRiskOption = selectedRiskKey
              ? riskOptions.find((opt) => opt.key === selectedRiskKey)
              : undefined
            const locks = resolveEffectiveLocks(row, selectedRiskOption)
            const rowRiskOptions =
              canEdit && !forPrintOnly
                ? buildSelectOptionsForRow(row.indikator_penilaian_id)
                : []

            return (
              <tr
                key={row.indikator_penilaian_id}
                className='align-top bg-card hover:bg-muted/20 group'
              >
                <td className='px-3 py-2.5 border-r text-center font-medium text-muted-foreground sticky left-0 z-10 bg-card group-hover:bg-muted/20 print:static'>
                  {row.no}
                </td>
                <td className='px-3 py-2.5 border-r font-medium text-foreground leading-relaxed sticky left-12 z-10 bg-card group-hover:bg-muted/20 shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)] print:static print:shadow-none'>
                  {row.indikator}
                </td>
                <td className='px-3 py-2.5 border-r leading-relaxed'>
                  {row.sasaran}
                </td>
                <td className='px-3 py-2.5 border-r text-muted-foreground'>
                  {row.satuan || '-'}
                </td>
                <td className='px-3 py-2.5 border-r font-medium'>
                  {row.target || '-'}
                </td>

                {/* 6. Realisasi */}
                <td className='px-2.5 py-2 border-r'>
                  {canEdit && !forPrintOnly ? (
                    <>
                      <Input
                        value={row.realisasi ?? ''}
                        onChange={(e) =>
                          onUpdateField(
                            row.indikator_penilaian_id,
                            'realisasi',
                            e.target.value
                          )
                        }
                        placeholder='Realisasi...'
                        className='h-8 text-xs print:hidden'
                        aria-label={`Realisasi 16 kolom ${row.indikator}`}
                      />
                      <div className='hidden print:block'>
                        <ReadOnlyText value={row.realisasi} />
                      </div>
                    </>
                  ) : (
                    <ReadOnlyText value={row.realisasi} />
                  )}
                </td>

                {/* 7. Capaian IKU (%) */}
                <td className='px-3 py-2.5 border-r text-center font-mono font-semibold'>
                  {row.has_capaian
                    ? `${Number(row.capaian_persen).toFixed(2).replace(/\.00$/, '')}%`
                    : '0'}
                </td>

                {/* 8. Status Capaian */}
                <td className='px-2.5 py-2.5 border-r'>
                  {row.status_capaian ? (
                    <Badge
                      variant={
                        row.status_capaian === 'Tercapai'
                          ? 'default'
                          : 'destructive'
                      }
                      className='text-[10px]'
                    >
                      {row.status_capaian}
                    </Badge>
                  ) : (
                    <span className='text-muted-foreground'>-</span>
                  )}
                </td>

                {/* 9. Hambatan */}
                <td className='px-2.5 py-2 border-r'>
                  {canEdit && !forPrintOnly ? (
                    <HybridRiskField
                      value={row.hambatan}
                      canEdit={canEdit}
                      isLocked={false}
                      sourceLabel=''
                      placeholder='Hambatan / kendala...'
                      onChange={(val) =>
                        onUpdateField(row.indikator_penilaian_id, 'hambatan', val)
                      }
                    />
                  ) : (
                    <ReadOnlyText value={row.hambatan} />
                  )}
                </td>

                {/* 10. Risiko Teridentifikasi */}
                <td className='px-2.5 py-2 border-r'>
                  {canEdit && !forPrintOnly ? (
                    <div className='space-y-1'>
                      <div className='print:hidden'>
                        <SearchableSelect
                          value={selectedRiskKey}
                          onValueChange={(val) =>
                            onSelectRisk(row.indikator_penilaian_id, val)
                          }
                          options={rowRiskOptions}
                          placeholder='Pilih risiko teridentifikasi...'
                          searchPlaceholder='Cari kode atau pernyataan risiko...'
                          emptyMessage='Belum ada risiko teridentifikasi pada OPD ini.'
                          className='h-8 text-xs'
                        />
                      </div>
                      {row.is_auto_linked_risk && selectedRiskKey && (
                        <span className='inline-block text-[10px] font-medium text-emerald-700 dark:text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 rounded px-1.5 py-0.5 print:hidden'>
                          Otomatis dari Form 3B
                        </span>
                      )}
                      <div className='hidden print:block'>
                        <ReadOnlyText value={row.risiko_teridentifikasi} />
                      </div>
                    </div>
                  ) : (
                    <ReadOnlyText value={row.risiko_teridentifikasi} />
                  )}
                </td>

                {/* 11. Keterjadian Risiko */}
                <td className='px-2.5 py-2 border-r'>
                  <KeterjadianControl
                    row={row}
                    canEdit={canEdit && !forPrintOnly}
                    isLocked={locks.keterjadian}
                    onChange={(val) =>
                      onChangeKeterjadian(row.indikator_penilaian_id, val)
                    }
                  />
                </td>

                {/* 12. Uraian Keterjadian */}
                <td className='px-2.5 py-2 border-r'>
                  <HybridRiskField
                    value={row.uraian_keterjadian}
                    canEdit={canEdit && !forPrintOnly}
                    isLocked={locks.keterjadian}
                    sourceLabel='Dari Form 10'
                    placeholder='Kondisi aktual...'
                    onChange={(val) =>
                      onUpdateField(
                        row.indikator_penilaian_id,
                        'uraian_keterjadian',
                        val
                      )
                    }
                  />
                </td>

                {/* 13. Dampak */}
                <td className='px-2.5 py-2 border-r'>
                  <HybridRiskField
                    value={row.dampak_iku}
                    canEdit={canEdit && !forPrintOnly}
                    isLocked={locks.dampak_iku}
                    sourceLabel='Dari Form 3B/3C'
                    placeholder='Dampak terhadap IKU...'
                    onChange={(val) =>
                      onUpdateField(
                        row.indikator_penilaian_id,
                        'dampak_iku',
                        val
                      )
                    }
                  />
                </td>

                {/* 14. Pengendalian */}
                <td className='px-2.5 py-2 border-r'>
                  <HybridRiskField
                    value={row.pengendalian_dilaksanakan}
                    canEdit={canEdit && !forPrintOnly}
                    isLocked={locks.pengendalian_dilaksanakan}
                    sourceLabel='Dari Form 4/RCA/9'
                    placeholder='Pengendalian / mitigasi...'
                    onChange={(val) =>
                      onUpdateField(
                        row.indikator_penilaian_id,
                        'pengendalian_dilaksanakan',
                        val
                      )
                    }
                  />
                </td>

                {/* 15. Rencana Tindak Lanjut */}
                <td className='px-2.5 py-2 border-r'>
                  <HybridRiskField
                    value={row.rencana_tindak_lanjut}
                    canEdit={canEdit && !forPrintOnly}
                    isLocked={locks.rencana_tindak_lanjut}
                    sourceLabel='Dari Form 4/7'
                    placeholder='Rencana tindak lanjut...'
                    onChange={(val) =>
                      onUpdateField(
                        row.indikator_penilaian_id,
                        'rencana_tindak_lanjut',
                        val
                      )
                    }
                  />
                </td>

                {/* 16. PIC dan Batas Waktu */}
                <td className='px-2.5 py-2'>
                  <HybridRiskField
                    value={row.pic_batas_waktu}
                    canEdit={canEdit && !forPrintOnly}
                    isLocked={locks.pic_batas_waktu}
                    sourceLabel='Dari Form 3B/7/9'
                    placeholder='PIC dan batas waktu...'
                    onChange={(val) =>
                      onUpdateField(
                        row.indikator_penilaian_id,
                        'pic_batas_waktu',
                        val
                      )
                    }
                  />
                </td>
              </tr>
            )
          })}
        </tbody>
      </table>
    </div>
  )

  return (
    <Card className='border-border/80 shadow-xs overflow-hidden print:border-0 print:shadow-none'>
      {/* Document Banner matching template */}
      <div className='border-b bg-muted/25 px-5 py-4 space-y-3'>
        <h3 className='text-sm sm:text-base font-bold tracking-wide text-foreground uppercase'>
          LAPORAN HASIL PEMANTAUAN MANAJEMEN RISIKO
        </h3>
        <div className='grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs'>
          <div>
            <span className='text-muted-foreground block text-[11px]'>
              Perangkat Daerah / Unit Kerja
            </span>
            <span className='font-semibold text-foreground'>
              {opdNama || '-'}
            </span>
          </div>
          <div>
            <span className='text-muted-foreground block text-[11px]'>
              Periode Pelaporan
            </span>
            <span className='font-semibold text-foreground'>
              {periodeNama || '-'}
            </span>
          </div>
          <div>
            <span className='text-muted-foreground block text-[11px]'>
              Triwulan
            </span>
            <span className='font-semibold text-foreground'>
              {triwulanLabel || '-'}
            </span>
          </div>
          <div>
            <span className='text-muted-foreground block text-[11px]'>
              Penanggung Jawab
            </span>
            <span className='font-semibold text-foreground'>
              {penanggungJawab || '-'}
            </span>
          </div>
        </div>
      </div>

      <CardContent className='p-0'>
        {allRows.length === 0 ? (
          <div className='p-10 text-center space-y-2'>
            <AlertCircle className='h-6 w-6 text-amber-500 mx-auto' />
            <p className='text-sm font-semibold text-foreground'>
              {hasForm2B
                ? 'Belum Ada Indikator Kinerja Utama (IKU) di Form 2B'
                : 'Form 2B Konteks Strategis Belum Diisi'}
            </p>
            <p className='text-xs text-muted-foreground max-w-lg mx-auto'>
              Daftar IKU pada laporan ini diambil otomatis dari Indikator Kinerja Utama (IKU) yang dipilih pada Form 2B Perangkat Daerah untuk periode aktif ini.
            </p>
          </div>
        ) : rows.length === 0 ? (
          <div className='p-10 text-center space-y-3'>
            <p className='text-sm font-semibold text-foreground'>
              Tidak Ada IKU yang Cocok dengan Filter / Pencarian
            </p>
            <p className='text-xs text-muted-foreground'>
              Terdapat {allRows.length} IKU aktif pada triwulan ini. Coba hapus kata kunci atau pilih filter Semua.
            </p>
            <Button
              type='button'
              variant='outline'
              size='sm'
              className='h-8 text-xs gap-1.5'
              onClick={onResetFilters}
            >
              <RotateCcw className='h-3.5 w-3.5' />
              Reset Filter
            </Button>
          </div>
        ) : viewMode === 'compact' ? (
          <>
            {/* Mode Ringkas: responsive fluid layout that fits laptops & desktops without squishing */}
            <div
              data-testid='laporan-iku-compact-view'
              className='print:hidden divide-y'
            >
              {rows.map((row) => {
                const selectedRiskKey =
                  row.risk_source_type && row.risk_item_id
                    ? `${row.risk_source_type}:${row.risk_item_id}`
                    : ''
                const selectedRiskOption = selectedRiskKey
                  ? riskOptions.find((opt) => opt.key === selectedRiskKey)
                  : undefined
                const locks = resolveEffectiveLocks(row, selectedRiskOption)
                const rowRiskOptions = canEdit
                  ? buildSelectOptionsForRow(row.indikator_penilaian_id)
                  : []
                const isSelectedRow =
                  activeDetailId === row.indikator_penilaian_id
                const hasHambatan = Boolean(
                  row.hambatan && row.hambatan.trim() !== ''
                )
                const hasSumberRisiko = Boolean(
                  row.dampak_iku || row.pengendalian_dilaksanakan
                )

                return (
                  <div
                    key={row.indikator_penilaian_id}
                    className={cn(
                      'p-4 space-y-3 transition-colors hover:bg-muted/15',
                      isSelectedRow ? 'bg-primary/5' : 'bg-card'
                    )}
                  >
                    {/* Top Row: Identitas IKU | Target, Realisasi & Capaian | Detail */}
                    <div className='grid grid-cols-1 lg:grid-cols-12 gap-3 items-start'>
                      {/* Identitas IKU & Sasaran */}
                      <div className='lg:col-span-5 min-w-0 flex items-start gap-2.5'>
                        <span className='inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-muted text-[11px] font-bold text-muted-foreground mt-0.5'>
                          {row.no}
                        </span>
                        <div className='min-w-0 space-y-1'>
                          <div className='flex items-start gap-1.5 flex-wrap'>
                            {row.kode_indikator && (
                              <Badge
                                variant='outline'
                                className='font-mono text-[10px] px-1.5 py-0 shrink-0'
                              >
                                {row.kode_indikator}
                              </Badge>
                            )}
                            <span className='text-xs sm:text-sm font-semibold text-foreground leading-snug break-words'>
                              {row.indikator}
                            </span>
                          </div>
                          <p className='text-[11px] text-muted-foreground leading-relaxed break-words'>
                            Sasaran: {row.sasaran}
                          </p>
                        </div>
                      </div>

                      {/* Target, Realisasi & Capaian */}
                      <div className='lg:col-span-5 min-w-0 rounded-md border bg-muted/15 px-3 py-2 flex flex-wrap sm:flex-nowrap items-center justify-between gap-3'>
                        <div className='shrink-0 space-y-0.5'>
                          <span className='block text-[10px] font-medium uppercase tracking-wide text-muted-foreground'>
                            Target
                          </span>
                          <span className='text-xs font-semibold text-foreground whitespace-nowrap'>
                            {row.target || '-'} {row.satuan || ''}
                          </span>
                        </div>

                        <div className='min-w-[130px] flex-1 max-w-[190px] space-y-0.5'>
                          <span className='block text-[10px] font-medium uppercase tracking-wide text-muted-foreground'>
                            Realisasi
                          </span>
                          {canEdit ? (
                            <Input
                              value={row.realisasi ?? ''}
                              onChange={(e) =>
                                onUpdateField(
                                  row.indikator_penilaian_id,
                                  'realisasi',
                                  e.target.value
                                )
                              }
                              placeholder='Isi realisasi...'
                              className='h-8 text-xs bg-background'
                              aria-label={`Realisasi ${row.indikator}`}
                            />
                          ) : (
                            <span className='text-xs font-semibold text-foreground'>
                              {row.realisasi || '-'}
                            </span>
                          )}
                        </div>

                        <div className='shrink-0 text-right space-y-1'>
                          <div className='font-mono text-sm font-bold text-foreground leading-none'>
                            {formatCapaianText(row)}
                          </div>
                          {row.status_capaian ? (
                            <Badge
                              variant={
                                row.status_capaian === 'Tercapai'
                                  ? 'default'
                                  : 'destructive'
                              }
                              className='text-[10px]'
                            >
                              {row.status_capaian}
                            </Badge>
                          ) : (
                            <span className='block text-[10px] text-muted-foreground'>
                              Belum dihitung
                            </span>
                          )}
                        </div>
                      </div>

                      {/* Detail & Kelengkapan */}
                      <div className='lg:col-span-2 min-w-0 flex lg:flex-col items-center lg:items-stretch justify-between gap-2'>
                        <Button
                          type='button'
                          variant={isSelectedRow ? 'default' : 'outline'}
                          size='sm'
                          className='h-8 text-xs gap-1.5 w-auto lg:w-full'
                          onClick={() =>
                            onOpenDetail(row.indikator_penilaian_id)
                          }
                          aria-label={`Detail ${row.indikator}`}
                        >
                          <PanelRightOpen className='h-3.5 w-3.5 shrink-0' />
                          Detail
                        </Button>

                        <div className='flex flex-wrap justify-end lg:justify-center gap-1'>
                          <span
                            className={cn(
                              'inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 text-[10px] border whitespace-nowrap',
                              hasHambatan
                                ? 'bg-emerald-500/10 text-emerald-700 border-emerald-500/20 dark:text-emerald-400'
                                : 'bg-muted/40 text-muted-foreground border-border/60'
                            )}
                          >
                            {hasHambatan && <Check className='h-2.5 w-2.5' />}
                            Hambatan
                          </span>
                          {hasSumberRisiko && (
                            <span className='inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 text-[10px] bg-blue-500/10 text-blue-700 border border-blue-500/20 dark:text-blue-400 whitespace-nowrap'>
                              <Check className='h-2.5 w-2.5' />
                              Form 3B-9
                            </span>
                          )}
                        </div>
                      </div>
                    </div>

                    {/* Bottom Strip: Risiko Teridentifikasi & Keterjadian */}
                    <div className='rounded-md border bg-muted/20 px-3 py-2.5 grid grid-cols-1 lg:grid-cols-12 gap-3 items-center'>
                      <div className='lg:col-span-8 min-w-0 flex flex-col sm:flex-row sm:items-center gap-2'>
                        <span className='text-[11px] font-medium text-muted-foreground shrink-0'>
                          Risiko Teridentifikasi:
                        </span>
                        {canEdit ? (
                          <div className='min-w-0 flex-1 flex items-center gap-2'>
                            <div className='min-w-0 flex-1'>
                              <SearchableSelect
                                value={selectedRiskKey}
                                onValueChange={(val) =>
                                  onSelectRisk(row.indikator_penilaian_id, val)
                                }
                                options={rowRiskOptions}
                                placeholder='Pilih risiko teridentifikasi...'
                                searchPlaceholder='Cari kode atau pernyataan risiko...'
                                emptyMessage='Belum ada risiko teridentifikasi pada OPD ini.'
                                className='h-8 text-xs bg-background'
                              />
                            </div>
                            {row.is_auto_linked_risk && selectedRiskKey && (
                              <span className='hidden xl:inline-block shrink-0 text-[10px] font-medium text-emerald-700 dark:text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 rounded px-1.5 py-0.5'>
                                Otomatis Form 3B
                              </span>
                            )}
                          </div>
                        ) : (
                          <div className='min-w-0 flex-1'>
                            <ReadOnlyText value={row.risiko_teridentifikasi} />
                          </div>
                        )}
                      </div>

                      <div className='lg:col-span-4 min-w-0 flex items-center gap-2 lg:justify-end'>
                        <span className='text-[11px] font-medium text-muted-foreground shrink-0'>
                          Terjadi?
                        </span>
                        <div className='w-36 shrink-0'>
                          <KeterjadianControl
                            row={row}
                            canEdit={canEdit}
                            isLocked={locks.keterjadian}
                            onChange={(val) =>
                              onChangeKeterjadian(
                                row.indikator_penilaian_id,
                                val
                              )
                            }
                          />
                        </div>
                      </div>
                    </div>
                  </div>
                )
              })}
            </div>

            {/* Print view always outputs complete 16-column template */}
            {renderFullTable(allRows, true)}
          </>
        ) : (
          renderFullTable(rows, false)
        )}
      </CardContent>
    </Card>
  )
}
