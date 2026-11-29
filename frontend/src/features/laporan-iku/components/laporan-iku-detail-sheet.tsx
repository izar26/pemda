import { useMemo } from 'react'
import { ChevronLeft, ChevronRight, Loader2, Save } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Separator } from '@/components/ui/separator'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet'
import { Textarea } from '@/components/ui/textarea'
import { SearchableSelect } from '@/components/searchable-select'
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

interface LaporanIkuDetailSheetProps {
  open: boolean
  row: LaporanIkuItemRow | null
  rowPosition: number
  totalRows: number
  hasPrev: boolean
  hasNext: boolean
  canEdit: boolean
  isDirty: boolean
  isSaving: boolean
  riskOptions: LaporanIkuRiskOption[]
  onClose: () => void
  onPrev: () => void
  onNext: () => void
  onSave: () => void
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

export function LaporanIkuDetailSheet({
  open,
  row,
  rowPosition,
  totalRows,
  hasPrev,
  hasNext,
  canEdit,
  isDirty,
  isSaving,
  riskOptions,
  onClose,
  onPrev,
  onNext,
  onSave,
  onUpdateField,
  onSelectRisk,
  onChangeKeterjadian,
}: LaporanIkuDetailSheetProps) {
  const selectOptions = useMemo(() => {
    if (!row || !canEdit) return []
    return buildRiskSelectOptions(riskOptions, row.indikator_penilaian_id)
  }, [row, canEdit, riskOptions])

  if (!row) {
    return null
  }

  const selectedRiskKey =
    row.risk_source_type && row.risk_item_id
      ? `${row.risk_source_type}:${row.risk_item_id}`
      : ''
  const selectedRiskOption = selectedRiskKey
    ? riskOptions.find((opt) => opt.key === selectedRiskKey)
    : undefined
  const locks = resolveEffectiveLocks(row, selectedRiskOption)

  return (
    <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
      <SheetContent
        side='right'
        className='w-full sm:max-w-xl lg:max-w-2xl flex flex-col gap-0 p-0'
      >
        <SheetHeader className='border-b bg-muted/25 px-5 py-4 pr-12 space-y-2'>
          <div className='flex items-center gap-2 flex-wrap'>
            <Badge variant='outline' className='font-mono text-[11px]'>
              IKU #{row.no} ({rowPosition} dari {totalRows})
            </Badge>
            {row.kode_indikator && (
              <Badge variant='secondary' className='font-mono text-[11px]'>
                {row.kode_indikator}
              </Badge>
            )}
            {row.status_capaian && (
              <Badge
                variant={
                  row.status_capaian === 'Tercapai' ? 'default' : 'destructive'
                }
                className='text-[11px]'
              >
                {row.status_capaian}
              </Badge>
            )}
          </div>
          <SheetTitle className='text-base font-bold leading-snug text-foreground'>
            {row.indikator}
          </SheetTitle>
          <SheetDescription className='text-xs text-muted-foreground leading-relaxed'>
            Sasaran: {row.sasaran}
          </SheetDescription>
        </SheetHeader>

        <div className='flex-1 overflow-y-auto px-5 py-5 space-y-6'>
          {/* Section 1: Kinerja & Hambatan */}
          <section className='space-y-3'>
            <h4 className='text-xs font-bold uppercase tracking-wider text-muted-foreground'>
              1. Kinerja Triwulanan &amp; Hambatan
            </h4>
            <div className='grid grid-cols-3 gap-3 rounded-lg border bg-muted/20 p-3'>
              <div>
                <span className='block text-[11px] text-muted-foreground'>
                  Target ({row.satuan || '-'})
                </span>
                <span className='text-sm font-bold text-foreground'>
                  {row.target || '-'}
                </span>
              </div>
              <div>
                <span className='block text-[11px] text-muted-foreground mb-1'>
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
                    placeholder='Realisasi...'
                    className='h-8 text-xs bg-background'
                    aria-label={`Detail realisasi ${row.indikator}`}
                  />
                ) : (
                  <span className='text-sm font-semibold'>
                    {row.realisasi || '-'}
                  </span>
                )}
              </div>
              <div>
                <span className='block text-[11px] text-muted-foreground'>
                  Capaian IKU (%)
                </span>
                <span className='text-sm font-mono font-bold text-foreground'>
                  {row.has_capaian
                    ? `${Number(row.capaian_persen).toFixed(2).replace(/\.00$/, '')}%`
                    : '0%'}
                </span>
              </div>
            </div>

            <div className='space-y-1.5'>
              <label className='text-xs font-semibold text-foreground block'>
                Hambatan / Kendala Pencapaian
              </label>
              {canEdit ? (
                <Textarea
                  rows={3}
                  value={row.hambatan ?? ''}
                  onChange={(e) =>
                    onUpdateField(
                      row.indikator_penilaian_id,
                      'hambatan',
                      e.target.value
                    )
                  }
                  placeholder='Catat hambatan atau kendala pencapaian target IKU triwulan ini...'
                  className='text-xs resize-y'
                />
              ) : (
                <div className='rounded-md border bg-muted/20 p-2.5'>
                  <ReadOnlyText value={row.hambatan} />
                </div>
              )}
            </div>
          </section>

          <Separator />

          {/* Section 2: Risiko & Keterjadian */}
          <section className='space-y-3'>
            <h4 className='text-xs font-bold uppercase tracking-wider text-muted-foreground'>
              2. Pemantauan Keterjadian Risiko
            </h4>

            <div className='space-y-1.5'>
              <div className='flex items-center justify-between gap-2'>
                <label className='text-xs font-semibold text-foreground'>
                  Risiko Teridentifikasi (Form 3B / 3C)
                </label>
                {row.is_auto_linked_risk && selectedRiskKey && (
                  <span className='text-[10px] font-medium text-emerald-700 dark:text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 rounded px-1.5 py-0.5'>
                    Otomatis dari Form 3B
                  </span>
                )}
              </div>
              {canEdit ? (
                <SearchableSelect
                  value={selectedRiskKey}
                  onValueChange={(val) =>
                    onSelectRisk(row.indikator_penilaian_id, val)
                  }
                  options={selectOptions}
                  placeholder='Pilih risiko teridentifikasi...'
                  searchPlaceholder='Cari kode atau pernyataan risiko...'
                  emptyMessage='Belum ada risiko teridentifikasi pada OPD ini.'
                  className='h-9 text-xs'
                />
              ) : (
                <div className='rounded-md border bg-muted/20 p-2.5'>
                  <ReadOnlyText value={row.risiko_teridentifikasi} />
                </div>
              )}
            </div>

            <div className='grid grid-cols-1 sm:grid-cols-3 gap-3 items-start'>
              <div className='space-y-1.5'>
                <label className='text-xs font-semibold text-foreground block'>
                  Keterjadian Risiko?
                </label>
                <KeterjadianControl
                  row={row}
                  canEdit={canEdit}
                  isLocked={locks.keterjadian}
                  onChange={(val) =>
                    onChangeKeterjadian(row.indikator_penilaian_id, val)
                  }
                />
              </div>

              <div className='sm:col-span-2 space-y-1.5'>
                <label className='text-xs font-semibold text-foreground block'>
                  Uraian Keterjadian Risiko / Kondisi Aktual
                </label>
                <HybridRiskField
                  value={row.uraian_keterjadian}
                  canEdit={canEdit}
                  isLocked={locks.keterjadian}
                  sourceLabel='Dari Form 10'
                  placeholder='Jelaskan kondisi aktual kejadian risiko di triwulan ini...'
                  rows={3}
                  onChange={(val) =>
                    onUpdateField(
                      row.indikator_penilaian_id,
                      'uraian_keterjadian',
                      val
                    )
                  }
                />
              </div>
            </div>
          </section>

          <Separator />

          {/* Section 3: Data Pengelolaan Risiko (Hybrid) */}
          <section className='space-y-3'>
            <h4 className='text-xs font-bold uppercase tracking-wider text-muted-foreground'>
              3. Pengendalian &amp; Tindak Lanjut (Sumber Pengelolaan Risiko)
            </h4>
            <div className='grid grid-cols-1 sm:grid-cols-2 gap-4'>
              <div className='rounded-lg border bg-muted/15 p-3 space-y-1.5'>
                <label className='text-[11px] font-semibold text-muted-foreground block'>
                  Dampak terhadap IKU / Tujuan
                </label>
                <HybridRiskField
                  value={row.dampak_iku}
                  canEdit={canEdit}
                  isLocked={locks.dampak_iku}
                  sourceLabel='Dari Form 3B/3C'
                  placeholder='Dampak terhadap IKU...'
                  rows={3}
                  onChange={(val) =>
                    onUpdateField(row.indikator_penilaian_id, 'dampak_iku', val)
                  }
                />
              </div>

              <div className='rounded-lg border bg-muted/15 p-3 space-y-1.5'>
                <label className='text-[11px] font-semibold text-muted-foreground block'>
                  Pengendalian / Mitigasi Dilaksanakan
                </label>
                <HybridRiskField
                  value={row.pengendalian_dilaksanakan}
                  canEdit={canEdit}
                  isLocked={locks.pengendalian_dilaksanakan}
                  sourceLabel='Dari Form 4/RCA/9'
                  placeholder='Pengendalian / mitigasi...'
                  rows={3}
                  onChange={(val) =>
                    onUpdateField(
                      row.indikator_penilaian_id,
                      'pengendalian_dilaksanakan',
                      val
                    )
                  }
                />
              </div>

              <div className='rounded-lg border bg-muted/15 p-3 space-y-1.5'>
                <label className='text-[11px] font-semibold text-muted-foreground block'>
                  Rencana Tindak Lanjut
                </label>
                <HybridRiskField
                  value={row.rencana_tindak_lanjut}
                  canEdit={canEdit}
                  isLocked={locks.rencana_tindak_lanjut}
                  sourceLabel='Dari Form 4/7'
                  placeholder='Rencana tindak lanjut...'
                  rows={3}
                  onChange={(val) =>
                    onUpdateField(
                      row.indikator_penilaian_id,
                      'rencana_tindak_lanjut',
                      val
                    )
                  }
                />
              </div>

              <div className='rounded-lg border bg-muted/15 p-3 space-y-1.5'>
                <label className='text-[11px] font-semibold text-muted-foreground block'>
                  PIC dan Batas Waktu
                </label>
                <HybridRiskField
                  value={row.pic_batas_waktu}
                  canEdit={canEdit}
                  isLocked={locks.pic_batas_waktu}
                  sourceLabel='Dari Form 3B/7/9'
                  placeholder='PIC dan batas waktu...'
                  rows={3}
                  onChange={(val) =>
                    onUpdateField(
                      row.indikator_penilaian_id,
                      'pic_batas_waktu',
                      val
                    )
                  }
                />
              </div>
            </div>
          </section>
        </div>

        <SheetFooter className='border-t bg-muted/20 px-5 py-3 flex-row items-center justify-between gap-2 sm:justify-between'>
          <div className='flex items-center gap-1.5'>
            <Button
              type='button'
              variant='outline'
              size='sm'
              className='h-8 text-xs gap-1'
              disabled={!hasPrev}
              onClick={onPrev}
            >
              <ChevronLeft className='h-3.5 w-3.5' />
              IKU Sebelumnya
            </Button>
            <Button
              type='button'
              variant='outline'
              size='sm'
              className='h-8 text-xs gap-1'
              disabled={!hasNext}
              onClick={onNext}
            >
              IKU Berikutnya
              <ChevronRight className='h-3.5 w-3.5' />
            </Button>
          </div>

          <div className='flex items-center gap-2'>
            {canEdit && isDirty && (
              <Button
                type='button'
                size='sm'
                className='h-8 text-xs gap-1.5'
                disabled={isSaving}
                onClick={onSave}
              >
                {isSaving ? (
                  <Loader2 className='h-3.5 w-3.5 animate-spin' />
                ) : (
                  <Save className='h-3.5 w-3.5' />
                )}
                Simpan
              </Button>
            )}
            <Button
              type='button'
              variant='secondary'
              size='sm'
              className='h-8 text-xs'
              onClick={onClose}
            >
              Tutup
            </Button>
          </div>
        </SheetFooter>
      </SheetContent>
    </Sheet>
  )
}
