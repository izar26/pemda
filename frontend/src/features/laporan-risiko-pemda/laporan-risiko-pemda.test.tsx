import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { page, userEvent } from 'vitest/browser'
import { sidebarData } from '@/components/layout/data/sidebar-data'
import { filterAuthorizedNavItems } from '@/components/layout/nav-permissions'
import { DirectionProvider } from '@/context/direction-provider'
import { ThemeProvider } from '@/context/theme-provider'
import { LaporanRisikoSeluruhOpdFeature } from '@/features/laporan-risiko-pemda'
import { laporanRisikoPemdaService } from '@/services/laporan-risiko-pemda-service'
import { opdService } from '@/services/opd-service'
import { useAuthStore } from '@/stores/auth-store'
import type { LaporanRisikoPemdaData } from '@/types/laporan-risiko-pemda'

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
      pathname: '/laporan-risiko-seluruh-opd',
      href: '/laporan-risiko-seluruh-opd',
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

vi.mock('@/services/laporan-risiko-pemda-service', () => ({
  laporanRisikoPemdaService: {
    getReport: vi.fn(),
    exportExcel: vi.fn().mockResolvedValue(undefined),
  },
}))

vi.mock('@/services/opd-service', () => ({
  opdService: {
    getOpds: vi.fn(),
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
        id: 'periode-2026',
        tahun_penilaian: 2026,
        nama: 'RPJMD 2026-2030',
        rentang_tahun: '2026 - 2030',
        status: 'tidak_aktif',
      },
    ]),
  },
}))

const mockReportData: LaporanRisikoPemdaData = {
  meta: {
    nama_pemda: 'Pemerintah Kabupaten Cianjur',
    periode: {
      id: 'periode-2027',
      nama: 'RPJMD 2026-2030',
      tahun_penilaian: 2027,
      tahun_kode: '27',
      rentang_tahun: '2026 - 2030',
    },
    audit_filter: 'all',
    available_periodes: [
      {
        id: 'periode-2027',
        tahun_penilaian: 2027,
        nama: 'RPJMD 2026-2030',
        rentang_tahun: '2026 - 2030',
        status: 'aktif',
      },
    ],
    kategori_options: ['Risiko Operasional', 'Risiko Strategis'],
  },
  summary: {
    total_risiko: 2,
    total_opd: 2,
    opd_approved: 1,
    sudah_dianalisis: 1,
  },
  permissions: {
    can_export: true,
  },
  items: [
    {
      no: 1,
      id: 'item-1',
      opd_id: 'opd-dputr',
      skpd_pengampu: 'Dinas Pekerjaan Umum dan Tata Ruang',
      skpd_kode: 'DPUTR',
      audit_status: 'approved',
      audit_status_label: 'Approved Inspektorat',
      sasaran_strategis: 'Meningkatnya Kemantapan Jalan',
      indikator_kinerja: 'Persentase Jalan Mantap',
      kategori_risiko: 'Risiko Operasional',
      uraian_risiko: 'Keterlambatan lelang proyek perbaikan jalan',
      kode_risiko: 'RSO.27.DPUTR.RO.001',
      pemilik_risiko: 'Kepala DPUTR',
      sebab_uraian: 'Keterlambatan penyusunan HPS',
      sebab_sumber: 'Method',
      sifat_risiko: 'C',
      dampak_uraian: 'Target kemantapan jalan meleset',
      pihak_terkena: 'Masyarakat pengguna jalan',
      existing_control: {
        ada: true,
        ada_label: 'Ada',
        uraian: 'Reviu dokumen PBJ oleh PPK dan UKPBJ',
        sub_unsur_spip: 'Penilaian Risiko Pengendalian',
        memadai: true,
        memadai_label: 'Memadai',
      },
      nilai_risiko_residu: {
        skor: 12,
        zona: 'kuning',
        tingkat: 'Sedang',
        display: '12 (Sedang)',
      },
    },
    {
      no: 2,
      id: 'item-2',
      opd_id: 'opd-dinkes',
      skpd_pengampu: 'Dinas Kesehatan',
      skpd_kode: 'DINKES',
      audit_status: 'draft',
      audit_status_label: 'Draft',
      sasaran_strategis: 'Menurunnya Angka Stunting',
      indikator_kinerja: 'Prevalensi Stunting',
      kategori_risiko: 'Risiko Strategis',
      uraian_risiko: 'Distribusi PMT tidak tepat sasaran',
      kode_risiko: 'RSO.27.DINKES.RS.001',
      pemilik_risiko: 'Kepala Dinkes',
      sebab_uraian: 'Validasi data posyandu belum seragam',
      sebab_sumber: 'Internal',
      sifat_risiko: 'UC',
      dampak_uraian: 'Prevalensi stunting stagnan',
      pihak_terkena: 'Balita rentan',
      existing_control: {
        ada: null,
        ada_label: '-',
        uraian: '-',
        sub_unsur_spip: '-',
        memadai: null,
        memadai_label: '-',
      },
      nilai_risiko_residu: {
        skor: null,
        zona: null,
        tingkat: null,
        display: '-',
      },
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
          <LaporanRisikoSeluruhOpdFeature />
        </DirectionProvider>
      </ThemeProvider>
    </QueryClientProvider>
  )
}

describe('Laporan Risiko Seluruh OPD (Bapperida)', () => {
  beforeEach(async () => {
    await page.viewport(1280, 800)
    useAuthStore.getState().auth.reset()
    vi.clearAllMocks()

    vi.mocked(opdService.getOpds).mockResolvedValue([
      {
        id: 'opd-dputr',
        nama: 'Dinas Pekerjaan Umum dan Tata Ruang',
        kode: 'DPUTR',
        kategori: 'Dinas',
        is_active: true,
        urutan: 1,
      },
      {
        id: 'opd-dinkes',
        nama: 'Dinas Kesehatan',
        kode: 'DINKES',
        kategori: 'Dinas',
        is_active: true,
        urutan: 2,
      },
    ])
    vi.mocked(laporanRisikoPemdaService.getReport).mockResolvedValue(
      mockReportData
    )
  })

  afterEach(() => {
    useAuthStore.getState().auth.reset()
  })

  it('exposes sidebar menu for Bapperida only and hides it from Operator OPD & Bupati', () => {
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
    expect(bapperidaUrls).toContain('/laporan-risiko-seluruh-opd')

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
    expect(bupatiUrls).not.toContain('/laporan-risiko-seluruh-opd')
  })

  it('renders Pemda worksheet multi-header table, existing control, Nilai Risiko Residu, and triggers export', async () => {
    useAuthStore.getState().auth.setUser({
      id: 'bapperida-1',
      name: 'Admin Bapperida',
      email: 'bapperida@pemda.go.id',
      nip: '198001012010011001',
      phone: null,
      jabatan: 'Kepala Bidang',
      opd_id: null,
      role: 'Bapperida',
      roles: ['Bapperida'],
      permissions: ['laporan_risiko_pemda.view', 'laporan_risiko_pemda.export'],
      status: 'active',
      two_factor_enabled: false,
    })

    const screen = await renderFeature()

    await expect
      .element(screen.getByText('SKPD Pengampu (OPD)'))
      .toBeInTheDocument()
    const tahunTrigger = screen.getByRole('combobox', { name: 'Tahun Penilaian' })
    await expect.element(tahunTrigger).toBeEnabled()
    expect(laporanRisikoPemdaService.getReport).toHaveBeenCalledWith({})

    await expect
      .element(screen.getByText('Pemerintah Kabupaten Cianjur'))
      .toBeInTheDocument()
    await expect.element(screen.getByText('2027 (27)')).toBeInTheDocument()
    await expect.element(screen.getByText('2026 - 2030')).toBeInTheDocument()
    await expect
      .element(screen.getByText('Existing control / Pengendalian yang Ada'))
      .toBeInTheDocument()
    await expect
      .element(screen.getByText('NILAI RISIKO RESIDU', { exact: true }))
      .toBeInTheDocument()
    await expect
      .element(screen.getByText('RSO.27.DPUTR.RO.001'))
      .toBeInTheDocument()
    await expect.element(screen.getByText('12 (Sedang)')).toBeInTheDocument()
    await expect
      .element(screen.getByText('Penilaian Risiko Pengendalian'))
      .toBeInTheDocument()
    await expect
      .element(screen.getByText('RSO.27.DINKES.RS.001'))
      .toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: /Unduh Excel/i })
    )
    expect(laporanRisikoPemdaService.exportExcel).toHaveBeenCalledTimes(1)

    await userEvent.click(tahunTrigger)
    await userEvent.click(screen.getByRole('option', { name: '2026' }))
    expect(laporanRisikoPemdaService.getReport).toHaveBeenCalledWith({
      tahun: 2026,
    })
  })
})
