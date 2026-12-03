import { createFileRoute, redirect } from '@tanstack/react-router'
import { PemantauanPengendalianPage } from '@/features/risiko/pemantauan-pengendalian'
import { useAuthStore } from '@/stores/auth-store'

export const Route = createFileRoute(
  '/_authenticated/pemantauan/pengendalian/'
)({
  beforeLoad: () => {
    const user = useAuthStore.getState().auth.user
    if (
      !user?.roles?.includes('Superadmin') &&
      user?.role !== 'Superadmin' &&
      !user?.permissions?.includes('pemantauan_pengendalian.view')
    ) {
      throw redirect({ to: '/errors/$error', params: { error: 'forbidden' } })
    }
  },
  component: () => <PemantauanPengendalianPage />,
})
