import type { PeriodeOptionItem } from '@/types/perencanaan'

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
  has_form10_quarter_event?: boolean
  default_keterjadian?: KeterjadianRisikoValue | null
  default_uraian_keterjadian?: string | null
}

export interface LaporanIkuSourceLocks {
  keterjadian: boolean
  dampak_iku: boolean
  pengendalian_dilaksanakan: boolean
  rencana_tindak_lanjut: boolean
  pic_batas_waktu: boolean
}

export interface LaporanIkuItemRow {
  no: number
  opd_id?: string
  opd_nama?: string
  opd_kode?: string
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
  is_auto_linked_risk?: boolean
  risiko_teridentifikasi: string | null
  keterjadian_risiko: KeterjadianRisikoValue | null
  keterjadian_source?: 'form_10' | 'form_10_nihil' | null
  uraian_keterjadian: string | null
  dampak_iku: string | null
  pengendalian_dilaksanakan: string | null
  rencana_tindak_lanjut: string | null
  pic_batas_waktu: string | null
  source_locks?: LaporanIkuSourceLocks
}

export interface LaporanIkuSummary {
  total_iku: number
  iku_tercapai: number
  risiko_terjadi: number
  risiko_tidak_terjadi: number
}

export interface LaporanIkuData {
  is_all_opd?: boolean
  opd: {
    id: string
    nama: string
    kode: string
    kepala?: string | null
    nip_kepala?: string | null
  }
  periode: {
    id: string
    nama: string
    tahun: number
    rentang_tahun: string
    status?: string
    fase_waktu?: string
    is_masa_toleransi?: boolean
    is_kadaluarsa?: boolean
    batas_akhir_efektif?: string | null
  }
  available_periodes?: PeriodeOptionItem[]
  triwulan: number
  triwulan_label: string
  penanggung_jawab: string
  penanggung_jawab_nip?: string | null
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
