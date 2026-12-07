import apiClient from '@/lib/api-client'
import { toast } from 'sonner'
import type { ProgresOpdData, ProgresOpdQueryParams } from '@/types/progres-opd'

interface ProgresOpdApiResponse {
  success: boolean
  data: ProgresOpdData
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

export const progresOpdService = {
  async getReport(params: ProgresOpdQueryParams = {}): Promise<ProgresOpdData> {
    const response = await apiClient.get<ProgresOpdApiResponse>(
      '/risiko/progres-opd',
      { params }
    )
    return response.data.data
  },

  async exportExcel(
    params: ProgresOpdQueryParams = {},
    fallbackTitle = 'Progres_Pengerjaan_OPD'
  ): Promise<void> {
    const toastId = toast.loading(
      'Menyiapkan file ekspor Excel Progres Pengerjaan OPD...'
    )
    try {
      const response = await apiClient.get('/risiko/progres-opd/export', {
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
        'Berkas Excel Progres Pengerjaan OPD berhasil diunduh.',
        { id: toastId }
      )
    } catch (error) {
      toast.error(
        'Gagal mengunduh berkas Excel Progres Pengerjaan OPD.',
        { id: toastId }
      )
      throw error
    }
  },
}
