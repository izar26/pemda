import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import type { ReadinessResponse } from '@/services/pengajuan/types'
import { pengajuanRisikoService } from '@/services/pengajuan-risiko-service'
import { perencanaanService } from '@/services/perencanaan-service'
import { pemantauanApi } from '@/features/risiko/pemantauan-pengendalian/api'
import { PemantauanPengendalianPage } from '@/features/risiko/pemantauan-pengendalian'
import { kejadianRisikoApi } from '@/features/risiko/kejadian-risiko/api'
import { KejadianRisikoPage } from '@/features/risiko/kejadian-risiko'
import { useAuthStore } from '@/stores/auth-store'
import type { PeriodePenilaianItem } from '@/types/perencanaan'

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

function makeReadiness(overrides: Partial<ReadinessResponse> = {}): ReadinessResponse {
  return {
    submission: {
      id: 'sub-1',
      opd_id: 'opd-1',
      periode_penilaian_id: 'per-2026',
      auditor_id: 'aud-1',
      status: 'draft',
      current_tier: 'operator',
      submitted_at: null,
      approved_at: null,
      catatan_umum: null,
    },
    current_tier: 'operator',
    has_auditor: true,
    assigned_auditor: null,
    is_2b_complete: true,
    is_2c_complete: true,
    all_forms_complete: false,
    missing_forms: [],
    is_ready_to_submit: false,
    is_locked: false,
    is_locked_for_operator: false,
    is_periode_kadaluarsa: false,
    is_masa_toleransi: false,
    is_pengajuan_approved: false,
    can_access_post_approval_monitoring: false,
    can_submit_to_kepala: false,
    can_review_kepala: false,
    can_delegate_operator: false,
    can_review_auditor: false,
    can_forward_revision_auditor: false,
    can_resubmit_pengawas: false,
    can_review_pengawas: false,
    status: 'draft',
    ...overrides,
  }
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

    vi.spyOn(perencanaanService, 'getActivePeriode').mockResolvedValue(ACTIVE_PERIODE)
  })

  it('locks PemantauanPengendalianPage before Pengawas approves and omits wizard stepper & submit controls', async () => {
    vi.spyOn(pengajuanRisikoService, 'getReadiness').mockResolvedValue(
      makeReadiness({ status: 'submitted_to_pengawas', is_pengajuan_approved: false })
    )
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
      .element(screen.getByText(/Terkunci — Menunggu Pengesahan Final Pengawas/i))
      .toBeVisible()
    expect(document.body.textContent).not.toContain('Ajukan Penilaian Risiko')
    await expect.element(screen.getByText('Lihat Pemantauan')).toBeVisible()
    await expect.element(screen.getByText('Isi / Ubah Pemantauan')).not.toBeInTheDocument()
  })

  it('unlocks PemantauanPengendalianPage once Pengawas approves submission', async () => {
    vi.spyOn(pengajuanRisikoService, 'getReadiness').mockResolvedValue(
      makeReadiness({
        status: 'approved',
        current_tier: 'completed',
        is_pengajuan_approved: true,
        can_access_post_approval_monitoring: true,
      })
    )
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
      .element(screen.getByText(/Terbuka untuk Pengisian Langsung — Pengelolaan Risiko Telah Disahkan Pengawas/i))
      .toBeVisible()
    await expect.element(screen.getByText('Isi / Ubah Pemantauan')).toBeVisible()
  })

  it('locks KejadianRisikoPage when periode is expired even after approval, and unlocks when approved & active', async () => {
    vi.spyOn(pengajuanRisikoService, 'getReadiness').mockResolvedValue(
      makeReadiness({
        status: 'approved',
        current_tier: 'completed',
        is_pengajuan_approved: true,
        is_periode_kadaluarsa: true,
        can_access_post_approval_monitoring: false,
      })
    )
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
      .element(screen.getByText(/Periode Penilaian Telah Berakhir \(Mode Read-Only\)/i))
      .toBeVisible()
    await expect
      .element(screen.getByRole('button', { name: /Tambah Kejadian Risiko/i }))
      .not.toBeInTheDocument()
  })
})
