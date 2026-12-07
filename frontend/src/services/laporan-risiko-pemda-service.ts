import apiClient from '@/lib/api-client'
import { toast } from 'sonner'
import type {
  LaporanRisikoPemdaData,
  LaporanRisikoPemdaQueryParams,
} from '@/types/laporan-risiko-pemda'

interface LaporanRisikoPemdaApiResponse {
  success: boolean
  data: LaporanRisikoPemdaData
}

function triggerBlobDownload(blobData: BlobPart, filename: string): void {
  const blob =
    blobData instanceof Blob
      ? blobData
      : new Blob([blobData], {
          type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        })
  const url = window.URL.createObjectURL(blob)
  const anchor = document.createElement('a')
  anchor.style.display = 'none'
  anchor.href = url
  anchor.download = filename
  document.body.appendChild(anchor)
  anchor.click()
  window.URL.revokeObjectURL(url)
  anchor.remove()
}

export const laporanRisikoPemdaService = {
  async getReport(
    params: LaporanRisikoPemdaQueryParams = {}
  ): Promise<LaporanRisikoPemdaData> {
    const response = await apiClient.get<LaporanRisikoPemdaApiResponse>(
      '/risiko/laporan-seluruh-opd',
      { params }
    )
    return response.data.data
  },

  async exportExcel(
    params: LaporanRisikoPemdaQueryParams = {},
    fallbackTitle = 'Laporan_Risiko_Seluruh_OPD'
  ): Promise<void> {
    const toastId = toast.loading(
      'Menyiapkan file ekspor Excel Laporan Risiko Seluruh OPD...'
    )
    try {
      const response = await apiClient.get('/risiko/laporan-seluruh-opd/export', {
        params,
        responseType: 'blob',
      })

      let filename = `${fallbackTitle}.xlsx`
      const disposition = response.headers['content-disposition']
      if (disposition) {
        const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/)
        if (match && match[1]) {
          filename = match[1].replace(/['"]/g, '')
        }
      }

      triggerBlobDownload(response.data, filename)
      toast.success(
        'Berkas Excel Laporan Risiko Seluruh OPD berhasil diunduh.',
        { id: toastId }
      )
    } catch (error) {
      toast.error(
        'Gagal mengunduh berkas Excel Laporan Risiko Seluruh OPD.',
        { id: toastId }
      )
      throw error
    }
  },
}
