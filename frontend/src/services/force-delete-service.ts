import apiClient from '@/lib/api-client'

export type ForceDeleteEntityType =
  | 'periode'
  | 'opd'
  | 'tujuan'
  | 'tujuan-indikator'
  | 'sasaran'
  | 'indikator'
  | 'konteks-strategis'
  | 'konteks-operasional'
  | 'konteks-operasional-item'
  | 'identifikasi-pemda-item'
  | 'identifikasi-opd-item'
  | 'identifikasi-operasional-item'
  | 'unsur-spip'
  | 'sub-unsur-spip'
  | 'jenis-fraud'
  | 'sumber-data'
  | 'pegawai'
  | 'user'
  | 'role'

export interface ForceDeleteImpactItem {
  label: string
  count: number
}

export interface ForceDeleteImpactResponse {
  type: ForceDeleteEntityType
  id: string
  target_label: string
  can_force_delete: boolean
  blocked_reason: string | null
  confirm_phrase: string
  impacts: ForceDeleteImpactItem[]
  total_affected: number
  warning_notes: string[]
}

export interface ExecuteForceDeleteResult {
  message: string
  deleted_label: string
  total_affected: number
}

export const forceDeleteService = {
  async getImpact(type: ForceDeleteEntityType, id: string): Promise<ForceDeleteImpactResponse> {
    const response = await apiClient.get<{ data: ForceDeleteImpactResponse }>(
      '/force-delete/impact',
      { params: { type, id } }
    )
    return response.data.data
  },

  async execute(payload: {
    type: ForceDeleteEntityType
    id: string
    confirmation_text: string
  }): Promise<ExecuteForceDeleteResult> {
    const response = await apiClient.post<ExecuteForceDeleteResult>(
      '/force-delete/execute',
      payload
    )
    return response.data
  },
}
