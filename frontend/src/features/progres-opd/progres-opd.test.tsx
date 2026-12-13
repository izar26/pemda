import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { page, userEvent } from 'vitest/browser'
import { sidebarData } from '@/components/layout/data/sidebar-data'
import { filterAuthorizedNavItems } from '@/components/layout/nav-permissions'
import { DirectionProvider } from '@/context/direction-provider'
import { ThemeProvider } from '@/context/theme-provider'
import { ProgresOpdFeature } from '@/features/progres-opd'
import { progresOpdService } from '@/services/progres-opd-service'
import { useAuthStore } from '@/stores/auth-store'
import type { ProgresOpdData } from '@/types/progres-opd'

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
    useLocation: () => ({
      pathname: '/progres-opd',
      href: '/progres-opd',
    }),
    useNavigate: () => vi.fn(),
  }
})

vi.mock('@/components/layout/header', () => ({
  Header: () => <header data-testid='mock-header' />,
}))

vi.mock('@/components/periode-status-banner', () => ({
  PeriodeStatusBanner: () => null,
}))

vi.mock('@/services/progres-opd-service', () => ({
  progresOpdService: {
    getReport: vi.fn(),
    exportExcel: vi.fn().mockResolvedValue(undefined),
  },
}))

vi.mock('@/services/perencanaan-service', () => ({
  perencanaanService: {
    getPeriodeOptions: vi.fn().mockResolvedValue([
      {
        id: 'periode-2027',
        tahun_penilaian: 2027,
        nama: 'RPJMD 2026-2030',
        rentang_tahun: '2026 - 2030',
        status: 'aktif',
      },
      {
        id: 'periode-2025',
        tahun_penilaian: 2025,
        nama: 'RPJMD 2021-2025',
        rentang_tahun: '2021 - 2025',
        status: 'arsip',
      },
    ]),
  },
}))

const mockProgresData: ProgresOpdData = {
  meta: {
    periode: {
      id: 'periode-2027',
      tahun_penilaian: 2027,
      nama: 'RPJMD 2026-2030',
      rentang_tahun: '2026 - 2030',
      status: 'aktif',
    },
    available_periodes: [
      {
        id: 'periode-2027',
        tahun_penilaian: 2027,
        nama: 'RPJMD 2026-2030',
        rentang_tahun: '2026 - 2030',
        status: 'aktif',
      },
      {
        id: 'periode-2025',
        tahun_penilaian: 2025,
        nama: 'RPJMD 2021-2025',
        rentang_tahun: '2021 - 2025',
        status: 'arsip',
      },
    ],
    kategori_options: ['Dinas', 'Badan'],
    form_definitions: [
      { code: '2b', short_label: '2B', name: 'Konteks Strategis (2B)' },
      { code: '2c', short_label: '2C', name: 'Konteks Operasional (2C)' },
      { code: '3b', short_label: '3B', name: 'Identifikasi OPD (3B)' },
    ],
  },
  summary: {
    total_opd: 2,
    average_progress: 57,
    approved_count: 1,
    in_progress_or_review_count: 1,
    revision_count: 0,
    not_started_count: 0,
  },
  permissions: {
    can_export: true,
  },
  items: [
    {
      no: 1,
      opd_id: 'opd-dputr',
      kode_opd: 'DPUTR',
      nama_opd: 'Dinas Pekerjaan Umum dan Tata Ruang',
      kategori_opd: 'Dinas',
      evaluator_names: ['Budi Evaluator'],
      submission_id: 'sub-1',
      audit_status: 'approved',
      audit_status_label: 'Approved Inspektorat',
      progress_category: 'approved',
      approval_stage: 4,
      approval_stage_label: 'Approved Inspektorat',
      completed_forms_count: 11,
      total_forms: 11,
      completed_steps: 15,
      total_steps: 15,
      progress_percent: 100,
      updated_at: '2026-12-06T10:00:00+00:00',
      forms: [
        {
          code: '2b',
          short_label: '2B',
          name: 'Konteks Strategis (2B)',
          is_complete: true,
          pill_status: 'disetujui',
          status_label: 'Disetujui',
          incomplete_message: null,
          revision_note: null,
        },
        {
          code: '2c',
          short_label: '2C',
          name: 'Konteks Operasional (2C)',
          is_complete: true,
          pill_status: 'disetujui',
          status_label: 'Disetujui',
          incomplete_message: null,
          revision_note: null,
        },
        {
          code: '3b',
          short_label: '3B',
          name: 'Identifikasi OPD (3B)',
          is_complete: true,
          pill_status: 'disetujui',
          status_label: 'Disetujui',
          incomplete_message: null,
          revision_note: null,
        },
      ],
    },
    {
      no: 2,
      opd_id: 'opd-bkad',
      kode_opd: 'BKAD',
      nama_opd: 'Badan Keuangan dan Aset Daerah',
      kategori_opd: 'Badan',
      evaluator_names: [],
      submission_id: null,
      audit_status: 'draft',
      audit_status_label: 'Draft Operator',
      progress_category: 'in_progress',
      approval_stage: 0,
      approval_stage_label: 'Operator OPD (Draft)',
      completed_forms_count: 2,
      total_forms: 11,
      completed_steps: 2,
      total_steps: 15,
      progress_percent: 13,
      updated_at: null,
      forms: [
        {
          code: '2b',
          short_label: '2B',
          name: 'Konteks Strategis (2B)',
          is_complete: true,
          pill_status: 'lengkap',
          status_label: 'Lengkap',
          incomplete_message: null,
          revision_note: null,
        },
        {
          code: '2c',
          short_label: '2C',
          name: 'Konteks Operasional (2C)',
          is_complete: true,
          pill_status: 'lengkap',
          status_label: 'Lengkap',
          incomplete_message: null,
          revision_note: null,
        },
        {
          code: '3b',
          short_label: '3B',
          name: 'Identifikasi OPD (3B)',
          is_complete: false,
          pill_status: 'belum',
          status_label: 'Belum',
          incomplete_message:
            'Urusan Pemerintahan belum dipilih atau daftar risiko strategis OPD belum ditambahkan.',
          revision_note: null,
        },
      ],
    },
  ],
}

function renderFeature() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  return render(
    <QueryClientProvider client={queryClient}>
      <ThemeProvider>
        <DirectionProvider>
          <ProgresOpdFeature />
        </DirectionProvider>
      </ThemeProvider>
    </QueryClientProvider>
  )
}

describe('Progres Pengerjaan OPD', () => {
  beforeEach(async () => {
    await page.viewport(1280, 800)
    useAuthStore.getState().auth.reset()
    vi.clearAllMocks()
    vi.mocked(progresOpdService.getReport).mockResolvedValue(mockProgresData)
  })

  afterEach(() => {
    useAuthStore.getState().auth.reset()
  })

  it('shows menu under Pelaporan & Dokumen for Administrator/Superadmin and hides from Bapperida & Bupati', () => {
    const adminUrls = sidebarData.navGroups.flatMap((group) =>
      filterAuthorizedNavItems(group.items, {
        hasPermission: (p) => p === 'progres_opd.view',
        hasRole: (r) => r === 'Administrator',
        isSuperadmin: false,
        isPimpinanDaerah: false,
        canAccessReviewRisiko: false,
        opdId: null,
      }).map((item) => item.url)
    )
    expect(adminUrls).toContain('/progres-opd')

    const bapperidaUrls = sidebarData.navGroups.flatMap((group) =>
      filterAuthorizedNavItems(group.items, {
        hasPermission: (p) =>
          p === 'laporan_risiko_pemda.view' || p === 'laporan_iku.view',
        hasRole: (r) => r === 'Bapperida',
        isSuperadmin: false,
        isPimpinanDaerah: false,
        canAccessReviewRisiko: false,
        opdId: null,
      }).map((item) => item.url)
    )
    expect(bapperidaUrls).not.toContain('/progres-opd')

    const bupatiUrls = sidebarData.navGroups.flatMap((group) =>
      filterAuthorizedNavItems(group.items, {
        hasPermission: () => true,
        hasRole: (r) => r === 'Executive',
        isSuperadmin: false,
        isPimpinanDaerah: true,
        canAccessReviewRisiko: true,
        opdId: null,
      }).map((item) => item.url)
    )
    expect(bupatiUrls).not.toContain('/progres-opd')
  })

  it('renders KPI summary, 15-step progress bars, 2B-FRA pills, detail drawer, and Excel export', async () => {
    useAuthStore.getState().auth.setUser({
      id: 'admin-1',
      name: 'Administrator Pemda',
      email: 'admin@pemda.go.id',
      nip: '198001012010011002',
      phone: null,
      jabatan: 'Administrator',
      opd_id: null,
      role: 'Administrator',
      roles: ['Administrator'],
      permissions: ['progres_opd.view', 'progres_opd.export', 'laporan.view'],
      status: 'active',
      two_factor_enabled: false,
    })

    const screen = await renderFeature()

    await expect
      .element(screen.getByText('Kategori Perangkat Daerah'))
      .toBeInTheDocument()
    const tahunTrigger = screen.getByRole('combobox', { name: 'Tahun Penilaian' })
    await expect.element(tahunTrigger).toBeEnabled()
    expect(progresOpdService.getReport).toHaveBeenCalledWith({})

    await expect.element(screen.getByText('57%')).toBeInTheDocument()
    await expect
      .element(screen.getByText('Dinas Pekerjaan Umum dan Tata Ruang'))
      .toBeInTheDocument()
    await expect
      .element(screen.getByText('100%', { exact: true }))
      .toBeInTheDocument()
    await expect.element(screen.getByText('15/15 langkah')).toBeInTheDocument()
    await expect
      .element(screen.getByText('Badan Keuangan dan Aset Daerah'))
      .toBeInTheDocument()
    await expect
      .element(screen.getByText('13%', { exact: true }))
      .toBeInTheDocument()
    await expect.element(screen.getByText('2/15 langkah')).toBeInTheDocument()

    // Open detail drawer for BKAD
    const detailButtons = screen.getByRole('button', { name: 'Detail' })
    await userEvent.click(detailButtons.nth(1))
    await expect
      .element(screen.getByText('Rincian 11 Formulir Pengelolaan Risiko'))
      .toBeInTheDocument()
    await expect
      .element(
        screen.getByText(
          'Urusan Pemerintahan belum dipilih atau daftar risiko strategis OPD belum ditambahkan.'
        )
      )
      .toBeInTheDocument()

    // Trigger Excel export
    await userEvent.keyboard('{Escape}')
    await userEvent.click(
      screen.getByRole('button', { name: /Unduh Excel/i })
    )
    expect(progresOpdService.exportExcel).toHaveBeenCalledTimes(1)

    // Switch Tahun Penilaian
    await userEvent.click(tahunTrigger)
    await userEvent.click(page.getByRole('option', { name: '2025' }))
    expect(progresOpdService.getReport).toHaveBeenCalledWith({ tahun: 2025 })
  })
})
