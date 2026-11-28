<?php

declare(strict_types=1);

namespace App\Services\Risiko\Handlers;

use App\Contracts\Risiko\LaporanFormHandlerInterface;
use App\Contracts\Risiko\RiskFormHandlerInterface;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use App\Policies\Risiko\AnalisisRisikoPolicy;
use App\Services\Risiko\PetaRisikoService;

class PetaRisiko7Handler implements LaporanFormHandlerInterface, RiskFormHandlerInterface
{
    public function __construct(
        protected PetaRisikoService $petaRisikoService,
        protected AnalisisRisiko4Handler $analisisHandler,
        protected TindakPengendalian6Handler $tindakHandler,
        protected AnalisisRisikoPolicy $policy
    ) {}

    public function getFormCode(): string
    {
        return '7';
    }

    public function getName(): string
    {
        return 'Peta Risiko (Form 7)';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function isComplete(string $opdId, string $periodeId): bool
    {
        return $this->analisisHandler->isComplete($opdId, $periodeId)
            && $this->tindakHandler->isComplete($opdId, $periodeId);
    }

    public function getIncompleteMessage(): string
    {
        return 'Lengkapi Analisis Risiko (Form 4) dan Rencana Tindak Pengendalian (Form 6) terlebih dahulu.';
    }

    public function isRequired(PengajuanPenilaianRisiko $submission): bool
    {
        return true;
    }

    public function getReviewData(PengajuanPenilaianRisiko $submission, array $params, User $user): array
    {
        if (! $submission->items->contains('form_code', '7')) {
            abort(404);
        }

        $result = $this->petaRisikoService->generate(
            (string) $submission->opd_id,
            (string) $submission->periode_penilaian_id,
            $user,
            $params
        );

        return ['data' => $result];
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
        return [];
    }

    public function getLaporanData(Opd $opd, PeriodePenilaian $periode, User $user): array
    {
        return $this->petaRisikoService->generate(
            (string) $opd->id,
            (string) $periode->id,
            $user
        );
    }

    public function getExcelHeaders(): array
    {
        return [
            'Bagian / Skala Kemungkinan',
            'Dampak 1 (Tidak Signifikan)',
            'Dampak 2 (Minor)',
            'Dampak 3 (Moderat)',
            'Dampak 4 (Signifikan)',
            'Dampak 5 (Sangat Signifikan)',
        ];
    }

    public function getExcelRows(array $laporanData): iterable
    {
        $matrices = $laporanData['matrices'] ?? [];
        $rekap = $laporanData['rekapitulasi'] ?? [];

        if (empty($matrices) && empty($rekap)) {
            return [
                ['Belum ada data pemetaan risiko 5x5 untuk periode ini', '-', '-', '-', '-', '-'],
            ];
        }

        $rows = [];
        $buildMatrixSection = function (string $sectionTitle, array $cells, string $valueKey) use (&$rows): void {
            if (empty($cells)) {
                return;
            }
            $rows[] = [$sectionTitle, '', '', '', '', ''];
            for ($k = 5; $k >= 1; $k--) {
                $rowCells = array_values(array_filter($cells, fn (array $c) => (int) ($c['kemungkinan'] ?? 0) === $k));
                usort($rowCells, fn (array $a, array $b) => ((int) ($a['dampak'] ?? 0)) <=> ((int) ($b['dampak'] ?? 0)));
                $labelK = $rowCells[0]['kemungkinan_label'] ?? (string) $k;
                $cols = ["{$k} - {$labelK}"];
                for ($d = 1; $d <= 5; $d++) {
                    $cell = collect($rowCells)->firstWhere('dampak', $d);
                    if ($valueKey === 'score') {
                        $cols[] = $cell ? "{$cell['score']}" : '0';
                    } else {
                        $cols[] = (string) ($cell['count'] ?? 0);
                    }
                }
                $rows[] = $cols;
            }
            $rows[] = ['', '', '', '', '', ''];
        };

        $buildMatrixSection('A. TABEL REFERENSI MATRIKS SKALA RISIKO', $matrices['referensi']['cells'] ?? [], 'score');
        $buildMatrixSection('B. PETA INHERENT RISK (Total: '.($matrices['inherent']['total_risks'] ?? 0).')', $matrices['inherent']['cells'] ?? [], 'count');
        $buildMatrixSection('C. PETA RESIDUAL RISK (Total: '.($matrices['residual']['total_risks'] ?? 0).')', $matrices['residual']['cells'] ?? [], 'count');
        $buildMatrixSection('D. PETA TREATED RISK (Total: '.($matrices['treated']['total_risks'] ?? 0).')', $matrices['treated']['cells'] ?? [], 'count');

        if (! empty($rekap)) {
            $rows[] = ['E. REKAPITULASI JUMLAH RISIKO PER ZONA', 'Rentang Skor', 'Inherent', 'Residual', 'Treated', 'Zona'];
            foreach ($rekap as $z) {
                $rows[] = [
                    $z['label'] ?? '-',
                    (string) ($z['skor_range'] ?? '-'),
                    (string) ($z['inherent_count'] ?? 0),
                    (string) ($z['residual_count'] ?? 0),
                    (string) ($z['treated_count'] ?? 0),
                    strtoupper((string) ($z['short_label'] ?? ($z['zona'] ?? '-'))),
                ];
            }
        }

        return $rows;
    }
}
