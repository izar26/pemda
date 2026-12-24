import { authService } from '@/services/auth-service'
import { expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { EmailChangeForm } from './email-change-form'

vi.mock('@/services/auth-service', () => ({
  authService: {
    requestEmailChange: vi.fn(),
    confirmEmailChange: vi.fn().mockResolvedValue({ email: 'new@example.org' }),
  },
}))

it('updates the profile only after verification and clears the password field', async () => {
  const verified = vi.fn()
  const view = await render(<EmailChangeForm onVerified={verified} />)
  await view.getByText('Ubah email login').click()
  await view.getByLabelText('Email baru').fill('NEW@example.org')
  await view.getByLabelText('Kata sandi saat ini').fill('test-password')
  await view.getByText('Kirim kode').click()
  expect(authService.requestEmailChange).toHaveBeenCalledWith(
    'new@example.org',
    'test-password'
  )
  expect(verified).not.toHaveBeenCalled()
  await expect
    .element(view.getByLabelText('Kata sandi saat ini'))
    .not.toBeInTheDocument()
  await view.getByLabelText('Kode verifikasi').fill('12345678')
  await view.getByText('Verifikasi dan simpan').click()
  expect(authService.confirmEmailChange).toHaveBeenCalledWith(
    'new@example.org',
    '12345678'
  )
  expect(verified).toHaveBeenCalledWith({ email: 'new@example.org' })
})
