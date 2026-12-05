import { useQuery } from '@tanstack/react-query'
import { perencanaanService } from '@/services/perencanaan-service'
import type { PeriodePenilaianItem, PeriodeTimePhase } from '@/types/perencanaan'

export const ACTIVE_PERIODE_QUERY_KEY = [
  'perencanaan',
  'periode',
  'active',
] as const

export function resolvePeriodeTimePhase(
  periode?: Pick<
    PeriodePenilaianItem,
    | 'status'
    | 'tanggal_akhir'
    | 'tanggal_perpanjangan'
    | 'fase_waktu'
    | 'is_masa_toleransi'
    | 'is_kadaluarsa'
    | 'sisa_hari'
    | 'sisa_hari_toleransi'
  > | null
): PeriodeTimePhase {
  if (!periode) return 'normal'
  if (periode.fase_waktu) return periode.fase_waktu
  if (periode.is_masa_toleransi) return 'toleransi'
  if (periode.is_kadaluarsa) return 'kadaluarsa'

  if (
    periode.sisa_hari !== null &&
    periode.sisa_hari !== undefined &&
    periode.sisa_hari < 0
  ) {
    if (
      periode.tanggal_perpanjangan &&
      (periode.sisa_hari_toleransi === undefined ||
        periode.sisa_hari_toleransi === null ||
        periode.sisa_hari_toleransi >= 0)
    ) {
      return 'toleransi'
    }
    return 'kadaluarsa'
  }

  return 'normal'
}

export function formatPeriodeDateId(dateStr?: string | null): string {
  if (!dateStr) return '-'
  const parts = dateStr.split('-')
  if (parts.length !== 3) return dateStr
  const [year, month, day] = parts
  const months = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
  ]
  const monthIdx = parseInt(month, 10) - 1
  return `${parseInt(day, 10)} ${months[monthIdx] || month} ${year}`
}

export function usePeriodeStatus(
  overridePeriode?: PeriodePenilaianItem | null
) {
  const { data: fetchedPeriode, isLoading } = useQuery({
    queryKey: ACTIVE_PERIODE_QUERY_KEY,
    queryFn: () => perencanaanService.getActivePeriode(),
    staleTime: 5 * 60 * 1000,
    enabled: overridePeriode === undefined,
  })

  const activePeriode =
    overridePeriode !== undefined ? overridePeriode : (fetchedPeriode ?? null)

  const faseWaktu = resolvePeriodeTimePhase(activePeriode)
  const isTolerance = Boolean(activePeriode && faseWaktu === 'toleransi')
  const isExpired = Boolean(activePeriode && faseWaktu === 'kadaluarsa')
  const hasScheduledExtension = Boolean(
    activePeriode &&
      faseWaktu === 'normal' &&
      activePeriode.tanggal_perpanjangan
  )
  const effectiveDeadline =
    activePeriode?.batas_akhir_efektif ??
    activePeriode?.tanggal_perpanjangan ??
    activePeriode?.tanggal_akhir ??
    null
  const sisaHariEfektif =
    activePeriode?.sisa_hari_efektif ??
    activePeriode?.sisa_hari_toleransi ??
    activePeriode?.sisa_hari ??
    null

  return {
    activePeriode,
    isLoading,
    faseWaktu,
    isTolerance,
    isExpired,
    hasScheduledExtension,
    effectiveDeadline,
    sisaHariEfektif,
  }
}
