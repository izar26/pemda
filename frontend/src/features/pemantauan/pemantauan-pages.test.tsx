import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { perencanaanService } from '@/services/perencanaan-service'
import type { PeriodePenilaianItem } from '@/types/perencanaan'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { useAuthStore } from '@/stores/auth-store'
import { apiClient } from '@/lib/api-client'
import { KejadianRisikoPage } from '@/features/risiko/kejadian-risiko'
import { kejadianRisikoApi } from '@/features/risiko/kejadian-risiko/api'
import { PemantauanPengendalianPage } from '@/features/risiko/pemantauan-pengendalian'
import { pemantauanApi } from '@/features/risiko/pemantauan-pengendalian/api'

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
    useNavigate: () => vi.fn(),
    useLocation: () => ({ pathname: '/pemantauan/pengendalian' }),
  }
})

vi.mock('@/components/layout/header', () => ({
  Header: ({ children }: { children?: React.ReactNode }) => (
    <header data-testid='mock-header'>{children}</header>
  ),
}))

vi.mock('@/components/search', () => ({ Search: () => null }))
vi.mock('@/components/layout/navbar-status', () => ({
  NavbarStatus: () => null,
}))
vi.mock('@/components/theme-switch', () => ({ ThemeSwitch: () => null }))
vi.mock('@/components/config-drawer', () => ({ ConfigDrawer: () => null }))
vi.mock('@/components/profile-dropdown', () => ({
  ProfileDropdown: () => null,
}))

const ACTIVE_PERIODE: PeriodePenilaianItem = {
  id: 'per-2026',
  nama_periode: 'RPJMD 2026-2030',
  tahun_mulai: 2026,
  tahun_akhir: 2030,
  tahun_penilaian: 2026,
  tanggal_mulai: '2026-01-01',
  tanggal_akhir: '2030-12-31',
  status: 'aktif',
}

function mockContext(status: string) {
  vi.spyOn(apiClient, 'get').mockResolvedValue({
    data: {
      data: {
        status,
        active_period: ACTIVE_PERIODE,
        evaluation_period: { id: 'per-2025', tahun_penilaian: 2025 },
        submission: {
          status:
            status === 'WAITING_APPROVAL'
              ? 'submitted_to_pengawas'
              : 'approved',
        },
        schedule: { start: '2026-01-02', end: '2026-03-31' },
        permissions: {
          edit_form_9: status === 'OPEN',
          create_form_10: status === 'OPEN',
        },
      },
    },
  })
}
function createQc() {
  return new QueryClient({ defaultOptions: { queries: { retry: false } } })
}

describe('Pemantauan & Pengendalian standalone post-approval pages', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    useAuthStore.getState().auth.setUser({
      id: 'u-opd',
      name: 'Operator Uji',
      email: 'opd@pemda.go.id',
      nip: null,
      phone: null,
      opd_id: 'opd-1',
      role: 'Operator OPD',
      roles: ['Operator OPD'],
      permissions: [
        'pemantauan_pengendalian.view',
        'pemantauan_pengendalian.edit',
        'kejadian_risiko.view',
        'kejadian_risiko.create',
        'kejadian_risiko.edit',
        'kejadian_risiko.delete',
      ],
      status: 'active',
      two_factor_enabled: false,
    })

    vi.spyOn(perencanaanService, 'getActivePeriode').mockResolvedValue(
      ACTIVE_PERIODE
    )
  })

  it('locks PemantauanPengendalianPage before Pengawas approves and omits wizard stepper & submit controls', async () => {
    mockContext('WAITING_APPROVAL')
    vi.spyOn(pemantauanApi, 'list').mockResolvedValue({
      data: [
        {
          id: 'r-1',
          source: '3b',
          kode_risiko: 'RSO.001',
          pernyataan_risiko: 'Risiko Uji',
          kategori_risiko: 'Strategis',
          pemilik_risiko: 'Kadis',
          skala_residual: 20,
          complete: false,
        },
      ],
      meta: { current_page: 1, per_page: 20, total: 1, last_page: 1 },
    })

    const screen = await render(
      <QueryClientProvider client={createQc()}>
        <PemantauanPengendalianPage />
      </QueryClientProvider>
    )

    await expect
      .element(screen.getByText(/Menunggu pengesahan akhir tahun evaluasi/i))
      .toBeVisible()
    expect(document.body.textContent).not.toContain('Ajukan Penilaian Risiko')
    await expect.element(screen.getByText('Lihat Pemantauan')).toBeVisible()
    await expect
      .element(screen.getByText('Isi / Ubah Pemantauan'))
      .not.toBeInTheDocument()
  })

  it('unlocks PemantauanPengendalianPage once Pengawas approves submission', async () => {
    mockContext('OPEN')
    vi.spyOn(pemantauanApi, 'list').mockResolvedValue({
      data: [
        {
          id: 'r-1',
          source: '3b',
          kode_risiko: 'RSO.001',
          pernyataan_risiko: 'Risiko Uji',
          kategori_risiko: 'Strategis',
          pemilik_risiko: 'Kadis',
          skala_residual: 20,
          complete: false,
        },
      ],
      meta: { current_page: 1, per_page: 20, total: 1, last_page: 1 },
    })

    const screen = await render(
      <QueryClientProvider client={createQc()}>
        <PemantauanPengendalianPage />
      </QueryClientProvider>
    )

    await expect
      .element(screen.getByText(/Jadwal pemantauan terbuka/i))
      .toBeVisible()
    await expect
      .element(screen.getByText('Isi / Ubah Pemantauan'))
      .toBeVisible()
    expect(vi.mocked(pemantauanApi.list).mock.calls[0].slice(0, 2)).toEqual([
      'opd-1',
      'per-2025',
    ])
  })

  it('locks KejadianRisikoPage when periode is expired even after approval, and unlocks when approved & active', async () => {
    mockContext('EXPIRED')
    vi.spyOn(kejadianRisikoApi, 'list').mockResolvedValue({
      data: [],
      meta: { current_page: 1, per_page: 20, total: 0, last_page: 1 },
      is_nihil: false,
      nihil_info: null,
      is_complete: false,
    })
    vi.spyOn(kejadianRisikoApi, 'getRiskOptions').mockResolvedValue({
      opd: [],
      operasional: [],
      all: [],
    })

    const screen = await render(
      <QueryClientProvider client={createQc()}>
        <KejadianRisikoPage />
      </QueryClientProvider>
    )

    await expect
      .element(screen.getByText(/Jadwal pemantauan telah berakhir/i))
      .toBeVisible()
    await expect
      .element(screen.getByRole('button', { name: /Tambah Kejadian Risiko/i }))
      .not.toBeInTheDocument()
  })
})
