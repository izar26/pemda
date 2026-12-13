import type {
  SurveiCeeGroup,
  SurveiCeeJawaban,
  SurveiHasilCee,
  SurveiSummaryItem,
} from '@/types/survei'

export function calculateMode(values: (number | null)[]): number | null {
  const counts = new Map<number, number>()
  const firstSeen = new Map<number, number>()

  values.forEach((value) => {
    if (value === null) return
    counts.set(value, (counts.get(value) ?? 0) + 1)
    if (!firstSeen.has(value)) {
      firstSeen.set(value, firstSeen.size)
    }
  })

  if (counts.size === 0) return null

  let bestValue: number | null = null
  let bestCount = 0
  let bestOrder = Number.POSITIVE_INFINITY

  counts.forEach((count, value) => {
    const order = firstSeen.get(value) ?? Number.POSITIVE_INFINITY
    if (count > bestCount || (count === bestCount && order < bestOrder)) {
      bestValue = value
      bestCount = count
      bestOrder = order
    }
  })

  return bestValue
}

export function calculateCompleteMode(
  values: (number | null)[]
): number | null {
  if (values.some((value) => value === null)) return null
  return calculateMode(values)
}

export function hasilFromModus(modus: number | null): SurveiHasilCee | null {
  if (modus === null) return null
  return modus > 2 ? 'Memadai' : 'Tidak Memadai'
}

export function buildSummary(
  rows: SurveiCeeJawaban[],
  groups: SurveiCeeGroup[]
): SurveiSummaryItem[] {
  const byNomor = new Map(rows.map((row) => [row.nomor, row]))

  return groups.map((group) => {
    const nomorList = group.questions.map((question) => question.nomor)
    const hasilList = nomorList.map(
      (nomor) => byNomor.get(nomor)?.hasil ?? null
    )

    if (hasilList.some((hasil) => hasil === null)) {
      return { kode: group.kode, label: group.label, hasil: 'Belum Lengkap' }
    }

    const allMemadai = hasilList.every((hasil) => hasil === 'Memadai')

    return {
      kode: group.kode,
      label: group.label,
      hasil: allMemadai ? 'Memadai' : 'Tidak Memadai',
    }
  })
}
