<?php

declare(strict_types=1);

namespace App\Services\Risiko\Handlers;

use App\Contracts\Risiko\LaporanFormHandlerInterface;
use App\Contracts\Risiko\RiskFormHandlerInterface;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use App\Policies\Risiko\AnalisisRisikoPolicy;
use App\Services\Risiko\KomunikasiPengendalianService;

class KomunikasiPengendalian8Handler implements LaporanFormHandlerInterface, RiskFormHandlerInterface
{
    public function __construct(
        protected TindakPengendalian6Handler $tindakHandler,
        protected KomunikasiPengendalianService $komunikasiService,
        protected AnalisisRisikoPolicy $policy
    ) {}

    public function getFormCode(): string
    {
        return '8';
    }

    public function getName(): string
    {
        return 'Pengkomunikasian Pengendalian (Form 8)';
    }

    public function getOrder(): int
    {
        return 11;
    }

    public function isComplete(string $opdId, string $periodeId): bool
    {
        if (! $this->tindakHandler->isComplete($opdId, $periodeId)) {
            return false;
        }

        $priorityRows = $this->komunikasiService->query($opdId, $periodeId)->get();

        return $priorityRows->every(fn ($row) => KomunikasiPengendalianService::isComplete((array) $row));
    }

    public function getIncompleteMessage(): string
    {
        return 'Lengkapi pengkomunikasian pengendalian untuk setiap risiko prioritas.';
    }

    public function isRequired(PengajuanPenilaianRisiko $submission): bool
    {
        return true;
    }

    public function getReviewData(PengajuanPenilaianRisiko $submission, array $params, User $user): array
    {
        if (! $submission->items->contains('form_code', '8')) {
            abort(404);
        }

        $result = $this->komunikasiService->list(
            (string) $submission->opd_id,
            (string) $submission->periode_penilaian_id,
            $user,
            $params
        );

        return ['data' => $result['items'], 'meta' => $result['pagination']];
    }

    public function authorizeView(User $user, string $opdId): bool
    {
        return $this->policy->view($user, $opdId);
    }

    public function authorizeEdit(User $user, string $opdId): bool
    {
        return $this->policy->edit($user, $opdId, '3b') || $this->policy->edit($user, $opdId, '3c');
    }

    public function getDownstreamFormCodes(): array
    {
        return ['9'];
    }

    public function getLaporanData(Opd $opd, PeriodePenilaian $periode, User $user): array
    {
        $result = $this->komunikasiService->list((string) $opd->id, (string) $periode->id, $user, ['per_page' => 1000]);
        $urusan = IdentifikasiRisikoOpd::where('opd_id', (string) $opd->id)
            ->where('periode_penilaian_id', (string) $periode->id)
            ->with('urusanPemerintahan:id,kode,nama')
            ->first()?->urusanPemerintahan;

        return [
            'rows' => $result['items'],
            'urusan_pemerintahan' => $urusan ? ['id' => $urusan->id, 'kode' => $urusan->kode, 'nama' => $urusan->nama] : null,
        ];
    }

    public function getExcelHeaders(): array
    {
        return [
            'No',
            'Sumber',
            'Kode Risiko',
            'Pernyataan Risiko',
            'Kategori',
            'Pemilik Risiko',
            'Uraian Dampak',
            'Rencana Tindak (Form 6)',
            'Media Komunikasi',
            'Penyedia Informasi',
            'Penerima Informasi',
            'Rencana Waktu',
            'Realisasi Waktu',
            'Keterangan',
            'Status Kelengkapan',
        ];
    }

    public function getExcelRows(array $laporanData): iterable
    {
        $items = $laporanData['rows'] ?? [];

        if (empty($items)) {
            return [
                ['1', '-', '-', 'Belum ada data pengkomunikasian pengendalian (Form 8) untuk periode ini', '-', '-', '-', '-', '-', '-', '-', '-', '-', '-', '-'],
            ];
        }

        $rows = [];
        $no = 1;

        foreach ($items as $item) {
            $rowArr = (array) $item;
            $valOrDash = static fn (mixed $v): string => is_string($v) ? (trim($v) !== '' ? $v : '-') : (filled($v) ? (string) $v : '-');

            $rows[] = [
                (string) ($no++),
                ($rowArr['source'] ?? '') === '3b' ? 'Strategis OPD (3B)' : 'Operasional OPD (3C)',
                $valOrDash($rowArr['kode_risiko'] ?? null),
                $valOrDash($rowArr['pernyataan_risiko'] ?? null),
                $valOrDash($rowArr['kategori_risiko'] ?? null),
                $valOrDash($rowArr['pemilik_risiko'] ?? null),
                $valOrDash($rowArr['uraian_dampak'] ?? null),
                $valOrDash($rowArr['rencana_tindak'] ?? null),
                $valOrDash($rowArr['media_komunikasi'] ?? null),
                $valOrDash($rowArr['penyedia_informasi'] ?? null),
                $valOrDash($rowArr['penerima_informasi'] ?? null),
                $valOrDash($rowArr['rencana_waktu'] ?? null),
                $valOrDash($rowArr['realisasi_waktu'] ?? null),
                $valOrDash($rowArr['keterangan'] ?? null),
                ! empty($rowArr['complete']) ? 'Lengkap' : 'Belum Lengkap',
            ];
        }

        return $rows;
    }
}
