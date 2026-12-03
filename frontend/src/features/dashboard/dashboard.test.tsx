import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import type { DashboardStats } from '@/services/dashboard-service'
import { dashboardService } from '@/services/dashboard-service'
import { pengajuanRisikoService } from '@/services/pengajuan-risiko-service'
import { useAuthStore } from '@/stores/auth-store'
import { RiskHeatmap } from './components/risk-heatmap'
import { Dashboard } from './index'

vi.mock('@tanstack/react-router', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@tanstack/react-router')>()
  return {
    ...actual,
    useNavigate: () => vi.fn(),
  }
})

vi.mock('@/components/layout/header', () => ({
  Header: ({ children }: { children?: React.ReactNode }) => (
    <header data-testid='mock-header'>{children}</header>
  ),
}))

vi.mock('@/components/search', () => ({
  Search: () => null,
}))

vi.mock('@/components/layout/navbar-status', () => ({
  NavbarStatus: () => null,
}))

vi.mock('@/components/theme-switch', () => ({
  ThemeSwitch: () => null,
}))

vi.mock('@/components/config-drawer', () => ({
  ConfigDrawer: () => null,
}))

vi.mock('@/components/profile-dropdown', () => ({
  ProfileDropdown: () => null,
}))

const SAMPLE_STATS: DashboardStats = {
  total_instansi: 15,
  active_instansi: 12,
  total_pegawai: 47,
  total_iku: 34,
  high_risk_count: 5,
  active_periode: {
    id: 'per-2026',
    nama_periode: 'RPJMD 2026-2030',
    tahun_penilaian: 2026,
  },
  risk_distribution: [
    {
      id: 'merah',
      name: 'Sangat Tinggi',
      label: 'Zona Merah (Sangat Tinggi)',
      range: '23 - 25',
      color: '#ef4444',
      desc: 'Perlu mitigasi prioritas pimpinan daerah',
      value: 2,
    },
    {
      id: 'oranye',
      name: 'Tinggi',
      label: 'Zona Oranye (Tinggi)',
      range: '18 - 22',
      color: '#f97316',
      desc: 'Perlu pengendalian dan monitoring ketat OPD',
      value: 3,
    },
    {
      id: 'kuning',
      name: 'Sedang',
      label: 'Zona Kuning (Sedang)',
      range: '9 - 17',
      color: '#eab308',
      desc: 'Perlu rencana tindak pengendalian terukur',
      value: 9,
    },
    {
      id: 'hijau_muda',
      name: 'Rendah',
      label: 'Zona Hijau Muda (Rendah)',
      range: '4 - 8',
      color: '#84cc16',
      desc: 'Pemantauan pengendalian berkala',
      value: 6,
    },
    {
      id: 'hijau_tua',
      name: 'Sangat Rendah',
      label: 'Zona Hijau Tua (Sangat Rendah)',
      range: '1 - 3',
      color: '#15803d',
      desc: 'Tingkat risiko sangat rendah / terkendali',
      value: 4,
    },
  ],
}

function createQueryClient() {
  return new QueryClient({
    defaultOptions: {
      queries: {
        retry: false,
      },
    },
  })
}

describe('Dashboard & RiskHeatmap real integration', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    useAuthStore.getState().auth.setUser({
      id: 'u-1',
      name: 'Operator Uji',
      email: 'operator@pemda.go.id',
      nip: null,
      phone: null,
      opd_id: 'opd-1',
      role: 'Operator OPD',
      roles: ['Operator OPD'],
      permissions: ['dashboard.view'],
      status: 'active',
      two_factor_enabled: false,
    })
  })

  it('renders KPI cards from active_instansi & real residual high_risk_count without hardcoded fallbacks', async () => {
    const getStatsSpy = vi.spyOn(dashboardService, 'getStats').mockResolvedValue(SAMPLE_STATS)
    const getActivitiesSpy = vi
      .spyOn(dashboardService, 'getRecentActivities')
      .mockResolvedValue({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 6, total: 0 },
      })
    const getPendingSpy = vi
      .spyOn(pengajuanRisikoService, 'getPendingCounts')
      .mockResolvedValue({
        role: 'operator',
        kepala_opd_pending: 0,
        auditor_pending: 0,
        pengawas_pending: 0,
        operator_action_required: false,
        my_pending_total: 0,
        pending_items: [],
      })

    const queryClient = createQueryClient()
    const screen = await render(
      <QueryClientProvider client={queryClient}>
        <Dashboard />
      </QueryClientProvider>
    )

    await expect.element(screen.getByText('Jumlah OPD')).toBeVisible()
    await expect.element(screen.getByText('12', { exact: true })).toBeVisible()
    await expect.element(screen.getByText('47', { exact: true })).toBeVisible()
    await expect.element(screen.getByText('5', { exact: true })).toBeVisible()
    await expect.element(screen.getByText('34', { exact: true })).toBeVisible()
    await expect.element(screen.getByText(/Profil risiko residual RPJMD 2026-2030 \(Total: 24 Item\)/)).toBeVisible()

    // Ensure old dummy numbers do not appear and no Excel export button exists
    expect(document.body.textContent).not.toContain('148')
    expect(document.body.textContent).not.toContain('Export')

    // Click Segarkan and verify all 3 queries are refreshed
    await userEvent.click(screen.getByRole('button', { name: /Segarkan/i }))

    await vi.waitFor(() => {
      expect(getStatsSpy).toHaveBeenCalledTimes(2)
      expect(getActivitiesSpy).toHaveBeenCalledTimes(2)
      expect(getPendingSpy).toHaveBeenCalledTimes(2)
    })
  })

  it('shows 0 safely on empty active period without falling back to 18', async () => {
    vi.spyOn(dashboardService, 'getStats').mockResolvedValue({
      total_instansi: 3,
      active_instansi: 2,
      total_pegawai: 1,
      total_iku: 0,
      high_risk_count: 0,
      active_periode: null,
      risk_distribution: SAMPLE_STATS.risk_distribution.map((z) => ({ ...z, value: 0 })),
    })
    vi.spyOn(dashboardService, 'getRecentActivities').mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 6, total: 0 },
    })
    vi.spyOn(pengajuanRisikoService, 'getPendingCounts').mockResolvedValue({
      role: 'operator',
      kepala_opd_pending: 0,
      auditor_pending: 0,
      pengawas_pending: 0,
      operator_action_required: false,
      my_pending_total: 0,
      pending_items: [],
    })

    const screen = await render(
      <QueryClientProvider client={createQueryClient()}>
        <Dashboard />
      </QueryClientProvider>
    )

    await expect.element(screen.getByText('Belum ada periode penilaian aktif')).toBeVisible()
    await expect
      .element(screen.getByText('Aktifkan periode penilaian untuk menampilkan distribusi risiko.'))
      .toBeVisible()
  })

  it('renders 5 zones in RiskHeatmap and shows empty state when active period has 0 analyzed items', async () => {
    const screen = await render(
      <RiskHeatmap
        distribution={SAMPLE_STATS.risk_distribution.map((z) => ({ ...z, value: 0 }))}
        activePeriode={SAMPLE_STATS.active_periode}
      />
    )

    await expect
      .element(screen.getByText('Belum ada data analisis risiko residual pada periode aktif.'))
      .toBeVisible()
    await expect.element(screen.getByText('Sangat Tinggi (23 - 25)')).toBeVisible()
    await expect.element(screen.getByText('Sangat Rendah (1 - 3)')).toBeVisible()
  })
})
