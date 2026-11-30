import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import '@/styles/index.css'
import { forceDeleteService } from '@/services/force-delete-service'
import { useAuthStore } from '@/stores/auth-store'
import type { OpdItem } from '@/types/opd'
import { OpdDialogs } from './opd-dialogs'
import { OpdProvider, useOpd } from './opd-provider'

vi.mock('@/services/force-delete-service', () => ({
  forceDeleteService: {
    getImpact: vi.fn(),
    execute: vi.fn(),
  },
}))

const sampleOpdWithUsers: OpdItem = {
  id: 'opd-test-123',
  nama: 'Dinas Komunikasi dan Informatika',
  kode: 'OPD-KOMINFO',
  kategori: 'Dinas',
  kepala: 'Kepala Dinas Uji',
  urutan: 1,
  is_active: true,
  users_count: 3,
}

function OpenDeleteTrigger({ row }: { row: OpdItem }) {
  const { setCurrentRow, setOpen } = useOpd()

  return (
    <button
      type='button'
      onClick={() => {
        setCurrentRow(row)
        setOpen('delete')
      }}
    >
      Buka Dialog Hapus
    </button>
  )
}

describe('OpdDialogs ForceDelete persistence', () => {
  beforeEach(() => {
    vi.mocked(forceDeleteService.getImpact).mockResolvedValue({
      type: 'opd',
      id: 'opd-test-123',
      target_label: 'Dinas Komunikasi dan Informatika',
      can_force_delete: true,
      blocked_reason: null,
      confirm_phrase: 'HAPUS',
      impacts: [{ label: 'Pegawai Terkait', count: 3 }],
      total_affected: 3,
      warning_notes: [],
    })

    vi.mocked(forceDeleteService.execute).mockResolvedValue({
      message: 'Berhasil dihapus paksa.',
      deleted_label: 'Dinas Komunikasi dan Informatika',
      total_affected: 3,
    })

    useAuthStore.getState().auth.setUser({
      id: 'user-superadmin-1',
      name: 'Superadmin Uji',
      email: 'superadmin@example.test',
      nip: '198001012000011001',
      phone: null,
      role: 'Superadmin',
      roles: ['Superadmin'],
      permissions: ['opd.delete'],
      status: 'active',
      two_factor_enabled: false,
    })
  })

  afterEach(() => {
    useAuthStore.getState().auth.reset()
    vi.clearAllMocks()
  })

  it('keeps ForceDeleteDialog mounted past the 300ms currentRow clear timeout and completes force delete', async () => {
    const onSuccess = vi.fn()
    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    })

    const screen = await render(
      <QueryClientProvider client={queryClient}>
        <OpdProvider>
          <OpenDeleteTrigger row={sampleOpdWithUsers} />
          <OpdDialogs onSuccess={onSuccess} />
        </OpdProvider>
      </QueryClientProvider>
    )

    await userEvent.click(screen.getByRole('button', { name: 'Buka Dialog Hapus' }))

    const proceedBtn = screen.getByRole('button', { name: 'Lanjut ke Hapus Paksa' })
    await expect.element(proceedBtn).toBeInTheDocument()
    await expect.element(screen.getByText(/lanjutkan ke proses/i)).toBeInTheDocument()

    await userEvent.click(proceedBtn)

    await expect
      .element(screen.getByText('Hapus Paksa Semua Turunan (Superadmin)'))
      .toBeInTheDocument()

    // Wait beyond OpdDialogs' 300ms handleClose timeout that clears currentRow
    await new Promise((resolve) => setTimeout(resolve, 450))

    await expect
      .element(screen.getByText('Hapus Paksa Semua Turunan (Superadmin)'))
      .toBeInTheDocument()
    await expect.element(screen.getByText('Pegawai Terkait')).toBeInTheDocument()

    const executeBtn = screen.getByRole('button', { name: 'Hapus Paksa Permanen' })
    await expect.element(executeBtn).toBeDisabled()

    const checkbox = screen.getByRole('checkbox')
    await userEvent.click(checkbox)

    const input = screen.getByPlaceholder('HAPUS')
    await userEvent.fill(input, 'HAPUS')

    await expect.element(executeBtn).not.toBeDisabled()
    await userEvent.click(executeBtn)

    expect(forceDeleteService.getImpact).toHaveBeenCalledWith('opd', 'opd-test-123')
    expect(forceDeleteService.execute).toHaveBeenCalledWith({
      type: 'opd',
      id: 'opd-test-123',
      confirmation_text: 'HAPUS',
    })
    expect(onSuccess).toHaveBeenCalledTimes(1)
  })
})
