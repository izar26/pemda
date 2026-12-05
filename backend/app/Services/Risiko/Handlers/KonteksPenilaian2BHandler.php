<?php

declare(strict_types=1);

namespace App\Services\Risiko\Handlers;

use App\Contracts\Risiko\LaporanFormHandlerInterface;
use App\Contracts\Risiko\RiskFormHandlerInterface;
use App\Http\Resources\Risiko\KonteksPenilaianResource;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use App\Services\Risiko\KonteksPenilaianService;

class KonteksPenilaian2BHandler implements LaporanFormHandlerInterface, RiskFormHandlerInterface
{
    public function __construct(
        protected KonteksPenilaianService $service
    ) {}

    public function getFormCode(): string
    {
        return '2b';
    }

    public function getName(): string
    {
        return 'Konteks Strategis (Form 2B)';
    }

    public function getOrder(): int
    {
        return 1;
    }

    public function isComplete(string $opdId, string $periodeId): bool
    {
        $konteks2b = KonteksPenilaian::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->with(['tujuan.indikatorTujuans', 'tujuanIndikators', 'sasarans', 'indikators'])
            ->first();

        $tujuanIndikatorSatisfied = $konteks2b?->tujuan?->indikatorTujuans->isEmpty() !== false
            || $konteks2b->tujuanIndikators->isNotEmpty();

        return (bool) (
            $konteks2b &&
            ! empty($konteks2b->sumber_data_id) &&
            ! empty($konteks2b->tujuan_penilaian_id) &&
            $tujuanIndikatorSatisfied &&
            $konteks2b->sasarans->isNotEmpty() &&
            $konteks2b->indikators->isNotEmpty()
        );
    }

    public function getIncompleteMessage(): string
    {
        return 'Tujuan, sasaran, dan indikator strategis OPD belum terisi lengkap.';
    }

    public function isRequired(PengajuanPenilaianRisiko $submission): bool
    {
        return true;
    }

    public function getReviewData(PengajuanPenilaianRisiko $submission, array $params, User $user): array
    {
        $data = $this->service->getKonteksByOpd((string) $submission->opd_id, (string) $submission->periode_penilaian_id);

        return [
            'data' => $data ? new KonteksPenilaianResource($data) : null,
            'meta' => null,
        ];
    }

    public function authorizeView(User $user, string $opdId): bool
    {
        if (! $user->can('konteks_risiko.view')) {
            return false;
        }

        return $user->hasRole(['Superadmin', 'Admin Office', 'Inspektorat', 'Auditor'])
            || $user->isRegionalLeader()
            || $user->isRegionalAdmin()
            || (string) $user->opd_id === $opdId;
    }

    public function authorizeEdit(User $user, string $opdId): bool
    {
        if (! $user->can('konteks_risiko.edit')) {
            return false;
        }

        return $user->hasRole(['Superadmin', 'Admin Office'])
            || (string) $user->opd_id === $opdId;
    }

    public function getDownstreamFormCodes(): array
    {
        return ['2c', '3b', '3c'];
    }

    public function getLaporanData(Opd $opd, PeriodePenilaian $periode, User $user): array
    {
        $data = $this->service->getKonteksByOpd((string) $opd->id, (string) $periode->id);

        return [
            'raw' => $data ? (new KonteksPenilaianResource($data))->resolve() : null,
        ];
    }

    public function getExcelHeaders(): array
    {
        return [
            'Bagian / No',
            'Sasaran / Keterangan',
            'Indikator Kinerja (IK)',
            'Target',
            'Satuan',
        ];
    }

    public function getExcelRows(array $laporanData): iterable
    {
        $raw = $laporanData['raw'] ?? null;
        if (! $raw) {
            return [
                ['1', 'Belum ada data penetapan konteks risiko strategis (Form 2B)', '-', '-', '-'],
            ];
        }

        $rows = [];
        $tujuanIndikators = $raw['tujuan_indikators'] ?? [];
        $tiNo = 1;
        foreach ($tujuanIndikators as $ti) {
            $rows[] = [
                'Indikator Tujuan #'.$tiNo++,
                $raw['tujuan']['tujuan'] ?? '-',
                $ti['indikator'] ?? '-',
                (string) ($ti['target'] ?? '-'),
                $ti['satuan'] ?? '-',
            ];
        }

        $sasaranMap = [];
        foreach ($raw['sasarans'] ?? [] as $sasaran) {
            $sasaranMap[$sasaran['id'] ?? ''] = $sasaran['sasaran'] ?? '-';
        }

        $indikators = $raw['indikators'] ?? [];
        $indNo = 1;
        $hasIndikators = false;
        foreach ($indikators as $ind) {
            $hasIndikators = true;
            $sasaranText = $ind['sasaran'] ?? ($sasaranMap[$ind['sasaran_penilaian_id'] ?? ''] ?? '-');
            $rows[] = [
                (string) $indNo++,
                $sasaranText,
                $ind['indikator'] ?? '-',
                (string) ($ind['target'] ?? '-'),
                $ind['satuan'] ?? '-',
            ];
        }

        if (! $hasIndikators && ! empty($raw['sasarans'])) {
            $sasNo = 1;
            foreach ($raw['sasarans'] as $sasaran) {
                $rows[] = [
                    (string) $sasNo++,
                    $sasaran['sasaran'] ?? '-',
                    '-',
                    '-',
                    '-',
                ];
            }
        }

        return empty($rows)
            ? [['1', 'Belum ada data sasaran atau indikator strategis yang ditetapkan', '-', '-', '-']]
            : $rows;
    }
}
