import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import {
  ACTIVE_PERIODE_QUERY_KEY,
  usePeriodeOptions,
} from '@/hooks/use-periode-status'
import { opdService } from '@/services/opd-service'
import { perencanaanService } from '@/services/perencanaan-service'
import { useAuthStore } from '@/stores/auth-store'
import type { PeriodeOptionItem } from '@/types/perencanaan'

export type PendingContextSwitch =
  | { type: 'opd'; value: string }
  | { type: 'triwulan'; value: number }
  | { type: 'tahun'; value: number }
  | null

const LEADERSHIP_TITLES = [
  'Bupati',
  'Wakil Bupati',
  'Sekda',
  'Sekretaris Daerah',
  'Pimpinan Daerah',
]

export function useLaporanIkuScope() {
  const user = useAuthStore((s) => s.auth.user)
  const userRoles = useMemo(() => {
    if (Array.isArray(user?.roles)) return user.roles
    if (user?.role) return [user.role]
    return []
  }, [user])

  const isGlobalRole = userRoles.some((r) =>
    [
      'Superadmin',
      'Administrator',
      'Admin Office',
      'Bapperida',
      'Koordinator Pengawas',
      'Inspektorat',
    ].includes(r)
  )

  const isScopedAuditor = Boolean(
    (userRoles.includes('Evaluator / Reviewer') ||
      userRoles.includes('Auditor')) &&
      !isGlobalRole
  )

  const isRegionalLeader = Boolean(
    (user?.jabatan && LEADERSHIP_TITLES.includes(user.jabatan)) ||
      (userRoles.includes('Executive') && !user?.opd_id)
  )

  const isKepalaOpd = Boolean(
    (userRoles.includes('Executive') || userRoles.includes('Kepala OPD')) &&
      Boolean(user?.opd_id) &&
      !isRegionalLeader &&
      !isGlobalRole &&
      !isScopedAuditor
  )

  const isOpdRole = Boolean(
    (userRoles.includes('Operator OPD') || userRoles.includes('OPD')) &&
      !isGlobalRole &&
      !isScopedAuditor
  )

  const isOpdLocked = isKepalaOpd || isOpdRole

  const [selectedOpdId, setSelectedOpdId] = useState<string>(
    user?.opd_id ? String(user.opd_id) : 'all'
  )
  const [selectedTahun, setSelectedTahun] = useState<number | undefined>(
    undefined
  )
  const [triwulan, setTriwulan] = useState<number>(1)
  const [pendingSwitch, setPendingSwitch] =
    useState<PendingContextSwitch>(null)

  const { data: activePeriode } = useQuery({
    queryKey: ACTIVE_PERIODE_QUERY_KEY,
    queryFn: () => perencanaanService.getActivePeriode(),
    staleTime: 5 * 60 * 1000,
  })

  const { periodeOptions: rawPeriodeOptions, isLoading: isLoadingPeriodes } =
    usePeriodeOptions(undefined, activePeriode)

  const { data: opdListResp, isLoading: isLoadingOpds } = useQuery({
    queryKey: ['opds', 'all-for-laporan-iku', isScopedAuditor],
    queryFn: () =>
      opdService.getOpds({
        all: true,
        ...(isScopedAuditor ? { assigned_only: true } : {}),
      }),
    enabled: !isOpdLocked,
    staleTime: 5 * 60 * 1000,
  })

  const actualOpdCount = useMemo(() => {
    if (isOpdLocked || !Array.isArray(opdListResp)) return 0
    return opdListResp.length
  }, [isOpdLocked, opdListResp])

  const opdOptions = useMemo(() => {
    if (isOpdLocked || !Array.isArray(opdListResp) || opdListResp.length === 0) {
      return []
    }
    return [
      { value: 'all', label: 'Semua Perangkat Daerah (OPD)' },
      ...opdListResp.map((opd) => ({
        value: String(opd.id),
        label: opd.nama,
      })),
    ]
  }, [isOpdLocked, opdListResp])

  const effectiveOpdId = isOpdLocked
    ? user?.opd_id
      ? String(user.opd_id)
      : ''
    : (selectedOpdId && opdOptions.some((o) => o.value === selectedOpdId)
        ? selectedOpdId
        : opdOptions[0]?.value) || ''

  const isAllOpd = !isOpdLocked && effectiveOpdId === 'all'

  const selectedOpdName = isOpdLocked
    ? user?.opd?.nama || 'Perangkat Daerah Anda'
    : opdOptions.find((o) => o.value === effectiveOpdId)?.label ||
      user?.opd?.nama ||
      'Perangkat Daerah'

  const activeTahun = activePeriode?.tahun_penilaian
  const resolvedTahun = selectedTahun ?? activeTahun

  function resolvePeriodeOptions(serverPeriodes?: PeriodeOptionItem[]) {
    if (rawPeriodeOptions.length > 0) return rawPeriodeOptions
    return serverPeriodes ?? []
  }

  function applyContextSwitch(next: NonNullable<PendingContextSwitch>) {
    if (next.type === 'opd') {
      setSelectedOpdId(next.value)
    } else if (next.type === 'tahun') {
      setSelectedTahun(next.value)
    } else {
      setTriwulan(next.value)
    }
  }

  return {
    isOpdLocked,
    isScopedAuditor,
    isAllOpd,
    effectiveOpdId,
    selectedOpdName,
    opdOptions,
    actualOpdCount,
    isLoadingOpds,
    triwulan,
    activePeriode,
    activeTahun,
    resolvedTahun,
    isLoadingPeriodes,
    resolvePeriodeOptions,
    pendingSwitch,
    setPendingSwitch,
    setSelectedOpdId,
    setSelectedTahun,
    setTriwulan,
    applyContextSwitch,
  }
}
