import apiClient from '@/lib/api-client'
import type {
  IdentifikasiRisikoOpd,
  IdentifikasiRisikoOpdItem,
  IdentifikasiRisikoOpdMeta,
  IdentifikasiRisikoOpdOperasional,
  IdentifikasiRisikoOpdOperasionalItem,
  IdentifikasiRisikoOpdOperasionalMeta,
  KonteksOperasionalItemFormData,
  KonteksOperasionalItemNode,
  RootCauseAnalysis,
} from '@/types/risiko'

export const identifikasiRisikoService = {
  async getCurrentIdentifikasiOpd(
    params: { opd_id?: string; periode_penilaian_id?: string } = {}
  ) {
    const response = await apiClient.get<{
      data: IdentifikasiRisikoOpd | null
      meta: IdentifikasiRisikoOpdMeta
    }>('/risiko/identifikasi-opd/current', { params })
    return response.data
  },

  async saveIdentifikasiOpdHeader(data: {
    opd_id: string
    periode_penilaian_id?: string
    master_urusan_pemerintahan_id?: string
    nama_pemda?: string
    singkatan_opd?: string
    nama_kepala_opd?: string
  }) {
    const response = await apiClient.post<{
      status: string
      message: string
      data: IdentifikasiRisikoOpd
    }>('/risiko/identifikasi-opd/header', data)
    return response.data
  },

  async storeIdentifikasiOpdItem(
    dokumenId: string,
    data: {
      sasaran_penilaian_id?: string | null
      sasaran_kustom?: string | null
      indikator_penilaian_id?: string | null
      indikator_kustom?: string | null
      kategori_risiko: string
      pernyataan_risiko: string
      pemilik_risiko?: string
      sifat_risiko: 'C' | 'UC'
      uraian_sebab?: string | null
      sumber_risiko?: string | null
      uraian_dampak?: string | null
      pihak_terkena?: string | null
    }
  ) {
    const response = await apiClient.post<{
      status: string
      message: string
      data: IdentifikasiRisikoOpdItem
    }>(`/risiko/identifikasi-opd/${dokumenId}/items`, data)
    return response.data
  },

  async updateIdentifikasiOpdItem(
    dokumenId: string,
    itemId: string,
    data: {
      sasaran_penilaian_id?: string | null
      sasaran_kustom?: string | null
      indikator_penilaian_id?: string | null
      indikator_kustom?: string | null
      kategori_risiko?: string
      pernyataan_risiko?: string
      pemilik_risiko?: string
      sifat_risiko?: 'C' | 'UC'
      uraian_sebab?: string | null
      sumber_risiko?: string | null
      uraian_dampak?: string | null
      pihak_terkena?: string | null
    }
  ) {
    const response = await apiClient.put<{
      status: string
      message: string
      data: IdentifikasiRisikoOpdItem
    }>(`/risiko/identifikasi-opd/${dokumenId}/items/${itemId}`, data)
    return response.data
  },

  async deleteIdentifikasiOpdItem(dokumenId: string, itemId: string) {
    const response = await apiClient.delete<{
      status: string
      message: string
    }>(`/risiko/identifikasi-opd/${dokumenId}/items/${itemId}`)
    return response.data
  },

  async reorderIdentifikasiOpdItems(dokumenId: string, itemIds: string[]) {
    const response = await apiClient.post<{
      status: string
      message: string
    }>(`/risiko/identifikasi-opd/${dokumenId}/items/reorder`, {
      item_ids: itemIds,
    })
    return response.data
  },

  async getCurrentIdentifikasiOperasional(
    params: { opd_id?: string; periode_penilaian_id?: string } = {}
  ) {
    const response = await apiClient.get<{
      data: IdentifikasiRisikoOpdOperasional | null
      meta: IdentifikasiRisikoOpdOperasionalMeta
    }>('/risiko/identifikasi-operasional/current', { params })
    return response.data
  },

  async saveIdentifikasiOperasionalHeader(data: {
    opd_id: string
    periode_penilaian_id?: string
    master_urusan_pemerintahan_id?: string
    nama_pemda?: string
    singkatan_opd?: string
    nama_kepala_opd?: string
  }) {
    const response = await apiClient.post<{
      status: string
      message: string
      data: IdentifikasiRisikoOpdOperasional
    }>('/risiko/identifikasi-operasional/header', data)
    return response.data
  },

  async storeIdentifikasiOperasionalItem(
    dokumenId: string,
    data: {
      operasional_sub_kegiatan_id?: string | null
      konteks_operasional_indikator_id?: string | null
      sub_kegiatan_kustom?: string | null
      indikator_keluaran_kustom?: string | null
      probis: string
      kategori_risiko: string
      pernyataan_risiko: string
      pemilik_risiko?: string | null
      sifat_risiko: 'C' | 'UC'
      uraian_sebab?: string | null
      sumber_risiko?: string | null
      uraian_dampak?: string | null
      pihak_terkena?: string | null
    }
  ) {
    const response = await apiClient.post<{
      status: string
      message: string
      data: IdentifikasiRisikoOpdOperasionalItem
    }>(`/risiko/identifikasi-operasional/${dokumenId}/items`, data)
    return response.data
  },

  async updateIdentifikasiOperasionalItem(
    dokumenId: string,
    itemId: string,
    data: {
      operasional_sub_kegiatan_id?: string | null
      konteks_operasional_indikator_id?: string | null
      sub_kegiatan_kustom?: string | null
      indikator_keluaran_kustom?: string | null
      probis?: string
      kategori_risiko?: string
      pernyataan_risiko?: string
      pemilik_risiko?: string | null
      sifat_risiko?: 'C' | 'UC'
      uraian_sebab?: string | null
      sumber_risiko?: string | null
      uraian_dampak?: string | null
      pihak_terkena?: string | null
    }
  ) {
    const response = await apiClient.put<{
      status: string
      message: string
      data: IdentifikasiRisikoOpdOperasionalItem
    }>(`/risiko/identifikasi-operasional/${dokumenId}/items/${itemId}`, data)
    return response.data
  },

  async deleteIdentifikasiOperasionalItem(dokumenId: string, itemId: string) {
    const response = await apiClient.delete<{
      status: string
      message: string
    }>(`/risiko/identifikasi-operasional/${dokumenId}/items/${itemId}`)
    return response.data
  },

  async reorderIdentifikasiOperasionalItems(
    dokumenId: string,
    itemIds: string[]
  ) {
    const response = await apiClient.post<{
      status: string
      message: string
    }>(`/risiko/identifikasi-operasional/${dokumenId}/items/reorder`, {
      item_ids: itemIds,
    })
    return response.data
  },

  async storeIdentifikasiOperasionalKonteksItem(
    dokumenId: string,
    data: KonteksOperasionalItemFormData
  ) {
    const response = await apiClient.post<{
      status: string
      message: string
      data: KonteksOperasionalItemNode
    }>(`/risiko/identifikasi-operasional/${dokumenId}/konteks-items`, data)
    return response.data
  },

  async updateIdentifikasiOperasionalKonteksItem(
    dokumenId: string,
    itemId: string,
    data: KonteksOperasionalItemFormData
  ) {
    const response = await apiClient.put<{
      status: string
      message: string
      data: KonteksOperasionalItemNode
    }>(
      `/risiko/identifikasi-operasional/${dokumenId}/konteks-items/${itemId}`,
      data
    )
    return response.data
  },

  async deleteIdentifikasiOperasionalKonteksItem(
    dokumenId: string,
    itemId: string
  ) {
    const response = await apiClient.delete<{
      status: string
      message: string
    }>(`/risiko/identifikasi-operasional/${dokumenId}/konteks-items/${itemId}`)
    return response.data
  },

  async reorderIdentifikasiOperasionalKonteksItems(
    dokumenId: string,
    itemIds: string[]
  ) {
    const response = await apiClient.post<{
      status: string
      message: string
    }>(
      `/risiko/identifikasi-operasional/${dokumenId}/konteks-items/reorder`,
      { item_ids: itemIds }
    )
    return response.data
  },

  async getRcaListWithMeta(
    params: {
      opd_id?: string
      periode_penilaian_id?: string
      source_type?: '3b' | '3c'
    } = {}
  ) {
    const response = await apiClient.get<{
      data: RootCauseAnalysis[]
      meta?: {
        penyebab_risiko_options?: string[]
      }
    }>('/risiko/rca', { params })
    return response.data
  },

  async getRcaList(
    params: {
      opd_id?: string
      periode_penilaian_id?: string
      source_type?: '3b' | '3c'
    } = {}
  ) {
    const result = await this.getRcaListWithMeta(params)
    return result.data
  },

  async getRcaByItem(itemId: string) {
    const response = await apiClient.get<{
      data: RootCauseAnalysis
    }>(`/risiko/rca/item/${itemId}`)
    return response.data.data
  },

  async updateRca(
    rcaId: string,
    data: {
      why_1?: string | null
      why_2?: string | null
      why_3?: string | null
      why_4?: string | null
      why_5?: string | null
      jenis_penyebab?: string | null
      kegiatan_pengendalian?: string | null
    }
  ) {
    const response = await apiClient.put<{
      status: string
      message: string
      data: RootCauseAnalysis
    }>(`/risiko/rca/${rcaId}`, data)
    return response.data
  },
}
