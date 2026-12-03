import { createFileRoute, redirect } from '@tanstack/react-router'
import { KejadianRisikoPage } from '@/features/risiko/kejadian-risiko'
import { useAuthStore } from '@/stores/auth-store'

export const Route = createFileRoute(
  '/_authenticated/pemantauan/kejadian-risiko/'
)({
  beforeLoad: () => {
    const user = useAuthStore.getState().auth.user
    if (
      !user?.roles?.includes('Superadmin') &&
      user?.role !== 'Superadmin' &&
      !user?.permissions?.includes('kejadian_risiko.view')
    ) {
      throw redirect({ to: '/errors/$error', params: { error: 'forbidden' } })
    }
  },
  component: () => <KejadianRisikoPage />,
})
