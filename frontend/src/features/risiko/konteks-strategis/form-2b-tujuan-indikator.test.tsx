import { render } from 'vitest-browser-react'
import { page, userEvent } from 'vitest/browser'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { Form } from '@/components/ui/form'
import { StrategisFields } from './components/strategis-fields'
import { useKonteksStrategisForm } from './hooks/use-konteks-strategis-form'
import { LaporanTable2B } from '@/features/laporan/components/laporan-table-2b'
import { TujuanCard } from '@/features/perencanaan/tujuan/components/table/tujuan-card'
import type { KonteksPenilaianItem } from '@/types/risiko'
import type { TujuanPenilaianItem } from '@/types/perencanaan'

const mockNavigate = vi.fn()
const mockGetSumberData = vi.fn()
const mockGetPaginatedTujuan = vi.fn()
const mockGetPaginatedSasaran = vi.fn()
const mockGetPaginatedIndikator = vi.fn()

vi.mock('@tanstack/react-router', () => ({
  useNavigate: () => mockNavigate,
}))

vi.mock('@/services/master-data-service', () => ({
  masterDataService: {
    getItems: (...args: unknown[]) => mockGetSumberData(...args),
  },
}))

vi.mock('@/services/perencanaan-service', () => ({
  perencanaanService: {
    getPaginatedTujuan: (...args: unknown[]) => mockGetPaginatedTujuan(...args),
    getPaginatedSasaran: (...args: unknown[]) => mockGetPaginatedSasaran(...args),
    getPaginatedIndikator: (...args: unknown[]) => mockGetPaginatedIndikator(...args),
  },
}))

const sampleTujuan: TujuanPenilaianItem = {
  id: 'tuj-1',
  periode_penilaian_id: 'per-1',
  opd_id: 'opd-1',
  sumber_data_id: 'sd-1',
  kode_tujuan: 'TUJ-01',
  tujuan: 'Mewujudkan tata kelola pemerintahan yang akuntabel',
  urutan: 1,
  keterangan: null,
  sasaran_count: 1,
  indikator_tujuan_count: 2,
  indikator_tujuans: [
    {
      id: 'ti-1',
      periode_penilaian_id: 'per-1',
      opd_id: 'opd-1',
      tujuan_penilaian_id: 'tuj-1',
      indikator: 'Nilai SAKIP Perangkat Daerah',
      target: '85',
      satuan: 'Poin',
      urutan: 1,
    },
    {
      id: 'ti-2',
      periode_penilaian_id: 'per-1',
      opd_id: 'opd-1',
      tujuan_penilaian_id: 'tuj-1',
      indikator: 'Indeks Kepuasan Masyarakat',
      target: '90',
      satuan: 'Nilai',
      urutan: 2,
    },
  ],
  sumber_data: { id: 'sd-1', nama: 'Renstra SKPD' },
  opd: { id: 'opd-1', nama: 'Sekretariat DPRD', kode: 'SETWAN', kategori: 'Dinas' },
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
}

function HarnessForm2B() {
  const formState = useKonteksStrategisForm({
    effectiveOpdId: 'opd-1',
    activePeriodeId: 'per-1',
    konteks2B: null,
    opdMeta: null,
    refetchWizardProgress: async () => undefined,
  })

  return (
    <Form {...formState.form}>
      <form onSubmit={formState.form.handleSubmit(formState.handleFormSubmit)}>
        <StrategisFields
          form={formState.form}
          canEdit={true}
          watchedSumberDataId={formState.watchedSumberDataId}
          watchedTujuanId={formState.watchedTujuanId}
          watchedTujuanIndikatorIds={formState.watchedTujuanIndikatorIds}
          watchedSasaranIds={formState.watchedSasaranIds}
          watchedIndikatorIds={formState.watchedIndikatorIds}
          sumberDataList={formState.sumberDataList}
          isLoadingSumberData={formState.isLoadingSumberData}
          tujuanList={formState.tujuanList}
          isLoadingTujuan={formState.isLoadingTujuan}
          availableTujuanIndikators={formState.availableTujuanIndikators}
          sasaranList={formState.sasaranList}
          isLoadingSasaran={formState.isLoadingSasaran}
          availableIndikators={formState.availableIndikators}
          isLoadingIndikator={formState.isLoadingIndikator}
          handleSumberDataChange={formState.handleSumberDataChange}
          handleTujuanChange={formState.handleTujuanChange}
          toggleTujuanIndikator={formState.toggleTujuanIndikator}
          toggleAllTujuanIndikators={formState.toggleAllTujuanIndikators}
          toggleSasaran={formState.toggleSasaran}
          toggleAllSasaran={formState.toggleAllSasaran}
          toggleIndikator={formState.toggleIndikator}
          toggleAllIndikators={formState.toggleAllIndikators}
        />
        <div data-testid='selected-ti-count'>
          {formState.watchedTujuanIndikatorIds.length}
        </div>
      </form>
    </Form>
  )
}

describe('Form 2B Indikator Tujuan & New Layout', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockGetSumberData.mockResolvedValue({
      data: [{ id: 'sd-1', nama: 'Renstra SKPD' }],
    })
    mockGetPaginatedTujuan.mockResolvedValue({
      data: [sampleTujuan],
    })
    mockGetPaginatedSasaran.mockResolvedValue({
      data: [
        {
          id: 'sas-1',
          periode_penilaian_id: 'per-1',
          tujuan_penilaian_id: 'tuj-1',
          opd_id: 'opd-1',
          kode_sasaran: '1.1',
          sasaran: 'Meningkatnya layanan fasilitasi DPRD',
          urutan: 1,
          keterangan: null,
          indikator_count: 1,
          created_at: '2026-01-01T00:00:00Z',
          updated_at: '2026-01-01T00:00:00Z',
        },
      ],
    })
    mockGetPaginatedIndikator.mockResolvedValue({
      data: [
        {
          id: 'ind-1',
          periode_penilaian_id: 'per-1',
          opd_id: 'opd-1',
          tujuan_penilaian_id: 'tuj-1',
          sasaran_penilaian_id: 'sas-1',
          kode_indikator: 'IKU-01',
          indikator: 'Persentase rancangan perda yang difasilitasi',
          target: '100',
          satuan: '%',
          jenis: 'IKU',
          urutan: 1,
          keterangan: null,
          created_at: '2026-01-01T00:00:00Z',
          updated_at: '2026-01-01T00:00:00Z',
        },
      ],
    })
  })

  it('auto-selects all Indikator Tujuan when selecting a Tujuan Strategis', async () => {
    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    })

    await render(
      <QueryClientProvider client={queryClient}>
        <HarnessForm2B />
      </QueryClientProvider>
    )

    const tujuanLabel = page.getByText('Mewujudkan tata kelola pemerintahan yang akuntabel')
    await expect.element(tujuanLabel).toBeVisible()
    await userEvent.click(tujuanLabel)

    await expect.element(page.getByText('Nilai SAKIP Perangkat Daerah')).toBeVisible()
    await expect.element(page.getByText('Indeks Kepuasan Masyarakat')).toBeVisible()
    await expect.element(page.getByTestId('selected-ti-count')).toHaveTextContent('2')

    const sasaranLabel = page.getByText('Meningkatnya layanan fasilitasi DPRD')
    await expect.element(sasaranLabel).toBeVisible()
    await userEvent.click(sasaranLabel)

    await expect.element(page.getByText('Target: 100 / %')).toBeVisible()
  })

  it('renders LaporanTable2B with Indikator Tujuan and IKU Renstra OPD tables', async () => {
    const laporanItem: KonteksPenilaianItem = {
      id: 'ctx-1',
      periode_penilaian_id: 'per-1',
      opd_id: 'opd-1',
      sumber_data_id: 'sd-1',
      tujuan_penilaian_id: 'tuj-1',
      nama_pemda: 'Pemerintah Kabupaten Cianjur',
      informasi_lain: '-',
      nama_kepala: 'Kepala SKPD',
      nip_kepala: '19700101',
      jabatan_kepala: 'Sekretaris DPRD',
      tanggal_penetapan: '2026-01-10',
      status: 'final',
      periode: {
        id: 'per-1',
        nama_periode: 'RPJMD 2026 - 2030',
        tahun_penilaian: 2026,
        rentang_tahun: '2026 - 2030',
        status: 'aktif',
      },
      opd: { id: 'opd-1', nama: 'Sekretariat DPRD', kode: 'SETWAN', kategori: 'Dinas' },
      sumber_data: { id: 'sd-1', nama: 'Renstra SKPD' },
      tujuan: { id: 'tuj-1', kode_tujuan: 'TUJ-01', tujuan: sampleTujuan.tujuan, urutan: 1 },
      tujuan_indikators: sampleTujuan.indikator_tujuans,
      sasarans: [
        { id: 'sas-1', kode_sasaran: '1.1', sasaran: 'Meningkatnya layanan fasilitasi DPRD', urutan: 1 },
      ],
      indikators: [
        {
          id: 'ind-1',
          sasaran_penilaian_id: 'sas-1',
          sasaran: 'Meningkatnya layanan fasilitasi DPRD',
          kode_indikator: 'IKU-01',
          indikator: 'Persentase rancangan perda yang difasilitasi',
          target: '100',
          satuan: '%',
          jenis: 'IKU',
          urutan: 1,
        },
      ],
    }

    await render(<LaporanTable2B data={laporanItem} />)

    await expect.element(page.getByText('Pemerintah Kabupaten Cianjur')).toBeVisible()
    await expect.element(page.getByText('Nilai SAKIP Perangkat Daerah')).toBeVisible()
    await expect.element(page.getByText('Target / Satuan')).toBeVisible()
    await expect.element(page.getByText('100 / %')).toBeVisible()
  })

  it('renders Indikator Tujuan table inside TujuanCard and invokes create callback', async () => {
    const onCreateTujuanIndikator = vi.fn()

    await render(
      <TujuanCard
        tujuan={sampleTujuan}
        tujuanIdx={0}
        filteredTujuans={[sampleTujuan]}
        sasaransByTujuan={{}}
        indikatorsBySasaran={{}}
        isTujuanCollapsed={false}
        collapsedSasaran={{}}
        toggleTujuan={vi.fn()}
        toggleSasaran={vi.fn()}
        canCreate={true}
        canEdit={true}
        canDelete={true}
        dragState={null}
        dragOverId={null}
        setDragState={vi.fn()}
        setDragOverId={vi.fn()}
        applyReorderTujuan={vi.fn()}
        applyReorderSasaran={vi.fn()}
        applyReorderIndikator={vi.fn()}
        onCreateTujuanIndikator={onCreateTujuanIndikator}
        onEditTujuanIndikator={vi.fn()}
        onDeleteTujuanIndikator={vi.fn()}
        onCreateSasaran={vi.fn()}
        onEditTujuan={vi.fn()}
        onDeleteTujuan={vi.fn()}
        onCreateIndikator={vi.fn()}
        onEditSasaran={vi.fn()}
        onDeleteSasaran={vi.fn()}
        onEditIndikator={vi.fn()}
        onDeleteIndikator={vi.fn()}
      />
    )

    await expect.element(page.getByText('Indikator Tujuan (2)')).toBeVisible()
    await expect.element(page.getByText('Nilai SAKIP Perangkat Daerah')).toBeVisible()
    await userEvent.click(page.getByRole('button', { name: 'IK Tujuan', exact: true }))
    expect(onCreateTujuanIndikator).toHaveBeenCalledWith(sampleTujuan)
  })
})
