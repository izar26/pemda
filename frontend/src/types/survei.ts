export type SurveiHasilCee = 'Memadai' | 'Tidak Memadai'
export type SurveiHasilSimpulan = 'Memadai' | 'Kurang Memadai'
export type SurveiSummaryStatus = SurveiHasilCee | 'Belum Lengkap' | null

export interface SurveiPeriodeInfo {
  id: string
  nama_periode: string
  tahun_penilaian: number
  status: string
  is_expired: boolean
}

export interface SurveiOpdInfo {
  id: string
  nama: string
  kode: string | null
}

export interface SurveiPermissions {
  can_create: boolean
  can_edit: boolean
  can_delete: boolean
}

export interface SurveiSubUnsurOption {
  value: string
  label: string
}

export interface SurveiSummaryItem {
  kode: string
  label: string
  hasil: SurveiSummaryStatus
}

export interface SurveiCeeQuestion {
  nomor: number
  nomor_sub_unsur: number
  sub_unsur: string
  pertanyaan: string
}

export interface SurveiCeeGroup {
  kode: string
  label: string
  questions: SurveiCeeQuestion[]
}

export interface SurveiCeeJawaban {
  nomor: number
  nomor_sub_unsur: number
  sub_unsur: string
  pertanyaan: string
  r1: number | null
  r2: number | null
  r3: number | null
  r4: number | null
  r5: number | null
  r6: number | null
  modus: number | null
  hasil: SurveiHasilCee | null
}

export interface SurveiCeeData {
  id: string | null
  periode: SurveiPeriodeInfo
  opd: SurveiOpdInfo
  instrumen: SurveiCeeGroup[]
  jawabans: SurveiCeeJawaban[]
  summary: SurveiSummaryItem[]
  permissions: SurveiPermissions
  updated_at: string | null
}

export interface SurveiKelemahanItem {
  id: string | null
  uraian_kelemahan: string
  klasifikasi_sub_unsur: string[]
  urutan: number
}

export interface SurveiKelemahanSumber {
  id: string | null
  master_sumber_data_id: string | null
  nama_sumber: string
  urutan: number
  items: SurveiKelemahanItem[]
}

export interface SurveiUrusanPemerintahan {
  id: string
  kode: string
  nama: string
}

export interface SurveiKelemahanData {
  id: string | null
  master_urusan_pemerintahan_id: string | null
  urusan_pemerintahan: SurveiUrusanPemerintahan | null
  periode: SurveiPeriodeInfo
  opd: SurveiOpdInfo
  sub_unsur_options: SurveiSubUnsurOption[]
  sumbers: SurveiKelemahanSumber[]
  total_items: number
  permissions: SurveiPermissions
  updated_at: string | null
}

export interface SurveiSimpulanItem {
  sub_unsur: string
  label: string
  urutan: number
  hasil_reviu_dokumen: SurveiHasilSimpulan | null
  uraian_reviu_dokumen: string | null
  hasil_survei_persepsi: SurveiHasilSimpulan | null
  uraian_survei_persepsi: string | null
  simpulan: SurveiHasilSimpulan | null
  penjelasan: string | null
  has_reviu_dokumen: boolean
  has_survei_persepsi: boolean
}

export interface SurveiSimpulanData {
  id: string | null
  periode: SurveiPeriodeInfo
  opd: SurveiOpdInfo
  items: SurveiSimpulanItem[]
  has_cee: boolean
  has_kelemahan: boolean
  permissions: SurveiPermissions
  updated_at: string | null
}

export interface SurveiContextParams {
  periode_penilaian_id?: string
  opd_id?: string
}

export interface SurveiCeeJawabanPayload {
  nomor: number
  r1: number | null
  r2: number | null
  r3: number | null
  r4: number | null
  r5: number | null
  r6: number | null
}

export interface SurveiCeeSavePayload extends SurveiContextParams {
  jawabans: SurveiCeeJawabanPayload[]
}

export interface SurveiKelemahanItemPayload {
  uraian_kelemahan: string
  klasifikasi_sub_unsur: string[]
}

export interface SurveiKelemahanSumberPayload {
  master_sumber_data_id: string
  items: SurveiKelemahanItemPayload[]
}

export interface SurveiKelemahanSavePayload extends SurveiContextParams {
  master_urusan_pemerintahan_id?: string | null
  sumbers: SurveiKelemahanSumberPayload[]
}

export interface SurveiSimpulanItemPayload {
  sub_unsur: string
  uraian_survei_persepsi: string | null
  penjelasan: string | null
}

export interface SurveiSimpulanSavePayload extends SurveiContextParams {
  items: SurveiSimpulanItemPayload[]
}
