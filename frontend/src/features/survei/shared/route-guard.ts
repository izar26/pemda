import { redirect } from '@tanstack/react-router'
import { useAuthStore } from '@/stores/auth-store'

export const SURVEI_PERMISSIONS = {
  cee: 'survei_1a.view',
  kelemahan: 'survei_1b.view',
  simpulan: 'survei_1c.view',
} as const

export function requireSurveiAccess(permission: string): void {
  const user = useAuthStore.getState().auth.user
  const permissions = user?.permissions ?? []
  const isSuperadmin =
    (user?.roles?.includes('Superadmin') || user?.role === 'Superadmin') ??
    false

  if (!isSuperadmin && !permissions.includes(permission)) {
    throw redirect({
      to: '/errors/$error',
      params: { error: 'forbidden' },
    })
  }
}
