import apiClient from '@/lib/api-client'
import { toast } from 'sonner'
import type {
  LaporanIkuData,
  LaporanIkuQueryParams,
  SaveLaporanIkuPayload,
} from '@/types/laporan-iku'

interface LaporanIkuApiResponse {
  success: boolean
  message?: string
  data: LaporanIkuData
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

export const laporanIkuService = {
  async getLaporan(params: LaporanIkuQueryParams = {}): Promise<LaporanIkuData> {
    const response = await apiClient.get<LaporanIkuApiResponse>('/risiko/laporan-iku', {
      params,
    })
    return response.data.data
  },

  async saveLaporan(payload: SaveLaporanIkuPayload): Promise<LaporanIkuApiResponse> {
    const response = await apiClient.put<LaporanIkuApiResponse>(
      '/risiko/laporan-iku',
      payload
    )
    return response.data
  },

  async exportExcel(
    params: LaporanIkuQueryParams = {},
    fallbackTitle = 'Laporan_IKU'
  ): Promise<void> {
    const toastId = toast.loading('Menyiapkan file ekspor Excel Laporan IKU...')
    try {
      const response = await apiClient.get('/risiko/laporan-iku/export', {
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
      toast.success('Berkas Excel Laporan IKU berhasil diunduh.', { id: toastId })
    } catch (error) {
      toast.error('Gagal mengunduh berkas Excel Laporan IKU.', { id: toastId })
      throw error
    }
  },
}
