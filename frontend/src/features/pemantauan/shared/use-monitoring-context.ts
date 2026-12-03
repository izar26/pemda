import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'
import { resolvePeriodeTimePhase } from '@/hooks/use-periode-status'
import { opdService } from '@/services/opd-service'
import { pengajuanRisikoService } from '@/services/pengajuan-risiko-service'
import { perencanaanService } from '@/services/perencanaan-service'
import { useRisikoWizardStore } from '@/features/risiko/shared/risiko-wizard-store'
import { useAuthStore } from '@/stores/auth-store'

export function useMonitoringContext() {
  const user = useAuthStore((state) => state.auth.user)
  const { selectedOpdId, setSelectedOpdId } = useRisikoWizardStore()

  const userRoles = Array.isArray(user?.roles)
    ? user.roles
    : user?.role
      ? [user.role]
      : []
  const isSuperadmin =
    userRoles.includes('Superadmin') ||
    userRoles.includes('Administrator') ||
    user?.permissions?.includes('settings.edit')
  const isOpdRole = Boolean(
    user?.opd_id &&
      (userRoles.includes('Operator OPD') ||
        userRoles.includes('OPD') ||
        (!isSuperadmin && !userRoles.includes('Admin Office')))
  )

  const { data: opdsData = [], isLoading: isLoadingOpds } = useQuery({
    queryKey: ['opds', 'all-for-monitoring'],
    queryFn: () => opdService.getOpds({ all: true }),
    enabled: !isOpdRole && Boolean(user),
    staleTime: 5 * 60 * 1000,
  })

  const opds = useMemo(
    () => (Array.isArray(opdsData) ? opdsData : []),
    [opdsData]
  )

  const effectiveOpdId = isOpdRole
    ? String(user?.opd_id || '')
    : selectedOpdId || (opds[0]?.id ? String(opds[0].id) : '')

  const { data: activePeriode, isLoading: isLoadingPeriode } = useQuery({
    queryKey: ['periode', 'active'],
    queryFn: () => perencanaanService.getActivePeriode(),
    enabled: Boolean(user),
    staleTime: 5 * 60 * 1000,
  })

  const {
    data: readiness,
    isLoading: isLoadingReadiness,
    refetch: refetchReadiness,
  } = useQuery({
    queryKey: [
      'risiko-pengajuan-readiness',
      effectiveOpdId,
      activePeriode?.id,
    ],
    queryFn: () =>
      pengajuanRisikoService.getReadiness({
        opd_id: effectiveOpdId,
        periode_penilaian_id: activePeriode?.id,
      }),
    enabled:
      Boolean(user) && Boolean(effectiveOpdId) && Boolean(activePeriode?.id),
    staleTime: 0,
  })

  const activePeriodePhase = resolvePeriodeTimePhase(activePeriode)
  const isPeriodeExpired = Boolean(
    readiness?.is_periode_kadaluarsa ??
      (activePeriode && activePeriodePhase === 'kadaluarsa')
  )
  const isPeriodeTolerance = Boolean(
    readiness?.is_masa_toleransi ??
      (activePeriode && activePeriodePhase === 'toleransi')
  )

  const submissionStatus = readiness?.status || 'draft'
  const isApprovedByPengawas = Boolean(
    readiness?.is_pengajuan_approved ?? submissionStatus === 'approved'
  )

  const canMutateData = Boolean(
    activePeriode &&
      effectiveOpdId &&
      isApprovedByPengawas &&
      !isPeriodeExpired
  )

  return {
    user,
    isOpdRole,
    opds,
    effectiveOpdId,
    setSelectedOpdId,
    activePeriode,
    readiness,
    submissionStatus,
    isApprovedByPengawas,
    isPeriodeExpired,
    isPeriodeTolerance,
    canMutateData,
    isLoading: isLoadingPeriode || (!isOpdRole && isLoadingOpds) || isLoadingReadiness,
    refetchContext: refetchReadiness,
  }
}
