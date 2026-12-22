import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'
import { opdService } from '@/services/opd-service'
import { perencanaanService } from '@/services/perencanaan-service'
import { useAuthStore } from '@/stores/auth-store'
import { apiClient } from '@/lib/api-client'
import { ACTIVE_PERIODE_QUERY_KEY } from '@/hooks/use-periode-status'
import { useRisikoWizardStore } from '@/features/risiko/shared/risiko-wizard-store'

export function useMonitoringContext() {
  const user = useAuthStore((state) => state.auth.user)
  const { selectedOpdId, setSelectedOpdId } = useRisikoWizardStore()

  const userRoles = Array.isArray(user?.roles)
    ? user.roles
    : user?.role
      ? [user.role]
      : []
  const isGlobalRole =
    userRoles.some((r) =>
      ['Superadmin', 'Administrator', 'Admin Office', 'Bapperida'].includes(r)
    ) || Boolean(user?.permissions?.includes('settings.edit'))
  const isScopedPengawas = Boolean(
    (userRoles.includes('Koordinator Pengawas') ||
      userRoles.includes('Inspektorat')) &&
    !isGlobalRole
  )
  const isScopedAuditor = Boolean(
    (userRoles.includes('Evaluator / Reviewer') ||
      userRoles.includes('Auditor')) &&
    !isGlobalRole &&
    !isScopedPengawas
  )
  const isAssignmentScoped = isScopedAuditor || isScopedPengawas
  const isOpdRole = Boolean(
    user?.opd_id &&
    !isGlobalRole &&
    !isAssignmentScoped &&
    (userRoles.includes('Operator OPD') ||
      userRoles.includes('OPD') ||
      userRoles.includes('Executive') ||
      userRoles.includes('Kepala OPD'))
  )

  const { data: activePeriode, isLoading: isLoadingPeriode } = useQuery({
    queryKey: ACTIVE_PERIODE_QUERY_KEY,
    queryFn: () => perencanaanService.getActivePeriode(),
    enabled: Boolean(user),
    staleTime: 5 * 60 * 1000,
  })

  const years = useQuery({
    queryKey: ['monitoring-context', user?.id, activePeriode?.id],
    queryFn: () => getContext(),
    enabled: Boolean(user && !isOpdRole && activePeriode),
  })
  const evaluationId = years.data?.evaluation_period?.id
  const { data: opdsData = [], isLoading: isLoadingOpds } = useQuery({
    queryKey: [
      'opds',
      'all-for-monitoring',
      user?.id,
      evaluationId,
      isAssignmentScoped,
    ],
    queryFn: () =>
      opdService.getOpds({
        all: true,
        periode_penilaian_id: evaluationId,
        ...(isAssignmentScoped ? { assigned_only: true } : {}),
      }),
    enabled: !isOpdRole && Boolean(user && evaluationId),
    staleTime: 5 * 60 * 1000,
  })

  const opds = useMemo(
    () => (Array.isArray(opdsData) ? opdsData : []),
    [opdsData]
  )

  const effectiveOpdId = isOpdRole
    ? String(user?.opd_id || '')
    : selectedOpdId && opds.some((o) => String(o.id) === String(selectedOpdId))
      ? selectedOpdId
      : opds[0]?.id
        ? String(opds[0].id)
        : ''

  const result = useQuery({
    queryKey: [
      'monitoring-context',
      user?.id,
      activePeriode?.id,
      effectiveOpdId,
    ],
    queryFn: () => getContext(effectiveOpdId),
    enabled: Boolean(user && activePeriode && effectiveOpdId),
    refetchInterval: 60000,
  })
  const context = result.data ?? years.data
  const stale = Boolean(
    context && activePeriode?.id !== context.active_period?.id
  )
  const failed = result.isError || years.isError
  return {
    isOpdRole,
    opds,
    effectiveOpdId,
    setSelectedOpdId,
    activePeriode,
    evaluation: stale || failed ? null : context?.evaluation_period,
    permissions: stale || failed ? undefined : result.data?.permissions,
    context,
    stale,
    failed,
    isLoading:
      isLoadingPeriode || years.isLoading || isLoadingOpds || result.isLoading,
  }
}
type Year = { id: string; tahun_penilaian: number }
interface MonitoringContext {
  active_period: Year | null
  evaluation_period: Year | null
  submission: { status: string | null; is_approved: boolean }
  status: string
  schedule: {
    start: string | null
    end: string | null
    extended_until: string | null
  }
  permissions: {
    edit_form_9: boolean
    create_form_10: boolean
    edit_form_10: boolean
    delete_form_10: boolean
  }
}
async function getContext(opd_id?: string) {
  const { data } = await apiClient.get<{ data: MonitoringContext }>(
    '/risiko/monitoring/context',
    { params: { opd_id } }
  )
  return data.data
}
