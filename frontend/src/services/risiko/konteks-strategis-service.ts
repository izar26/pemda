import apiClient from '@/lib/api-client'
import type {
  KonteksOpdMeta,
  KonteksPenilaianFilterParams,
  KonteksPenilaianFormData,
  KonteksPenilaianItem,
} from '@/types/risiko'
import { downloadXlsxBlob } from './download-xlsx'

export const konteksStrategisService = {
  async getKonteksList(params: KonteksPenilaianFilterParams = {}) {
    const response = await apiClient.get<{
      data: KonteksPenilaianItem[]
      meta: {
        current_page: number
        per_page: number
        total: number
        last_page: number
      }
    }>('/risiko/konteks-strategis', { params })
    return response.data
  },

  async getCurrentKonteks(
    params: { opd_id?: string; periode_penilaian_id?: string } = {}
  ) {
    const response = await apiClient.get<{
      data: KonteksPenilaianItem | null
      meta?: KonteksOpdMeta
      message?: string
    }>('/risiko/konteks-strategis/current', { params })
    return response.data.data
  },

  async getCurrentKonteksWithMeta(
    params: { opd_id?: string; periode_penilaian_id?: string } = {}
  ) {
    const response = await apiClient.get<{
      data: KonteksPenilaianItem | null
      meta?: KonteksOpdMeta
      message?: string
    }>('/risiko/konteks-strategis/current', { params })
    return response.data
  },

  async getKonteksById(id: string) {
    const response = await apiClient.get<{
      data: KonteksPenilaianItem
      meta?: KonteksOpdMeta
    }>(`/risiko/konteks-strategis/${id}`)
    return response.data.data
  },

  async saveKonteks(data: KonteksPenilaianFormData) {
    const response = await apiClient.post<{
      message: string
      data: KonteksPenilaianItem
      meta?: KonteksOpdMeta
    }>('/risiko/konteks-strategis', data)
    return response.data
  },

  async updateKonteks(id: string, data: KonteksPenilaianFormData) {
    const response = await apiClient.put<{
      message: string
      data: KonteksPenilaianItem
      meta?: KonteksOpdMeta
    }>(`/risiko/konteks-strategis/${id}`, data)
    return response.data
  },

  async deleteKonteks(id: string) {
    const response = await apiClient.delete<{
      message: string
    }>(`/risiko/konteks-strategis/${id}`)
    return response.data
  },

  async exportExcel(id: string, filename?: string) {
    await downloadXlsxBlob(
      `/risiko/konteks-strategis/${id}/export`,
      filename ||
        `Form_2B_Konteks_Risiko_Strategis_${new Date().toISOString().slice(0, 10)}.xlsx`
    )
  },
}
