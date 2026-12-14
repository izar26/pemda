import { afterEach, describe, expect, it } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import { useAuthStore } from '@/stores/auth-store'
import type { AuthUser } from '@/types/auth'
import { OpdBadge } from './opd-badge'

function createUser(opd: AuthUser['opd']): AuthUser {
  return {
    id: 'user-1',
    name: 'Operator OPD',
    email: 'operator@pemda.go.id',
    nip: '199001012015011001',
    phone: null,
    opd_id: opd?.id ?? null,
    opd,
    role: 'Operator',
    roles: ['Operator'],
    permissions: [],
    status: 'active',
    two_factor_enabled: false,
  }
}

describe('OpdBadge', () => {
  afterEach(() => {
    useAuthStore.getState().auth.reset()
  })

  it('renders only the OPD code and shows the full name on hover', async () => {
    useAuthStore.getState().auth.setUser(
      createUser({
        id: 'opd-dinkes',
        nama: 'Dinas Kesehatan',
        kode: 'DINKES',
        kategori: 'Dinas',
        is_active: true,
      })
    )

    const screen = await render(<OpdBadge />)

    await expect.element(screen.getByText('DINKES')).toBeVisible()
    await expect
      .element(screen.getByLabelText('DINKES - Dinas Kesehatan'))
      .toBeVisible()
    expect(screen.getByText('Dinas Kesehatan').query()).toBeNull()

    await userEvent.hover(screen.getByLabelText('DINKES - Dinas Kesehatan'))

    await expect.element(screen.getByRole('tooltip')).toHaveTextContent(
      'DINKES - Dinas Kesehatan'
    )
  })

  it('falls back to the OPD name when the code is empty', async () => {
    useAuthStore.getState().auth.setUser(
      createUser({
        id: 'opd-bapperida',
        nama: 'Bapperida',
        kode: '',
        kategori: 'Badan',
        is_active: true,
      })
    )

    const screen = await render(<OpdBadge />)

    await expect.element(screen.getByText('BAPPERIDA')).toBeVisible()
    await expect.element(screen.getByLabelText('Bapperida')).toBeVisible()
  })

  it('renders nothing when the user has no OPD', async () => {
    useAuthStore.getState().auth.setUser(createUser(null))

    const screen = await render(<OpdBadge />)

    expect(screen.container.textContent).toBe('')
    expect(document.querySelector('[data-slot="separator"]')).toBeNull()
  })
})
