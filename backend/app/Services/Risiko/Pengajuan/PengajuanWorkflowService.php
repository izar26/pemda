<?php

declare(strict_types=1);

namespace App\Services\Risiko\Pengajuan;

use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use App\Services\Risiko\Pengajuan\Stages\AuditorReviewStage;
use App\Services\Risiko\Pengajuan\Stages\KepalaOpdReviewStage;
use App\Services\Risiko\Pengajuan\Stages\OperatorSubmissionStage;
use App\Services\Risiko\Pengajuan\Stages\PengawasReviewStage;

class PengajuanWorkflowService
{
    public const REQUIRED_FORM_CODES = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10', 'fra'];

    public function __construct(
        protected OperatorSubmissionStage $operatorStage,
        protected KepalaOpdReviewStage $kepalaOpdStage,
        protected AuditorReviewStage $auditorStage,
        protected PengawasReviewStage $pengawasStage,
    ) {}

    public function submitToKepalaOpd(
        string $opdId,
        ?string $periodeId,
        User $user,
        ?string $catatan = null,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        return $this->operatorStage->submitToKepalaOpd($opdId, $periodeId, $user, $catatan, $formCode);
    }

    public function submitForReview(string $opdId, ?string $periodeId, User $user, ?string $catatan = null): PengajuanPenilaianRisiko
    {
        return $this->submitToKepalaOpd($opdId, $periodeId, $user, $catatan);
    }

    public function reviewByKepalaOpd(
        string $submissionId,
        string $status,
        ?string $catatan,
        User $kepalaOpdUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        return $this->kepalaOpdStage->reviewByKepalaOpd($submissionId, $status, $catatan, $kepalaOpdUser, $formCode);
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
        return $this->kepalaOpdStage->forwardToAuditor($submissionId, $catatan, $kepalaOpdUser, $signatureData);
    }

    public function delegateRevisionToOperator(
        string $submissionId,
        ?string $catatan,
        User $kepalaOpdUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        return $this->kepalaOpdStage->delegateRevisionToOperator($submissionId, $catatan, $kepalaOpdUser, $formCode);
    }

    public function reviewByAuditor(
        string $submissionId,
        string $formCode,
        string $status,
        ?string $catatanRevisi,
        User $auditorUser,
    ): PengajuanPenilaianRisikoItem {
        return $this->auditorStage->reviewByAuditor($submissionId, $formCode, $status, $catatanRevisi, $auditorUser);
    }

    public function reviewItem(
        string $submissionId,
        string $formCode,
        string $status,
        ?string $catatanRevisi,
        User $auditorUser,
    ): PengajuanPenilaianRisikoItem {
        return $this->reviewByAuditor($submissionId, $formCode, $status, $catatanRevisi, $auditorUser);
    }

    public function forwardToPengawas(
        string $submissionId,
        ?string $catatan,
        User $auditorUser,
    ): PengajuanPenilaianRisiko {
        return $this->auditorStage->forwardToPengawas($submissionId, $catatan, $auditorUser);
    }

    public function forwardRevisionFromAuditor(
        string $submissionId,
        ?string $catatan,
        User $auditorUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        return $this->auditorStage->forwardRevisionFromAuditor($submissionId, $catatan, $auditorUser, $formCode);
    }

    public function resubmitToPengawas(
        string $submissionId,
        ?string $catatan,
        User $auditorUser,
        ?string $formCode = null,
    ): PengajuanPenilaianRisiko {
        return $this->auditorStage->resubmitToPengawas($submissionId, $catatan, $auditorUser, $formCode);
    }

    public function reviewByPengawas(
        string $submissionId,
        string $formCode,
        string $status,
        ?string $catatanRevisi,
        User $pengawasUser,
    ): PengajuanPenilaianRisikoItem {
        return $this->pengawasStage->reviewByPengawas($submissionId, $formCode, $status, $catatanRevisi, $pengawasUser);
    }

    public function finalizeByPengawas(
        string $submissionId,
        ?string $catatan,
        User $pengawasUser,
    ): PengajuanPenilaianRisiko {
        return $this->pengawasStage->finalizeByPengawas($submissionId, $catatan, $pengawasUser);
    }
}
