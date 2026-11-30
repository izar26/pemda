import apiClient from '@/lib/api-client'
import type {
  OpdReviewListResponse,
  PengajuanPenilaianRisiko,
  SubmissionItem,
} from './types'

export const pengawasanReviewService = {
  async getAuditorReviewList(
    params?: Record<string, unknown>
  ): Promise<OpdReviewListResponse> {
    const response = await apiClient.get<OpdReviewListResponse>(
      '/pengawasan/review-risiko',
      { params }
    )
    return response.data
  },

  async getReviewFormData<T = unknown>(
    submissionId: string,
    form: string,
    params?: {
      page?: number
      per_page?: number
      search?: string
      source?: string
      status?: string
    }
  ): Promise<{
    data: T
    meta?: {
      current_page: number
      last_page: number
      per_page: number
      total: number
    } | null
  }> {
    const response = await apiClient.get<{
      data: T
      meta?: {
        current_page: number
        last_page: number
        per_page: number
        total: number
      } | null
    }>(`/pengawasan/review-risiko/${submissionId}/forms/${form}`, {
      params: { ...params, per_page: params?.per_page || 20 },
    })
    return response.data
  },

  async getReviewPage<T>(
    submissionId: string,
    form: string,
    page: number,
    search: string,
    source = '',
    status = ''
  ): Promise<{
    data: T
    meta: {
      current_page: number
      last_page: number
      per_page: number
      total: number
    } | null
  }> {
    const response = await apiClient.get<{
      data: T
      meta: {
        current_page: number
        last_page: number
        per_page: number
        total: number
      } | null
    }>(`/pengawasan/review-risiko/${submissionId}/forms/${form}`, {
      params: {
        page,
        per_page: 20,
        search: search || undefined,
        source: source || undefined,
        status: status || undefined,
      },
    })
    return response.data
  },

  async getReviewForm<T>(submissionId: string, form: string): Promise<T> {
    const response = await apiClient.get<{ data: T }>(
      `/pengawasan/review-risiko/${submissionId}/forms/${form}`
    )
    return response.data.data
  },

  async startReview(submissionId: string): Promise<PengajuanPenilaianRisiko> {
    const response = await apiClient.post<{ data: PengajuanPenilaianRisiko }>(
      `/pengawasan/review-risiko/${submissionId}/start`
    )
    return response.data.data
  },

  async getSubmissionDetail(
    submissionId: string
  ): Promise<PengajuanPenilaianRisiko> {
    const response = await apiClient.get<{ data: PengajuanPenilaianRisiko }>(
      `/pengawasan/review-risiko/${submissionId}`
    )
    return response.data.data
  },

  async reviewItem(
    submissionId: string,
    payload: {
      form_code: string
      status: 'approved' | 'rejected'
      catatan_revisi?: string
    }
  ): Promise<{ message: string; data: SubmissionItem }> {
    const response = await apiClient.post<{
      message: string
      data: SubmissionItem
    }>(`/pengawasan/review-risiko/${submissionId}/item`, payload)
    return response.data
  },

  async forwardToPengawas(
    submissionId: string,
    payload?: {
      catatan?: string
    }
  ): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>(`/pengawasan/review-risiko/${submissionId}/forward-pengawas`, payload || {})
    return response.data
  },

  async forwardRevisionFromAuditor(
    submissionId: string,
    payload?: {
      catatan?: string
      form_code?: string
    }
  ): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>(
      `/pengawasan/review-risiko/${submissionId}/forward-revision`,
      payload || {}
    )
    return response.data
  },

  async resubmitToPengawas(
    submissionId: string,
    payload?: {
      catatan?: string
      form_code?: string
    }
  ): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>(
      `/pengawasan/review-risiko/${submissionId}/resubmit-pengawas`,
      payload || {}
    )
    return response.data
  },

  async reviewByPengawas(
    submissionId: string,
    payload: {
      form_code: string
      status: 'approved' | 'rejected'
      catatan_revisi?: string
    }
  ): Promise<{ message: string; data: SubmissionItem }> {
    const response = await apiClient.post<{
      message: string
      data: SubmissionItem
    }>(`/pengawasan/review-risiko/${submissionId}/review-pengawas`, payload)
    return response.data
  },

  async finalizeByPengawas(
    submissionId: string,
    payload?: {
      catatan?: string
    }
  ): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>(`/pengawasan/review-risiko/${submissionId}/finalize-pengawas`, payload || {})
    return response.data
  },
}
