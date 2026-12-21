export type ProgresOpdStageFilter =
  | 'all'
  | 'not_started'
  | 'in_progress'
  | 'in_review'
  | 'revision'
  | 'approved'

export type ProgresOpdSortOption =
  | 'opd_order'
  | 'progress_desc'
  | 'progress_asc'
  | 'nama_asc'

export type ProgresOpdPillStatus =
  | 'disetujui'
  | 'lengkap'
  | 'review'
  | 'revisi'
  | 'belum'

export interface ProgresOpdPeriodeOption {
  id: string
  tahun_penilaian: number
  nama: string
  rentang_tahun: string
  status: string
}

export interface ProgresOpdFormDefinition {
  code: string
  short_label: string
  name: string
}

export interface ProgresOpdFormStatus {
  code: string
  short_label: string
  name: string
  is_complete: boolean
  pill_status: ProgresOpdPillStatus
  status_label: string
  incomplete_message: string | null
  revision_note: string | null
}

export interface ProgresOpdItem {
  no: number
  opd_id: string
  kode_opd: string
  nama_opd: string
  kategori_opd: string
  evaluator_names: string[]
  submission_id: string | null
  audit_status: string
  audit_status_label: string
  progress_category: Exclude<ProgresOpdStageFilter, 'all'>
  approval_stage: number
  approval_stage_label: string
  monitoring?: { year: number; form_9: boolean; form_10: boolean } | null
  completed_forms_count: number
  total_forms: number
  completed_steps: number
  total_steps: number
  progress_percent: number
  updated_at: string | null
  forms: ProgresOpdFormStatus[]
}

export interface ProgresOpdData {
  meta: {
    periode: ProgresOpdPeriodeOption
    available_periodes: ProgresOpdPeriodeOption[]
    kategori_options: string[]
    form_definitions: ProgresOpdFormDefinition[]
  }
  summary: {
    total_opd: number
    average_progress: number
    approved_count: number
    in_progress_or_review_count: number
    revision_count: number
    not_started_count: number
  }
  permissions: {
    can_export: boolean
  }
  items: ProgresOpdItem[]
}

export interface ProgresOpdQueryParams {
  tahun?: number
  kategori?: string
  progress_stage?: ProgresOpdStageFilter
  sort_by?: ProgresOpdSortOption
  search?: string
}
