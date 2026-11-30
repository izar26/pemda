<?php

declare(strict_types=1);

namespace App\Services\Risiko\Pengajuan\Stages;

use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Risiko\Pengajuan\Support\SubmissionAuthorizationGuard;
use App\Services\Risiko\Pengajuan\Support\SubmissionStageTransition;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuditorReviewStage
{
    public function __construct(
        protected SubmissionAuthorizationGuard $authGuard,
        protected SubmissionStageTransition $transition,
        protected AuditLogService $auditLogService,
    ) {}

    public function reviewByAuditor(
        string $submissionId,
        string $formCode,
        string $status,
        ?string $catatanRevisi,
        User $auditorUser,
    ): PengajuanPenilaianRisikoItem {
        $cleanFormCode = $this->transition->validateRegistryFormCode($formCode);
        $this->transition->assertReviewStatusAndNote(
            $status,
            $catatanRevisi,
            'Status review harus berupa disetujui (approved) atau ditolak (rejected).',
            'catatan_revisi',
            'Catatan revisi wajib diisi minimal 5 karakter jika formulir ditolak.'
        );

        $submission = PengajuanPenilaianRisiko::with('items')->findOrFail($submissionId);
        $this->authGuard->assertAuditorAuthorized($auditorUser, $submission);

        if ($submission->isDraft() || $submission->current_tier === PengajuanPenilaianRisiko::TIER_OPERATOR || $submission->current_tier === PengajuanPenilaianRisiko::TIER_KEPALA_OPD) {
            throw ValidationException::withMessages([
                'submission' => ['Lembar kerja risiko belum diajukan oleh Kepala OPD kepada Evaluator.'],
            ]);
        }

        return DB::transaction(function () use ($submission, $cleanFormCode, $status, $catatanRevisi, $auditorUser) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission) {
                throw ValidationException::withMessages(['submission' => ['Pengajuan tidak ditemukan.']]);
            }

            $item = $lockedSubmission->items()->where('form_code', $cleanFormCode)->first();
            if (! $item) {
                throw ValidationException::withMessages([
                    'form_code' => ['Formulir tidak tersedia untuk pengajuan ini.'],
                ]);
            }

            if ($item->current_tier !== PengajuanPenilaianRisiko::TIER_AUDITOR) {
                throw ValidationException::withMessages([
                    'form_code' => ['Formulir ini tidak sedang berada pada tahap pemeriksaan Evaluator.'],
                ]);
            }

            $upperCode = strtoupper($cleanFormCode);

            if ($status === PengajuanPenilaianRisikoItem::STATUS_REJECTED) {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                    'status_auditor' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_auditor' => $catatanRevisi,
                    'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_revisi' => $catatanRevisi,
                    'reviewed_at' => now(),
                    'reviewed_by' => $auditorUser->id,
                ]);
            } else {
                $parentAtPengawas = $lockedSubmission->current_tier === PengajuanPenilaianRisiko::TIER_PENGAWAS;
                if ($parentAtPengawas) {
                    $item->update([
                        'current_tier' => PengajuanPenilaianRisiko::TIER_PENGAWAS,
                        'status_auditor' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                        'catatan_auditor' => null,
                        'status_pengawas' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                        'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                        'reviewed_at' => now(),
                        'reviewed_by' => $auditorUser->id,
                    ]);
                } else {
                    $item->update([
                        'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
                        'status_auditor' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                        'catatan_auditor' => null,
                        'status' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                        'reviewed_at' => now(),
                        'reviewed_by' => $auditorUser->id,
                    ]);
                }
            }

            if ($lockedSubmission->current_tier === PengajuanPenilaianRisiko::TIER_AUDITOR
                && in_array($lockedSubmission->status, [
                    PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
                    PengajuanPenilaianRisiko::STATUS_SUBMITTED,
                ], true)) {
                $lockedSubmission->update([
                    'status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
                ]);
            }

            $isApproved = $status === PengajuanPenilaianRisikoItem::STATUS_APPROVED;
            $this->transition->recordHistory(
                $lockedSubmission->id,
                $isApproved ? 'auditor_approved_item' : 'auditor_rejected_item',
                $isApproved
                    ? "Form {$upperCode} disetujui oleh Evaluator."
                    : "Form {$upperCode} ditolak oleh Evaluator: {$catatanRevisi}",
                (string) $auditorUser->id,
                $cleanFormCode
            );

            $this->auditLogService->log(
                action: $isApproved ? 'AUDITOR_APPROVE_ITEM' : 'AUDITOR_REJECT_ITEM',
                module: 'Pengawasan Risiko',
                description: "Evaluator {$auditorUser->name} ".($isApproved ? 'menyetujui' : 'menolak')." Form {$upperCode} OPD {$lockedSubmission->opd?->nama}",
                user: $auditorUser,
                context: [
                    'pengajuan_id' => $lockedSubmission->id,
                    'form_code' => $cleanFormCode,
                    'status' => $status,
                    'catatan' => $catatanRevisi,
                ],
                auditableType: PengajuanPenilaianRisikoItem::class,
                auditableId: $item->id,
            );

            return $item->fresh(['reviewedBy:id,name']);
        });
    }

    public function forwardToPengawas(
        string $submissionId,
        ?string $catatan,
        User $auditorUser,
    ): PengajuanPenilaianRisiko {
        $submission = PengajuanPenilaianRisiko::with('items')->findOrFail($submissionId);
        $this->authGuard->assertAuditorAuthorized($auditorUser, $submission);

        if ($submission->current_tier !== PengajuanPenilaianRisiko::TIER_AUDITOR) {
            throw ValidationException::withMessages([
                'status' => ['Pengajuan tidak berada pada tahap pemeriksaan Evaluator.'],
            ]);
        }

        return DB::transaction(function () use ($submission, $catatan, $auditorUser) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission || $lockedSubmission->current_tier !== PengajuanPenilaianRisiko::TIER_AUDITOR) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak berada pada tahap pemeriksaan Evaluator.']]);
            }

            $allItems = $this->transition->assertRequiredFormsReady(
                $lockedSubmission,
                PengajuanPenilaianRisiko::TIER_AUDITOR,
                'status_auditor',
                'Seluruh formulir wajib disetujui Evaluator (100% hijau dan tidak ada yang sedang direvisi) sebelum dapat dikirim ke Pengawas.'
            );

            $lockedSubmission->update([
                'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
                'current_tier' => PengajuanPenilaianRisiko::TIER_PENGAWAS,
                'auditor_reviewed_at' => now(),
            ]);

            foreach ($allItems as $item) {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_PENGAWAS,
                    'status_pengawas' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                ]);
            }

            $this->transition->recordHistory(
                $lockedSubmission->id,
                'forwarded_to_pengawas',
                $catatan ?: 'Seluruh formulir disetujui Evaluator dan resmi dikirim kepada Pengawas APIP untuk pengesahan final.',
                (string) $auditorUser->id
            );

            $this->auditLogService->log(
                action: 'AUDITOR_FORWARDED_TO_PENGAWAS',
                module: 'Pengawasan Risiko',
                description: "Evaluator {$auditorUser->name} mengirim berkas OPD {$lockedSubmission->opd?->nama} ke Pengawas Inspektorat",
                user: $auditorUser,
                context: [
                    'pengajuan_id' => $lockedSubmission->id,
                    'catatan' => $catatan,
                ],
                auditableType: PengajuanPenilaianRisiko::class,
                auditableId: $lockedSubmission->id,
            );

            return $this->transition->freshSubmission($lockedSubmission);
        });
    }

    public function forwardRevisionFromAuditor(
        string $submissionId,
        ?string $catatan,
        User $auditorUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        $submission = PengajuanPenilaianRisiko::findOrFail($submissionId);
        $this->authGuard->assertAuditorAuthorized($auditorUser, $submission);

        $cleanFormCode = $formCode ? strtolower(trim($formCode)) : null;

        return DB::transaction(function () use ($submission, $catatan, $auditorUser, $cleanFormCode) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak ditemukan.']]);
            }

            $query = $lockedSubmission->items()
                ->where('current_tier', PengajuanPenilaianRisiko::TIER_AUDITOR)
                ->where('status_pengawas', PengajuanPenilaianRisikoItem::STATUS_REJECTED);

            if ($cleanFormCode) {
                $item = (clone $query)->where('form_code', $cleanFormCode)->first();
                if (! $item) {
                    throw ValidationException::withMessages([
                        'form_code' => ['Formulir tidak berada pada status revisi Pengawas di Evaluator.'],
                    ]);
                }
                $itemsToForward = collect([$item]);
            } else {
                $itemsToForward = $query->get();
                if ($itemsToForward->isEmpty()) {
                    throw ValidationException::withMessages([
                        'status' => ['Tidak ada formulir revisi dari Pengawas untuk diteruskan ke Kepala OPD.'],
                    ]);
                }
            }

            foreach ($itemsToForward as $item) {
                $effectiveNote = trim((string) $catatan) !== ''
                    ? trim((string) $catatan)
                    : trim((string) ($item->catatan_pengawas ?: $item->catatan_revisi));

                if (strlen($effectiveNote) < 5) {
                    throw ValidationException::withMessages([
                        'catatan' => ['Catatan revisi wajib diisi minimal 5 karakter saat meneruskan ke Kepala OPD.'],
                    ]);
                }

                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                    'status_auditor' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_auditor' => $effectiveNote,
                    'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_revisi' => $effectiveNote,
                    'reviewed_at' => now(),
                    'reviewed_by' => $auditorUser->id,
                ]);

                $upperCode = strtoupper((string) $item->form_code);
                $this->transition->recordHistory(
                    $lockedSubmission->id,
                    'auditor_forwarded_revision',
                    "Evaluator meneruskan revisi Form {$upperCode} kepada Kepala OPD: {$effectiveNote}",
                    (string) $auditorUser->id,
                    (string) $item->form_code
                );
            }

            $this->auditLogService->log(
                action: 'AUDITOR_FORWARD_REVISION_TO_KEPALA',
                module: 'Pengawasan Risiko',
                description: "Evaluator {$auditorUser->name} meneruskan catatan penolakan pengawas (".$itemsToForward->pluck('form_code')->implode(', ').") OPD {$lockedSubmission->opd?->nama} kepada Kepala OPD",
                user: $auditorUser,
                context: [
                    'pengajuan_id' => $lockedSubmission->id,
                    'form_codes' => $itemsToForward->pluck('form_code')->all(),
                    'catatan' => $catatan,
                ],
                auditableType: PengajuanPenilaianRisiko::class,
                auditableId: $lockedSubmission->id,
            );

            return $this->transition->freshSubmission($lockedSubmission);
        });
    }

    public function resubmitToPengawas(
        string $submissionId,
        ?string $catatan,
        User $auditorUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        $submission = PengajuanPenilaianRisiko::findOrFail($submissionId);
        $this->authGuard->assertAuditorAuthorized($auditorUser, $submission);

        $cleanFormCode = $formCode ? strtolower(trim($formCode)) : null;

        return DB::transaction(function () use ($submission, $catatan, $auditorUser, $cleanFormCode) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak ditemukan.']]);
            }

            $query = $lockedSubmission->items()
                ->where('current_tier', PengajuanPenilaianRisiko::TIER_AUDITOR)
                ->where('status_pengawas', PengajuanPenilaianRisikoItem::STATUS_REJECTED);

            if ($cleanFormCode) {
                $item = (clone $query)->where('form_code', $cleanFormCode)->first();
                if (! $item) {
                    throw ValidationException::withMessages([
                        'form_code' => ['Formulir tidak berada pada status revisi Pengawas di Evaluator.'],
                    ]);
                }
                $itemsToResubmit = collect([$item]);
            } else {
                $itemsToResubmit = $query->get();
                if ($itemsToResubmit->isEmpty()) {
                    throw ValidationException::withMessages([
                        'status' => ['Tidak ada formulir revisi dari Pengawas untuk diajukan klarifikasi ulang.'],
                    ]);
                }
            }

            foreach ($itemsToResubmit as $item) {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_PENGAWAS,
                    'status_pengawas' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'status_auditor' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'reviewed_at' => now(),
                    'reviewed_by' => $auditorUser->id,
                ]);

                $upperCode = strtoupper((string) $item->form_code);
                $this->transition->recordHistory(
                    $lockedSubmission->id,
                    'auditor_resubmitted_to_pengawas',
                    $catatan ?: "Evaluator mengajukan klarifikasi ulang Form {$upperCode} kepada Pengawas APIP.",
                    (string) $auditorUser->id,
                    (string) $item->form_code
                );
            }

            $this->auditLogService->log(
                action: 'AUDITOR_RESUBMIT_TO_PENGAWAS',
                module: 'Pengawasan Risiko',
                description: "Evaluator {$auditorUser->name} mengirim ulang klarifikasi (".$itemsToResubmit->pluck('form_code')->implode(', ').") OPD {$lockedSubmission->opd?->nama} ke Pengawas Inspektorat",
                user: $auditorUser,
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
