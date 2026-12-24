import { authService } from '@/services/auth-service'
import { expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { EmailChangeForm } from './email-change-form'

vi.mock('@/services/auth-service', () => ({
  authService: {
    changeEmail: vi.fn().mockResolvedValue({ email: 'new@example.org' }),
  },
}))

it('changes the superadmin email directly with current password verification', async () => {
  const verified = vi.fn()
  const view = await render(<EmailChangeForm onVerified={verified} />)
  await view.getByText('Ubah email login').click()
  await view.getByLabelText('Email baru').fill('NEW@example.org')
  await view.getByLabelText('Kata sandi saat ini').fill('test-password')
  await view.getByText('Simpan email baru').click()
  expect(authService.changeEmail).toHaveBeenCalledWith(
    'new@example.org',
    'test-password'
  )
  expect(verified).toHaveBeenCalledWith({ email: 'new@example.org' })
})
