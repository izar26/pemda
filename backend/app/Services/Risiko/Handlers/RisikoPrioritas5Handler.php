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
use App\Services\Risiko\TindakPengendalianService;

class RisikoPrioritas5Handler implements LaporanFormHandlerInterface, RiskFormHandlerInterface
{
    public function __construct(
        protected AnalisisRisiko4Handler $analisisHandler,
        protected TindakPengendalianService $tindakService,
        protected AnalisisRisikoPolicy $policy
    ) {}

    public function getFormCode(): string
    {
        return '5';
    }

    public function getName(): string
    {
        return 'Daftar Risiko Prioritas (Form 5)';
    }

    public function getOrder(): int
    {
        return 8;
    }

    public function isComplete(string $opdId, string $periodeId): bool
    {
        return $this->analisisHandler->isComplete($opdId, $periodeId);
    }

    public function getIncompleteMessage(): string
    {
        return 'Lengkapi Form 4 untuk menyusun daftar risiko prioritas.';
    }

    public function isRequired(PengajuanPenilaianRisiko $submission): bool
    {
        return true;
    }

    public function getReviewData(PengajuanPenilaianRisiko $submission, array $params, User $user): array
    {
        if (! $submission->items->contains('form_code', '5')) {
            abort(404);
        }

        $result = $this->tindakService->list(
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
        return false;
    }

    public function getDownstreamFormCodes(): array
    {
        return ['6'];
    }

    public function getLaporanData(Opd $opd, PeriodePenilaian $periode, User $user): array
    {
        $result = $this->tindakService->list(
            (string) $opd->id,
            (string) $periode->id,
            $user,
            forReport: true
        );

        return [
            'raw' => $result['items'] ?? [],
        ];
    }

    private const DETAILS = [
        'tujuan' => '3B · Tujuan', 'sasaran' => '3B · Sasaran',
        'program' => '3C · Program', 'kegiatan' => '3C · Kegiatan', 'sub_kegiatan' => '3C · Sub Kegiatan', 'probis' => '3C · Proses Bisnis',
        'indikator' => '3B/3C · Indikator', 'uraian_sebab' => '3B/3C · Sebab Awal', 'sumber_risiko' => '3B/3C · Sumber Awal',
        'sifat_risiko' => '3B/3C · Sifat Risiko', 'pihak_terkena' => '3B/3C · Pihak Terdampak',
        'why_1' => 'RCA · Why 1', 'why_2' => 'RCA · Why 2', 'why_3' => 'RCA · Why 3', 'why_4' => 'RCA · Why 4', 'why_5' => 'RCA · Why 5',
        'rca_kegiatan_pengendalian' => 'RCA · Kegiatan Pengendalian',
        'inheren_kemungkinan' => '4 · Kemungkinan Inheren', 'inheren_dampak' => '4 · Dampak Inheren', 'skala_inheren' => '4 · Skala Inheren',
        'pengendalian_ada' => '4 · Ada Pengendalian', 'pengendalian_uraian' => '4 · Uraian Pengendalian', 'pengendalian_memadai' => '4 · Pengendalian Memadai',
        'residual_kemungkinan' => '4 · Kemungkinan Residual', 'residual_dampak' => '4 · Dampak Residual',
    ];

    public function getExcelHeaders(): array
    {
        return [
            'No',
            'Asal (3B/3C)',
            'Kode Risiko',
            'Pernyataan Risiko',
            'Kategori Risiko',
            'Skala Residual',
            'Pemilik Risiko',
            'Penyebab (Akar Masalah)',
            'Sumber Risiko (RCA)',
            'Uraian Dampak',
            'Status Prioritas', ...array_values(self::DETAILS),
        ];
    }

    public function getExcelRows(array $laporanData): iterable
    {
        $items = $laporanData['raw'] ?? [];

        if (count($items) === 0) {
            return [
                array_pad(['1', '-', '-', 'Tidak ada risiko prioritas untuk tahun ini'], count($this->getExcelHeaders()), '-'),
            ];
        }

        $no = 1;
        $rows = [];
        foreach ($items as $row) {
            $r = (array) $row;
            $statusPrioritas = ((int) ($r['skala_residual'] ?? 0)) > 9
                ? 'Memerlukan Mitigasi'
                : 'Prioritas Manual';
            $details = [];
            foreach (array_keys(self::DETAILS) as $key) {
                $value = $r[$key] ?? '-';
                $details[] = is_bool($value) ? ($value ? 'Ya' : 'Tidak') : (string) $value;
            }
            $rows[] = [
                (string) ($no++),
                strtoupper((string) ($r['source'] ?? '-')),
                $r['kode_risiko'] ?? '-',
                $r['pernyataan_risiko'] ?? '-',
                $r['kategori_risiko'] ?? '-',
                (string) ($r['skala_residual'] ?? '-'),
                $r['pemilik_risiko'] ?? '-',
                ($r['akar_penyebab'] ?? null) ?: ($r['uraian_sebab'] ?? '-'),
                ($r['rca_sumber_risiko'] ?? null) ?: ($r['sumber_risiko'] ?? '-'),
                $r['uraian_dampak'] ?? '-',
                $statusPrioritas, ...$details,
            ];
        }

        return $rows;
    }
}
