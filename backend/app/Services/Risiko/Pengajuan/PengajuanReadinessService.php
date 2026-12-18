<?php

declare(strict_types=1);

namespace App\Services\Risiko\Pengajuan;

use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use App\Services\Perencanaan\Support\PeriodeWriteGuard;
use App\Services\Risiko\Registry\RiskFormRegistry;
use Illuminate\Validation\ValidationException;

class PengajuanReadinessService
{
    public function __construct(
        protected PengajuanQueryService $queryService,
        protected RiskFormRegistry $registry
    ) {}

    /**
     * Check submission readiness and completeness of all required forms.
     *
     * @return array<string, mixed>
     */
    public function checkReadiness(string $opdId, ?string $periodeId = null, ?User $currentUser = null): array
    {
        $resolvedPeriodeId = $this->queryService->resolvePeriodeId($periodeId);
        $periode = PeriodePenilaian::find($resolvedPeriodeId);
        $isPeriodeExpired = $periode?->isExpired() ?? false;
        $isPeriodeTolerance = $periode?->isInTolerance() ?? false;
        $periodePhase = $periode?->resolveTimePhase() ?? 'normal';
        $submission = $this->queryService->readSubmission($opdId, $resolvedPeriodeId);

        // 1. Check Auditor Assignment (must point to an active, credentialed user account)
        $assignment = AuditorOpdAssignment::forYear($resolvedPeriodeId)->where('opd_id', $opdId)
            ->where('is_active', true)
            ->whereHas('auditor', function ($q) {
                $q->whereNotNull('password')
                    ->where(function ($statusQ) {
                        $statusQ->whereNull('status')->orWhere('status', 'active');
                    });
            })
            ->with(['auditor:id,name,nip,email,jabatan'])
            ->first();

        $hasAuditor = $assignment !== null;

        // 2. Find Kepala OPD (User with role Executive / permission review_risiko.review_kepala and opd_id matching)
        $kepalaOpdUser = User::where('opd_id', $opdId)
            ->where(function ($q) {
                $q->whereHas('roles', fn ($r) => $r->whereIn('name', ['Executive', 'Kepala OPD']))
                    ->orWhereHas('permissions', fn ($p) => $p->where('name', 'review_risiko.review_kepala'));
            })
            ->select(['id', 'name', 'nip', 'jabatan', 'email'])
            ->first();

        // 3. Evaluate completeness across all registered form handlers (Strategy Pattern)
        $orderedHandlers = $this->registry->all();
        $formCompleteness = [];
        $missingForms = [];
        $firstIncompleteForm = null;

        foreach ($orderedHandlers as $code => $handler) {
            $stringCode = (string) $code;
            $isComplete = $handler->isComplete($opdId, $resolvedPeriodeId);
            $formCompleteness[$stringCode] = $isComplete;

            if (! $isComplete && $firstIncompleteForm === null) {
                $firstIncompleteForm = [
                    'code' => $stringCode,
                    'name' => $handler->getName(),
                ];
            }

            if (! $isComplete && $handler->isRequired($submission)) {
                $missingForms[] = [
                    'code' => strtoupper($stringCode),
                    'name' => $handler->getName(),
                    'description' => $handler->getIncompleteMessage(),
                ];
            }
        }

        $allFormsComplete = empty($missingForms);

        // 4. Form status mapping from submission items
        $formStatuses = [];
        $formDetails = [];
        $rejectionNotes = [];
        $editableForms = [];
        $isDraft = $submission->isDraft();

        // Draft uses strict sequential prefix unlocking; post-submit keeps forms open for viewing & revision navigation
        $unlockedForms = [];
        if ($isDraft) {
            foreach ($orderedHandlers as $code => $handler) {
                $stringCode = (string) $code;
                $unlockedForms[] = $stringCode;
                if (! ($formCompleteness[$stringCode] ?? false)) {
                    break;
                }
            }
        } else {
            $unlockedForms = $orderedHandlers->keys()->map(fn ($c) => (string) $c)->values()->all();
        }

        foreach ($submission->items as $item) {
            $code = strtolower((string) $item->form_code);
            $itemTier = $item->current_tier ?? ($isDraft ? PengajuanPenilaianRisiko::TIER_OPERATOR : ($submission->current_tier ?? PengajuanPenilaianRisiko::TIER_OPERATOR));
            $isEditableByOperator = $item->isEditableByOperator($submission->status);
            if ($isEditableByOperator) {
                $editableForms[] = $code;
            }

            $formStatuses[$code] = $item->status;
            $formDetails[$code] = [
                'form_code' => $code,
                'current_tier' => $itemTier,
                'is_editable_by_operator' => $isEditableByOperator,
                'status' => $item->status,
                'status_kepala_opd' => $item->status_kepala_opd,
                'catatan_kepala_opd' => $item->catatan_kepala_opd,
                'status_auditor' => $item->status_auditor,
                'catatan_auditor' => $item->catatan_auditor,
                'status_pengawas' => $item->status_pengawas,
                'catatan_pengawas' => $item->catatan_pengawas,
                'catatan_revisi' => $item->catatan_revisi,
                'reviewed_at' => $item->reviewed_at,
                'reviewed_by' => $item->reviewedBy,
            ];
            if ($itemTier === PengajuanPenilaianRisiko::TIER_OPERATOR && ! $isDraft) {
                $rejectionNotes[$code] = $item->catatan_kepala_opd ?: $item->catatan_revisi;
            } elseif ($item->status === PengajuanPenilaianRisikoItem::STATUS_REJECTED) {
                $rejectionNotes[$code] = $item->catatan_revisi;
            }
        }

        if ($isDraft) {
            $editableForms = $this->registry->getCodes();
        } else {
            $editableForms = array_values(array_unique($editableForms));
        }

        $revisionFormsCount = $isDraft ? 0 : count($editableForms);

        // 5. Permissions and state machine capabilities
        $currentTier = $submission->current_tier ?? PengajuanPenilaianRisiko::TIER_OPERATOR;
        $status = $submission->status;

        // Operator submission capability (initial draft OR at least 1 form returned for revision)
        $canSubmitToKepala = $hasAuditor && (
            ($isDraft && $allFormsComplete)
            || (! $isDraft && $revisionFormsCount > 0)
        );

        // Kepala OPD action capabilities
        $isKepalaOpdOfThisOpd = $currentUser && (
            $currentUser->isRegionalAdmin()
            || ($currentUser->isKepalaOpd() && $currentUser->can('review_risiko.review_kepala') && (string) $currentUser->opd_id === (string) $opdId)
        );

        $hasItemsAtKepala = $submission->items->contains(
            fn (PengajuanPenilaianRisikoItem $i) => $i->current_tier === PengajuanPenilaianRisiko::TIER_KEPALA_OPD
        );
        $hasAuditorRejectAtKepala = $submission->items->contains(
            fn (PengajuanPenilaianRisikoItem $i) => $i->current_tier === PengajuanPenilaianRisiko::TIER_KEPALA_OPD
                && $i->status_auditor === PengajuanPenilaianRisikoItem::STATUS_REJECTED
        );

        $canReviewKepala = $hasItemsAtKepala && ! $isDraft && ! $submission->isApproved()
            && ($currentUser ? $isKepalaOpdOfThisOpd : true);

        $canDelegateOperator = $hasAuditorRejectAtKepala
            && ($currentUser ? $isKepalaOpdOfThisOpd : true);

        // Auditor action capabilities
        $isAssignedAuditor = $currentUser && (
            $currentUser->isRegionalAdmin()
            || ($currentUser->isScopedAuditor() && $currentUser->can('review_risiko.approve') && ((string) $currentUser->id === (string) $submission->auditor_id || $currentUser->canReadOpdData($opdId)))
        );

        $hasItemsAtAuditor = $submission->items->contains(
            fn (PengajuanPenilaianRisikoItem $i) => $i->current_tier === PengajuanPenilaianRisiko::TIER_AUDITOR
        );
        $hasPengawasRejectAtAuditor = $submission->items->contains(
            fn (PengajuanPenilaianRisikoItem $i) => $i->current_tier === PengajuanPenilaianRisiko::TIER_AUDITOR
                && $i->status_pengawas === PengajuanPenilaianRisikoItem::STATUS_REJECTED
        );

        $canReviewAuditor = $hasItemsAtAuditor && ! $isDraft && ! $submission->isApproved()
            && ($currentUser ? $isAssignedAuditor : true);

        $canForwardRevisionAuditor = $hasPengawasRejectAtAuditor
            && ($currentUser ? $isAssignedAuditor : true);

        $canResubmitPengawas = $hasPengawasRejectAtAuditor
            && ($currentUser ? $isAssignedAuditor : true);

        // Pengawas action capabilities
        $isPengawas = $currentUser && (
            $currentUser->isRegionalAdmin()
            || ($currentUser->isScopedPengawas() && $currentUser->can('review_risiko.review_pengawas') && in_array((string) $opdId, $currentUser->pengawasAssignedOpdIds(), true))
        );

        $hasItemsAtPengawas = $submission->items->contains(
            fn (PengajuanPenilaianRisikoItem $i) => $i->current_tier === PengajuanPenilaianRisiko::TIER_PENGAWAS
        );

        $canReviewPengawas = $currentTier === PengajuanPenilaianRisiko::TIER_PENGAWAS
            && $hasItemsAtPengawas
            && ($currentUser ? $isPengawas : true);

        $isReadyToSubmit = $canSubmitToKepala;

        return [
            'submission' => $submission,
            'current_tier' => $currentTier,
            'has_auditor' => $hasAuditor,
            'assigned_auditor' => $assignment?->auditor,
            'kepala_opd' => $kepalaOpdUser,
            'is_2b_complete' => $formCompleteness['2b'] ?? false,
            'is_2c_complete' => $formCompleteness['2c'] ?? false,
            'is_3b_complete' => $formCompleteness['3b'] ?? false,
            'is_3c_complete' => $formCompleteness['3c'] ?? false,
            'is_rca_complete' => $formCompleteness['rca'] ?? false,
            'is_4_complete' => $formCompleteness['4'] ?? false,
            'is_5_complete' => $formCompleteness['5'] ?? false,
            'is_6_complete' => $formCompleteness['6'] ?? false,
            'is_7_complete' => $formCompleteness['7'] ?? false,
            'is_8_complete' => $formCompleteness['8'] ?? false,
            'is_fra_complete' => $formCompleteness['fra'] ?? false,
            'is_2b_approved' => ($formStatuses['2b'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_2c_approved' => ($formStatuses['2c'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_3b_approved' => ($formStatuses['3b'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_3c_approved' => ($formStatuses['3c'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_4_approved' => ($formStatuses['4'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_5_approved' => ($formStatuses['5'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_6_approved' => ($formStatuses['6'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_7_approved' => ($formStatuses['7'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_8_approved' => ($formStatuses['8'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_fra_approved' => ($formStatuses['fra'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_rca_approved' => ($formStatuses['rca'] ?? null) === PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'is_pengajuan_approved' => $submission->isApproved(),
            'can_access_post_approval_monitoring' => $submission->isApproved() && $periode?->status === 'aktif' && ! $isPeriodeExpired,
            'form_completeness' => $formCompleteness,
            'form_statuses' => $formStatuses,
            'form_details' => $formDetails,
            'unlocked_forms' => $unlockedForms,
            'first_incomplete_form' => $firstIncompleteForm,
            'editable_forms' => $editableForms,
            'revision_forms_count' => $revisionFormsCount,
            'rejection_notes' => $rejectionNotes,
            'all_forms_complete' => $allFormsComplete,
            'missing_forms' => $missingForms,
            'is_ready_to_submit' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $isReadyToSubmit,
            'is_locked' => $periode?->status !== 'aktif' || $submission->isLockedForOperator() || $isPeriodeExpired,
            'is_locked_for_operator' => $periode?->status !== 'aktif' || $submission->isLockedForOperator() || $isPeriodeExpired,
            'is_periode_kadaluarsa' => $isPeriodeExpired,
            'is_masa_toleransi' => $isPeriodeTolerance,
            'periode_fase' => $periodePhase,
            'periode_batas_efektif' => $periode?->getEffectiveEndDate()?->format('Y-m-d'),
            'periode_catatan_perpanjangan' => $periode?->catatan_perpanjangan,
            'can_submit_to_kepala' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $canSubmitToKepala,
            'can_review_kepala' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $canReviewKepala,
            'can_delegate_operator' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $canDelegateOperator,
            'can_review_auditor' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $canReviewAuditor,
            'can_forward_revision_auditor' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $canForwardRevisionAuditor,
            'can_resubmit_pengawas' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $canResubmitPengawas,
            'can_review_pengawas' => $periode?->status === 'aktif' && ! $isPeriodeExpired && $canReviewPengawas,
            'status' => $submission->status,
        ];
    }

    /**
     * Check if a given OPD can edit their forms in the specified period.
     * Supports selective per-form editing when individual items are returned for revision,
     * and enforces strict sequential form prerequisites during draft mode.
     * Throws 403 / ValidationException (422) if not allowed.
     */
    public function assertOpdCanEdit(
        string $opdId,
        ?string $periodeId = null,
        ?User $user = null,
        ?string $formCode = null,
        bool $enforcePrerequisites = true
    ): void {
        // 0. Tenant isolation: OPD user can never edit another OPD's data
        if ($user && $user->isRestrictedToOpd()) {
            if (! $user->opd_id || (string) $user->opd_id !== (string) $opdId) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengelola data risiko perangkat daerah lain.');
            }
        }

        // 1. Check if OPD has an active, credentialed assigned auditor (Strict: No role can bypass if OPD has no active auditor)
        $hasAuditor = AuditorOpdAssignment::forYear()->where('opd_id', $opdId)
            ->where('is_active', true)
            ->whereHas('auditor', function ($q) {
                $q->whereNotNull('password')
                    ->where(function ($statusQ) {
                        $statusQ->whereNull('status')->orWhere('status', 'active');
                    });
            })
            ->exists();

        if (! $hasAuditor) {
            abort(403, 'Perangkat Daerah (OPD) belum memiliki Auditor Pengawas yang ditugaskan oleh Inspektorat. Pengisian atau pengubahan lembar kerja belum dapat dilakukan.');
        }

        $resolvedPeriodeId = $this->queryService->resolvePeriodeId($periodeId);

        if ($active = request()->attributes->get('write_periode_id')) {
            PeriodeWriteGuard::assertSame($active, $resolvedPeriodeId);
        }

        // 2. Check submission & per-form lock
        $submission = PengajuanPenilaianRisiko::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $resolvedPeriodeId)
            ->first();

        if ($submission && ! $submission->isDraft()) {
            if ($submission->isApproved()) {
                abort(403, 'Lembar kerja risiko telah disahkan final dan tidak dapat diubah lagi.');
            }

            if ($formCode) {
                $cleanCode = strtolower($formCode);
                $item = $submission->items()->where('form_code', $cleanCode)->first();
                if (! $item || ! $item->isEditableByOperator($submission->status)) {
                    $upperCode = strtoupper($formCode);
                    abort(403, "Lembar kerja Form {$upperCode} sedang dalam proses pemeriksaan atau telah disetujui dan tidak dapat diubah.");
                }
            } elseif ($submission->isLockedForOperator()) {
                abort(403, 'Lembar kerja risiko sedang dalam proses pemeriksaan berjenjang atau telah disetujui (read-only).');
            }

            return;
        }

        // 3. Enforce strict sequential prerequisite completion in draft mode
        if ($enforcePrerequisites && $formCode) {
            $this->assertPrerequisiteFormsComplete($opdId, $resolvedPeriodeId, $formCode);
        }
    }

    /**
     * Post-approval monitoring (Form 9 & Form 10) is editable ONLY after Pengawas final approval
     * and while the evaluation period is still active and not expired.
     */
    public function assertPostApprovalMonitoringEditable(
        string $opdId,
        ?string $periodeId = null,
        ?User $user = null
    ): void {
        if ($user && $user->isRestrictedToOpd()) {
            if (! $user->opd_id || (string) $user->opd_id !== (string) $opdId) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengelola data pemantauan perangkat daerah lain.');
            }
        }

        $resolvedPeriodeId = $this->queryService->resolvePeriodeId($periodeId);
        $periode = PeriodePenilaian::find($resolvedPeriodeId);
        if (! $periode || $periode->status !== 'aktif') {
            throw ValidationException::withMessages([
                'periode' => ['Periode penilaian tidak aktif.'],
            ]);
        }

        if ($periode->isExpired()) {
            abort(423, 'Periode penilaian telah berakhir dan memasuki masa kadaluarsa. Data pemantauan terkunci (read-only).');
        }

        $submission = PengajuanPenilaianRisiko::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $resolvedPeriodeId)
            ->first();

        if (! $submission || ! $submission->isApproved()) {
            abort(403, 'Menu Pemantauan & Pengendalian baru dapat diisi setelah Pengajuan Pengelolaan Risiko OPD disahkan Final (Approved) oleh Pengawas.');
        }
    }

    /**
     * Ensure every preceding form in the 14-step workflow is complete before editing the target form.
     *
     * @throws ValidationException
     */
    public function assertPrerequisiteFormsComplete(string $opdId, string $periodeId, string $formCode): void
    {
        $cleanCode = strtolower(trim($formCode));
        if (! $this->registry->has($cleanCode)) {
            return;
        }

        $targetHandler = $this->registry->get($cleanCode);
        $targetOrder = $targetHandler->getOrder();

        foreach ($this->registry->all() as $handler) {
            if ($handler->getOrder() >= $targetOrder) {
                break;
            }

            if (! $handler->isComplete($opdId, $periodeId)) {
                throw ValidationException::withMessages([
                    'prerequisite' => [
                        "Lengkapi {$handler->getName()} terlebih dahulu sebelum mengisi {$targetHandler->getName()}.",
                    ],
                ]);
            }
        }
    }
}
