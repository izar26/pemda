import { useMemo } from 'react'
import { AlertCircle } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { SearchableSelect, type SearchableSelectOption } from '@/components/searchable-select'
import { Textarea } from '@/components/ui/textarea'
import type {
  KeterjadianRisikoValue,
  LaporanIkuItemRow,
  LaporanIkuRiskOption,
} from '@/types/laporan-iku'

interface LaporanIkuTableProps {
  opdNama: string
  periodeNama: string
  triwulanLabel: string
  penanggungJawab: string
  hasForm2B: boolean
  canEdit: boolean
  rows: LaporanIkuItemRow[]
  riskOptions: LaporanIkuRiskOption[]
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

function ReadOnlyText({ value }: { value: string | null | undefined }) {
  return (
    <span className='whitespace-pre-wrap break-words text-xs text-foreground'>
      {value && value.trim() !== '' ? value : '-'}
    </span>
  )
}

export function LaporanIkuTable({
  opdNama,
  periodeNama,
  triwulanLabel,
  penanggungJawab,
  hasForm2B,
  canEdit,
  rows,
  riskOptions,
  onUpdateField,
  onSelectRisk,
  onChangeKeterjadian,
}: LaporanIkuTableProps) {
  const buildSelectOptionsForRow = useMemo(() => {
    return (indikatorId: string): SearchableSelectOption[] => {
      const sorted = [...riskOptions].sort((a, b) => {
        const aMatch = a.indikator_penilaian_id === indikatorId ? 0 : 1
        const bMatch = b.indikator_penilaian_id === indikatorId ? 0 : 1
        return aMatch - bMatch
      })

      return sorted.map((opt) => {
        const isRelated = opt.indikator_penilaian_id === indikatorId
        return {
          value: opt.key,
          label: opt.label,
          group:
            opt.source_type === '3b'
              ? 'Form 3B — Risiko Strategis OPD'
              : 'Form 3C — Risiko Operasional OPD',
          badge: isRelated ? 'Terkait IKU' : opt.source_type.toUpperCase(),
          description: opt.default_dampak
            ? `Dampak: ${opt.default_dampak}`
            : undefined,
          keywords: [opt.kode_risiko || '', opt.pernyataan_risiko],
        }
      })
    }
  }, [riskOptions])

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
            <span className='font-semibold text-foreground'>{opdNama || '-'}</span>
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
            <span className='text-muted-foreground block text-[11px]'>Triwulan</span>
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
        {rows.length === 0 ? (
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
        ) : (
          <div className='overflow-x-auto'>
            <table className='w-full text-xs border-collapse'>
              <thead>
                <tr className='border-b bg-muted/50 text-left text-[11px] font-bold text-foreground'>
                  <th className='px-3 py-2.5 border-r text-center w-12'>No.</th>
                  <th className='px-3 py-2.5 border-r min-w-[200px]'>
                    Sasaran Perangkat Daerah
                  </th>
                  <th className='px-3 py-2.5 border-r min-w-[220px]'>
                    Indikator Kinerja Utama (IKU)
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
                  <th className='px-3 py-2.5 min-w-[180px]'>
                    PIC dan Batas Waktu
                  </th>
                </tr>
              </thead>
              <tbody className='divide-y'>
                {rows.map((row) => {
                  const selectedRiskKey =
                    row.risk_source_type && row.risk_item_id
                      ? `${row.risk_source_type}:${row.risk_item_id}`
                      : ''
                  const rowRiskOptions = canEdit
                    ? buildSelectOptionsForRow(row.indikator_penilaian_id)
                    : []

                  return (
                    <tr
                      key={row.indikator_penilaian_id}
                      className='align-top bg-card hover:bg-muted/20'
                    >
                      <td className='px-3 py-2.5 border-r text-center font-medium text-muted-foreground'>
                        {row.no}
                      </td>
                      <td className='px-3 py-2.5 border-r leading-relaxed'>
                        {row.sasaran}
                      </td>
                      <td className='px-3 py-2.5 border-r font-medium text-foreground leading-relaxed'>
                        {row.indikator}
                      </td>
                      <td className='px-3 py-2.5 border-r text-muted-foreground'>
                        {row.satuan || '-'}
                      </td>
                      <td className='px-3 py-2.5 border-r font-medium'>
                        {row.target || '-'}
                      </td>

                      {/* 6. Realisasi */}
                      <td className='px-2.5 py-2 border-r'>
                        {canEdit ? (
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
                              aria-label={`Realisasi ${row.indikator}`}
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
                        {canEdit ? (
                          <>
                            <Textarea
                              rows={2}
                              value={row.hambatan ?? ''}
                              onChange={(e) =>
                                onUpdateField(
                                  row.indikator_penilaian_id,
                                  'hambatan',
                                  e.target.value
                                )
                              }
                              placeholder='Hambatan / kendala...'
                              className='text-xs min-h-[58px] resize-y print:hidden'
                            />
                            <div className='hidden print:block'>
                              <ReadOnlyText value={row.hambatan} />
                            </div>
                          </>
                        ) : (
                          <ReadOnlyText value={row.hambatan} />
                        )}
                      </td>

                      {/* 10. Risiko Teridentifikasi (Dropdown semua risiko teridentifikasi) */}
                      <td className='px-2.5 py-2 border-r'>
                        {canEdit ? (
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
                            {row.risiko_teridentifikasi && !selectedRiskKey && (
                              <p className='text-[11px] text-muted-foreground print:hidden'>
                                {row.risiko_teridentifikasi}
                              </p>
                            )}
                            <div className='hidden print:block'>
                              <ReadOnlyText value={row.risiko_teridentifikasi} />
                            </div>
                          </div>
                        ) : (
                          <ReadOnlyText value={row.risiko_teridentifikasi} />
                        )}
                      </td>

                      {/* 11. Keterjadian Risiko? (Ya/Tidak) */}
                      <td className='px-2.5 py-2 border-r'>
                        {canEdit ? (
                          <>
                            <div className='print:hidden'>
                              <Select
                                value={row.keterjadian_risiko ?? 'none'}
                                onValueChange={(val) =>
                                  onChangeKeterjadian(
                                    row.indikator_penilaian_id,
                                    val === 'none'
                                      ? ''
                                      : (val as KeterjadianRisikoValue)
                                  )
                                }
                              >
                                <SelectTrigger className='h-8 text-xs'>
                                  <SelectValue placeholder='Ya / Tidak' />
                                </SelectTrigger>
                                <SelectContent>
                                  <SelectItem value='none' className='text-xs'>
                                    - Pilih -
                                  </SelectItem>
                                  <SelectItem value='ya' className='text-xs'>
                                    Ya
                                  </SelectItem>
                                  <SelectItem value='tidak' className='text-xs'>
                                    Tidak
                                  </SelectItem>
                                </SelectContent>
                              </Select>
                            </div>
                            <div className='hidden print:block'>
                              <ReadOnlyText
                                value={
                                  row.keterjadian_risiko === 'ya'
                                    ? 'Ya'
                                    : row.keterjadian_risiko === 'tidak'
                                      ? 'Tidak'
                                      : null
                                }
                              />
                            </div>
                          </>
                        ) : row.keterjadian_risiko ? (
                          <Badge
                            variant={
                              row.keterjadian_risiko === 'ya'
                                ? 'destructive'
                                : 'secondary'
                            }
                            className='text-[10px]'
                          >
                            {row.keterjadian_risiko === 'ya' ? 'Ya' : 'Tidak'}
                          </Badge>
                        ) : (
                          <span className='text-muted-foreground'>-</span>
                        )}
                      </td>

                      {/* 12. Uraian Keterjadian Risiko */}
                      <td className='px-2.5 py-2 border-r'>
                        {canEdit ? (
                          <>
                            <Textarea
                              rows={2}
                              value={row.uraian_keterjadian ?? ''}
                              onChange={(e) =>
                                onUpdateField(
                                  row.indikator_penilaian_id,
                                  'uraian_keterjadian',
                                  e.target.value
                                )
                              }
                              placeholder='Kondisi aktual...'
                              className='text-xs min-h-[58px] resize-y print:hidden'
                            />
                            <div className='hidden print:block'>
                              <ReadOnlyText value={row.uraian_keterjadian} />
                            </div>
                          </>
                        ) : (
                          <ReadOnlyText value={row.uraian_keterjadian} />
                        )}
                      </td>

                      {/* 13. Dampak terhadap IKU/Tujuan */}
                      <td className='px-2.5 py-2 border-r'>
                        {canEdit ? (
                          <>
                            <Textarea
                              rows={2}
                              value={row.dampak_iku ?? ''}
                              onChange={(e) =>
                                onUpdateField(
                                  row.indikator_penilaian_id,
                                  'dampak_iku',
                                  e.target.value
                                )
                              }
                              placeholder='Dampak terhadap IKU...'
                              className='text-xs min-h-[58px] resize-y print:hidden'
                            />
                            <div className='hidden print:block'>
                              <ReadOnlyText value={row.dampak_iku} />
                            </div>
                          </>
                        ) : (
                          <ReadOnlyText value={row.dampak_iku} />
                        )}
                      </td>

                      {/* 14. Pengendalian/Mitigasi yang Dilaksanakan */}
                      <td className='px-2.5 py-2 border-r'>
                        {canEdit ? (
                          <>
                            <Textarea
                              rows={2}
                              value={row.pengendalian_dilaksanakan ?? ''}
                              onChange={(e) =>
                                onUpdateField(
                                  row.indikator_penilaian_id,
                                  'pengendalian_dilaksanakan',
                                  e.target.value
                                )
                              }
                              placeholder='Pengendalian / mitigasi...'
                              className='text-xs min-h-[58px] resize-y print:hidden'
                            />
                            <div className='hidden print:block'>
                              <ReadOnlyText value={row.pengendalian_dilaksanakan} />
                            </div>
                          </>
                        ) : (
                          <ReadOnlyText value={row.pengendalian_dilaksanakan} />
                        )}
                      </td>

                      {/* 15. Rencana Tindak Lanjut */}
                      <td className='px-2.5 py-2 border-r'>
                        {canEdit ? (
                          <>
                            <Textarea
                              rows={2}
                              value={row.rencana_tindak_lanjut ?? ''}
                              onChange={(e) =>
                                onUpdateField(
                                  row.indikator_penilaian_id,
                                  'rencana_tindak_lanjut',
                                  e.target.value
                                )
                              }
                              placeholder='Rencana tindak lanjut...'
                              className='text-xs min-h-[58px] resize-y print:hidden'
                            />
                            <div className='hidden print:block'>
                              <ReadOnlyText value={row.rencana_tindak_lanjut} />
                            </div>
                          </>
                        ) : (
                          <ReadOnlyText value={row.rencana_tindak_lanjut} />
                        )}
                      </td>

                      {/* 16. PIC dan Batas Waktu */}
                      <td className='px-2.5 py-2'>
                        {canEdit ? (
                          <>
                            <Textarea
                              rows={2}
                              value={row.pic_batas_waktu ?? ''}
                              onChange={(e) =>
                                onUpdateField(
                                  row.indikator_penilaian_id,
                                  'pic_batas_waktu',
                                  e.target.value
                                )
                              }
                              placeholder='PIC dan batas waktu...'
                              className='text-xs min-h-[58px] resize-y print:hidden'
                            />
                            <div className='hidden print:block'>
                              <ReadOnlyText value={row.pic_batas_waktu} />
                            </div>
                          </>
                        ) : (
                          <ReadOnlyText value={row.pic_batas_waktu} />
                        )}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        )}
      </CardContent>
    </Card>
  )
}
