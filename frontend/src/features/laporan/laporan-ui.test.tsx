import { describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import '@/styles/index.css'
import { SkipToMain } from '@/components/skip-to-main'
import type { LaporanData } from '@/services/laporan-service'
import { LaporanDocumentWrapper } from './components/laporan-document-wrapper'
import { LaporanFilterBar } from './components/laporan-filter-bar'
import { LaporanFormNavigator } from './components/laporan-form-navigator'
import { LaporanTable3C } from './components/laporan-table-3c'
import { LaporanTableRca } from './components/laporan-table-rca'

function makeSampleLaporan(overrides?: Partial<LaporanData>): LaporanData {
  return {
    form_code: '4',
    form_title: 'Analisis dan Evaluasi Risiko (Form 4)',
    opd: {
      id: 'opd-1',
      nama: 'Dinas Kesehatan Kabupaten Cianjur',
      kode: '1.02.01',
    },
    periode: {
      id: 'per-1',
      tahun: 2026,
      nama: 'RPJMD 2026-2030',
    },
    audit_status: {
      submission_id: 'sub-1',
      status: 'draft',
      current_tier: 'operator',
      is_approved: false,
    },
    penandatangan: {
      nama: 'Dr. H. Ahmad Fauzi, M.Kes',
      nip: '197001011998031001',
      jabatan: 'Kepala Dinas Kesehatan Kabupaten Cianjur',
      tanggal: '18 November 2026',
    },
    content: null,
    ...overrides,
  }
}

describe('Laporan UI Components', () => {
  it('renders 11 form quick-switcher pills and supports prev/next navigation', async () => {
    const onSelect = vi.fn()
    const screen = await render(
      <LaporanFormNavigator selectedFormId='4' onSelectFormId={onSelect} />
    )

    await expect.element(screen.getByText('6 / 11')).toBeVisible()
    await expect.element(screen.getByRole('button', { name: '9', exact: true })).not.toBeInTheDocument()
    await expect.element(screen.getByRole('button', { name: '10', exact: true })).not.toBeInTheDocument()

    // Clicking FRA pill calls onSelect('fra')
    await userEvent.click(screen.getByRole('button', { name: 'FRA' }))
    expect(onSelect).toHaveBeenCalledWith('fra')

    // Clicking Next button moves from Form 4 to Form 5
    await userEvent.click(screen.getByRole('button', { name: '5', exact: true }).first())
    expect(onSelect).toHaveBeenCalledWith('5')
  })

  it('displays DRAFT watermark and Cianjur signature city when submission is not approved', async () => {
    const screen = await render(
      <LaporanDocumentWrapper laporan={makeSampleLaporan()}>
        <div>Konten Tabel Uji</div>
      </LaporanDocumentWrapper>
    )

    await expect.element(screen.getByText('BELUM DISETUJUI INSPEKTORAT')).toBeVisible()
    await expect.element(screen.getByText('Cianjur, 18 November 2026')).toBeVisible()
    await expect.element(screen.getByText('Konten Tabel Uji')).toBeVisible()
  })

  it('hides DRAFT watermark when submission is approved', async () => {
    const approved = makeSampleLaporan({
      audit_status: {
        submission_id: 'sub-1',
        status: 'approved',
        current_tier: 'completed',
        is_approved: true,
        approved_by_name: 'Inspektur Daerah',
      },
    })

    const screen = await render(
      <LaporanDocumentWrapper laporan={approved}>
        <div>Konten Resmi</div>
      </LaporanDocumentWrapper>
    )

    await expect.element(screen.getByText('Konten Resmi')).toBeVisible()
    await expect
      .element(screen.getByText('BELUM DISETUJUI INSPEKTORAT'))
      .not.toBeInTheDocument()
  })

  it('hides OPD selector completely when user is locked to own OPD (Kepala OPD / Operator OPD)', async () => {
    const screen = await render(
      <LaporanFilterBar
        selectedFormId='2b'
        onSelectFormId={vi.fn()}
        effectiveOpdId='opd-1'
        onSelectOpdId={vi.fn()}
        opdOptions={[]}
        isLoadingOpds={false}
        isOpdLocked={true}
        tahunAktif={2026}
      />
    )

    await expect.element(screen.getByText('Pilih Formulir Laporan')).toBeVisible()
    await expect.element(screen.getByText('Tahun Penilaian')).toBeVisible()
    const tahunSelect = screen.getByRole('combobox', { name: 'Tahun Penilaian' })
    await expect.element(tahunSelect).toBeEnabled()
    await expect
      .element(screen.getByText('Perangkat Daerah (OPD)'))
      .not.toBeInTheDocument()
  })

  it('shows OPD selector when user has cross-OPD access (Admin / Inspektorat / Pimpinan Daerah)', async () => {
    const screen = await render(
      <LaporanFilterBar
        selectedFormId='2b'
        onSelectFormId={vi.fn()}
        effectiveOpdId='opd-1'
        onSelectOpdId={vi.fn()}
        opdOptions={[
          { value: 'opd-1', label: 'Dinas Kesehatan' },
          { value: 'opd-2', label: 'Dinas Pendidikan' },
        ]}
        isLoadingOpds={false}
        isOpdLocked={false}
        tahunAktif={2026}
      />
    )

    await expect.element(screen.getByText('Perangkat Daerah (OPD)')).toBeVisible()
  })

  it('displays scoped OPD count and empty assignment message for Pengawas and Evaluator', async () => {
    const pengawasScreen = await render(
      <LaporanFilterBar
        selectedFormId='2b'
        onSelectFormId={vi.fn()}
        effectiveOpdId='opd-1'
        onSelectOpdId={vi.fn()}
        opdOptions={[{ value: 'opd-1', label: 'Dinas Kesehatan' }]}
        isLoadingOpds={false}
        isOpdLocked={false}
        isScopedPengawas={true}
        tahunAktif={2026}
      />
    )
    await expect.element(pengawasScreen.getByText('OPD Penugasan (1)')).toBeVisible()

    const emptyPengawasScreen = await render(
      <LaporanFilterBar
        selectedFormId='2b'
        onSelectFormId={vi.fn()}
        effectiveOpdId=''
        onSelectOpdId={vi.fn()}
        opdOptions={[]}
        isLoadingOpds={false}
        isOpdLocked={false}
        isScopedPengawas={true}
        tahunAktif={2026}
      />
    )
    await expect
      .element(emptyPengawasScreen.getByText('Belum ada penugasan OPD tim'))
      .toBeVisible()

    const emptyEvaluatorScreen = await render(
      <LaporanFilterBar
        selectedFormId='2b'
        onSelectFormId={vi.fn()}
        effectiveOpdId=''
        onSelectOpdId={vi.fn()}
        opdOptions={[]}
        isLoadingOpds={false}
        isOpdLocked={false}
        isScopedAuditor={true}
        tahunAktif={2026}
      />
    )
    await expect
      .element(emptyEvaluatorScreen.getByText('Belum ada penugasan OPD binaan'))
      .toBeVisible()
  })

  it('hides SkipToMain on print and sets proportional print widths for PROBIS and Pemilik Risiko on Form 3C', async () => {
    const skipScreen = await render(<SkipToMain />)
    const skipLink = skipScreen.getByRole('link', { name: 'Skip to Main' })
    await expect.element(skipLink).toHaveClass('print:hidden')

    const form3cScreen = await render(
      <LaporanTable3C
        data={{
          id: 'doc-3c',
          periode_penilaian_id: 'per-1',
          opd_id: 'opd-1',
          nama_pemda: 'Kab. Cianjur',
          singkatan_opd: 'DPUTR',
          status: 'approved',
          urusan_pemerintahan: { id: 'u1', kode: '16', nama: 'Komunikasi dan Informatika' },
          items: [
            {
              id: 'item-1',
              identifikasi_risiko_opd_operasional_id: 'doc-3c',
              probis: 'Perencanaan',
              kategori_risiko: 'Risiko Operasional',
              nomor_urut: 1,
              pernyataan_risiko: 'Risiko Akurasi dan Ketepatan waktu',
              kode_risiko: 'ROO.25.PUTR.RO.001',
              pemilik_risiko: 'Kepala SKPD',
              sifat_risiko: 'C',
              urutan: 1,
              has_rca: false,
              konteks_item_nama: 'Pengelolaan Informasi',
              resolved_sub_kegiatan: 'Pengelolaan Informasi',
              resolved_indikator: null,
            },
          ],
          items_count: 1,
        }}
      />
    )

    const table = document.querySelector('table')
    expect(table).not.toBeNull()
    expect(table?.className).toContain('print:table-fixed')

    const probisHeader = Array.from(document.querySelectorAll('th')).find(
      (th) => th.textContent?.trim() === 'PROBIS'
    )
    const pemilikHeader = Array.from(document.querySelectorAll('th')).find(
      (th) => th.textContent?.trim() === 'Pemilik Risiko'
    )
    expect(probisHeader?.className).toContain('print:w-[9%]')
    expect(pemilikHeader?.className).toContain('print:w-[10%]')
    await expect.element(form3cScreen.getByText('Perencanaan')).toBeVisible()
    await expect.element(form3cScreen.getByText('Kepala SKPD')).toBeVisible()
  })

  it('numbers RCA rows sequentially 1..N regardless of source item nomor_urut', async () => {
    const rcaScreen = await render(
      <LaporanTableRca
        data={[
          {
            id: 'rca-1',
            source_type: '3b',
            identifikasi_risiko_opd_item_id: 'i-1',
            why_1: 'Why A',
            akar_penyebab: 'Root A',
            jenis_penyebab: 'Man',
            kegiatan_pengendalian: 'Control A',
            item: {
              id: 'i-1',
              nomor_urut: 4,
              kode_risiko: 'RSO.26.DISKOMINFO.RS.004',
              pernyataan_risiko: 'Risiko Strategis 4',
              sifat_risiko: 'C',
            },
          },
          {
            id: 'rca-2',
            source_type: '3c',
            identifikasi_risiko_opd_operasional_item_id: 'i-2',
            why_1: 'Why B',
            akar_penyebab: 'Root B',
            jenis_penyebab: 'Method',
            kegiatan_pengendalian: 'Control B',
            item: {
              id: 'i-2',
              nomor_urut: 1,
              kode_risiko: 'ROO.26.DISKOMINFO.RO.001',
              pernyataan_risiko: 'Risiko Operasional 1',
              sifat_risiko: 'C',
            },
          },
          {
            id: 'rca-3',
            source_type: '3c',
            identifikasi_risiko_opd_operasional_item_id: 'i-3',
            why_1: 'Why C',
            akar_penyebab: 'Root C',
            jenis_penyebab: 'Method',
            kegiatan_pengendalian: 'Control C',
            item: {
              id: 'i-3',
              nomor_urut: 2,
              kode_risiko: 'ROO.26.DISKOMINFO.RO.002',
              pernyataan_risiko: 'Risiko Operasional 2',
              sifat_risiko: 'C',
            },
          },
        ]}
      />
    )

    const bodyRows = Array.from(document.querySelectorAll('tbody tr'))
    expect(bodyRows).toHaveLength(3)
    const firstColCells = bodyRows.map((row) =>
      row.querySelector('td')?.textContent?.trim()
    )
    expect(firstColCells).toEqual(['1', '2', '3'])
    await expect.element(rcaScreen.getByText('Risiko Strategis 4')).toBeVisible()
  })
})
