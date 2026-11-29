import { Badge } from '@/components/ui/badge'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import type { SearchableSelectOption } from '@/components/searchable-select'
import { Textarea } from '@/components/ui/textarea'
import type {
  KeterjadianRisikoValue,
  LaporanIkuItemRow,
  LaporanIkuRiskOption,
  LaporanIkuSourceLocks,
} from '@/types/laporan-iku'

export function resolveEffectiveLocks(
  row: LaporanIkuItemRow,
  selectedRiskOption: LaporanIkuRiskOption | undefined
): LaporanIkuSourceLocks {
  return (
    row.source_locks ?? {
      keterjadian: Boolean(selectedRiskOption?.has_form10_quarter_event),
      dampak_iku: Boolean(selectedRiskOption?.default_dampak),
      pengendalian_dilaksanakan: Boolean(
        selectedRiskOption?.default_pengendalian
      ),
      rencana_tindak_lanjut: Boolean(
        selectedRiskOption?.default_rencana_tindak_lanjut
      ),
      pic_batas_waktu: Boolean(selectedRiskOption?.default_pic_batas_waktu),
    }
  )
}

export function buildRiskSelectOptions(
  riskOptions: LaporanIkuRiskOption[],
  indikatorId: string
): SearchableSelectOption[] {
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

export function ReadOnlyText({ value }: { value: string | null | undefined }) {
  return (
    <span className='whitespace-pre-wrap break-words text-xs text-foreground leading-relaxed'>
      {value && value.trim() !== '' ? value : '-'}
    </span>
  )
}

interface HybridRiskFieldProps {
  value: string | null | undefined
  canEdit: boolean
  isLocked: boolean
  placeholder: string
  rows?: number
  onChange: (value: string) => void
}

export function HybridRiskField({
  value,
  canEdit,
  isLocked,
  placeholder,
  rows = 2,
  onChange,
}: HybridRiskFieldProps) {
  if (!canEdit || isLocked) {
    return <ReadOnlyText value={value} />
  }

  return (
    <>
      <div className='print:hidden'>
        <Textarea
          rows={rows}
          value={value ?? ''}
          onChange={(e) => onChange(e.target.value)}
          placeholder={placeholder}
          className='text-xs min-h-[58px] resize-y'
        />
      </div>
      <div className='hidden print:block'>
        <ReadOnlyText value={value} />
      </div>
    </>
  )
}

interface KeterjadianControlProps {
  row: LaporanIkuItemRow
  canEdit: boolean
  isLocked: boolean
  onChange: (value: KeterjadianRisikoValue | '') => void
}

export function KeterjadianControl({
  row,
  canEdit,
  isLocked,
  onChange,
}: KeterjadianControlProps) {
  if (!canEdit || isLocked) {
    return row.keterjadian_risiko ? (
      <Badge
        variant={row.keterjadian_risiko === 'ya' ? 'destructive' : 'secondary'}
        className='text-[10px]'
      >
        {row.keterjadian_risiko === 'ya' ? 'Ya' : 'Tidak'}
      </Badge>
    ) : (
      <span className='text-muted-foreground text-xs'>-</span>
    )
  }

  return (
    <>
      <div className='print:hidden'>
        <Select
          value={row.keterjadian_risiko ?? 'none'}
          onValueChange={(val) =>
            onChange(val === 'none' ? '' : (val as KeterjadianRisikoValue))
          }
        >
          <SelectTrigger
            className='h-8 text-xs'
            aria-label={`Keterjadian risiko ${row.indikator}`}
          >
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
  )
}
