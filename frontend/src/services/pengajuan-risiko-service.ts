import { opdSubmissionService } from './pengajuan/opd-submission-service'
import { pengawasanReviewService } from './pengajuan/pengawasan-review-service'

export * from './pengajuan/types'
export { opdSubmissionService, pengawasanReviewService }

export const pengajuanRisikoService = {
  ...opdSubmissionService,
  ...pengawasanReviewService,
}
