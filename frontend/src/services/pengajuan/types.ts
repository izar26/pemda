export type SubmissionTier =
  | 'operator'
  | 'kepala_opd'
  | 'auditor'
  | 'pengawas'
  | 'completed'

export type SubmissionStatus =
  | 'draft'
  | 'submitted_to_kepala_opd'
  | 'revision_by_kepala_opd'
  | 'submitted_to_auditor'
  | 'in_review_auditor'
  | 'revision_by_auditor'
  | 'revision_to_operator'
  | 'submitted_to_pengawas'
  | 'in_review_pengawas'
  | 'revision_by_pengawas'
  | 'approved'
  | 'submitted'
  | 'in_review'
  | 'revision_requested'

export type ItemStatus = 'draft' | 'submitted' | 'approved' | 'rejected'

export interface ForwardToAuditorPayload {
  catatan?: string
  ttd_data: string
  ttd_nama: string
  ttd_nip?: string
  ttd_jabatan: string
  ttd_tempat?: string
  ttd_tanggal?: string
}

export interface SubmissionItem {
  id: string
  pengajuan_id: string
  form_code: string
  current_tier?: SubmissionTier
  status: ItemStatus
  status_kepala_opd?: string | null
  catatan_kepala_opd?: string | null
  status_auditor?: string | null
  catatan_auditor?: string | null
  status_pengawas?: string | null
  catatan_pengawas?: string | null
  catatan_revisi: string | null
  reviewed_at: string | null
  reviewed_by: {
    id: string
    name: string
  } | null
}

export interface SubmissionHistory {
  id: string
  pengajuan_id: string
  form_code: string | null
  action: string
  catatan: string | null
  created_at: string
  user: {
    id: string
    name: string
  } | null
}

export interface PengajuanPenilaianRisiko {
  id: string
  opd_id: string
  periode_penilaian_id: string
  auditor_id: string | null
  kepala_opd_id?: string | null
  pengawas_id?: string | null
  status: SubmissionStatus
  current_tier: SubmissionTier
  submitted_at: string | null
  kepala_opd_approved_at?: string | null
  kepala_opd_ttd_data?: string | null
  kepala_opd_ttd_nama?: string | null
  kepala_opd_ttd_nip?: string | null
  kepala_opd_ttd_jabatan?: string | null
  kepala_opd_ttd_tempat?: string | null
  kepala_opd_ttd_tanggal?: string | null
  approved_by_kepala_opd_at?: string | null
  auditor_reviewed_at?: string | null
  approved_by_auditor_at?: string | null
  pengawas_approved_at?: string | null
  approved_by_pengawas_at?: string | null
  approved_at: string | null
  catatan_umum: string | null
  opd?: {
    id: string
    kode: string
    nama: string
    kategori: string | null
    kepala?: string | null
  }
  periode_penilaian?: {
    id: string
    nama_periode: string
    tahun_mulai: number
    tahun_akhir: number
  }
  auditor?: {
    id: string
    name: string
    nip: string | null
    email: string
    jabatan: string | null
  } | null
  kepala_opd?: {
    id: string
    name: string
    nip: string | null
    email: string
    jabatan: string | null
  } | null
  pengawas?: {
    id: string
    name: string
    nip: string | null
    email: string
    jabatan: string | null
  } | null
  submitted_by?: {
    id: string
    name: string
  } | null
  approved_by?: {
    id: string
    name: string
  } | null
  items?: SubmissionItem[]
  histories?: SubmissionHistory[]
}

export interface MissingFormInfo {
  code: string
  name: string
  description: string
}

export interface ReadinessResponse {
  submission: PengajuanPenilaianRisiko
  current_tier: SubmissionTier
  has_auditor: boolean
  assigned_auditor: {
    id: string
    name: string
    nip: string | null
    email: string
    jabatan: string | null
  } | null
  kepala_opd?: {
    id: string
    name: string
    nip: string | null
    email: string
    jabatan: string | null
  } | null
  is_2b_complete: boolean
  is_2c_complete: boolean
  is_3b_complete?: boolean
  is_3c_complete?: boolean
  is_4_complete?: boolean
  is_4_approved?: boolean
  is_5_complete?: boolean
  is_6_complete?: boolean
  is_7_complete?: boolean
  is_8_complete?: boolean
  is_9_complete?: boolean
  is_10_complete?: boolean
  is_fra_complete?: boolean
  is_5_approved?: boolean
  is_6_approved?: boolean
  is_7_approved?: boolean
  is_8_approved?: boolean
  is_9_approved?: boolean
  is_10_approved?: boolean
  is_fra_approved?: boolean
  is_pengajuan_approved?: boolean
  can_access_post_approval_monitoring?: boolean
  is_rca_complete?: boolean
  form_completeness?: Record<
    string,
    | boolean
    | {
        is_complete: boolean
        [key: string]: unknown
      }
  >
  unlocked_forms?: string[]
  first_incomplete_form?: {
    code: string
    name: string
  } | null
  is_2b_approved?: boolean
  is_2c_approved?: boolean
  is_3b_approved?: boolean
  is_3c_approved?: boolean
  is_rca_approved?: boolean
  form_statuses?: Record<string, ItemStatus>
  form_details?: Record<
    string,
    {
      form_code: string
      current_tier?: SubmissionTier
      is_editable_by_operator?: boolean
      status: ItemStatus
      status_kepala_opd?: string | null
      catatan_kepala_opd?: string | null
      status_auditor?: string | null
      catatan_auditor?: string | null
      status_pengawas?: string | null
      catatan_pengawas?: string | null
      catatan_revisi?: string | null
      reviewed_at?: string | null
      reviewed_by?: {
        id: string
        name: string
      } | null
    }
  >
  editable_forms?: string[]
  revision_forms_count?: number
  rejection_notes?: Record<string, string | null>
  all_forms_complete: boolean
  missing_forms: MissingFormInfo[]
  is_ready_to_submit: boolean
  is_locked: boolean
  is_periode_kadaluarsa?: boolean
  is_masa_toleransi?: boolean
  periode_fase?: 'normal' | 'toleransi' | 'kadaluarsa'
  periode_batas_efektif?: string | null
  periode_catatan_perpanjangan?: string | null
  is_locked_for_operator: boolean
  can_submit_to_kepala: boolean
  can_review_kepala: boolean
  can_delegate_operator: boolean
  can_review_auditor: boolean
  can_forward_revision_auditor: boolean
  can_resubmit_pengawas: boolean
  can_review_pengawas: boolean
  status: SubmissionStatus
}

export interface OpdReviewListItem {
  id: string
  kode: string
  nama: string
  kategori: string | null
  auditor_assignments: {
    id: string
    auditor_id: string
    auditor: {
      id: string
      name: string
      nip: string | null
      email: string
    }
  }[]
  pengajuan_risiko?: PengajuanPenilaianRisiko[]
}

export interface OpdReviewListResponse {
  data: OpdReviewListItem[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}

export interface PendingApprovalItem {
  id: string
  opd_id: string
  opd_nama: string
  opd_kode: string
  status: SubmissionStatus
  tier: SubmissionTier
  submitted_at: string | null
  action_type: string
  title: string
  url: string
  action_required_by?: 'operator' | 'kepala_opd' | 'auditor' | 'pengawas'
  catatan_terakhir?: string | null
  periode_nama?: string | null
}

export interface PendingCountsResponse {
  kepala_opd_pending: number
  auditor_pending: number
  pengawas_pending: number
  operator_action_required: boolean
  my_pending_total: number
  total_action_required?: number
  pending_items: PendingApprovalItem[]
}
