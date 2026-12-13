import apiClient from '@/lib/api-client'
import type {
  SurveiCeeData,
  SurveiCeeSavePayload,
  SurveiContextParams,
  SurveiKelemahanData,
  SurveiKelemahanSavePayload,
  SurveiSimpulanData,
  SurveiSimpulanSavePayload,
} from '@/types/survei'

interface SurveiResponse<T> {
  success: boolean
  message?: string
  data: T
}

export const surveiService = {
  async getCee(params: SurveiContextParams): Promise<SurveiCeeData> {
    const response = await apiClient.get<SurveiResponse<SurveiCeeData>>(
      '/survei/cee',
      { params }
    )
    return response.data.data
  },

  async saveCee(payload: SurveiCeeSavePayload): Promise<SurveiCeeData> {
    const response = await apiClient.put<SurveiResponse<SurveiCeeData>>(
      '/survei/cee',
      payload
    )
    return response.data.data
  },

  async deleteCee(params: SurveiContextParams): Promise<void> {
    await apiClient.delete('/survei/cee', { data: params })
  },

  async getKelemahan(params: SurveiContextParams): Promise<SurveiKelemahanData> {
    const response = await apiClient.get<SurveiResponse<SurveiKelemahanData>>(
      '/survei/kelemahan',
      { params }
    )
    return response.data.data
  },

  async saveKelemahan(
    payload: SurveiKelemahanSavePayload
  ): Promise<SurveiKelemahanData> {
    const response = await apiClient.put<SurveiResponse<SurveiKelemahanData>>(
      '/survei/kelemahan',
      payload
    )
    return response.data.data
  },

  async deleteKelemahan(params: SurveiContextParams): Promise<void> {
    await apiClient.delete('/survei/kelemahan', { data: params })
  },

  async getSimpulan(params: SurveiContextParams): Promise<SurveiSimpulanData> {
    const response = await apiClient.get<SurveiResponse<SurveiSimpulanData>>(
      '/survei/simpulan',
      { params }
    )
    return response.data.data
  },

  async saveSimpulan(
    payload: SurveiSimpulanSavePayload
  ): Promise<SurveiSimpulanData> {
    const response = await apiClient.put<SurveiResponse<SurveiSimpulanData>>(
      '/survei/simpulan',
      payload
    )
    return response.data.data
  },

  async synchronizeSimpulan(
    payload: SurveiContextParams
  ): Promise<SurveiSimpulanData> {
    const response = await apiClient.post<SurveiResponse<SurveiSimpulanData>>(
      '/survei/simpulan/sinkronisasi',
      payload
    )
    return response.data.data
  },

  async deleteSimpulan(params: SurveiContextParams): Promise<void> {
    await apiClient.delete('/survei/simpulan', { data: params })
  },
}
