import apiClient from '@/lib/api-client'

export interface PriorityDetails {
  tujuan?: string | null
  sasaran?: string | null
  indikator?: string | null
  program?: string | null
  kegiatan?: string | null
  sub_kegiatan?: string | null
  probis?: string | null
  sifat_risiko?: string | null
  pihak_terkena?: string | null
  why_1?: string | null
  why_2?: string | null
  why_3?: string | null
  why_4?: string | null
  why_5?: string | null
  uraian_sebab?: string | null
  sumber_risiko?: string | null
  akar_penyebab?: string | null
  rca_sumber_risiko?: string | null
  rca_kegiatan_pengendalian?: string | null
  pengendalian_uraian?: string | null
  skala_inheren?: number | null
  skala_residual?: number | string
  inheren_kemungkinan?: number | null
  inheren_dampak?: number | null
  residual_kemungkinan?: number | null
  residual_dampak?: number | null
  pengendalian_ada?: boolean | null
  pengendalian_memadai?: boolean | null
}

export interface TindakRow extends PriorityDetails {
  id: string
  source: '3b' | '3c'
  kode_risiko: string
  pernyataan_risiko: string
  kategori_risiko: string
  pemilik_risiko: string | null
  akar_penyebab: string | null
  uraian_dampak: string | null
  skala_residual: number
  is_prioritas_manual?: boolean
  pengendalian_uraian: string | null
  celah_pengendalian: string | null
  rencana_tindak: string | null
  penanggung_jawab: string | null
  target_waktu: string | null
  treated_kemungkinan: number | null
  treated_dampak: number | null
  skala_treated: number | null
  complete: boolean
}

export interface PrioritasCandidateRow {
  id: string
  source: '3b' | '3c'
  kode_risiko: string
  pernyataan_risiko: string
  kategori_risiko: string
  pemilik_risiko: string | null
  akar_penyebab: string | null
  rca_sumber_risiko: string | null
  skala_residual: number
  is_prioritas_manual: boolean
}

export interface PemilikRisikoOption {
  id: string
  nama: string
}

export type TindakInput = Pick<
  TindakRow,
  | 'celah_pengendalian'
  | 'rencana_tindak'
  | 'penanggung_jawab'
  | 'target_waktu'
  | 'treated_kemungkinan'
  | 'treated_dampak'
>
export interface TindakResponse {
  data: TindakRow[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
    pemilik_risiko_options?: PemilikRisikoOption[]
  }
}

export const tindakApi = {
  async list(
    opdId: string,
    periodeId: string,
    page: number,
    search: string,
    source: string,
    status: string,
    filters?: {
      program?: string
      sasaran?: string
      category?: string
      priority?: string
    }
  ): Promise<TindakResponse> {
    const response = await apiClient.get<TindakResponse>(
      '/risiko/tindak-pengendalian',
      {
        params: {
          opd_id: opdId,
          periode_penilaian_id: periodeId,
          page,
          search: search || undefined,
          source: source || undefined,
          status: status || undefined,
          ...filters,
        },
      }
    )
    return response.data
  },
  async candidates(
    opdId: string,
    periodeId: string,
    search = ''
  ): Promise<PrioritasCandidateRow[]> {
    const response = await apiClient.get<{ data: PrioritasCandidateRow[] }>(
      '/risiko/tindak-pengendalian/candidates',
      {
        params: {
          opd_id: opdId,
          periode_penilaian_id: periodeId,
          search: search || undefined,
        },
      }
    )
    return response.data.data
  },
  async setPrioritasManual(
    source: '3b' | '3c',
    id: string,
    isPrioritasManual: boolean
  ) {
    const response = await apiClient.patch<{
      data: { id: string; source: string; is_prioritas_manual: boolean }
    }>(`/risiko/tindak-pengendalian/${source}/${id}/prioritas`, {
      is_prioritas_manual: isPrioritasManual,
    })
    return response.data.data
  },
  async save(row: TindakRow, data: TindakInput) {
    const response = await apiClient.put<{ data: TindakRow }>(
      `/risiko/tindak-pengendalian/${row.source}/${row.id}`,
      data
    )
    return response.data.data
  },
}
