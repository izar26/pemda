<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Risiko\LaporanRisikoPemda\LaporanRisikoPemdaExcelExporter;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LaporanRisikoPemdaService
{
    public function __construct(
        protected SkalaRisikoService $skalaService,
        protected LaporanRisikoPemdaExcelExporter $excelExporter
    ) {}

    /**
     * Mengambil laporan konsolidasi Risiko Strategis OPD (Form 3B + RCA + Form 4) tingkat Pemda.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getReport(array $filters, User $user): array
    {
        $tahun = isset($filters['tahun']) ? (int) $filters['tahun'] : null;
        $opdId = isset($filters['opd_id']) && $filters['opd_id'] !== '' ? (string) $filters['opd_id'] : null;
        $auditFilter = ($filters['audit_status'] ?? 'all') === 'approved' ? 'approved' : 'all';
        $kategoriFilter = isset($filters['kategori_risiko']) ? trim((string) $filters['kategori_risiko']) : '';
        $search = isset($filters['search']) ? trim((string) $filters['search']) : '';

        $periode = $this->resolvePeriode($tahun);
        $availablePeriodes = $this->getAvailablePeriodes();
        $namaPemda = (string) (SystemSetting::where('key', 'instance_name')->value('value') ?: 'Pemerintah Kabupaten Cianjur');

        $submissionsByOpd = PengajuanPenilaianRisiko::where('periode_penilaian_id', (string) $periode->id)
            ->get()
            ->keyBy(fn (PengajuanPenilaianRisiko $row) => (string) $row->opd_id);

        $approvedOpdIds = $submissionsByOpd
            ->filter(fn (PengajuanPenilaianRisiko $row) => $row->status === PengajuanPenilaianRisiko::STATUS_APPROVED)
            ->keys()
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();

        $baseQuery = IdentifikasiRisikoOpdItem::query()
            ->with(['dokumen.opd', 'sasaran', 'indikator', 'rca', 'analisis.subUnsur'])
            ->join('identifikasi_risiko_opds as dok', 'dok.id', '=', 'identifikasi_risiko_opd_items.identifikasi_risiko_opd_id')
            ->join('opds', 'opds.id', '=', 'dok.opd_id')
            ->where('dok.periode_penilaian_id', (string) $periode->id)
            ->select('identifikasi_risiko_opd_items.*')
            ->orderBy('opds.urutan')
            ->orderBy('opds.nama')
            ->orderBy('identifikasi_risiko_opd_items.urutan')
            ->orderBy('identifikasi_risiko_opd_items.id');

        $kategoriOptions = (clone $baseQuery)
            ->reorder()
            ->select('identifikasi_risiko_opd_items.kategori_risiko')
            ->distinct()
            ->pluck('identifikasi_risiko_opd_items.kategori_risiko')
            ->map(fn ($value) => is_string($value) ? trim($value) : '')
            ->filter(fn (string $value) => $value !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($opdId !== null) {
            $baseQuery->where('dok.opd_id', $opdId);
        }

        if ($auditFilter === 'approved') {
            if ($approvedOpdIds === []) {
                $baseQuery->whereRaw('1 = 0');
            } else {
                $baseQuery->whereIn('dok.opd_id', $approvedOpdIds);
            }
        }

        if ($kategoriFilter !== '') {
            $baseQuery->where('identifikasi_risiko_opd_items.kategori_risiko', $kategoriFilter);
        }

        if ($search !== '') {
            $term = '%'.mb_strtolower($search).'%';
            $baseQuery->where(function ($query) use ($term) {
                $query->whereRaw('LOWER(COALESCE(identifikasi_risiko_opd_items.kode_risiko, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(identifikasi_risiko_opd_items.pernyataan_risiko, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(identifikasi_risiko_opd_items.kategori_risiko, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(identifikasi_risiko_opd_items.pemilik_risiko, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(identifikasi_risiko_opd_items.sasaran_kustom, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(identifikasi_risiko_opd_items.indikator_kustom, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(opds.nama, \'\')) LIKE ?', [$term])
                    ->orWhereHas('sasaran', fn ($q) => $q->whereRaw('LOWER(sasaran) LIKE ?', [$term]))
                    ->orWhereHas('indikator', fn ($q) => $q->whereRaw('LOWER(indikator) LIKE ?', [$term]));
            });
        }

        /** @var Collection<int, IdentifikasiRisikoOpdItem> $records */
        $records = $baseQuery->get();

        $items = [];
        $distinctOpdIds = [];
        $approvedMatchingOpdIds = [];
        $sudahDianalisis = 0;

        foreach ($records as $index => $record) {
            $opd = $record->dokumen?->opd;
            $opdKey = (string) ($opd?->id ?? $record->dokumen?->opd_id ?? '');
            if ($opdKey !== '') {
                $distinctOpdIds[$opdKey] = true;
            }

            /** @var PengajuanPenilaianRisiko|null $submission */
            $submission = $submissionsByOpd->get($opdKey);
            $auditStatus = $submission?->status ?? PengajuanPenilaianRisiko::STATUS_DRAFT;
            $isApproved = $auditStatus === PengajuanPenilaianRisiko::STATUS_APPROVED;
            if ($isApproved && $opdKey !== '') {
                $approvedMatchingOpdIds[$opdKey] = true;
            }

            $analisis = $record->analisis;
            $residuData = $this->formatResidu($analisis?->residual_kemungkinan, $analisis?->residual_dampak);
            if ($residuData['skor'] !== null) {
                $sudahDianalisis++;
            }

            $existingControl = $this->formatExistingControl($analisis);

            $items[] = [
                'no' => $index + 1,
                'id' => (string) $record->id,
                'opd_id' => $opdKey,
                'skpd_pengampu' => (string) ($opd?->nama ?? '-'),
                'skpd_kode' => (string) ($opd?->kode ?? '-'),
                'audit_status' => $auditStatus,
                'audit_status_label' => $this->formatAuditStatusLabel($auditStatus),
                'sasaran_strategis' => $record->resolved_sasaran !== '' ? $record->resolved_sasaran : '-',
                'indikator_kinerja' => $record->resolved_indikator !== '' ? $record->resolved_indikator : '-',
                'kategori_risiko' => (string) ($record->kategori_risiko ?: '-'),
                'uraian_risiko' => (string) ($record->pernyataan_risiko ?: '-'),
                'kode_risiko' => (string) ($record->kode_risiko ?: '-'),
                'pemilik_risiko' => (string) ($record->pemilik_risiko ?: '-'),
                'sebab_uraian' => (string) ($record->rca?->akar_penyebab ?: ($record->uraian_sebab ?: '-')),
                'sebab_sumber' => (string) ($record->rca?->jenis_penyebab ?: ($record->sumber_risiko ?: '-')),
                'sifat_risiko' => (string) ($record->sifat_risiko ?: '-'),
                'dampak_uraian' => (string) ($record->uraian_dampak ?: '-'),
                'pihak_terkena' => (string) ($record->pihak_terkena ?: '-'),
                'existing_control' => $existingControl,
                'nilai_risiko_residu' => $residuData,
            ];
        }

        $tahunPenilaian = (int) $periode->tahun_penilaian;

        return [
            'meta' => [
                'nama_pemda' => $namaPemda,
                'periode' => [
                    'id' => (string) $periode->id,
                    'nama' => (string) $periode->nama_periode,
                    'tahun_penilaian' => $tahunPenilaian,
                    'tahun_kode' => substr((string) $tahunPenilaian, -2),
                    'rentang_tahun' => $periode->rentang_tahun !== '' ? $periode->rentang_tahun : (string) $tahunPenilaian,
                ],
                'audit_filter' => $auditFilter,
                'available_periodes' => $availablePeriodes,
                'kategori_options' => $kategoriOptions,
            ],
            'summary' => [
                'total_risiko' => count($items),
                'total_opd' => count($distinctOpdIds),
                'opd_approved' => count($approvedMatchingOpdIds),
                'sudah_dianalisis' => $sudahDianalisis,
            ],
            'permissions' => [
                'can_export' => $user->hasRole('Superadmin') || $user->can('laporan_risiko_pemda.export'),
            ],
            'items' => $items,
        ];
    }

    /**
     * Mengekspor Laporan Risiko Seluruh OPD ke file Excel (.xlsx).
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportExcel(array $filters, User $user): StreamedResponse
    {
        $report = $this->getReport($filters, $user);

        return $this->excelExporter->export($report);
    }

    /**
     * @return array{ada: ?bool, ada_label: string, uraian: string, sub_unsur_spip: string, memadai: ?bool, memadai_label: string}
     */
    private function formatExistingControl(?AnalisisRisiko $analisis): array
    {
        if (! $analisis) {
            return [
                'ada' => null,
                'ada_label' => '-',
                'uraian' => '-',
                'sub_unsur_spip' => '-',
                'memadai' => null,
                'memadai_label' => '-',
            ];
        }

        $ada = $analisis->pengendalian_ada;
        $adaLabel = match ($ada) {
            true => 'Ada',
            false => 'Belum Ada',
            default => '-',
        };

        $memadai = $analisis->pengendalian_memadai;
        $memadaiLabel = match ($memadai) {
            true => 'Memadai',
            false => 'Belum Memadai',
            default => '-',
        };

        return [
            'ada' => $ada,
            'ada_label' => $adaLabel,
            'uraian' => $ada === false ? '-' : (string) ($analisis->pengendalian_uraian ?: '-'),
            'sub_unsur_spip' => $ada === false ? '-' : (string) ($analisis->subUnsur?->nama ?: '-'),
            'memadai' => $memadai,
            'memadai_label' => $ada === false ? '-' : $memadaiLabel,
        ];
    }

    /**
     * @return array{skor: ?int, zona: ?string, tingkat: ?string, display: string}
     */
    private function formatResidu(?int $kemungkinan, ?int $dampak): array
    {
        $skor = $this->skalaService->hitung($kemungkinan, $dampak);
        if ($skor === null) {
            return [
                'skor' => null,
                'zona' => null,
                'tingkat' => null,
                'display' => '-',
            ];
        }

        $zona = $this->skalaService->zona($skor);
        $tingkat = $zona ? (SkalaRisikoService::ZONA_CONFIG[$zona]['short_label'] ?? null) : null;

        return [
            'skor' => $skor,
            'zona' => $zona,
            'tingkat' => $tingkat,
            'display' => $tingkat ? sprintf('%d (%s)', $skor, $tingkat) : (string) $skor,
        ];
    }

    private function formatAuditStatusLabel(string $status): string
    {
        return match ($status) {
            PengajuanPenilaianRisiko::STATUS_APPROVED => 'Approved Inspektorat',
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_KEPALA => 'Menunggu Kepala OPD',
            PengajuanPenilaianRisiko::STATUS_REVISION_BY_KEPALA => 'Revisi Kepala OPD',
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_SUBMITTED,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW => 'Review Evaluator',
            PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR,
            PengajuanPenilaianRisiko::STATUS_REVISION_TO_OPERATOR,
            PengajuanPenilaianRisiko::STATUS_REVISION_REQUESTED => 'Revisi Evaluator',
            PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_PENGAWAS,
            PengajuanPenilaianRisiko::STATUS_IN_REVIEW_PENGAWAS => 'Review Koordinator Pengawas',
            PengajuanPenilaianRisiko::STATUS_REVISION_BY_PENGAWAS => 'Revisi Koordinator Pengawas',
            default => 'Draft',
        };
    }

    private function resolvePeriode(?int $tahun): PeriodePenilaian
    {
        if ($tahun !== null) {
            $byYear = PeriodePenilaian::where('tahun_penilaian', $tahun)->first();
            if ($byYear) {
                return $byYear;
            }
        }

        $active = PeriodePenilaian::where('status', 'aktif')->first();
        if ($active) {
            return $active;
        }

        $latest = PeriodePenilaian::orderByDesc('tahun_penilaian')->first();
        if (! $latest) {
            throw new NotFoundHttpException('Periode penilaian belum dikonfigurasi di sistem.');
        }

        return $latest;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getAvailablePeriodes(): array
    {
        return PeriodePenilaian::orderByDesc('tahun_penilaian')
            ->get()
            ->map(fn (PeriodePenilaian $periode) => [
                'id' => (string) $periode->id,
                'tahun_penilaian' => (int) $periode->tahun_penilaian,
                'nama' => (string) $periode->nama_periode,
                'rentang_tahun' => $periode->rentang_tahun !== '' ? $periode->rentang_tahun : (string) $periode->tahun_penilaian,
                'status' => (string) $periode->status,
            ])
            ->values()
            ->all();
    }
}
