import { describe, expect, it, vi } from 'vitest'
import { render } from 'vitest-browser-react'
import { userEvent } from 'vitest/browser'
import '@/styles/index.css'
import { LaporanSignatureBlock } from '@/features/laporan/components/laporan-signature-block'
import { ForwardAuditorSignatureDialog } from './forward-auditor-signature-dialog'

describe('Tanda Tangan Kepala SKPD (Opsi B Signature Pad & Laporan)', () => {
  it('mewajibkan tanda tangan manual dan mengirim payload lengkap ke Evaluator', async () => {
    const onConfirm = vi.fn()
    const screen = await render(
      <ForwardAuditorSignatureDialog
        open
        onOpenChange={vi.fn()}
        defaultNama='dr. Budi Santoso'
        defaultNip='197905052006041002'
        defaultJabatan='Kepala Dinas Kesehatan'
        defaultTempat='Cianjur'
        defaultTanggal='2026-12-01'
        requiredStepsCount={11}
        isPending={false}
        onConfirm={onConfirm}
      />
    )

    const submitButton = screen.getByRole('button', {
      name: /Sahkan & Kirim ke Evaluator/i,
    })
    await expect.element(submitButton).toBeDisabled()

    const canvas = document.querySelector(
      'canvas[aria-label="Area tanda tangan manual"]'
    ) as HTMLCanvasElement
    expect(canvas).not.toBeNull()

    canvas.dispatchEvent(
      new PointerEvent('pointerdown', {
        bubbles: true,
        clientX: 40,
        clientY: 40,
        pointerId: 1,
      })
    )
    canvas.dispatchEvent(
      new PointerEvent('pointermove', {
        bubbles: true,
        clientX: 120,
        clientY: 90,
        pointerId: 1,
      })
    )
    canvas.dispatchEvent(
      new PointerEvent('pointerup', {
        bubbles: true,
        clientX: 120,
        clientY: 90,
        pointerId: 1,
      })
    )

    await expect.element(submitButton).toBeEnabled()

    await userEvent.fill(
      screen.getByRole('textbox', { name: 'Catatan pengiriman ke evaluator' }),
      'Dokumen disahkan oleh Kepala Dinas.'
    )
    await userEvent.click(submitButton)

    expect(onConfirm).toHaveBeenCalledWith(
      expect.objectContaining({
        ttd_nama: 'dr. Budi Santoso',
        ttd_nip: '197905052006041002',
        ttd_jabatan: 'Kepala Dinas Kesehatan',
        ttd_tempat: 'Cianjur',
        ttd_tanggal: '2026-12-01',
        catatan: 'Dokumen disahkan oleh Kepala Dinas.',
        ttd_data: expect.stringMatching(/^data:image\/png;base64,/),
      })
    )
  })

  it('merender gambar tanda tangan kepala SKPD di blok pengesahan laporan', async () => {
    const fakePng =
      'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='

    const screen = await render(
      <LaporanSignatureBlock
        penandatangan={{
          nama: 'dr. Budi Santoso',
          nip: '197905052006041002',
          jabatan: 'Kepala Dinas Kesehatan',
          tempat: 'Cianjur',
          tanggal: '01 Desember 2026',
          ttd_data: fakePng,
        }}
      />
    )

    const img = screen.getByRole('img', { name: 'Tanda tangan dr. Budi Santoso' })
    await expect.element(img).toBeInTheDocument()
    await expect.element(img).toHaveAttribute('src', fakePng)
    await expect.element(screen.getByText('Cianjur, 01 Desember 2026')).toBeInTheDocument()
  })
})
