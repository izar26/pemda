import { createFileRoute, redirect } from '@tanstack/react-router'
import { LaporanRisikoSeluruhOpdFeature } from '@/features/laporan-risiko-pemda'
import { useAuthStore } from '@/stores/auth-store'

export const Route = createFileRoute(
  '/_authenticated/laporan-risiko-seluruh-opd/'
)({
  beforeLoad: () => {
    const user = useAuthStore.getState().auth.user
    const permissions = user?.permissions ?? []
    const isSuperadmin =
      (user?.roles?.includes('Superadmin') || user?.role === 'Superadmin') ??
      false
    const hasAccess =
      isSuperadmin || permissions.includes('laporan_risiko_pemda.view')

    if (!hasAccess) {
      throw redirect({
        to: '/errors/$error',
        params: { error: 'forbidden' },
      })
    }
  },
  component: LaporanRisikoSeluruhOpdFeature,
})
