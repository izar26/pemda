import { useQuery } from '@tanstack/react-query'
import { create } from 'zustand'
import type { Opd } from '@/features/users/data/schema'
import { usePermissions } from '@/hooks/use-permissions'
import { usePeriodeStatus } from '@/hooks/use-periode-status'
import { opdService } from '@/services/opd-service'
import { useAuthStore } from '@/stores/auth-store'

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
  const isSuperadmin = hasRole('Superadmin')
  const isOpdLocked = !isSuperadmin

  const { activePeriode, isLoading: isLoadingPeriode } = usePeriodeStatus()
  const selectedOpdId = useSurveiContextStore((state) => state.selectedOpdId)
  const setSelectedOpdId = useSurveiContextStore(
    (state) => state.setSelectedOpdId
  )

  const { data: opds = [], isLoading: isLoadingOpds } = useQuery({
    queryKey: ['survei', 'opds'],
    queryFn: () => opdService.getOpds({ all: true }),
    enabled: isSuperadmin,
    staleTime: 5 * 60 * 1000,
  })

  const userOpdId = user?.opd_id ? String(user.opd_id) : null
  const firstOpdId = opds.length > 0 ? String(opds[0].id) : null
  const validSelectedOpdId =
    selectedOpdId && opds.some((opd) => String(opd.id) === selectedOpdId)
      ? selectedOpdId
      : null

  const effectiveOpdId = isSuperadmin
    ? (validSelectedOpdId ?? userOpdId ?? firstOpdId)
    : userOpdId

  const userOpd: Opd | null =
    isSuperadmin && effectiveOpdId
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
