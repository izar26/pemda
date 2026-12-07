import { createFileRoute, redirect } from '@tanstack/react-router'
import { ProgresOpdFeature } from '@/features/progres-opd'
import { useAuthStore } from '@/stores/auth-store'

export const Route = createFileRoute('/_authenticated/progres-opd/')({
  beforeLoad: () => {
    const user = useAuthStore.getState().auth.user
    const permissions = user?.permissions ?? []
    const isSuperadmin =
      (user?.roles?.includes('Superadmin') || user?.role === 'Superadmin') ??
      false
    const hasAccess = isSuperadmin || permissions.includes('progres_opd.view')

    if (!hasAccess) {
      throw redirect({
        to: '/errors/$error',
        params: { error: 'forbidden' },
      })
    }
  },
  component: ProgresOpdFeature,
})
