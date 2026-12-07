export type LaporanRisikoPemdaAuditFilter = 'all' | 'approved'

export interface LaporanRisikoPemdaPeriodeOption {
  id: string
  tahun_penilaian: number
  nama: string
  rentang_tahun: string
  status: string
}

export interface LaporanRisikoPemdaExistingControl {
  ada: boolean | null
  ada_label: string
  uraian: string
  sub_unsur_spip: string
  memadai: boolean | null
  memadai_label: string
}

export interface LaporanRisikoPemdaResidu {
  skor: number | null
  zona: string | null
  tingkat: string | null
  display: string
}

export interface LaporanRisikoPemdaItem {
  no: number
  id: string
  opd_id: string
  skpd_pengampu: string
  skpd_kode: string
  audit_status: string
  audit_status_label: string
  sasaran_strategis: string
  indikator_kinerja: string
  kategori_risiko: string
  uraian_risiko: string
  kode_risiko: string
  pemilik_risiko: string
  sebab_uraian: string
  sebab_sumber: string
  sifat_risiko: string
  dampak_uraian: string
  pihak_terkena: string
  existing_control: LaporanRisikoPemdaExistingControl
  nilai_risiko_residu: LaporanRisikoPemdaResidu
}

export interface LaporanRisikoPemdaData {
  meta: {
    nama_pemda: string
    periode: {
      id: string
      nama: string
      tahun_penilaian: number
      tahun_kode: string
      rentang_tahun: string
    }
    audit_filter: LaporanRisikoPemdaAuditFilter
    available_periodes: LaporanRisikoPemdaPeriodeOption[]
    kategori_options: string[]
  }
  summary: {
    total_risiko: number
    total_opd: number
    opd_approved: number
    sudah_dianalisis: number
  }
  permissions: {
    can_export: boolean
  }
  items: LaporanRisikoPemdaItem[]
}

export interface LaporanRisikoPemdaQueryParams {
  tahun?: number
  opd_id?: string
  audit_status?: LaporanRisikoPemdaAuditFilter
  kategori_risiko?: string
  search?: string
}
