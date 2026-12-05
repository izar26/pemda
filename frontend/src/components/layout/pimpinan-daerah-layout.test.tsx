import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { page, userEvent } from 'vitest/browser'
import { AuthenticatedLayout } from '@/components/layout/authenticated-layout'
import { sidebarData } from '@/components/layout/data/sidebar-data'
import { Header } from '@/components/layout/header'
import { filterAuthorizedNavItems } from '@/components/layout/nav-permissions'
import { DirectionProvider } from '@/context/direction-provider'
import { ThemeProvider } from '@/context/theme-provider'
import { userCanAccessReviewRisiko, userIsRegionalLeader } from '@/hooks/use-permissions'
import { useAuthStore } from '@/stores/auth-store'
import type { AuthUser } from '@/types/auth'

const mocks = vi.hoisted(() => ({
  pathname: '/',
}))

vi.mock('@tanstack/react-router', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@tanstack/react-router')>()
  return {
    ...actual,
    Link: ({
      to,
      children,
      className,
    }: {
      to: string
      children: React.ReactNode
      className?: string
    }) => (
      <a href={to} className={className}>
        {children}
      </a>
    ),
    useLocation: ({ select }: { select?: (loc: { pathname: string; href: string }) => unknown } = {}) => {
      const loc = { pathname: mocks.pathname, href: mocks.pathname }
      return select ? select(loc) : loc
    },
    useNavigate: () => vi.fn(),
  }
})

vi.mock('@/components/layout/navbar-status', () => ({
  NavbarStatus: () => <div data-testid='navbar-status'>Status</div>,
}))

vi.mock('@/components/theme-switch', () => ({
  ThemeSwitch: () => <button type='button'>Theme</button>,
}))

vi.mock('@/hooks/use-inactivity-timeout', () => ({
  useInactivityTimeout: () => undefined,
}))

function createUser(overrides: Partial<AuthUser> = {}): AuthUser {
  return {
    id: 'user-1',
    name: 'Bupati Cianjur',
    email: 'bupati@pemda.go.id',
    nip: '197001012000011001',
    phone: null,
    jabatan: 'Bupati',
    opd_id: null,
    role: 'Executive',
    roles: ['Executive'],
    permissions: [
      'review_risiko.view',
      'review_risiko.review_kepala',
      'laporan.view',
      'laporan.export',
      'laporan_iku.view',
      'laporan_iku.export',
      'audit.view',
      'audit.export',
    ],
    is_pimpinan_daerah: true,
    status: 'active',
    two_factor_enabled: false,
    ...overrides,
  }
}

function renderLayout() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  return render(
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <DirectionProvider>
          <AuthenticatedLayout>
            <Header />
            <div>Konten Utama</div>
          </AuthenticatedLayout>
        </DirectionProvider>
      </ThemeProvider>
    </QueryClientProvider>
  )
}

describe('Pimpinan Daerah (Bupati & Sekda) Top-Nav No-Sidebar Layout', () => {
  beforeEach(async () => {
    await page.viewport(1280, 800)
    mocks.pathname = '/'
    useAuthStore.getState().auth.reset()
  })

  afterEach(() => {
    useAuthStore.getState().auth.reset()
  })

  it('filters sidebar data strictly to Dashboard, Laporan Risiko OPD, and Laporan IKU for Bupati/Sekda', () => {
    const sekda = createUser({
      name: 'Sekda Cianjur',
      jabatan: 'Sekda',
      is_pimpinan_daerah: true,
    })

    expect(userIsRegionalLeader(sekda)).toBe(true)

    const allowedUrls = sidebarData.navGroups.flatMap((group) =>
      filterAuthorizedNavItems(group.items, {
        hasPermission: (p) => sekda.permissions?.includes(p) ?? false,
        hasRole: (r) => sekda.roles?.includes(r) ?? false,
        isSuperadmin: false,
        isPimpinanDaerah: true,
        canAccessReviewRisiko: userCanAccessReviewRisiko(sekda),
        opdId: sekda.opd_id,
      }).map((item) => item.url)
    )

    expect(allowedUrls).toEqual(['/', '/laporan', '/laporan-iku'])
  })

  it('renders no sidebar, shows 3 TopNav links, and omits Pengaturan Akun & 2FA in ProfileDropdown for Bupati', async () => {
    useAuthStore.getState().auth.setUser(createUser())

    const screen = await renderLayout()

    expect(document.querySelector('[data-layout="top-nav"]')).not.toBeNull()
    expect(document.querySelector('[data-sidebar="sidebar"]')).toBeNull()

    await expect.element(screen.getByRole('link', { name: 'Dashboard' })).toBeInTheDocument()
    await expect.element(screen.getByRole('link', { name: 'Laporan Risiko OPD' })).toBeInTheDocument()
    await expect.element(screen.getByRole('link', { name: 'Laporan IKU' })).toBeInTheDocument()
    await expect.element(screen.getByPlaceholder('Search')).not.toBeInTheDocument()

    // Open profile dropdown and ensure Pengaturan Akun & 2FA is hidden
    await userEvent.click(screen.getByRole('button', { name: 'BC' }))
    await expect.element(screen.getByText('Keluar (Sign Out)')).toBeInTheDocument()
    await expect.element(screen.getByText('Pengaturan Akun & 2FA')).not.toBeInTheDocument()
  })

  it('keeps sidebar layout and Pengaturan Akun & 2FA for Kepala OPD (Executive with opd_id)', async () => {
    const kepalaOpd = createUser({
      name: 'Kepala Dinas',
      email: 'kadis@pemda.go.id',
      jabatan: 'Kepala OPD',
      opd_id: 'opd-dputr',
      is_pimpinan_daerah: false,
    })
    useAuthStore.getState().auth.setUser(kepalaOpd)

    const screen = await renderLayout()

    expect(userIsRegionalLeader(kepalaOpd)).toBe(false)
    expect(document.querySelector('[data-sidebar="sidebar"]')).not.toBeNull()

    await userEvent.click(screen.getByRole('button', { name: 'KD', exact: true }))
    await expect.element(screen.getByText('Pengaturan Akun & 2FA')).toBeInTheDocument()
  })
})
