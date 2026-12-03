import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { History, Loader2 } from 'lucide-react'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { Button } from '@/components/ui/button'
import { RISIKO_WIZARD_STEPS } from '@/features/risiko/shared/risiko-wizard-store'
import { usePeriodeStatus } from '@/hooks/use-periode-status'
import { usePermissions } from '@/hooks/use-permissions'
import {
  pengajuanRisikoService,
  type SubmissionTier,
} from '@/services/pengajuan-risiko-service'
import { useAuthStore } from '@/stores/auth-store'
import { useActiveReviewForm } from './use-review-form-data'
import { ReviewForwardBanner } from './wizard/review-forward-banner'
import { ForwardAuditorSignatureDialog } from './wizard/forward-auditor-signature-dialog'
import { ReviewHistoryDialog } from './wizard/review-history-dialog'
import { ReviewRejectionDialog } from './wizard/review-rejection-dialog'
import { ReviewResubmitDialog } from './wizard/review-resubmit-dialog'
import {
  computeStepReviewStatus,
  resolveViewerTier,
} from './wizard/review-step-status'
import { ReviewStepContent } from './wizard/review-step-content'
import { ReviewWizardFooter } from './wizard/review-wizard-footer'
import { ReviewWizardHeader } from './wizard/review-wizard-header'
import { ReviewWizardStepHeader } from './wizard/review-wizard-step-header'
import { useReviewWizardActions } from './wizard/use-review-wizard-actions'

interface ReviewRisikoWizardProps {
  submissionId: string
  opdId: string
  periodeId: string
  onBack: () => void
  onSuccess?: () => void
}

export function ReviewRisikoWizard({
  submissionId,
  opdId,
  periodeId,
  onBack,
  onSuccess,
}: ReviewRisikoWizardProps) {
  const { hasPermission, hasRole } = usePermissions()
  const authUser = useAuthStore((state) => state.auth.user)
  const [currentStepIndex, setCurrentStepIndex] = useState(0)
  const [pages, setPages] = useState<Record<string, number>>({})
  const [searches, setSearches] = useState<Record<string, string>>({})
  const [rcaSource, setRcaSource] = useState('')
  const [rcaStatus, setRcaStatus] = useState('')

  const {
    data: submission,
    isLoading: isLoadingSubmission,
    isError: submissionError,
    refetch: refetchSubmission,
  } = useQuery({
    queryKey: ['pengawasan', 'review-detail', submissionId],
    queryFn: () => pengajuanRisikoService.startReview(submissionId),
    staleTime: 5_000,
    retry: false,
  })

  const reviewSteps = RISIKO_WIZARD_STEPS.filter(
    (step) =>
      !['5', '6'].includes(step.id) ||
      submission?.items?.some(
        (item) => item.form_code.toLowerCase() === step.id
      )
  )
  const hasForm4Item = Boolean(
    submission?.items?.some((item) => item.form_code.toLowerCase() === '4')
  )

  const effectiveOpdId = submission?.opd_id || opdId
  const effectivePeriodeId = submission?.periode_penilaian_id || periodeId

  const pageFor = (form: string) => pages[form] || 1
  const searchFor = (form: string) => searches[form] || ''

  const activeStepId = reviewSteps[currentStepIndex]?.id
  const {
    data: activeFormResponse,
    isLoading: isActiveFormLoading,
    isError: isActiveFormError,
    refetch: refetchActiveForm,
  } = useActiveReviewForm(
    submissionId,
    activeStepId,
    {
      page: pageFor(activeStepId || ''),
      search: searchFor(activeStepId || ''),
      source: rcaSource,
      status: rcaStatus,
    },
    Boolean(submission)
  )

  const isRegionalAdmin = hasRole('Superadmin') || hasRole('Administrator')
  const isKepalaOpdUser = hasRole('Executive') && Boolean(authUser?.opd_id)

  const canActAsKepalaOpd =
    isRegionalAdmin ||
    (isKepalaOpdUser &&
      hasPermission('review_risiko.review_kepala') &&
      String(authUser?.opd_id) === String(submission?.opd_id))

  const canActAsAuditor =
    isRegionalAdmin ||
    (hasRole('Evaluator / Reviewer') && hasPermission('review_risiko.approve'))

  const canActAsPengawas =
    isRegionalAdmin ||
    (hasRole('Koordinator Pengawas') &&
      hasPermission('review_risiko.review_pengawas'))

  const viewerTier = resolveViewerTier({
    isRegionalAdmin,
    isPengawasRole: hasRole('Koordinator Pengawas'),
    isEvaluatorRole: hasRole('Evaluator / Reviewer'),
    submissionTier: submission?.current_tier,
  })

  const isKepalaViewer = viewerTier === 'kepala_opd'
  const isAuditorViewer = viewerTier === 'auditor'
  const isPengawasViewer = viewerTier === 'pengawas'

  const {
    isRejectDialogOpen,
    setIsRejectDialogOpen,
    rejectionNote,
    setRejectionNote,
    targetFormCode,
    isResubmitModalOpen,
    setIsResubmitModalOpen,
    resubmitFormCode,
    resubmitNotes,
    setResubmitNotes,
    isForwardConfirmOpen,
    setIsForwardConfirmOpen,
    isHistoryModalOpen,
    setIsHistoryModalOpen,
    reviewMutation,
    resubmitPengawasMutation,
    forwardTierMutation,
    handleApprove,
    handleOpenReject,
    handleConfirmReject,
    openResubmitForForm,
  } = useReviewWizardActions({
    submissionId,
    submission,
    viewerTier,
    onSuccess,
  })

  const currentStep = reviewSteps[currentStepIndex] || reviewSteps[0]
  const currentStepState = computeStepReviewStatus(
    currentStep,
    submission,
    viewerTier
  )
  const currentItem = currentStepState.item
  const currentItemTier: SubmissionTier =
    currentItem?.current_tier || submission?.current_tier || 'operator'

  const isDraftSubmission = submission?.status === 'draft'
  const totalSteps = reviewSteps.length
  const requiredSteps = reviewSteps.filter(
    (step) => step.id !== '4' || hasForm4Item
  )
  const stepStates = requiredSteps.map((s) =>
    computeStepReviewStatus(s, submission, viewerTier)
  )
  const approvedCount = stepStates.filter((s) => s.status === 'approved').length
  const inRevisionCount = stepStates.filter(
    (s) => s.status === 'in_revision'
  ).length
  const needsActionCount = stepStates.filter(
    (s) => s.status === 'needs_action'
  ).length
  const pendingCount = requiredSteps.length - approvedCount - inRevisionCount
  const progressPercentage =
    requiredSteps.length > 0
      ? Math.round((approvedCount / requiredSteps.length) * 100)
      : 0

  const { isExpired: isPeriodeExpired } = usePeriodeStatus()

  const canDecideCurrentStep =
    !isPeriodeExpired &&
    !isDraftSubmission &&
    submission?.status !== 'approved' &&
    ((isKepalaViewer && canActAsKepalaOpd && currentItemTier === 'kepala_opd') ||
      (isAuditorViewer && canActAsAuditor && currentItemTier === 'auditor') ||
      (isPengawasViewer && canActAsPengawas && currentItemTier === 'pengawas'))

  const showForwardBanner =
    !isPeriodeExpired &&
    !isDraftSubmission &&
    submission?.status !== 'approved' &&
    submission?.current_tier === viewerTier &&
    ((isKepalaViewer && canActAsKepalaOpd) ||
      (isAuditorViewer && canActAsAuditor) ||
      (isPengawasViewer && canActAsPengawas))

  const isReadyToForward =
    requiredSteps.length > 0 &&
    approvedCount === requiredSteps.length &&
    inRevisionCount === 0 &&
    needsActionCount === 0

  const forwardActionLabel = isKepalaViewer
    ? 'Kirim ke Evaluator'
    : isAuditorViewer
      ? 'Kirim ke Pengawas'
      : 'Sahkan Final'

  const forwardConfirmTitle = isKepalaViewer
    ? 'Kirim Seluruh Berkas ke Evaluator APIP?'
    : isAuditorViewer
      ? 'Kirim Seluruh Berkas ke Pengawas Inspektorat?'
      : 'Sahkan Final Lembar Kerja Risiko OPD?'

  const forwardConfirmDesc = isKepalaViewer
    ? `Seluruh ${requiredSteps.length} formulir telah disetujui (100% hijau). Berkas akan dikirim resmi ke tahap pemeriksaan Evaluator.`
    : isAuditorViewer
      ? `Seluruh ${requiredSteps.length} formulir telah disetujui Evaluator (100% hijau). Berkas akan dikirim ke Pengawas untuk pengesahan akhir.`
      : `Seluruh ${requiredSteps.length} formulir telah disetujui Pengawas (100% hijau). Dokumen akan disahkan final dan dikunci sebagai arsip resmi.`

  if (isLoadingSubmission) {
    return (
      <div className='flex flex-col items-center justify-center gap-3 rounded-2xl border bg-card p-20'>
        <Loader2 className='h-8 w-8 animate-spin text-primary' />
        <p className='text-xs text-muted-foreground'>
          Memuat data pemeriksaan risiko perangkat daerah...
        </p>
      </div>
    )
  }

  if (
    submissionError ||
    !submission ||
    !effectiveOpdId ||
    !effectivePeriodeId
  ) {
    return (
      <div
        className='space-y-3 rounded-lg border border-destructive/40 p-4 text-sm'
        role='alert'
      >
        <p>
          Data pengajuan, OPD, atau periode tidak dapat dimuat. Periksa akses
          dan coba lagi.
        </p>
        <Button variant='outline' onClick={() => void refetchSubmission()}>
          Coba lagi
        </Button>
      </div>
    )
  }

  const rejectButtonLabel =
    isAuditorViewer && currentStepState.status === 'needs_action'
      ? 'Teruskan ke Kepala OPD'
      : isKepalaViewer && currentStepState.status === 'needs_action'
        ? 'Delegasikan ke Operator'
        : isPengawasViewer
          ? 'Tolak ke Evaluator'
          : isKepalaViewer
            ? 'Tolak ke Operator'
            : 'Tolak ke Kepala OPD'

  const approveButtonLabel =
    currentStepState.status === 'approved'
      ? 'Sudah Disetujui'
      : isKepalaViewer && submission.current_tier !== 'kepala_opd'
        ? `Setujui Ulang Form ${currentStep.code}`
        : isAuditorViewer && submission.current_tier === 'pengawas'
          ? `Setujui Ulang Form ${currentStep.code}`
          : `Setujui Form ${currentStep.code}`

  return (
    <div className='flex flex-1 flex-col gap-4 pb-16'>
      <ReviewWizardHeader
        steps={reviewSteps}
        submission={submission}
        currentStepIndex={currentStepIndex}
        totalSteps={totalSteps}
        approvedCount={approvedCount}
        rejectedCount={inRevisionCount}
        pendingCount={pendingCount}
        progressPercentage={progressPercentage}
        currentStep={currentStep}
        getItemStatusForStep={(step) =>
          computeStepReviewStatus(step, submission, viewerTier)
        }
        onBack={onBack}
        onSelectStep={setCurrentStepIndex}
      />

      {showForwardBanner && (
        <ReviewForwardBanner
          isReadyToForward={isReadyToForward}
          isPending={forwardTierMutation.isPending}
          requiredStepsCount={requiredSteps.length}
          approvedCount={approvedCount}
          inRevisionCount={inRevisionCount}
          forwardActionLabel={forwardActionLabel}
          onOpenForwardConfirm={() => setIsForwardConfirmOpen(true)}
        />
      )}

      <div className='space-y-2'>
        <div className='flex items-center justify-between gap-2 px-1'>
          <span className='text-xs font-semibold text-muted-foreground'>
            Lembar Kerja {currentStep.code.toUpperCase()}: {currentStep.title}
          </span>
          <Button
            type='button'
            variant='outline'
            size='sm'
            className='h-7.5 gap-1.5 text-xs font-medium shadow-2xs'
            onClick={() => setIsHistoryModalOpen(true)}
          >
            <History className='h-3.5 w-3.5 text-primary' />
            <span>
              Riwayat & Catatan Berkas ({submission?.histories?.length || 0})
            </span>
          </Button>
        </div>

        <div className='overflow-hidden rounded-xl border bg-card shadow-xs'>
          <ReviewWizardStepHeader
            informationOnly={currentStep.id === '4' && !hasForm4Item}
            canDecide={canDecideCurrentStep}
            stepNumber={currentStep.stepNumber}
            totalSteps={totalSteps}
            stepCode={currentStep.code}
            stepTitle={currentStep.title}
            stepSubtitle={currentStep.subtitle}
            isApproved={currentStepState.status === 'approved'}
            isRejected={currentStepState.status === 'in_revision'}
            isInRevision={currentStepState.status === 'in_revision'}
            revisionLocation={currentStepState.revisionLocation}
            revisionNote={currentStepState.revisionNote}
            isNeedsAction={currentStepState.status === 'needs_action'}
            incomingRevisionSource={currentStepState.incomingRevisionSource}
            incomingRevisionNote={currentStepState.incomingRevisionNote}
            isDraftSubmission={isDraftSubmission}
            isPendingMutation={
              reviewMutation.isPending ||
              isActiveFormError ||
              isActiveFormLoading
            }
            isPengawasTier={isPengawasViewer}
            isKepalaTier={isKepalaViewer}
            currentItem={currentItem}
            rejectButtonLabel={rejectButtonLabel}
            approveButtonLabel={approveButtonLabel}
            onApprove={() => handleApprove(currentStep.id)}
            onOpenReject={() => handleOpenReject(currentStep.id)}
            onClarifyToPengawas={
              isAuditorViewer && currentStepState.status === 'needs_action'
                ? () => openResubmitForForm(currentStep.id)
                : undefined
            }
          />

          <ReviewStepContent
            formCode={currentStep.id}
            data={
              currentStep.id === '10' || currentStep.id === 'fra'
                ? activeFormResponse
                : activeFormResponse?.data
            }
            isLoading={isActiveFormLoading}
            isError={isActiveFormError}
            onRetry={() => void refetchActiveForm()}
            meta={activeFormResponse?.meta}
            search={searchFor(currentStep.id)}
            onSearchChange={(value) => {
              const code = currentStep.id
              setSearches((prev) => ({ ...prev, [code]: value }))
              setPages((prev) => ({ ...prev, [code]: 1 }))
            }}
            page={pageFor(currentStep.id)}
            onPageChange={(page) => {
              setPages((prev) => ({ ...prev, [currentStep.id]: page }))
            }}
            rcaSource={rcaSource}
            onRcaSourceChange={(source) => {
              setRcaSource(source)
              setPages((prev) => ({ ...prev, rca: 1 }))
            }}
            rcaStatus={rcaStatus}
            onRcaStatusChange={(status) => {
              setRcaStatus(status)
              setPages((prev) => ({ ...prev, rca: 1 }))
            }}
          />

          <ReviewWizardFooter
            currentStepIndex={currentStepIndex}
            totalSteps={totalSteps}
            currentStepCode={currentStep.code}
            currentStepTitle={currentStep.shortTitle}
            onPrev={() => setCurrentStepIndex((prev) => Math.max(prev - 1, 0))}
            onNext={() =>
              setCurrentStepIndex((prev) => Math.min(prev + 1, totalSteps - 1))
            }
          />
        </div>
      </div>

      <ReviewRejectionDialog
        open={isRejectDialogOpen}
        onOpenChange={setIsRejectDialogOpen}
        targetFormCode={targetFormCode}
        note={rejectionNote}
        onNoteChange={setRejectionNote}
        onConfirm={handleConfirmReject}
        isPending={reviewMutation.isPending}
      />

      <ReviewResubmitDialog
        open={isResubmitModalOpen}
        onOpenChange={setIsResubmitModalOpen}
        formCode={resubmitFormCode}
        notes={resubmitNotes}
        onNotesChange={setResubmitNotes}
        onSubmit={() => resubmitPengawasMutation.mutate()}
        isPending={resubmitPengawasMutation.isPending}
      />

      <ReviewHistoryDialog
        open={isHistoryModalOpen}
        onOpenChange={setIsHistoryModalOpen}
        histories={submission?.histories}
      />

      {isKepalaViewer ? (
        <ForwardAuditorSignatureDialog
          open={isForwardConfirmOpen}
          onOpenChange={setIsForwardConfirmOpen}
          defaultNama={
            submission.kepala_opd_ttd_nama ||
            submission.opd?.kepala ||
            authUser?.name ||
            ''
          }
          defaultNip={
            submission.kepala_opd_ttd_nip || authUser?.nip || ''
          }
          defaultJabatan={
            submission.kepala_opd_ttd_jabatan ||
            (submission.opd?.nama ? `Kepala ${submission.opd.nama}` : 'Kepala SKPD')
          }
          defaultTempat={submission.kepala_opd_ttd_tempat || 'Cianjur'}
          defaultTanggal={submission.kepala_opd_ttd_tanggal || undefined}
          requiredStepsCount={requiredSteps.length}
          isPending={forwardTierMutation.isPending}
          onConfirm={(payload) => forwardTierMutation.mutate(payload)}
        />
      ) : (
        <ConfirmDialog
          open={isForwardConfirmOpen}
          onOpenChange={setIsForwardConfirmOpen}
          title={forwardConfirmTitle}
          desc={forwardConfirmDesc}
          confirmText={
            forwardTierMutation.isPending ? (
              <>
                <Loader2 className='mr-1.5 h-3.5 w-3.5 animate-spin' />
                Memproses...
              </>
            ) : (
              `Ya, ${forwardActionLabel}`
            )
          }
          handleConfirm={() => forwardTierMutation.mutate(undefined)}
          isLoading={forwardTierMutation.isPending}
        />
      )}
    </div>
  )
}
