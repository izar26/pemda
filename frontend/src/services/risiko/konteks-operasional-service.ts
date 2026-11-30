import apiClient from '@/lib/api-client'
import type {
  KonteksOperasionalFormData,
  KonteksOperasionalItem,
  KonteksOperasionalItemFormData,
  KonteksOperasionalItemNode,
} from '@/types/risiko'
import { downloadXlsxBlob } from './download-xlsx'

export const konteksOperasionalService = {
  async getKonteksOperasionalList(params: Record<string, unknown> = {}) {
    const response = await apiClient.get<{
      data: KonteksOperasionalItem[]
      meta: {
        current_page: number
        per_page: number
        total: number
        last_page: number
      }
    }>('/risiko/konteks-operasional', { params })
    return response.data
  },

  async getCurrentKonteksOperasional(
    params: { opd_id?: string; periode_penilaian_id?: string } = {}
  ) {
    const response = await apiClient.get<{
      data: KonteksOperasionalItem | null
      message?: string
    }>('/risiko/konteks-operasional/current', { params })
    return response.data.data
  },

  async getKonteksOperasionalById(id: string) {
    const response = await apiClient.get<{
      data: KonteksOperasionalItem
    }>(`/risiko/konteks-operasional/${id}`)
    return response.data.data
  },

  async saveKonteksOperasional(data: KonteksOperasionalFormData) {
    const response = await apiClient.post<{
      message: string
      data: KonteksOperasionalItem
    }>('/risiko/konteks-operasional', data)
    return response.data
  },

  async updateKonteksOperasional(
    id: string,
    data: KonteksOperasionalFormData
  ) {
    const response = await apiClient.put<{
      message: string
      data: KonteksOperasionalItem
    }>(`/risiko/konteks-operasional/${id}`, data)
    return response.data
  },

  async deleteKonteksOperasional(id: string) {
    const response = await apiClient.delete<{
      message: string
    }>(`/risiko/konteks-operasional/${id}`)
    return response.data
  },

  async saveKonteksOperasionalItem(
    konteksId: string,
    data: KonteksOperasionalItemFormData
  ) {
    const response = await apiClient.post<{
      message: string
      data: KonteksOperasionalItemNode
    }>(`/risiko/konteks-operasional/${konteksId}/items`, data)
    return response.data
  },

  async updateKonteksOperasionalItem(
    konteksId: string,
    itemId: string,
    data: KonteksOperasionalItemFormData
  ) {
    const response = await apiClient.put<{
      message: string
      data: KonteksOperasionalItemNode
    }>(`/risiko/konteks-operasional/${konteksId}/items/${itemId}`, data)
    return response.data
  },

  async deleteKonteksOperasionalItem(konteksId: string, itemId: string) {
    const response = await apiClient.delete<{
      message: string
    }>(`/risiko/konteks-operasional/${konteksId}/items/${itemId}`)
    return response.data
  },

  async reorderKonteksOperasionalItems(konteksId: string, ids: string[]) {
    const response = await apiClient.post<{
      message: string
      data: KonteksOperasionalItem
    }>(`/risiko/konteks-operasional/${konteksId}/items/reorder`, { ids })
    return response.data
  },

  async exportOperasionalExcel(id: string, filename?: string) {
    await downloadXlsxBlob(
      `/risiko/konteks-operasional/${id}/export`,
      filename ||
        `Form_2C_Konteks_Risiko_Operasional_${new Date().toISOString().slice(0, 10)}.xlsx`
    )
  },
}
