import type { RisikoWizardStepConfig } from '@/features/risiko/shared/risiko-wizard-store'
import type {
  PengajuanPenilaianRisiko,
  SubmissionItem,
  SubmissionTier,
} from '@/services/pengajuan-risiko-service'
import type { ReviewStepVisualStatus } from './review-wizard-header'

export type ViewerTier = 'kepala_opd' | 'auditor' | 'pengawas'

export const TIER_ORDER: Record<SubmissionTier, number> = {
  operator: 0,
  kepala_opd: 1,
  auditor: 2,
  pengawas: 3,
  completed: 4,
}

export function getTierLocationLabel(tier: SubmissionTier): string {
  switch (tier) {
    case 'operator':
      return 'Di Operator OPD'
    case 'kepala_opd':
      return 'Di Kepala OPD'
    case 'auditor':
      return 'Di Evaluator'
    case 'pengawas':
      return 'Di Pengawas'
    default:
      return 'Selesai'
  }
}

export function resolveViewerTier(params: {
  isRegionalAdmin: boolean
  isPengawasRole: boolean
  isEvaluatorRole: boolean
  submissionTier?: SubmissionTier
}): ViewerTier {
  const { isRegionalAdmin, isPengawasRole, isEvaluatorRole, submissionTier } =
    params
  if (!isRegionalAdmin) {
    if (isPengawasRole) return 'pengawas'
    if (isEvaluatorRole) return 'auditor'
    return 'kepala_opd'
  }
  if (submissionTier === 'kepala_opd') return 'kepala_opd'
  if (submissionTier === 'auditor') return 'auditor'
  return 'pengawas'
}

export interface StepReviewStatusResult {
  status: ReviewStepVisualStatus
  revisionLocation?: string
  revisionNote?: string | null
  incomingRevisionSource?: string
  incomingRevisionNote?: string | null
  item?: SubmissionItem
}

export function computeStepReviewStatus(
  stepConfig: RisikoWizardStepConfig,
  submission: PengajuanPenilaianRisiko | undefined,
  viewerTier: ViewerTier
): StepReviewStatusResult {
  const item = submission?.items?.find(
    (i) => i.form_code.toLowerCase() === stepConfig.id.toLowerCase()
  )

  if (!item) {
    if (stepConfig.id === '4') return { status: 'draft' }
    return {
      status: submission?.status === 'draft' ? 'draft' : 'submitted',
    }
  }

  const itemTier: SubmissionTier =
    item.current_tier || submission?.current_tier || 'operator'

  if (submission?.status === 'approved' || itemTier === 'completed') {
    return { status: 'approved', item }
  }

  if (submission?.status === 'draft') {
    return { status: 'draft', item }
  }

  const itemRank = TIER_ORDER[itemTier] ?? 0
  const viewerRank = TIER_ORDER[viewerTier]

  if (viewerTier === 'kepala_opd') {
    if (itemRank < viewerRank) {
      return {
        status: 'in_revision',
        revisionLocation: getTierLocationLabel(itemTier),
        revisionNote: item.catatan_kepala_opd || item.catatan_revisi,
        item,
      }
    }
    if (itemTier === 'kepala_opd' && item.status_auditor === 'rejected') {
      return {
        status: 'needs_action',
        incomingRevisionSource: 'Evaluator',
        incomingRevisionNote: item.catatan_auditor || item.catatan_revisi,
        item,
      }
    }
    if (item.status_kepala_opd === 'approved' && itemRank >= viewerRank) {
      return { status: 'approved', item }
    }
    return { status: 'submitted', item }
  }

  if (viewerTier === 'auditor') {
    if (itemRank < viewerRank) {
      return {
        status: 'in_revision',
        revisionLocation: getTierLocationLabel(itemTier),
        revisionNote: item.catatan_auditor || item.catatan_revisi,
        item,
      }
    }
    if (itemTier === 'auditor' && item.status_pengawas === 'rejected') {
      return {
        status: 'needs_action',
        incomingRevisionSource: 'Pengawas APIP',
        incomingRevisionNote: item.catatan_pengawas || item.catatan_revisi,
        item,
      }
    }
    if (item.status_auditor === 'approved' && itemRank >= viewerRank) {
      return { status: 'approved', item }
    }
    return { status: 'submitted', item }
  }

  if (itemRank < viewerRank) {
    return {
      status: 'in_revision',
      revisionLocation: getTierLocationLabel(itemTier),
      revisionNote: item.catatan_pengawas || item.catatan_revisi,
      item,
    }
  }
  if (item.status_pengawas === 'approved') {
    return { status: 'approved', item }
  }
  return { status: 'submitted', item }
}
