import { describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import '@/styles/index.css'
import type { IdentifikasiRisikoOpdMeta, RootCauseAnalysis } from '@/types/risiko'
import { IdentifikasiOpdItemDialog } from '../../identifikasi-opd/components/identifikasi-opd-item-dialog'
import { RcaDialog } from './rca-dialog'

const mockRca: RootCauseAnalysis = {
  id: 'rca-1',
  source_type: '3b',
  why_1: 'Kebijakan berubah',
  akar_penyebab: 'Kebijakan berubah',
  jenis_penyebab: null,
  item: {
    id: 'item-1',
    nomor_urut: 1,
    kode_risiko: 'RSO.001',
    pernyataan_risiko: 'Ketidakpatuhan regulasi baru',
    kategori_risiko: 'Risiko Kepatuhan',
    pemilik_risiko: 'Kepala Dinas',
    sifat_risiko: 'UC',
  },
}

const mock3bMeta: IdentifikasiRisikoOpdMeta = {
  form_2b_exists: true,
  tujuan_strategis: 'Meningkatkan Layanan',
  sasarans_from_2b: [],
  urusan_pemerintahans: [],
  pemilik_risiko_options: [],
  kategori_options: ['Risiko Strategis'],
  penyebab_risiko_options: ['Man', 'Regulasi'],
}

describe('Integrasi Dinamis Master Sumber / Penyebab Risiko', () => {
  it('menampilkan opsi dinamis dari Master Data pada RcaDialog dan mempertahankan nilai lama nonaktif', async () => {
    const screen = await render(
      <RcaDialog
        open
        onOpenChange={vi.fn()}
        rca={{ ...mockRca, jenis_penyebab: 'Faktor Lama' }}
        penyebabOptions={['Man', 'Regulasi']}
        onSuccess={vi.fn()}
        canEdit
      />
    )

    const trigger = screen.getByRole('combobox')
    await userEvent.click(trigger)
    await expect
      .element(screen.getByRole('option', { name: 'Regulasi' }))
      .toBeInTheDocument()
    await expect
      .element(screen.getByRole('option', { name: 'Faktor Lama (Nonaktif)' }))
      .toBeInTheDocument()
  })

  it('menampilkan opsi dinamis Master Data pada dialog item Form 3B tanpa array hardcode', async () => {
    const screen = await render(
      <IdentifikasiOpdItemDialog
        open
        onOpenChange={vi.fn()}
        dokumenId='doc-1'
        meta={mock3bMeta}
        onSuccess={vi.fn()}
      />
    )

    const triggers = screen.getByRole('combobox').all()
    const sumberTrigger = triggers[triggers.length - 1]
    await userEvent.click(sumberTrigger)
    await expect
      .element(screen.getByRole('option', { name: 'Regulasi' }))
      .toBeInTheDocument()
    await expect
      .element(screen.getByRole('option', { name: 'Eksternal' }))
      .not.toBeInTheDocument()
  })
})
