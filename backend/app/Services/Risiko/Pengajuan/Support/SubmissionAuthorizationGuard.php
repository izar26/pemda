<?php

declare(strict_types=1);

namespace App\Services\Risiko\Pengajuan\Support;

use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;

class SubmissionAuthorizationGuard
{
    public function assertKepalaOpdAuthorized(User $user, PengajuanPenilaianRisiko $submission, string $message): void
    {
        $isAuthorized = $user->isRegionalAdmin()
            || ($user->isKepalaOpd()
                && $user->can('review_risiko.review_kepala')
                && (string) $user->opd_id === (string) $submission->opd_id);

        if (! $isAuthorized) {
            abort(403, $message);
        }
    }

    public function assertAuditorAuthorized(User $user, PengajuanPenilaianRisiko $submission): void
    {
        if ($user->isRegionalAdmin()) {
            return;
        }

        if (! $user->isScopedAuditor() || ! $user->can('review_risiko.approve')) {
            abort(403, 'Hanya Evaluator yang ditugaskan atau Administrator yang berhak memeriksa tahap ini.');
        }

        $hasAssignment = AuditorOpdAssignment::forYear($submission->periode_penilaian_id)->where('auditor_id', $user->id)
            ->where('opd_id', $submission->opd_id)
            ->where('is_active', true)
            ->exists() || ((string) $submission->auditor_id === (string) $user->id);

        if (! $hasAssignment) {
            abort(403, 'Anda tidak memiliki hak akses untuk memeriksa perangkat daerah ini.');
        }
    }

    public function assertPengawasAuthorized(User $user, PengajuanPenilaianRisiko $submission): void
    {
        if ($user->isRegionalAdmin()) {
            return;
        }

        $isAuthorized = $user->isScopedPengawas()
            && $user->can('review_risiko.review_pengawas');

        if (! $isAuthorized) {
            abort(403, 'Hanya Pengawas APIP (Koordinator Pengawas) atau Administrator yang berhak mengesahkan tingkat akhir.');
        }

        $ownsOpdAssignment = AuditorOpdAssignment::forYear($submission->periode_penilaian_id)->where('opd_id', $submission->opd_id)
            ->where('assigned_by', $user->id)
            ->where('is_active', true)
            ->exists();

        if (! $ownsOpdAssignment) {
            abort(403, 'Anda hanya dapat mengesahkan pengajuan dari OPD yang evaluatornya Anda tugaskan.');
        }
    }
}
