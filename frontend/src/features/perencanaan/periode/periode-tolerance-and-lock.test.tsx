import { PeriodeSwitchYearDialog } from './components/dialogs/periode-switch-year-dialog'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import '@/styles/index.css'
import { PeriodeStatusBanner } from '@/components/periode-status-banner'
import { perencanaanService } from '@/services/perencanaan-service'
import type { PeriodePenilaianItem } from '@/types/perencanaan'
import { PeriodeExtendDialog } from './components/dialogs/periode-extend-dialog'

const mockPermissions = {
  hasPermission: vi.fn((perm: string) => perm === 'periode.edit'),
  hasRole: vi.fn(() => false),
}

vi.mock('@/hooks/use-permissions', () => ({
  usePermissions: () => mockPermissions,
}))

vi.mock('@tanstack/react-router', () => ({
  Link: ({
    to,
    children,
    ...rest
  }: {
    to: string
    children: React.ReactNode
    className?: string
  }) => (
    <a href={to} {...rest}>
      {children}
    </a>
  ),
}))

function createPeriodeFixture(
  overrides: Partial<PeriodePenilaianItem> = {}
): PeriodePenilaianItem {
  return {
    id: 'periode-1',
    nama_periode: 'RPJMD 2026 - 2030',
    tahun_mulai: 2026,
    tahun_akhir: 2030,
    tahun_penilaian: 2026,
    rentang_tahun: '2026 - 2030',
    tanggal_mulai: '2026-01-02',
    tanggal_akhir: '2026-12-30',
    tanggal_perpanjangan: null,
    catatan_perpanjangan: null,
    batas_akhir_efektif: '2026-12-30',
    fase_waktu: 'normal',
    is_masa_toleransi: false,
    is_kadaluarsa: false,
    status: 'aktif',
    is_aktif: true,
    sisa_hari: 10,
    sisa_hari_toleransi: null,
    sisa_hari_efektif: 10,
    keterangan: null,
    created_by: null,
    created_at: '2026-01-01T00:00:00Z',
    updated_at: '2026-01-01T00:00:00Z',
    ...overrides,
  }
}

function renderWithQuery(ui: React.ReactNode) {
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(<QueryClientProvider client={qc}>{ui}</QueryClientProvider>)
}

describe('PeriodeStatusBanner & PeriodeExtendDialog', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  it('tidak menampilkan banner pada fase normal', async () => {
    const periode = createPeriodeFixture({ fase_waktu: 'normal' })
    const screen = await renderWithQuery(<PeriodeStatusBanner periode={periode} />)

    expect(screen.container.innerHTML.trim()).toBe('')
  })

  it('menampilkan banner warning PERIODE TOLERANSI beserta catatan perpanjangan', async () => {
    const periode = createPeriodeFixture({
      tanggal_perpanjangan: '2027-01-10',
      catatan_perpanjangan: 'Rekonsiliasi akhir tahun OPD',
      batas_akhir_efektif: '2027-01-10',
      fase_waktu: 'toleransi',
      is_masa_toleransi: true,
      is_kadaluarsa: false,
      sisa_hari: -2,
      sisa_hari_toleransi: 8,
      sisa_hari_efektif: 8,
    })

    const screen = await renderWithQuery(<PeriodeStatusBanner periode={periode} />)

    await expect.element(screen.getByText('PERIODE TOLERANSI')).toBeInTheDocument()
    await expect
      .element(screen.getByText(/Rekonsiliasi akhir tahun OPD/i))
      .toBeInTheDocument()
    await expect
      .element(screen.getByRole('link', { name: /Kelola Perpanjangan/i }))
      .toBeInTheDocument()
  })

  it('menampilkan banner PERIODE KADALUARSA (read-only) saat lewat batas', async () => {
    const periode = createPeriodeFixture({
      fase_waktu: 'kadaluarsa',
      is_masa_toleransi: false,
      is_kadaluarsa: true,
      sisa_hari: -3,
      sisa_hari_efektif: -3,
    })

    const screen = await renderWithQuery(<PeriodeStatusBanner periode={periode} />)

    await expect.element(screen.getByText('PERIODE KADALUARSA')).toBeInTheDocument()
    await expect
      .element(screen.getByText(/Formulir Terkunci/i))
      .toBeInTheDocument()
    await expect
      .element(screen.getByRole('link', { name: /Atur Perpanjangan/i }))
      .toBeInTheDocument()
  })

  it('menyimpan dan mencabut perpanjangan lewat PeriodeExtendDialog', async () => {
    const periode = createPeriodeFixture({
      tanggal_perpanjangan: '2027-01-05',
      catatan_perpanjangan: 'Toleransi awal',
      fase_waktu: 'toleransi',
      is_masa_toleransi: true,
    })

    const extendSpy = vi
      .spyOn(perencanaanService, 'extendPeriode')
      .mockResolvedValue(periode)
    const onSuccess = vi.fn()

    const screen = await renderWithQuery(
      <PeriodeExtendDialog
        open={true}
        onOpenChange={vi.fn()}
        currentRow={periode}
        onSuccess={onSuccess}
      />
    )

    const dateInput = screen.getByLabelText(/Tanggal Batas Toleransi/i)
    await userEvent.fill(dateInput, '2027-01-15')

    const noteInput = screen.getByPlaceholder(
      /Perpanjangan penyelesaian rekonsiliasi/i
    )
    await userEvent.clear(noteInput)
    await userEvent.type(noteInput, 'Diperpanjang hingga 15 Januari')

    await userEvent.click(
      screen.getByRole('button', { name: 'Simpan Perpanjangan' })
    )

    expect(extendSpy).toHaveBeenCalledWith('periode-1', {
      tanggal_perpanjangan: '2027-01-15',
      catatan_perpanjangan: 'Diperpanjang hingga 15 Januari',
    })
    expect(onSuccess).toHaveBeenCalledTimes(1)

    await userEvent.click(
      screen.getByRole('button', { name: 'Cabut Perpanjangan' })
    )

    expect(extendSpy).toHaveBeenLastCalledWith('periode-1', {
      tanggal_perpanjangan: null,
      catatan_perpanjangan: null,
    })
  })
})

describe('Aktivasi tahun dengan pengajuan berjalan', () => {
  const source = createPeriodeFixture({ pending_submission_count: 2 })
  const target = createPeriodeFixture({ id: 'periode-2', tahun_penilaian: 2027, is_aktif: false, status: 'tidak_aktif' })
  beforeEach(() => {
    vi.restoreAllMocks()
    vi.spyOn(perencanaanService, 'getActivePeriode').mockResolvedValue(source)
  })

  it('menolak aktivasi oleh editor biasa saat ada review', async () => {
    mockPermissions.hasPermission.mockImplementation(perm => perm === 'periode.edit')
    const screen = await renderWithQuery(
      <PeriodeSwitchYearDialog open currentRow={target} targetYear={2027} onOpenChange={vi.fn()} onSuccess={vi.fn()} />
    )
    await expect.element(screen.getByText(/Selesaikan pengajuan/)).toBeVisible()
    await expect.element(screen.getByRole('button', {name: 'Aktifkan secara paksa'})).not.toBeInTheDocument()
  })

  it('meminta alasan dan konfirmasi serta mengirim ID sumber', async () => {
    mockPermissions.hasPermission.mockImplementation(() => true)
    const switchYear = vi.spyOn(perencanaanService, 'switchTahun').mockResolvedValue(target)
    const screen = await renderWithQuery(
      <PeriodeSwitchYearDialog open currentRow={target} targetYear={2027} onOpenChange={vi.fn()} onSuccess={vi.fn()} />
    )
    const confirm = screen.getByRole('button', {name: 'Aktifkan secara paksa'})
    await expect.element(confirm).toBeDisabled()
    await userEvent.fill(screen.getByRole('textbox'), 'Buka 2027')
    await expect.element(confirm).toBeDisabled()
    await userEvent.click(screen.getByRole('checkbox'))
    await userEvent.click(confirm)
    expect(switchYear).toHaveBeenCalledWith(target.id,2027,{ override:true, alasan:'Buka 2027', expected_active_periode_id:source.id })
  })
})
