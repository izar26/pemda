<?php

declare(strict_types=1);

namespace App\Services\Risiko\Pengajuan\Stages;

use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Risiko\KepalaOpdResolver;
use App\Services\Risiko\Pengajuan\Support\SubmissionAuthorizationGuard;
use App\Services\Risiko\Pengajuan\Support\SubmissionStageTransition;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KepalaOpdReviewStage
{
    public function __construct(
        protected SubmissionAuthorizationGuard $authGuard,
        protected SubmissionStageTransition $transition,
        protected AuditLogService $auditLogService,
    ) {}

    public function reviewByKepalaOpd(
        string $submissionId,
        string $status,
        ?string $catatan,
        User $kepalaOpdUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        $this->transition->assertReviewStatusAndNote(
            $status,
            $catatan,
            'Status persetujuan harus disetujui (approved) atau ditolak (rejected).',
            'catatan',
            'Catatan revisi wajib diisi minimal 5 karakter apabila formulir ditolak.'
        );

        $cleanFormCode = $formCode ? strtolower(trim($formCode)) : null;
        if (! $cleanFormCode) {
            throw ValidationException::withMessages([
                'form_code' => ['Kode formulir wajib disertakan untuk persetujuan atau penolakan per-form.'],
            ]);
        }

        $submission = PengajuanPenilaianRisiko::with('items')->findOrFail($submissionId);
        $this->authGuard->assertKepalaOpdAuthorized(
            $kepalaOpdUser,
            $submission,
            'Hanya Kepala OPD bersangkutan atau Administrator yang berhak melakukan persetujuan tingkat internal OPD.'
        );

        if ($submission->isDraft() || $submission->isApproved()) {
            throw ValidationException::withMessages([
                'status' => ['Pengajuan saat ini tidak berada dalam tahap peninjauan Kepala OPD.'],
            ]);
        }

        return DB::transaction(function () use ($submission, $status, $catatan, $kepalaOpdUser, $cleanFormCode) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak ditemukan.']]);
            }

            $item = $lockedSubmission->items()->where('form_code', $cleanFormCode)->first();
            if (! $item) {
                throw ValidationException::withMessages([
                    'form_code' => ['Formulir tidak tersedia dalam pengajuan ini.'],
                ]);
            }

            if ($item->current_tier !== PengajuanPenilaianRisiko::TIER_KEPALA_OPD) {
                throw ValidationException::withMessages([
                    'form_code' => ['Formulir ini tidak sedang berada pada tahap peninjauan Kepala OPD.'],
                ]);
            }

            $upperCode = strtoupper($cleanFormCode);

            if ($status === 'rejected') {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
                    'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_kepala_opd' => $catatan,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_revisi' => $catatan,
                    'reviewed_at' => now(),
                    'reviewed_by' => $kepalaOpdUser->id,
                ]);

                $this->transition->recordHistory(
                    $lockedSubmission->id,
                    'rejected_by_kepala_opd',
                    "Kepala OPD meminta revisi Form {$upperCode}: {$catatan}",
                    (string) $kepalaOpdUser->id,
                    $cleanFormCode
                );

                $this->auditLogService->log(
                    action: 'KEPALA_OPD_REJECTED_ITEM',
                    module: 'Pengelolaan Risiko',
                    description: "Kepala OPD {$kepalaOpdUser->name} meminta revisi Form {$upperCode} OPD {$lockedSubmission->opd?->nama}: {$catatan}",
                    user: $kepalaOpdUser,
                    context: [
                        'pengajuan_id' => $lockedSubmission->id,
                        'opd_id' => $lockedSubmission->opd_id,
                        'form_code' => $cleanFormCode,
                        'catatan' => $catatan,
                    ],
                    auditableType: PengajuanPenilaianRisikoItem::class,
                    auditableId: $item->id,
                );
            } else {
                $parentBeyondKepala = in_array($lockedSubmission->current_tier, [
                    PengajuanPenilaianRisiko::TIER_AUDITOR,
                    PengajuanPenilaianRisiko::TIER_PENGAWAS,
                ], true);

                if ($parentBeyondKepala) {
                    $item->update([
                        'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
                        'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                        'catatan_kepala_opd' => null,
                        'status_auditor' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                        'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                        'reviewed_at' => now(),
                        'reviewed_by' => $kepalaOpdUser->id,
                    ]);
                } else {
                    $item->update([
                        'current_tier' => PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                        'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                        'catatan_kepala_opd' => null,
                        'status' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
                        'reviewed_at' => now(),
                        'reviewed_by' => $kepalaOpdUser->id,
                    ]);
                }

                $this->transition->recordHistory(
                    $lockedSubmission->id,
                    'kepala_opd_approved_item',
                    $catatan ?: ($parentBeyondKepala
                        ? "Kepala OPD menyetujui ulang perbaikan Form {$upperCode} dan mengembalikannya ke Evaluator."
                        : "Kepala OPD menyetujui Form {$upperCode}."),
                    (string) $kepalaOpdUser->id,
                    $cleanFormCode
                );

                $this->auditLogService->log(
                    action: 'KEPALA_OPD_APPROVED_ITEM',
                    module: 'Pengelolaan Risiko',
                    description: "Kepala OPD {$kepalaOpdUser->name} menyetujui Form {$upperCode} OPD {$lockedSubmission->opd?->nama}",
                    user: $kepalaOpdUser,
                    context: [
                        'pengajuan_id' => $lockedSubmission->id,
                        'opd_id' => $lockedSubmission->opd_id,
                        'form_code' => $cleanFormCode,
                        'catatan' => $catatan,
                    ],
                    auditableType: PengajuanPenilaianRisikoItem::class,
                    auditableId: $item->id,
                );
            }

            return $this->transition->freshSubmission($lockedSubmission);
        });
    }

    /**
     * @param  array<string, mixed>  $signatureData
     */
    public function forwardToAuditor(
        string $submissionId,
        ?string $catatan,
        User $kepalaOpdUser,
        array $signatureData = [],
    ): PengajuanPenilaianRisiko {
        $submission = PengajuanPenilaianRisiko::with('items')->findOrFail($submissionId);
        $this->authGuard->assertKepalaOpdAuthorized(
            $kepalaOpdUser,
            $submission,
            'Hanya Kepala OPD bersangkutan atau Administrator yang berhak mengirim berkas ke Evaluator.'
        );

        if ($submission->current_tier !== PengajuanPenilaianRisiko::TIER_KEPALA_OPD) {
            throw ValidationException::withMessages([
                'status' => ['Pengajuan tidak berada pada tahap persetujuan Kepala OPD.'],
            ]);
        }

        return DB::transaction(function () use ($submission, $catatan, $kepalaOpdUser, $signatureData) {
            $lockedSubmission = PengajuanPenilaianRisiko::with(['opd', 'periodePenilaian'])->lockForUpdate()->find($submission->id);
            if (! $lockedSubmission || $lockedSubmission->current_tier !== PengajuanPenilaianRisiko::TIER_KEPALA_OPD) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak berada pada tahap persetujuan Kepala OPD.']]);
            }

            $allItems = $this->transition->assertRequiredFormsReady(
                $lockedSubmission,
                PengajuanPenilaianRisiko::TIER_KEPALA_OPD,
                'status_kepala_opd',
                'Seluruh formulir wajib disetujui (100% hijau dan tidak ada yang sedang direvisi) sebelum dapat dikirim ke Evaluator.'
            );

            $resolvedKepala = $lockedSubmission->opd
                ? app(KepalaOpdResolver::class)->resolve($lockedSubmission->opd, $lockedSubmission->periodePenilaian)
                : ['nama' => null, 'nip' => null, 'jabatan' => 'Kepala SKPD'];

            $ttdNama = isset($signatureData['ttd_nama']) && trim((string) $signatureData['ttd_nama']) !== ''
                ? trim((string) $signatureData['ttd_nama'])
                : ($lockedSubmission->kepala_opd_ttd_nama ?: ($kepalaOpdUser->name ?: $resolvedKepala['nama']));
            $ttdNip = isset($signatureData['ttd_nip']) && trim((string) $signatureData['ttd_nip']) !== ''
                ? trim((string) $signatureData['ttd_nip'])
                : ($lockedSubmission->kepala_opd_ttd_nip ?: ($kepalaOpdUser->nip ?: $resolvedKepala['nip']));
            $ttdJabatan = isset($signatureData['ttd_jabatan']) && trim((string) $signatureData['ttd_jabatan']) !== ''
                ? trim((string) $signatureData['ttd_jabatan'])
                : ($lockedSubmission->kepala_opd_ttd_jabatan ?? $resolvedKepala['jabatan']);
            $ttdTempat = isset($signatureData['ttd_tempat']) && trim((string) $signatureData['ttd_tempat']) !== ''
                ? trim((string) $signatureData['ttd_tempat'])
                : ($lockedSubmission->kepala_opd_ttd_tempat ?? 'Cianjur');

            $lockedSubmission->update([
                'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
                'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
                'kepala_opd_id' => $kepalaOpdUser->id,
                'kepala_opd_approved_at' => now(),
                'kepala_opd_ttd_data' => $signatureData['ttd_data'] ?? $lockedSubmission->kepala_opd_ttd_data,
                'kepala_opd_ttd_nama' => $ttdNama,
                'kepala_opd_ttd_nip' => $ttdNip,
                'kepala_opd_ttd_jabatan' => $ttdJabatan,
                'kepala_opd_ttd_tempat' => $ttdTempat,
                'kepala_opd_ttd_tanggal' => $signatureData['ttd_tanggal'] ?? ($lockedSubmission->kepala_opd_ttd_tanggal ?? now()->toDateString()),
            ]);

            foreach ($allItems as $item) {
                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
                    'status_auditor' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
                ]);
            }

            $this->transition->recordHistory(
                $lockedSubmission->id,
                'approved_by_kepala_opd',
                $catatan ?: 'Seluruh formulir disetujui Kepala OPD dan resmi dikirim kepada Evaluator APIP.',
                (string) $kepalaOpdUser->id
            );

            $this->auditLogService->log(
                action: 'KEPALA_OPD_FORWARDED_TO_AUDITOR',
                module: 'Pengelolaan Risiko',
                description: "Kepala OPD {$kepalaOpdUser->name} mengirim berkas OPD {$lockedSubmission->opd?->nama} ke Evaluator APIP",
                user: $kepalaOpdUser,
                context: [
                    'pengajuan_id' => $lockedSubmission->id,
                    'opd_id' => $lockedSubmission->opd_id,
                    'catatan' => $catatan,
                    'has_signature' => filled($lockedSubmission->kepala_opd_ttd_data),
                    'ttd_nama' => $ttdNama,
                ],
                auditableType: PengajuanPenilaianRisiko::class,
                auditableId: $lockedSubmission->id,
            );

            return $this->transition->freshSubmission($lockedSubmission);
        });
    }

    public function delegateRevisionToOperator(
        string $submissionId,
        ?string $catatan,
        User $kepalaOpdUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        $submission = PengajuanPenilaianRisiko::with('items')->findOrFail($submissionId);
        $this->authGuard->assertKepalaOpdAuthorized(
            $kepalaOpdUser,
            $submission,
            'Hanya Kepala OPD bersangkutan atau Administrator yang berhak mendelegasikan revisi ke Operator.'
        );

        $cleanFormCode = $formCode ? strtolower(trim($formCode)) : null;

        return DB::transaction(function () use ($submission, $catatan, $kepalaOpdUser, $cleanFormCode) {
            $lockedSubmission = PengajuanPenilaianRisiko::lockForUpdate()->find($submission->id);
            if (! $lockedSubmission) {
                throw ValidationException::withMessages(['status' => ['Pengajuan tidak ditemukan.']]);
            }

            $query = $lockedSubmission->items()
                ->where('current_tier', PengajuanPenilaianRisiko::TIER_KEPALA_OPD);

            if ($cleanFormCode) {
                $item = (clone $query)->where('form_code', $cleanFormCode)->first();
                if (! $item) {
                    throw ValidationException::withMessages([
                        'form_code' => ['Formulir tidak berada pada tahap delegasi Kepala OPD.'],
                    ]);
                }
                $itemsToDelegate = collect([$item]);
            } else {
                $itemsToDelegate = (clone $query)
                    ->where('status_auditor', PengajuanPenilaianRisikoItem::STATUS_REJECTED)
                    ->get();

                if ($itemsToDelegate->isEmpty()) {
                    throw ValidationException::withMessages([
                        'status' => ['Tidak ada formulir revisi dari Evaluator yang menunggu delegasi Kepala OPD.'],
                    ]);
                }
            }

            foreach ($itemsToDelegate as $item) {
                $effectiveNote = trim((string) $catatan) !== ''
                    ? trim((string) $catatan)
                    : trim((string) ($item->catatan_auditor ?: $item->catatan_revisi));

                if (strlen($effectiveNote) < 5) {
                    throw ValidationException::withMessages([
                        'catatan' => ['Catatan revisi wajib diisi minimal 5 karakter saat mendelegasikan ke Operator.'],
                    ]);
                }

                $item->update([
                    'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
                    'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_kepala_opd' => $effectiveNote,
                    'status' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
                    'catatan_revisi' => $effectiveNote,
                    'reviewed_at' => now(),
                    'reviewed_by' => $kepalaOpdUser->id,
                ]);

                $upperCode = strtoupper((string) $item->form_code);
                $this->transition->recordHistory(
                    $lockedSubmission->id,
                    'delegated_to_operator',
                    "Kepala OPD mendelegasikan revisi Form {$upperCode} ke Operator: {$effectiveNote}",
                    (string) $kepalaOpdUser->id,
                    (string) $item->form_code
                );
            }

            $this->auditLogService->log(
                action: 'KEPALA_OPD_DELEGATED_REVISION',
                module: 'Pengelolaan Risiko',
                description: "Kepala OPD {$kepalaOpdUser->name} mendelegasikan revisi (".$itemsToDelegate->pluck('form_code')->implode(', ').") OPD {$lockedSubmission->opd?->nama} ke Operator",
                user: $kepalaOpdUser,
                context: [
                    'pengajuan_id' => $lockedSubmission->id,
                    'form_codes' => $itemsToDelegate->pluck('form_code')->all(),
                    'catatan' => $catatan,
                ],
                auditableType: PengajuanPenilaianRisiko::class,
                auditableId: $lockedSubmission->id,
            );

            return $this->transition->freshSubmission($lockedSubmission);
        });
    }
}
