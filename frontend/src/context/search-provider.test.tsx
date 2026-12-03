import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { render, type RenderResult } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import { SearchProvider } from '@/context/search-provider'
import { useAuthStore } from '@/stores/auth-store'
import type { AuthUser } from '@/types/auth'

const COMMAND_MENU_PLACEHOLDER = 'Type a command or search...'

const mocks = vi.hoisted(() => ({
  navigate: vi.fn(),
  setTheme: vi.fn(),
}))

vi.mock('@tanstack/react-router', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@tanstack/react-router')>()
  return {
    ...actual,
    useNavigate: () => mocks.navigate,
  }
})

vi.mock('@/context/theme-provider', () => ({
  useTheme: () => ({ setTheme: mocks.setTheme }),
}))

function createUserFixture(overrides: Partial<AuthUser> = {}): AuthUser {
  return {
    id: 'user-1',
    name: 'Pengguna Uji',
    email: 'uji@pemda.go.id',
    nip: null,
    phone: null,
    opd_id: null,
    role: 'Operator OPD',
    roles: ['Operator OPD'],
    permissions: [],
    status: 'active',
    two_factor_enabled: false,
    ...overrides,
  }
}

type ShortcutModifier = 'Control' | 'Meta'

async function renderWithSearchProvider() {
  return await render(<SearchProvider>{null}</SearchProvider>)
}

async function openCommandPalette(
  screen: RenderResult,
  modifier: ShortcutModifier = 'Control'
) {
  await vi.waitFor(
    async () => {
      const isCommandPaletteOpen =
        document.querySelector(
          `[placeholder="${COMMAND_MENU_PLACEHOLDER}"]`
        ) !== null

      if (!isCommandPaletteOpen) {
        await userEvent.keyboard(`{${modifier}>}k{/${modifier}}`)
      }

      await expect
        .element(screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
        .toBeInTheDocument()
    },
    { interval: 200, timeout: 5000 }
  )
}

describe('SearchProvider and CommandMenu (RBAC Filtered)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    useAuthStore.getState().auth.setUser(
      createUserFixture({
        role: 'Superadmin',
        roles: ['Superadmin'],
        permissions: [
          'opd.view',
          'pegawai.view',
          'roles.view',
          'users.view',
          'master.view',
          'periode.view',
          'tujuan.view',
          'penugasan_evaluator.view',
          'review_risiko.view',
          'konteks_risiko.view',
          'laporan.view',
          'laporan_iku.view',
          'audit.view',
          'content.view',
          'settings.view',
        ],
      })
    )
  })

  afterEach(() => {
    useAuthStore.getState().auth.reset()
  })

  it('renders authorized groups & theme commands when opened', async () => {
    const screen = await renderWithSearchProvider()

    await openCommandPalette(screen)

    await expect
      .element(screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
      .toBeInTheDocument()
    await expect.element(screen.getByText('Dashboard')).toBeInTheDocument()
    await expect.element(screen.getByText('Manajemen Users')).toBeInTheDocument()
    await expect.element(screen.getByText('Log Audit Keamanan')).toBeInTheDocument()
    await expect.element(screen.getByText('Theme')).toBeInTheDocument()
  })

  it('does not show the dialog content when search is closed', async () => {
    const { getByPlaceholder } = await renderWithSearchProvider()

    await expect
      .element(getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
      .not.toBeInTheDocument()
  })

  it.each([
    ['Ctrl', 'Control'],
    ['Cmd', 'Meta'],
  ] as const)(
    'opens the command menu when %s + K is pressed',
    async (_label, modifier) => {
      const screen = await renderWithSearchProvider()

      await expect
        .element(screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
        .not.toBeInTheDocument()

      await openCommandPalette(screen, modifier)

      await expect
        .element(screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
        .toBeInTheDocument()
    }
  )

  it('filters out unauthorized menus and empty groups for Operator OPD', async () => {
    useAuthStore.getState().auth.setUser(
      createUserFixture({
        opd_id: 'opd-diskominfo',
        role: 'Operator OPD',
        roles: ['Operator OPD'],
        permissions: [
          'tujuan.view',
          'konteks_risiko.view',
          'konteks_operasional.view',
          'laporan.view',
          'laporan_iku.view',
        ],
      })
    )

    const screen = await renderWithSearchProvider()
    await openCommandPalette(screen)

    // Authorized menus are visible
    await expect.element(screen.getByText('Dashboard')).toBeInTheDocument()
    await expect.element(screen.getByText('Konteks Strategis (2B)')).toBeInTheDocument()
    await expect.element(screen.getByText('Laporan IKU')).toBeInTheDocument()

    // Unauthorized admin, audit, master, and supervision menus/groups MUST NOT render
    await expect.element(screen.getByText('Manajemen Users')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Manajemen Hak Akses')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Log Audit Keamanan')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Pengaturan Sistem')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Review Risiko')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Penugasan Evaluator')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Keamanan & Sistem')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Manajemen Konten')).not.toBeInTheDocument()
    await expect.element(screen.getByText('Pemantauan & Pengendalian')).not.toBeInTheDocument()
  })

  it('shows Pemantauan & Pengendalian group to Operator OPD with monitoring permissions', async () => {
    useAuthStore.getState().auth.setUser(
      createUserFixture({
        opd_id: 'opd-diskominfo',
        role: 'Operator OPD',
        roles: ['Operator OPD'],
        permissions: [
          'pemantauan_pengendalian.view',
          'kejadian_risiko.view',
        ],
      })
    )

    const screen = await renderWithSearchProvider()
    await openCommandPalette(screen)

    await expect.element(screen.getByText('Pemantauan & Pengendalian')).toBeInTheDocument()
    await expect.element(screen.getByText('Pemantauan Pengendalian')).toBeInTheDocument()
    await expect.element(screen.getByText('Kejadian Risiko')).toBeInTheDocument()
  })

  it('shows Review Risiko to Kepala OPD (Executive with opd_id)', async () => {
    useAuthStore.getState().auth.setUser(
      createUserFixture({
        opd_id: 'opd-1',
        role: 'Executive',
        roles: ['Executive'],
        permissions: ['review_risiko.view', 'laporan.view'],
      })
    )

    const screen = await renderWithSearchProvider()
    await openCommandPalette(screen)
    await expect.element(screen.getByText('Review Risiko')).toBeInTheDocument()
  })

  it('hides Review Risiko from Regional Executive without opd_id', async () => {
    useAuthStore.getState().auth.setUser(
      createUserFixture({
        opd_id: null,
        role: 'Executive',
        roles: ['Executive'],
        permissions: ['review_risiko.view', 'laporan.view'],
      })
    )

    const screen = await renderWithSearchProvider()
    await openCommandPalette(screen)
    await expect.element(screen.getByText('Laporan Risiko OPD')).toBeInTheDocument()
    await expect.element(screen.getByText('Review Risiko')).not.toBeInTheDocument()
  })

  it('navigates to a top-level route and closes the palette when selected', async () => {
    const screen = await renderWithSearchProvider()

    await openCommandPalette(screen)

    await userEvent.click(screen.getByText('Dashboard'))

    expect(mocks.navigate).toHaveBeenCalledWith({ to: '/' })
    await expect
      .element(screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
      .not.toBeInTheDocument()
  })

  it('searches and navigates for nested sidebar sub-items by sub-item title', async () => {
    const screen = await renderWithSearchProvider()

    await openCommandPalette(screen)

    await userEvent.fill(
      screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER),
      'Keamanan Akun'
    )

    await userEvent.click(
      screen.getByRole('option', { name: /Pengaturan Akun\s+Keamanan Akun/i })
    )

    expect(mocks.navigate).toHaveBeenCalledWith({ to: '/settings/account' })
    await expect
      .element(screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
      .not.toBeInTheDocument()
  })

  it('applies theme and closes the palette when a theme command is chosen', async () => {
    const screen = await renderWithSearchProvider()

    await openCommandPalette(screen)

    await userEvent.click(screen.getByText('Dark'))

    expect(mocks.setTheme).toHaveBeenCalledWith('dark')
    await expect
      .element(screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER))
      .not.toBeInTheDocument()
  })

  it('shows empty state when the filter matches nothing', async () => {
    const screen = await renderWithSearchProvider()

    await openCommandPalette(screen)

    await userEvent.fill(
      screen.getByPlaceholder(COMMAND_MENU_PLACEHOLDER),
      'zzzz-no-match-xxxx'
    )

    await expect
      .element(screen.getByText('No results found.'))
      .toBeInTheDocument()
  })
})
