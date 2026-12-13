import { afterEach, describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import '@/styles/index.css'
import type {
  IdentifikasiRisikoOpdItem,
  IdentifikasiRisikoOpdOperasionalItem,
  IdentifikasiRisikoOpdOperasionalMeta,
  KonteksOperasionalItemNode,
  RootCauseAnalysis,
} from '@/types/risiko'
import { risikoService } from '@/services/risiko-service'
import { OperasionalItemDialog } from '../konteks-operasional/components/operasional-item-dialog'
import { IdentifikasiOperasionalItemDialog } from '../identifikasi-operasional/components/identifikasi-operasional-item-dialog'
import { resolveRowRca } from './resolve-row-rca'

afterEach(() => {
  vi.restoreAllMocks()
})

describe('Pengelolaan Risiko Form Updates (2C, 3C, Row RCA)', () => {
  it('resolveRowRca resolves row-specific RCA for 3B/3C and fetches slot when missing', async () => {
    const existingRca: RootCauseAnalysis = {
      id: 'rca-1',
      why_1: 'A',
      why_2: 'B',
      why_3: null,
      why_4: null,
      why_5: null,
      akar_penyebab: 'C',
      jenis_penyebab: 'Method',
      kegiatan_pengendalian: null,
    }

    const row3c: IdentifikasiRisikoOpdOperasionalItem = {
      id: 'item-3c-1',
      identifikasi_operasional_id: 'doc-3c-1',
      operasional_sub_kegiatan_id: 'node-1',
      konteks_operasional_indikator_id: 'ind-2',
      nomor_urut: 1,
      kode_risiko: 'ROO.26.TEST.R1',
      probis: 'Operasional',
      kategori_risiko: 'Risiko Operasional',
      pernyataan_risiko: 'Risiko 1',
      pemilik_risiko: 'Kepala SKPD',
      sifat_risiko: 'C',
      resolved_program: 'Program A',
      resolved_kegiatan: 'Kegiatan A.1',
      resolved_sub_kegiatan: 'Sub A.1.1',
      resolved_indikator: 'Indikator 2',
      rca: existingRca,
    }

    const resolved = await resolveRowRca('3c', row3c)
    expect(resolved.id).toBe('rca-1')
    expect(resolved.source_type).toBe('3c')
    expect(resolved.item?.indikator).toBe('Indikator 2')

    const rowWithoutRca: IdentifikasiRisikoOpdItem = {
      id: 'item-3b-2',
      identifikasi_id: 'doc-3b-1',
      nomor_urut: 2,
      kode_risiko: 'RSO.26.TEST.R2',
      pernyataan_risiko: 'Risiko 3B',
      kategori_risiko: 'Risiko Operasional',
      pemilik_risiko: 'Kepala SKPD',
      sifat_risiko: 'C',
      resolved_sasaran: 'Sasaran 1',
      resolved_indikator: 'Indikator Sasaran 1',
      rca: null,
    }

    const getRcaSpy = vi
      .spyOn(risikoService, 'getRcaByItem')
      .mockResolvedValue({ ...existingRca, id: 'rca-fetched' })

    const fetched = await resolveRowRca('3b', rowWithoutRca)
    expect(getRcaSpy).toHaveBeenCalledWith('item-3b-2')
    expect(fetched.id).toBe('rca-fetched')
  })

  it('Form 2C OperasionalItemDialog can dynamically add multiple indicators and submit them', async () => {
    const saveSpy = vi
      .spyOn(risikoService, 'saveKonteksOperasionalItem')
      .mockResolvedValue({
        data: {
          id: 'prog-1',
          konteks_id: 'k-1',
          jenis: 'program',
          parent_id: null,
          kode: 'A',
          nama: 'Program Layanan Publik',
          urutan: 1,
          indikators: [],
        },
        message: 'ok',
      })

    const onSuccess = vi.fn()
    const onOpenChange = vi.fn()

    const screen = await render(
      <OperasionalItemDialog
        open={true}
        onOpenChange={onOpenChange}
        konteksId='k-1'
        targetJenis='program'
        programsList={[]}
        onSuccess={onSuccess}
      />
    )

    await userEvent.fill(
      screen.getByPlaceholder('Tuliskan nama program...'),
      'Program Layanan Publik'
    )

    await userEvent.click(screen.getByRole('button', { name: 'Tambah Indikator' }))

    const indikatorInputs = screen.getByPlaceholder(
      'Contoh: Indeks Kepuasan Layanan Informasi Publik'
    )
    const targetInputs = screen.getByPlaceholder('85.50 / 100%')

    await userEvent.fill(indikatorInputs.nth(0), 'Indikator Kesatu')
    await userEvent.fill(targetInputs.nth(0), '90')
    await userEvent.fill(indikatorInputs.nth(1), 'Indikator Kedua')
    await userEvent.fill(targetInputs.nth(1), '100')

    await userEvent.click(screen.getByRole('button', { name: 'Tambahkan' }))

    expect(saveSpy).toHaveBeenCalledWith(
      'k-1',
      expect.objectContaining({
        jenis: 'program',
        nama: 'Program Layanan Publik',
        indikators: [
          expect.objectContaining({ indikator: 'Indikator Kesatu', target: '90' }),
          expect.objectContaining({ indikator: 'Indikator Kedua', target: '100' }),
        ],
      })
    )
    expect(onSuccess).toHaveBeenCalled()
  })

  it('Form 3C IdentifikasiOperasionalItemDialog shows dropdown of Form 2C indicators and submits selected ID', async () => {
    const storeSpy = vi
      .spyOn(risikoService, 'storeIdentifikasiOperasionalItem')
      .mockResolvedValue({
        data: {
          id: 'item-new',
          identifikasi_operasional_id: 'doc-3c-1',
          operasional_sub_kegiatan_id: 'prog-1',
          konteks_operasional_indikator_id: 'ind-2',
          nomor_urut: 1,
          kode_risiko: 'ROO.26.OPD.R1',
          probis: 'Proses Bisnis Utama',
          kategori_risiko: 'Risiko Operasional',
          pernyataan_risiko: 'Risiko pada indikator kedua',
          pemilik_risiko: 'Kepala SKPD',
          sifat_risiko: 'C',
        },
        message: 'ok',
      })

    const multiIndNode: KonteksOperasionalItemNode = {
      id: 'prog-1',
      konteks_id: 'k-1',
      jenis: 'program',
      parent_id: null,
      kode: 'A',
      nama: 'Program Layanan',
      urutan: 1,
      indikators: [
        { id: 'ind-1', item_id: 'prog-1', indikator: 'Indikator Pertama', target: '90', satuan: '%', urutan: 1 },
        { id: 'ind-2', item_id: 'prog-1', indikator: 'Indikator Kedua', target: '100', satuan: '%', urutan: 2 },
      ],
      children: [],
    }

    const meta: IdentifikasiRisikoOpdOperasionalMeta = {
      form_2c_exists: true,
      konteks_2c_id: 'k-1',
      programs_from_2c: [multiIndNode],
      sub_kegiatans_from_2c: [],
      probis_options: ['Proses Bisnis Utama'],
      urusan_pemerintahans: [],
      pemilik_risiko_options: [{ id: 'pr-1', nama: 'Kepala SKPD' }],
      kategori_options: ['Risiko Operasional'],
      penyebab_risiko_options: ['Method'],
    }

    const onSuccess = vi.fn()
    const screen = await render(
      <IdentifikasiOperasionalItemDialog
        open={true}
        onOpenChange={vi.fn()}
        dokumenId='doc-3c-1'
        meta={meta}
        defaultTargetId='prog-1'
        onSuccess={onSuccess}
      />
    )

    const indTrigger = screen.getByRole('combobox').filter({ hasText: 'Indikator Pertama' })
    await expect.element(indTrigger).toBeVisible()
    await userEvent.click(indTrigger)
    await userEvent.click(screen.getByText(/Indikator Kedua/))

    await userEvent.fill(
      screen.getByPlaceholder('Jelaskan potensi peristiwa/kondisi yang dapat menghambat pencapaian target sub-kegiatan...'),
      'Risiko pada indikator kedua'
    )

    await userEvent.click(screen.getByRole('button', { name: 'Tambahkan Risiko' }))

    expect(storeSpy).toHaveBeenCalledWith(
      'doc-3c-1',
      expect.objectContaining({
        operasional_sub_kegiatan_id: 'prog-1',
        konteks_operasional_indikator_id: 'ind-2',
        pernyataan_risiko: 'Risiko pada indikator kedua',
      })
    )
    expect(onSuccess).toHaveBeenCalled()
  })
})
