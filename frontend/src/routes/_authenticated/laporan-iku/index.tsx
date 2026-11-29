import { createFileRoute, redirect } from '@tanstack/react-router'
import { LaporanIkuFeature } from '@/features/laporan-iku'
import { useAuthStore } from '@/stores/auth-store'

export const Route = createFileRoute('/_authenticated/laporan-iku/')({
  beforeLoad: () => {
    const user = useAuthStore.getState().auth.user
    const permissions = user?.permissions ?? []
    const isSuperadmin =
      (user?.roles?.includes('Superadmin') || user?.role === 'Superadmin') ??
      false
    const hasAccess =
      isSuperadmin ||
      permissions.includes('laporan_iku.view') ||
      permissions.includes('laporan.view') ||
      permissions.includes('konteks_risiko.view') ||
      permissions.includes('tujuan.view')
    if (!hasAccess) {
      throw redirect({
        to: '/errors/$error',
        params: { error: 'forbidden' },
      })
    }
  },
  component: LaporanIkuFeature,
})
