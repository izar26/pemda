<?php

declare(strict_types=1);

namespace App\Services\Risiko\Pengajuan\Stages;

use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Risiko\Pengajuan\PengajuanQueryService;
use App\Services\Risiko\Pengajuan\PengajuanReadinessService;
use App\Services\Risiko\Pengajuan\Support\SubmissionStageTransition;
use App\Services\Risiko\Registry\RiskFormRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OperatorSubmissionStage
{
    public function __construct(
        protected PengajuanQueryService $queryService,
        protected PengajuanReadinessService $readinessService,
        protected AuditLogService $auditLogService,
        protected RiskFormRegistry $registry,
        protected SubmissionStageTransition $transition,
    ) {}

    public function submitToKepalaOpd(
        string $opdId,
        ?string $periodeId,
        User $user,
        ?string $catatan = null,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        $resolvedPeriodeId = $this->queryService->resolvePeriodeId($periodeId);
        $readiness = $this->readinessService->checkReadiness($opdId, $resolvedPeriodeId, $user);

        if (! $readiness['has_auditor']) {
            throw ValidationException::withMessages([
                'auditor' => ['OPD Anda belum memiliki Auditor Pengawas yang ditugaskan oleh Inspektorat. Pengajuan tidak dapat dilakukan.'],
            ]);
        }

        /** @var PengajuanPenilaianRisiko $submission */
        $submission = $this->queryService->getOrCreateSubmission($opdId, $resolvedPeriodeId);
        $cleanFormCode = $formCode ? strtolower(trim($formCode)) : null;

        if ($submission->isDraft()) {
            return $this->submitInitialDraft($submission, $readiness, $user, $catatan);
        }

        if ($submission->isLockedForOperator()) {
            throw ValidationException::withMessages([
                'status' => ['Lembar kerja risiko Anda sedang dalam proses verifikasi berjenjang atau telah disetujui (read-only).'],
            ]);
        }

        return $this->resubmitOperatorRevisions($submission, $readiness, $user, $catatan, $cleanFormCode, $opdId, $resolvedPeriodeId);
    }

    /**
     * @param  array<string, mixed>  $readiness
     */
    protected function submitInitialDraft(
        PengajuanPenilaianRisiko $submission,
        array $readiness,
        User $user,
        ?string $catatan,
    ): PengajuanPenilaianRisiko {
        if (! $readiness['all_forms_complete']) {
            $missingNames = array_column($readiness['missing_forms'], 'name');
            throw ValidationException::withMessages([
                'forms' => ['Seluruh lembar kerja ('.implode(', ', $missingNames).') wajib dilengkapi terlebih dahulu sebelum diajukan.'],
            ]);
        }

        return DB::transaction(function () use ($submission, $readiness, $user, $catatan) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission || ! $lockedSubmission->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => ['Lembar kerja risiko Anda sedang dalam proses verifikasi berjenjang atau telah disetujui (read-only).'],
                ]);
            }

            $lockedSubmission->update([
                'auditor_id' => $readiness['assigned_auditor']?->id ?? $lockedSubmission->auditor_id,
                'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_KEPALA,
                'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                'submitted_at' => now(),
                'submitted_by' => $user->id,
            ]);

            foreach ($this->registry->getCodes() as $code) {
                $item = PengajuanPenilaianRisikoItem::firstOrCreate(
                    ['pengajuan_id' => $lockedSubmission->id, 'form_code' => $code],
                    [
                        'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                        'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                        'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    ]
                );

                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                ]);
            }

            $this->transition->recordHistory(
                $lockedSubmission->id,
                'submitted_to_kepala_opd',
                $catatan ?: 'Lembar kerja risiko lengkap diajukan oleh Operator OPD kepada Kepala OPD.',
                (string) $user->id
            );

            $this->auditLogService->log(
                action: 'SUBMIT_TO_KEPALA_OPD',
                module: 'Pengelolaan Risiko',
                description: "Operator {$user->name} mengajukan lembar kerja risiko OPD {$lockedSubmission->opd?->nama} ke Kepala OPD",
                user: $user,
                context: [
                    'pengajuan_id' => $lockedSubmission->id,
                    'opd_id' => $lockedSubmission->opd_id,
                    'periode_penilaian_id' => $lockedSubmission->periode_penilaian_id,
                    'catatan' => $catatan,
                ],
                auditableType: PengajuanPenilaianRisiko::class,
                auditableId: $lockedSubmission->id,
            );

            return $this->transition->freshSubmission($lockedSubmission);
        });
    }

    /**
     * @param  array<string, mixed>  $readiness
     */
    protected function resubmitOperatorRevisions(
        PengajuanPenilaianRisiko $submission,
        array $readiness,
        User $user,
        ?string $catatan,
        ?string $cleanFormCode,
        string $opdId,
        string $resolvedPeriodeId,
    ): PengajuanPenilaianRisiko {
        return DB::transaction(function () use ($submission, $readiness, $user, $catatan, $cleanFormCode, $opdId, $resolvedPeriodeId) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak ditemukan.']]);
            }

            $operatorItemsQuery = $lockedSubmission->items()
                ->where('current_tier', PengajuanPenilaianRisiko::TIER_OPERATOR);

            if ($cleanFormCode) {
                $item = (clone $operatorItemsQuery)->where('form_code', $cleanFormCode)->first();
                if (! $item) {
                    throw ValidationException::withMessages([
                        'form_code' => ["Form {$cleanFormCode} tidak sedang dalam status revisi Operator."],
                    ]);
                }

                $handler = $this->registry->get($cleanFormCode);
                if (! $handler->isComplete($opdId, $resolvedPeriodeId) && $handler->isRequired($lockedSubmission)) {
                    throw ValidationException::withMessages([
                        'forms' => ["{$handler->getName()} belum lengkap: {$handler->getIncompleteMessage()}"],
                    ]);
                }

                $itemsToResubmit = collect([$item]);
            } else {
                $itemsToResubmit = $operatorItemsQuery->get();
                if ($itemsToResubmit->isEmpty()) {
                    throw ValidationException::withMessages([
                        'status' => ['Tidak ada formulir yang sedang dalam tahap perbaikan Operator.'],
                    ]);
                }

                if (! $readiness['all_forms_complete']) {
                    $missingNames = array_column($readiness['missing_forms'], 'name');
                    throw ValidationException::withMessages([
                        'forms' => ['Seluruh lembar kerja ('.implode(', ', $missingNames).') wajib dilengkapi terlebih dahulu sebelum diajukan ulang.'],
                    ]);
                }
            }

            foreach ($itemsToResubmit as $item) {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                    'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                ]);

                $upperCode = strtoupper((string) $item->form_code);
                $this->transition->recordHistory(
                    $lockedSubmission->id,
                    'operator_resubmitted_item',
                    $catatan ?: "Operator OPD mengajukan ulang perbaikan Form {$upperCode} kepada Kepala OPD.",
                    (string) $user->id,
                    (string) $item->form_code
                );
            }

            $remainingAtOperator = $lockedSubmission->items()
                ->where('current_tier', PengajuanPenilaianRisiko::TIER_OPERATOR)
                ->exists();

            if (! $remainingAtOperator && in_array($lockedSubmission->status, [
                PengajuanPenilaianRisiko::STATUS_REVISION_BY_KEPALA,
                PengajuanPenilaianRisiko::STATUS_REVISION_TO_OPERATOR,
            ], true)) {
                $lockedSubmission->update([
                    'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_KEPALA,
                    'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                ]);
            }

            $this->auditLogService->log(
                action: 'OPERATOR_RESUBMIT_REVISION',
                module: 'Pengelolaan Risiko',
                description: "Operator {$user->name} mengajukan ulang perbaikan (".$itemsToResubmit->pluck('form_code')->implode(', ').") OPD {$lockedSubmission->opd?->nama} ke Kepala OPD",
                user: $user,
                context: [
                    'pengajuan_id' => $lockedSubmission->id,
                    'form_codes' => $itemsToResubmit->pluck('form_code')->all(),
                    'catatan' => $catatan,
                ],
                auditableType: PengajuanPenilaianRisiko::class,
                auditableId: $lockedSubmission->id,
            );

            return $this->transition->freshSubmission($lockedSubmission);
        });
    }
}
