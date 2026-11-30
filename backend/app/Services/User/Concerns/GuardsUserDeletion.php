<?php

declare(strict_types=1);

namespace App\Services\User\Concerns;

use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait GuardsUserDeletion
{
    /**
     * Guard permanent deletion of a User / Pegawai record across authored/reviewed artifacts and assignments.
     *
     * @throws ValidationException
     */
    protected function assertCanPermanentlyDeleteUser(
        User $targetUser,
        ?User $actor,
        string $errorKey = 'user'
    ): void {
        if ($targetUser->hasRole('Superadmin') && ! $actor?->hasRole('Superadmin')) {
            abort(404, $errorKey === 'pegawai' ? 'Data pegawai tidak ditemukan.' : 'Data pengguna tidak ditemukan.');
        }

        if ($actor && $targetUser->id === $actor->id) {
            throw ValidationException::withMessages([
                $errorKey => [
                    $errorKey === 'pegawai'
                        ? 'Anda tidak dapat menghapus data pegawai Anda sendiri.'
                        : 'Anda tidak dapat menghapus akun Anda sendiri.',
                ],
            ]);
        }

        if ($targetUser->hasRole('Superadmin')) {
            $superadminCount = User::role('Superadmin')->count();
            if ($superadminCount <= 1) {
                throw ValidationException::withMessages([
                    $errorKey => ['Tidak dapat menghapus satu-satunya akun Superadmin di sistem.'],
                ]);
            }
        }

        $isKepalaOpd = $targetUser->jabatan === 'Kepala OPD';
        $hasActiveEvaluatorAssignment = AuditorOpdAssignment::where('auditor_id', $targetUser->id)
            ->where('is_active', true)
            ->exists();
        $hasAuthoredOrReviewedRecords = $this->hasAuthoredOrReviewedRiskRecords($targetUser->id);

        if ($isKepalaOpd || $hasActiveEvaluatorAssignment || $hasAuthoredOrReviewedRecords) {
            $reasons = [];
            if ($isKepalaOpd) {
                $reasons[] = 'sedang menjabat sebagai Kepala OPD aktif';
            }
            if ($hasActiveEvaluatorAssignment) {
                $reasons[] = 'masih memiliki penugasan Evaluator/Auditor aktif pada OPD binaan';
            }
            if ($hasAuthoredOrReviewedRecords) {
                $reasons[] = 'memiliki riwayat pembuatan atau pemeriksaan dokumen perencanaan/penilaian risiko';
            }
            $reasonText = implode(' dan ', $reasons);

            throw ValidationException::withMessages([
                $errorKey => [
                    "Data tidak dapat dihapus permanen karena {$reasonText}. Demi menjaga keutuhan riwayat dokumen dan integritas audit, silakan nonaktifkan atau cabut akses terkait terlebih dahulu.",
                ],
            ]);
        }
    }

    /**
     * Guard revoking login access or deactivating an active assigned evaluator or in-review Kepala OPD.
     *
     * @throws ValidationException
     */
    protected function assertUserSafeToDeactivateOrRevoke(User $targetUser, string $errorKey = 'user'): void
    {
        $activeAssignmentsCount = AuditorOpdAssignment::where('auditor_id', $targetUser->id)
            ->where('is_active', true)
            ->count();

        if ($activeAssignmentsCount > 0) {
            throw ValidationException::withMessages([
                $errorKey => [
                    "Pengguna masih ditugaskan sebagai Evaluator/Auditor aktif pada {$activeAssignmentsCount} OPD binaan. Cabut atau alihkan penugasan evaluator terlebih dahulu.",
                ],
            ]);
        }

        $isKepalaOpd = $targetUser->jabatan === 'Kepala OPD'
            || $targetUser->hasRole(['Executive', 'Kepala OPD']);

        if ($isKepalaOpd && $targetUser->opd_id) {
            $hasActiveKepalaReview = PengajuanPenilaianRisiko::where('opd_id', $targetUser->opd_id)
                ->whereNotIn('status', [
                    PengajuanPenilaianRisiko::STATUS_DRAFT,
                    PengajuanPenilaianRisiko::STATUS_APPROVED,
                ])
                ->exists();

            if ($hasActiveKepalaReview) {
                throw ValidationException::withMessages([
                    $errorKey => [
                        'Pengguna berjabatan Kepala OPD ini masih memiliki pengajuan penilaian risiko yang sedang berjalan pada instansinya.',
                    ],
                ]);
            }
        }
    }

    private function hasAuthoredOrReviewedRiskRecords(string $userId): bool
    {
        return DB::table('tujuan_penilaians')->where('created_by', $userId)->exists()
            || DB::table('sasaran_penilaians')->where('created_by', $userId)->exists()
            || DB::table('indikator_penilaians')->where('created_by', $userId)->exists()
            || DB::table('konteks_penilaians')->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)->orWhere('updated_by', $userId);
            })->exists()
            || DB::table('konteks_operasionals')->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)->orWhere('updated_by', $userId);
            })->exists()
            || DB::table('identifikasi_risiko_opds')->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)->orWhere('updated_by', $userId);
            })->exists()
            || DB::table('identifikasi_risiko_opd_operasionals')->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)->orWhere('updated_by', $userId);
            })->exists()
            || DB::table('fraud_risk_assessments')->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)->orWhere('updated_by', $userId);
            })->exists()
            || DB::table('laporan_iku_monitors')->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)->orWhere('updated_by', $userId);
            })->exists()
            || DB::table('pengajuan_penilaian_risikos')->where(function ($q) use ($userId) {
                $q->where('submitted_by', $userId)
                    ->orWhere('kepala_opd_id', $userId)
                    ->orWhere('auditor_id', $userId)
                    ->orWhere('pengawas_id', $userId)
                    ->orWhere('approved_by', $userId);
            })->exists()
            || DB::table('pengajuan_penilaian_risiko_items')->where('reviewed_by', $userId)->exists()
            || DB::table('pengajuan_penilaian_risiko_histories')->where('user_id', $userId)->exists()
            || DB::table('status_kejadian_risiko_opds')->where('confirmed_by', $userId)->exists()
            || DB::table('status_fraud_risk_assessment_opds')->where('confirmed_by', $userId)->exists();
    }
}
