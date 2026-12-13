import { useMemo } from 'react'
import { useQuery } from '@tanstack/react-query'
import { create } from 'zustand'
import type { Opd } from '@/features/users/data/schema'
import { usePermissions } from '@/hooks/use-permissions'
import { usePeriodeStatus } from '@/hooks/use-periode-status'
import { opdService } from '@/services/opd-service'
import { useAuthStore } from '@/stores/auth-store'

const LEADERSHIP_TITLES = [
  'Bupati',
  'Wakil Bupati',
  'Sekda',
  'Sekretaris Daerah',
  'Pimpinan Daerah',
]

interface SurveiContextState {
  selectedOpdId: string | null
  setSelectedOpdId: (opdId: string | null) => void
}

export const useSurveiContextStore = create<SurveiContextState>()((set) => ({
  selectedOpdId: null,
  setSelectedOpdId: (selectedOpdId) => set({ selectedOpdId }),
}))

export function useSurveiContext() {
  const user = useAuthStore((state) => state.auth.user)
  const { hasRole, hasPermission } = usePermissions()

  const userRoles = useMemo(() => {
    if (Array.isArray(user?.roles)) return user.roles
    if (user?.role) return [user.role]
    return []
  }, [user])

  const isSuperadmin = hasRole('Superadmin')
  const isGlobalRole = userRoles.some((r) =>
    ['Superadmin', 'Administrator', 'Admin Office', 'Bapperida'].includes(r)
  )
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

  const isRegionalLeader = Boolean(
    (user?.jabatan && LEADERSHIP_TITLES.includes(user.jabatan)) ||
      (userRoles.includes('Executive') && !user?.opd_id)
  )
  const isKepalaOpd = Boolean(
    (userRoles.includes('Executive') || userRoles.includes('Kepala OPD')) &&
      Boolean(user?.opd_id) &&
      !isRegionalLeader &&
      !isGlobalRole &&
      !isAssignmentScoped
  )
  const isOpdRole = Boolean(
    (userRoles.includes('Operator OPD') || userRoles.includes('OPD')) &&
      !isGlobalRole &&
      !isAssignmentScoped
  )

  const isOpdLocked = isKepalaOpd || isOpdRole

  const { activePeriode, isLoading: isLoadingPeriode } = usePeriodeStatus()
  const selectedOpdId = useSurveiContextStore((state) => state.selectedOpdId)
  const setSelectedOpdId = useSurveiContextStore(
    (state) => state.setSelectedOpdId
  )

  const { data: opds = [], isLoading: isLoadingOpds } = useQuery({
    queryKey: ['survei', 'opds', isAssignmentScoped],
    queryFn: () =>
      opdService.getOpds({
        all: true,
        ...(isAssignmentScoped ? { assigned_only: true } : {}),
      }),
    enabled: !isOpdLocked,
    staleTime: 5 * 60 * 1000,
  })

  const userOpdId = user?.opd_id ? String(user.opd_id) : null
  const firstOpdId = opds.length > 0 ? String(opds[0].id) : null
  const validSelectedOpdId =
    selectedOpdId && opds.some((opd) => String(opd.id) === selectedOpdId)
      ? selectedOpdId
      : null
  const validUserOpdId =
    userOpdId && opds.some((opd) => String(opd.id) === userOpdId)
      ? userOpdId
      : null

  const effectiveOpdId = isOpdLocked
    ? userOpdId
    : (validSelectedOpdId ?? validUserOpdId ?? firstOpdId)

  const userOpd: Opd | null =
    !isOpdLocked && effectiveOpdId
      ? (opds.find((opd) => String(opd.id) === effectiveOpdId) ?? null)
      : user?.opd
        ? {
            id: user.opd.id,
            nama: user.opd.nama,
            kode: user.opd.kode,
            kategori: user.opd.kategori,
            kepala: user.opd.kepala ?? null,
            is_active: user.opd.is_active,
          }
        : null

  const effectiveOpdName = userOpd
    ? [userOpd.kode, userOpd.nama].filter(Boolean).join(' - ')
    : 'Perangkat Daerah Anda'

  return {
    user,
    isSuperadmin,
    isGlobalRole,
    isScopedAuditor,
    isScopedPengawas,
    isAssignmentScoped,
    isOpdLocked,
    opds,
    isLoadingOpds,
    selectedOpdId: effectiveOpdId,
    setSelectedOpdId,
    effectiveOpdId,
    effectiveOpdName,
    activePeriode,
    periodeId: activePeriode ? String(activePeriode.id) : null,
    isLoadingPeriode,
    hasPermission,
  }
}
