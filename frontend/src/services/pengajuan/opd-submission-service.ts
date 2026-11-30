import apiClient from '@/lib/api-client'
import type {
  ForwardToAuditorPayload,
  PendingCountsResponse,
  PengajuanPenilaianRisiko,
  ReadinessResponse,
} from './types'

export const opdSubmissionService = {
  async getPendingCounts(params?: {
    periode_penilaian_id?: string
  }): Promise<PendingCountsResponse> {
    const response = await apiClient.get<{ data: PendingCountsResponse }>(
      '/risiko/pengajuan/pending-counts',
      { params }
    )
    return response.data.data
  },

  async getReadiness(params: {
    opd_id?: string
    periode_penilaian_id?: string
  }): Promise<ReadinessResponse> {
    const response = await apiClient.get<{ data: ReadinessResponse }>(
      '/risiko/pengajuan/status',
      { params }
    )
    return response.data.data
  },

  async submitToKepalaOpd(payload: {
    opd_id: string
    periode_penilaian_id?: string
    catatan?: string
    form_code?: string
  }): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>('/risiko/pengajuan/submit', payload)
    return response.data
  },

  async submitForReview(payload: {
    opd_id: string
    periode_penilaian_id?: string
    catatan?: string
    form_code?: string
  }): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    return opdSubmissionService.submitToKepalaOpd(payload)
  },

  async reviewByKepalaOpd(
    submissionId: string,
    payload: {
      status: 'approved' | 'rejected'
      catatan?: string
      form_code: string
    }
  ): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>(`/risiko/pengajuan/${submissionId}/review-kepala`, payload)
    return response.data
  },

  async forwardToAuditor(
    submissionId: string,
    payload: ForwardToAuditorPayload
  ): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>(`/risiko/pengajuan/${submissionId}/forward-auditor`, payload)
    return response.data
  },

  async delegateToOperator(
    submissionId: string,
    payload?: {
      catatan?: string
      form_code?: string
    }
  ): Promise<{ message: string; data: PengajuanPenilaianRisiko }> {
    const response = await apiClient.post<{
      message: string
      data: PengajuanPenilaianRisiko
    }>(`/risiko/pengajuan/${submissionId}/delegate-operator`, payload || {})
    return response.data
  },
}
