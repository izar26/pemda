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

class PengawasReviewStage
{
    public function __construct(
        protected SubmissionAuthorizationGuard $authGuard,
        protected SubmissionStageTransition $transition,
        protected AuditLogService $auditLogService,
    ) {}

    public function reviewByPengawas(
        string $submissionId,
        string $formCode,
        string $status,
        ?string $catatanRevisi,
        User $pengawasUser,
    ): PengajuanPenilaianRisikoItem {
        $cleanFormCode = $this->transition->validateRegistryFormCode($formCode);
        $this->transition->assertReviewStatusAndNote(
            $status,
            $catatanRevisi,
            'Status pengesahan harus berupa disetujui (approved) atau ditolak (rejected).',
            'catatan_revisi',
            'Catatan revisi pengawas wajib diisi minimal 5 karakter jika formulir ditolak.'
        );

        $submission = PengajuanPenilaianRisiko::with('items')->findOrFail($submissionId);
        $this->authGuard->assertPengawasAuthorized($pengawasUser, $submission);

        if ($submission->current_tier !== PengajuanPenilaianRisiko::TIER_PENGAWAS) {
            throw ValidationException::withMessages([
                'submission' => ['Pengajuan saat ini tidak berada pada tahap pengesahan Pengawas/Inspektorat.'],
            ]);
        }

        return DB::transaction(function () use ($submission, $cleanFormCode, $status, $catatanRevisi, $pengawasUser) {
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

            if ($item->current_tier !== PengajuanPenilaianRisiko::TIER_PENGAWAS) {
                throw ValidationException::withMessages([
                    'form_code' => ['Formulir ini tidak sedang berada pada tahap pengesahan Pengawas.'],
                ]);
            }

            $upperCode = strtoupper($cleanFormCode);

            if ($status === PengajuanPenilaianRisikoItem::STATUS_REJECTED) {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
                    'status_pengawas' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_pengawas' => $catatanRevisi,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_revisi' => $catatanRevisi,
                    'reviewed_at' => now(),
                    'reviewed_by' => $pengawasUser->id,
                ]);
            } else {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_PENGAWAS,
                    'status_pengawas' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                    'catatan_pengawas' => null,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                    'reviewed_at' => now(),
                    'reviewed_by' => $pengawasUser->id,
                ]);
            }

            if ($lockedSubmission->status === PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS) {
                $lockedSubmission->update([
                    'status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS,
                ]);
            }

            $isApproved = $status === PengajuanPenilaianRisikoItem::STATUS_APPROVED;
            $this->transition->recordHistory(
                $lockedSubmission->id,
                $isApproved ? 'pengawas_approved_item' : 'pengawas_rejected_item',
                $isApproved
                    ? "Form {$upperCode} disetujui oleh Pengawas Inspektorat."
                    : "Form {$upperCode} ditolak oleh Pengawas Inspektorat: {$catatanRevisi}",
                (string) $pengawasUser->id,
                $cleanFormCode
            );

            $this->auditLogService->log(
                action: $isApproved ? 'PENGAWAS_APPROVE_ITEM' : 'PENGAWAS_REJECT_ITEM',
                module: 'Pengawasan Risiko',
                description: "Pengawas {$pengawasUser->name} ".($isApproved ? 'menyetujui' : 'menolak')." Form {$upperCode} OPD {$lockedSubmission->opd?->nama}",
                user: $pengawasUser,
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

    public function finalizeByPengawas(
        string $submissionId,
        ?string $catatan,
        User $pengawasUser,
    ): PengajuanPenilaianRisiko {
        $submission = PengajuanPenilaianRisiko::with('items')->findOrFail($submissionId);
        $this->authGuard->assertPengawasAuthorized($pengawasUser, $submission);

        if ($submission->current_tier !== PengajuanPenilaianRisiko::TIER_PENGAWAS) {
            throw ValidationException::withMessages([
                'status' => ['Pengajuan tidak berada pada tahap pengesahan Pengawas.'],
            ]);
        }

        return DB::transaction(function () use ($submission, $catatan, $pengawasUser) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission || $lockedSubmission->current_tier !== PengajuanPenilaianRisiko::TIER_PENGAWAS) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak berada pada tahap pengesahan Pengawas.']]);
            }

            $allItems = $this->transition->assertRequiredFormsReady(
                $lockedSubmission,
                PengajuanPenilaianRisiko::TIER_PENGAWAS,
                'status_pengawas',
                'Seluruh formulir wajib disetujui Pengawas (100% hijau dan tidak ada yang sedang direvisi) sebelum disahkan final.'
            );

            $lockedSubmission->update([
                'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
                'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
                'pengawas_id' => $pengawasUser->id,
                'pengawas_approved_at' => now(),
                'approved_by' => $pengawasUser->id,
                'approved_at' => now(),
            ]);

            foreach ($allItems as $item) {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                ]);
            }

            $this->transition->recordHistory(
                $lockedSubmission->id,
                'all_approved',
                $catatan ?: 'Seluruh formulir pengelolaan risiko telah disahkan final oleh Pengawas (Inspektorat).',
                (string) $pengawasUser->id
            );

            $this->auditLogService->log(
                action: 'PENGAWAS_FINAL_APPROVED',
                module: 'Pengawasan Risiko',
                description: "Pengawas {$pengawasUser->name} mengesahkan secara final dokumen pengelolaan risiko OPD {$lockedSubmission->opd?->nama}",
                user: $pengawasUser,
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
}
