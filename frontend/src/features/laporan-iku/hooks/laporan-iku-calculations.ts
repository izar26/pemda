import type {
  LaporanIkuItemRow,
  LaporanIkuRiskOption,
  LaporanIkuSummary,
} from '@/types/laporan-iku'
import type {
  LaporanIkuFilterCounts,
  LaporanIkuStatusFilter,
} from '../components/laporan-iku-toolbar'

export function parseNumericValue(value: string | null | undefined): number | null {
  if (!value) return null
  let clean = value.replace(/[%\s]/g, '').trim()
  if (!clean) return null

  if (clean.includes(',') && clean.includes('.')) {
    const lastComma = clean.lastIndexOf(',')
    const lastDot = clean.lastIndexOf('.')
    if (lastComma > lastDot) {
      clean = clean.replace(/\./g, '').replace(',', '.')
    } else {
      clean = clean.replace(/,/g, '')
    }
  } else if (clean.includes(',')) {
    clean = /^-?\d+,\d{1,2}$/.test(clean)
      ? clean.replace(',', '.')
      : clean.replace(/,/g, '')
  }

  const parsed = Number(clean)
  return Number.isFinite(parsed) ? parsed : null
}

export function computeRowCapaian(
  target: string | null,
  realisasi: string | null,
  fallbackPersen: number,
  fallbackHasCapaian: boolean,
  fallbackStatus: string | null
): {
  capaian_persen: number
  has_capaian: boolean
  status_capaian: string | null
} {
  const targetNum = parseNumericValue(target)
  const realisasiNum = parseNumericValue(realisasi)

  if (targetNum !== null && realisasiNum !== null) {
    const capaian =
      targetNum > 0 ? Math.round((realisasiNum / targetNum) * 10000) / 100 : 0
    return {
      capaian_persen: capaian,
      has_capaian: true,
      status_capaian: capaian >= 100 ? 'Tercapai' : 'Belum Tercapai',
    }
  }

  if (realisasi && realisasi.trim() !== '' && fallbackHasCapaian) {
    return {
      capaian_persen: fallbackPersen,
      has_capaian: true,
      status_capaian: fallbackPersen >= 100 ? 'Tercapai' : 'Belum Tercapai',
    }
  }

  return {
    capaian_persen: 0,
    has_capaian: false,
    status_capaian: fallbackStatus,
  }
}

export function computeFilterCounts(
  rows: LaporanIkuItemRow[]
): LaporanIkuFilterCounts {
  let filled = 0
  let unfilled = 0
  let unachieved = 0
  let riskOccurred = 0

  for (const row of rows) {
    const hasRealisasi = Boolean(row.realisasi && row.realisasi.trim() !== '')
    if (hasRealisasi) {
      filled++
    } else {
      unfilled++
    }
    if (hasRealisasi && row.status_capaian === 'Belum Tercapai') {
      unachieved++
    }
    if (row.keterjadian_risiko === 'ya') {
      riskOccurred++
    }
  }

  return {
    all: rows.length,
    unfilled,
    unachieved,
    risk_occurred: riskOccurred,
    filled,
  }
}

export function filterLaporanIkuRows(
  rows: LaporanIkuItemRow[],
  searchQuery: string,
  statusFilter: LaporanIkuStatusFilter
): LaporanIkuItemRow[] {
  const query = searchQuery.trim().toLowerCase()

  return rows.filter((row) => {
    if (statusFilter === 'unfilled') {
      if (row.realisasi && row.realisasi.trim() !== '') return false
    } else if (statusFilter === 'unachieved') {
      if (
        !(
          row.realisasi &&
          row.realisasi.trim() !== '' &&
          row.status_capaian === 'Belum Tercapai'
        )
      ) {
        return false
      }
    } else if (statusFilter === 'risk_occurred') {
      if (row.keterjadian_risiko !== 'ya') return false
    }

    if (!query) return true
    return [
      row.indikator,
      row.kode_indikator || '',
      row.sasaran,
      row.risiko_teridentifikasi || '',
    ].some((field) => field.toLowerCase().includes(query))
  })
}

export function computeLiveSummary(rows: LaporanIkuItemRow[]): LaporanIkuSummary {
  const total = rows.length
  const tercapai = rows.filter(
    (row) => row.has_capaian && row.capaian_persen >= 100
  ).length
  const terjadi = rows.filter((row) => row.keterjadian_risiko === 'ya').length
  const tidakTerjadi = rows.filter(
    (row) => row.keterjadian_risiko === 'tidak'
  ).length

  return {
    total_iku: total,
    iku_tercapai: tercapai,
    risiko_terjadi: terjadi,
    risiko_tidak_terjadi: tidakTerjadi,
  }
}

export function applySelectedRiskOptionToRow(
  row: LaporanIkuItemRow,
  matched: LaporanIkuRiskOption | undefined
): LaporanIkuItemRow {
  const clearSynced = <
    T extends
      | 'dampak_iku'
      | 'pengendalian_dilaksanakan'
      | 'rencana_tindak_lanjut'
      | 'pic_batas_waktu',
  >(
    field: T
  ) => (row.source_locks?.[field] ? null : row[field])

  if (!matched) {
    return {
      ...row,
      risk_source_type: null,
      risk_item_id: null,
      is_auto_linked_risk: false,
      risiko_teridentifikasi: null,
      keterjadian_risiko: row.source_locks?.keterjadian
        ? null
        : row.keterjadian_risiko,
      keterjadian_source: row.source_locks?.keterjadian
        ? null
        : row.keterjadian_source,
      uraian_keterjadian: row.source_locks?.keterjadian
        ? null
        : row.uraian_keterjadian,
      dampak_iku: clearSynced('dampak_iku'),
      pengendalian_dilaksanakan: clearSynced('pengendalian_dilaksanakan'),
      rencana_tindak_lanjut: clearSynced('rencana_tindak_lanjut'),
      pic_batas_waktu: clearSynced('pic_batas_waktu'),
      source_locks: {
        keterjadian: false,
        dampak_iku: false,
        pengendalian_dilaksanakan: false,
        rencana_tindak_lanjut: false,
        pic_batas_waktu: false,
      },
    }
  }

  const hasForm10Event = Boolean(matched.has_form10_quarter_event)
  const nextKeterjadian = hasForm10Event
    ? 'ya'
    : matched.default_keterjadian === 'tidak' && !row.keterjadian_risiko
      ? 'tidak'
      : row.source_locks?.keterjadian
        ? null
        : row.keterjadian_risiko

  const nextKeterjadianSource = hasForm10Event
    ? ('form_10' as const)
    : matched.default_keterjadian === 'tidak' && !row.keterjadian_risiko
      ? ('form_10_nihil' as const)
      : row.source_locks?.keterjadian
        ? null
        : row.keterjadian_source

  const nextUraianKeterjadian = hasForm10Event
    ? (matched.default_uraian_keterjadian ?? null)
    : row.source_locks?.keterjadian
      ? null
      : row.uraian_keterjadian

  return {
    ...row,
    risk_source_type: matched.source_type,
    risk_item_id: matched.risk_item_id,
    is_auto_linked_risk: false,
    risiko_teridentifikasi: matched.label,
    keterjadian_risiko: nextKeterjadian,
    keterjadian_source: nextKeterjadianSource,
    uraian_keterjadian: nextUraianKeterjadian,
    dampak_iku: matched.default_dampak ?? clearSynced('dampak_iku'),
    pengendalian_dilaksanakan:
      matched.default_pengendalian ??
      clearSynced('pengendalian_dilaksanakan'),
    rencana_tindak_lanjut:
      matched.default_rencana_tindak_lanjut ??
      clearSynced('rencana_tindak_lanjut'),
    pic_batas_waktu:
      matched.default_pic_batas_waktu ?? clearSynced('pic_batas_waktu'),
    source_locks: {
      keterjadian: hasForm10Event,
      dampak_iku: Boolean(matched.default_dampak),
      pengendalian_dilaksanakan: Boolean(matched.default_pengendalian),
      rencana_tindak_lanjut: Boolean(matched.default_rencana_tindak_lanjut),
      pic_batas_waktu: Boolean(matched.default_pic_batas_waktu),
    },
  }
}
