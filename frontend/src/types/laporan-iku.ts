export type KeterjadianRisikoValue = 'ya' | 'tidak'

export interface LaporanIkuRiskOption {
  key: string
  source_type: '3b' | '3c'
  risk_item_id: string
  indikator_penilaian_id: string | null
  kode_risiko: string | null
  pernyataan_risiko: string
  label: string
  default_dampak: string | null
  default_pengendalian: string | null
  default_rencana_tindak_lanjut: string | null
  default_pic_batas_waktu: string | null
}

export interface LaporanIkuItemRow {
  no: number
  indikator_penilaian_id: string
  sasaran_penilaian_id: string
  sasaran: string
  indikator: string
  kode_indikator: string | null
  satuan: string | null
  target: string | null
  realisasi: string | null
  capaian_persen: number
  has_capaian: boolean
  status_capaian: string | null
  hambatan: string | null
  risk_source_type: '3b' | '3c' | null
  risk_item_id: string | null
  risiko_teridentifikasi: string | null
  keterjadian_risiko: KeterjadianRisikoValue | null
  uraian_keterjadian: string | null
  dampak_iku: string | null
  pengendalian_dilaksanakan: string | null
  rencana_tindak_lanjut: string | null
  pic_batas_waktu: string | null
}

export interface LaporanIkuSummary {
  total_iku: number
  iku_tercapai: number
  risiko_terjadi: number
  risiko_tidak_terjadi: number
}

export interface LaporanIkuData {
  opd: {
    id: string
    nama: string
    kode: string
    kepala?: string | null
  }
  periode: {
    id: string
    nama: string
    tahun: number
    rentang_tahun: string
  }
  triwulan: number
  triwulan_label: string
  penanggung_jawab: string
  has_form_2b: boolean
  summary: LaporanIkuSummary
  permissions: {
    can_edit: boolean
    can_export: boolean
  }
  items: LaporanIkuItemRow[]
  risk_options: LaporanIkuRiskOption[]
  updated_at?: string | null
}

export interface LaporanIkuQueryParams {
  opd_id?: string
  tahun?: number | string
  triwulan?: number
}

export interface SaveLaporanIkuItemPayload {
  indikator_penilaian_id: string
  realisasi: string | null
  capaian_persen: number | null
  status_capaian: 'Tercapai' | 'Belum Tercapai' | null
  hambatan: string | null
  risk_source_type: '3b' | '3c' | null
  risk_item_id: string | null
  risiko_teridentifikasi: string | null
  keterjadian_risiko: KeterjadianRisikoValue | null
  uraian_keterjadian: string | null
  dampak_iku: string | null
  pengendalian_dilaksanakan: string | null
  rencana_tindak_lanjut: string | null
  pic_batas_waktu: string | null
}

export interface SaveLaporanIkuPayload {
  opd_id?: string
  tahun?: number
  triwulan: number
  penanggung_jawab: string | null
  items: SaveLaporanIkuItemPayload[]
}
