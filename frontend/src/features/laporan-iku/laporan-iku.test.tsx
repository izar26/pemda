import { describe, expect, it, vi, beforeEach } from 'vitest'
import { render } from 'vitest-browser-react'
import { page, userEvent } from 'vitest/browser'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useAuthStore } from '@/stores/auth-store'
import { LaporanIkuFeature } from './index'
import type { LaporanIkuData } from '@/types/laporan-iku'

const mockGetActivePeriode = vi.fn()
const mockGetOpds = vi.fn()
const mockGetLaporanIku = vi.fn()
const mockSaveLaporanIku = vi.fn()
const mockExportLaporanIku = vi.fn()

vi.mock('@/components/layout/header', () => ({
  Header: ({ children }: { children: React.ReactNode }) => (
    <header>{children}</header>
  ),
}))
vi.mock('@/components/search', () => ({
  Search: () => <div />,
}))
vi.mock('@/components/layout/navbar-status', () => ({
  NavbarStatus: () => <div />,
}))
vi.mock('@/components/theme-switch', () => ({
  ThemeSwitch: () => <div />,
}))
vi.mock('@/components/config-drawer', () => ({
  ConfigDrawer: () => <div />,
}))
vi.mock('@/components/profile-dropdown', () => ({
  ProfileDropdown: () => <div />,
}))

vi.mock('@/services/perencanaan-service', () => ({
  perencanaanService: {
    getActivePeriode: (...args: unknown[]) => mockGetActivePeriode(...args),
  },
}))

vi.mock('@/services/opd-service', () => ({
  opdService: {
    getOpds: (...args: unknown[]) => mockGetOpds(...args),
  },
}))

vi.mock('@/services/laporan-iku-service', () => ({
  laporanIkuService: {
    getLaporan: (...args: unknown[]) => mockGetLaporanIku(...args),
    saveLaporan: (...args: unknown[]) => mockSaveLaporanIku(...args),
    exportExcel: (...args: unknown[]) => mockExportLaporanIku(...args),
  },
}))

const sampleResponse = (canEdit: boolean): LaporanIkuData => ({
  opd: {
    id: 'opd-1',
    nama: 'Dinas Kesehatan',
    kode: 'DINKES',
    kepala: 'Dr. Ahmad Fauzi',
  },
  periode: {
    id: 'per-1',
    nama: 'RPJMD 2026 - 2030',
    tahun: 2026,
    rentang_tahun: '2026 - 2030',
  },
  triwulan: 1,
  triwulan_label: 'Triwulan I',
  penanggung_jawab: 'Dr. Ahmad Fauzi',
  has_form_2b: true,
  summary: {
    total_iku: 1,
    iku_tercapai: 0,
    risiko_terjadi: 0,
    risiko_tidak_terjadi: 0,
  },
  permissions: {
    can_edit: canEdit,
    can_export: true,
  },
  items: [
    {
      no: 1,
      indikator_penilaian_id: 'ind-1',
      sasaran_penilaian_id: 'sas-1',
      sasaran: 'Meningkatnya layanan kesehatan primer',
      indikator: 'Cakupan puskesmas terakreditasi paripurna',
      kode_indikator: 'IKU-01',
      satuan: '%',
      target: '80',
      realisasi: canEdit ? null : '88%',
      capaian_persen: canEdit ? 0 : 110,
      has_capaian: !canEdit,
      status_capaian: canEdit ? null : 'Tercapai',
      hambatan: null,
      risk_source_type: null,
      risk_item_id: null,
      risiko_teridentifikasi: canEdit ? null : '[RS-01] Keterlambatan survei',
      keterjadian_risiko: canEdit ? null : 'tidak',
      uraian_keterjadian: null,
      dampak_iku: null,
      pengendalian_dilaksanakan: null,
      rencana_tindak_lanjut: null,
      pic_batas_waktu: null,
    },
  ],
  risk_options: [
    {
      key: '3b:risk-1',
      source_type: '3b',
      risk_item_id: 'risk-1',
      indikator_penilaian_id: 'ind-1',
      kode_risiko: 'RS-01',
      pernyataan_risiko: 'Keterlambatan pemenuhan standar akreditasi',
      label: '[RS-01] Keterlambatan pemenuhan standar akreditasi',
      default_dampak: 'Target akreditasi puskesmas tertunda',
      default_pengendalian: 'Supervisi tim mutu bulanan',
      default_rencana_tindak_lanjut: 'Pelatihan surveyor mutu',
      default_pic_batas_waktu: 'Kabid Yankes (TW II)',
    },
    {
      key: '3c:risk-2',
      source_type: '3c',
      risk_item_id: 'risk-2',
      indikator_penilaian_id: null,
      kode_risiko: 'RO-01',
      pernyataan_risiko: 'Kekosongan alat medis puskesmas',
      label: '[RO-01] Kekosongan alat medis puskesmas',
      default_dampak: 'Pelayanan terhambat',
      default_pengendalian: 'Monitoring stok alat mingguan',
      default_rencana_tindak_lanjut: 'Pengadaan darurat sarpras',
      default_pic_batas_waktu: 'Kasubag Farmasi (TW I)',
    },
  ],
})

function renderFeature() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  return render(
    <QueryClientProvider client={queryClient}>
      <LaporanIkuFeature />
    </QueryClientProvider>
  )
}

describe('LaporanIkuFeature', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockGetActivePeriode.mockResolvedValue({
      id: 'per-1',
      nama_periode: 'RPJMD 2026 - 2030',
      tahun_penilaian: 2026,
    })
    mockGetOpds.mockResolvedValue([
      { id: 'opd-1', nama: 'Dinas Kesehatan', kode: 'DINKES' },
    ])
  })

  it('computes capaian live, prefills from risk dropdown, and saves for Operator OPD', async () => {
    useAuthStore.setState((state) => ({
      ...state,
      auth: {
        ...state.auth,
        user: {
          id: 'u-1',
          name: 'Operator Dinkes',
          email: 'op@dinkes.test',
          role: 'Operator OPD',
          roles: ['Operator OPD'],
          permissions: ['laporan_iku.view', 'laporan_iku.edit', 'laporan_iku.export'],
          opd_id: 'opd-1',
          opd: { id: 'opd-1', nama: 'Dinas Kesehatan', kode: 'DINKES' },
        },
      },
    }))

    mockGetLaporanIku.mockResolvedValue(sampleResponse(true))
    mockSaveLaporanIku.mockResolvedValue({
      success: true,
      message: 'Laporan IKU berhasil disimpan.',
      data: sampleResponse(true),
    })

    await renderFeature()

    await expect
      .element(page.getByText('Cakupan puskesmas terakreditasi paripurna'))
      .toBeVisible()

    // Enter realization >= target -> auto computes 110% & Tercapai
    const realisasiInput = page.getByLabelText(
      'Realisasi Cakupan puskesmas terakreditasi paripurna'
    )
    await userEvent.fill(realisasiInput, '88')

    await expect.element(page.getByText('110%')).toBeVisible()
    await expect.element(page.getByText('Tercapai', { exact: true })).toBeVisible()

    // Open risk dropdown and choose 3b risk -> prefill Dampak & RTL
    await userEvent.click(
      page.getByRole('combobox').filter({ hasText: 'Pilih risiko teridentifikasi...' })
    )
    await expect
      .element(page.getByText('[RO-01] Kekosongan alat medis puskesmas'))
      .toBeVisible()
    await userEvent.click(
      page.getByText('[RS-01] Keterlambatan pemenuhan standar akreditasi')
    )

    await expect
      .element(page.getByPlaceholder('Dampak terhadap IKU...'))
      .toHaveValue('Target akreditasi puskesmas tertunda')

    await userEvent.click(page.getByRole('button', { name: 'Simpan Laporan' }))

    expect(mockSaveLaporanIku).toHaveBeenCalledWith(
      expect.objectContaining({
        opd_id: 'opd-1',
        triwulan: 1,
        items: expect.arrayContaining([
          expect.objectContaining({
            indikator_penilaian_id: 'ind-1',
            realisasi: '88',
            capaian_persen: 110,
            status_capaian: 'Tercapai',
            risk_source_type: '3b',
            risk_item_id: 'risk-1',
            dampak_iku: 'Target akreditasi puskesmas tertunda',
          }),
        ]),
      })
    )
  })

  it('renders strictly read-only view for Evaluator / Reviewer with assigned OPD scoping', async () => {
    useAuthStore.setState((state) => ({
      ...state,
      auth: {
        ...state.auth,
        user: {
          id: 'u-eval',
          name: 'Evaluator Binaan',
          email: 'eval@pemda.test',
          role: 'Evaluator / Reviewer',
          roles: ['Evaluator / Reviewer'],
          permissions: ['laporan_iku.view', 'laporan_iku.export'],
          opd_id: null,
        },
      },
    }))

    mockGetLaporanIku.mockResolvedValue(sampleResponse(false))

    await renderFeature()

    await expect.element(page.getByText('Mode Lihat (Read-Only)')).toBeVisible()
    await expect.element(page.getByText('OPD Binaan Anda (1)')).toBeVisible()
    await expect.element(page.getByText('110%')).toBeVisible()
    await expect.element(page.getByText('[RS-01] Keterlambatan survei')).toBeVisible()
    expect(
      page.getByRole('button', { name: 'Simpan Laporan' }).query()
    ).toBeNull()
  })
})
