import { createFileRoute, redirect } from '@tanstack/react-router'

export const Route = createFileRoute('/_authenticated/risiko/identifikasi-pemda/')({
  beforeLoad: () => {
    throw redirect({ to: '/risiko/identifikasi-opd' })
  },
})
