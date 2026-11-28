import { render } from 'vitest-browser-react'
import { page, userEvent } from 'vitest/browser'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { IndikatorCard } from './components/table/indikator-card'
import { IndikatorActionDialog } from './components/dialogs/indikator-action-dialog'
import type {
  IndikatorPenilaianItem,
  SasaranPenilaianItem,
} from '@/types/perencanaan'

const mockCreateIndikator = vi.fn()
const mockUpdateIndikator = vi.fn()

vi.mock('@/services/perencanaan-service', () => ({
  perencanaanService: {
    createIndikator: (...args: unknown[]) => mockCreateIndikator(...args),
    updateIndikator: (...args: unknown[]) => mockUpdateIndikator(...args),
  },
}))

const baseSasaran: SasaranPenilaianItem = {
  id: 'sas-1',
  periode_penilaian_id: 'per-1',
  opd_id: 'opd-1',
  tujuan_penilaian_id: 'tuj-1',
  kode_sasaran: '1.1',
  sasaran: 'Menciptakan layanan informasi publik',
  urutan: 1,
  keterangan: null,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
}

const baseIndikator: IndikatorPenilaianItem = {
  id: 'ind-1',
  periode_penilaian_id: 'per-1',
  opd_id: 'opd-1',
  tujuan_penilaian_id: 'tuj-1',
  sasaran_penilaian_id: 'sas-1',
  kode_indikator: 'IKU-01',
  indikator: 'Indeks Keterbukaan Informasi Publik',
  jenis: 'IKU',
  target: '90',
  satuan: 'Poin',
  urutan: 1,
  keterangan: null,
  created_at: '2026-01-01T00:00:00Z',
  updated_at: '2026-01-01T00:00:00Z',
}

describe('IndikatorCard & IndikatorActionDialog Target & Satuan', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mockCreateIndikator.mockResolvedValue(baseIndikator)
    mockUpdateIndikator.mockResolvedValue(baseIndikator)
  })

  it('displays target and satuan badges alongside indicator text in IndikatorCard', async () => {
    await render(
      <IndikatorCard
        indikator={baseIndikator}
        indIdx={0}
        tujuanIdx={0}
        sasaranIdx={0}
        sasaranId='sas-1'
        childIndikators={[baseIndikator]}
        canEdit={true}
        canDelete={true}
        dragState={null}
        dragOverId={null}
        setDragState={vi.fn()}
        setDragOverId={vi.fn()}
        applyReorderIndikator={vi.fn()}
        onEditIndikator={vi.fn()}
        onDeleteIndikator={vi.fn()}
      />
    )

    await expect.element(page.getByText('Indeks Keterbukaan Informasi Publik')).toBeVisible()
    await expect.element(page.getByText('Target', { exact: true })).toBeVisible()
    await expect.element(page.getByText('90', { exact: true })).toBeVisible()
    await expect.element(page.getByText('Satuan', { exact: true })).toBeVisible()
    await expect.element(page.getByText('Poin', { exact: true })).toBeVisible()
  })

  it('submits target and satuan values when creating an indicator', async () => {
    const onSuccess = vi.fn()
    const onOpenChange = vi.fn()

    await render(
      <IndikatorActionDialog
        open={true}
        onOpenChange={onOpenChange}
        parentSasaran={baseSasaran}
        onSuccess={onSuccess}
      />
    )

    await userEvent.fill(
      page.getByPlaceholder('Contoh: Persentase jalan kabupaten dalam kondisi mantap (%)'),
      'Indeks Pemerintah Digital'
    )
    await userEvent.fill(page.getByPlaceholder('Contoh: 85 atau 100'), '4.2')
    await userEvent.fill(page.getByPlaceholder('Contoh: %, Poin, Nilai, Dokumen'), 'Indeks')
    await userEvent.click(page.getByRole('button', { name: 'Simpan Indikator' }))

    await vi.waitFor(() => {
      expect(mockCreateIndikator).toHaveBeenCalledWith(
        expect.objectContaining({
          sasaran_penilaian_id: 'sas-1',
          indikator: 'Indeks Pemerintah Digital',
          target: '4.2',
          satuan: 'Indeks',
        })
      )
    })
  })
})
