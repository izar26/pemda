<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\LaporanIkuItem;
use App\Models\Risiko\LaporanIkuMonitor;
use App\Models\User;
use App\Services\Risiko\LaporanIku\LaporanIkuCapaianCalculator;
use App\Services\Risiko\LaporanIku\LaporanIkuExcelExporter;
use App\Services\Risiko\LaporanIku\LaporanIkuRiskContextResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanIkuService
{
    public const TRIWULAN_LABELS = [
        1 => 'Triwulan I',
        2 => 'Triwulan II',
        3 => 'Triwulan III',
        4 => 'Triwulan IV',
    ];

    public function __construct(
        protected LaporanIkuCapaianCalculator $calculator,
        protected LaporanIkuRiskContextResolver $riskContextResolver,
        protected LaporanIkuExcelExporter $excelExporter,
        protected KepalaOpdResolver $kepalaResolver,
    ) {}

    /**
     * Retrieve Laporan IKU monitoring data for OPD (or all accessible OPDs when opdId === 'all'), period, and quarter.
     *
     * @return array<string, mixed>
     */
    public function getLaporan(?string $opdId, ?int $tahun, int $triwulan, User $user): array
    {
        $periode = $this->riskContextResolver->resolvePeriode($tahun);
        $resolvedTriwulan = ($triwulan >= 1 && $triwulan <= 4) ? $triwulan : 1;

        if ($opdId === 'all') {
            return $this->getConsolidatedLaporan($periode, $resolvedTriwulan, $user);
        }

        $opd = $this->riskContextResolver->resolveOpd($opdId, $user);
        $bundle = $this->buildOpdIkuBundle($opd, $periode, $resolvedTriwulan);

        $kepalaResolved = $this->kepalaResolver->resolve($opd, $periode);
        $penanggungJawab = $bundle['monitor']?->penanggung_jawab
            ?: ($kepalaResolved['nama'] ?? '');
        $penanggungJawabNip = $kepalaResolved['nip'];

        $isPeriodEditable = $periode->status === 'aktif' && ! $periode->isExpired();

        return [
            'is_all_opd' => false,
            'opd' => [
                'id' => (string) $opd->id,
                'nama' => $opd->nama,
                'kode' => $opd->kode,
                'kepala' => $kepalaResolved['nama'] ?? $opd->kepala,
                'nip_kepala' => $penanggungJawabNip,
            ],
            'periode' => $this->formatPeriodePayload($periode),
            'available_periodes' => $this->getAvailablePeriodes(),
            'triwulan' => $resolvedTriwulan,
            'triwulan_label' => self::TRIWULAN_LABELS[$resolvedTriwulan],
            'penanggung_jawab' => $penanggungJawab,
            'penanggung_jawab_nip' => $penanggungJawabNip,
            'has_form_2b' => $bundle['has_form_2b'],
            'summary' => $bundle['summary'],
            'permissions' => [
                'can_edit' => $isPeriodEditable && $this->canEdit($user, $opd),
                'can_export' => $this->canExport($user),
            ],
            'items' => $bundle['rows'],
            'risk_options' => $bundle['risk_options'],
            'updated_at' => $bundle['monitor']?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getConsolidatedLaporan(PeriodePenilaian $periode, int $triwulan, User $user): array
    {
        $opds = $this->riskContextResolver->resolveTargetOpds($user);

        $allRows = [];
        $totalIku = 0;
        $ikuTercapai = 0;
        $risikoTerjadi = 0;
        $risikoTidakTerjadi = 0;
        $hasAnyForm2b = false;
        $latestUpdatedAt = null;
        $no = 1;

        foreach ($opds as $opd) {
            $bundle = $this->buildOpdIkuBundle($opd, $periode, $triwulan);
            if ($bundle['has_form_2b']) {
                $hasAnyForm2b = true;
            }
            $totalIku += $bundle['summary']['total_iku'];
            $ikuTercapai += $bundle['summary']['iku_tercapai'];
            $risikoTerjadi += $bundle['summary']['risiko_terjadi'];
            $risikoTidakTerjadi += $bundle['summary']['risiko_tidak_terjadi'];

            if ($bundle['monitor']?->updated_at && ($latestUpdatedAt === null || $bundle['monitor']->updated_at->gt($latestUpdatedAt))) {
                $latestUpdatedAt = $bundle['monitor']->updated_at;
            }

            foreach ($bundle['rows'] as $row) {
                $row['no'] = $no++;
                $allRows[] = $row;
            }
        }

        return [
            'is_all_opd' => true,
            'opd' => [
                'id' => 'all',
                'nama' => 'Semua Perangkat Daerah (OPD)',
                'kode' => '-',
                'kepala' => null,
                'nip_kepala' => null,
            ],
            'periode' => $this->formatPeriodePayload($periode),
            'available_periodes' => $this->getAvailablePeriodes(),
            'triwulan' => $triwulan,
            'triwulan_label' => self::TRIWULAN_LABELS[$triwulan],
            'penanggung_jawab' => 'Seluruh Kepala OPD',
            'penanggung_jawab_nip' => null,
            'has_form_2b' => $hasAnyForm2b,
            'summary' => [
                'total_iku' => $totalIku,
                'iku_tercapai' => $ikuTercapai,
                'risiko_terjadi' => $risikoTerjadi,
                'risiko_tidak_terjadi' => $risikoTidakTerjadi,
            ],
            'permissions' => [
                'can_edit' => false,
                'can_export' => $this->canExport($user),
            ],
            'items' => $allRows,
            'risk_options' => [],
            'updated_at' => $latestUpdatedAt?->toIso8601String(),
        ];
    }

    /**
     * Build IKU rows, summary counts, and risk options for a single OPD.
     *
     * @return array{
     *     monitor: ?LaporanIkuMonitor,
     *     has_form_2b: bool,
     *     rows: array<int, array<string, mixed>>,
     *     risk_options: array<int, array<string, mixed>>,
     *     summary: array{total_iku: int, iku_tercapai: int, risiko_terjadi: int, risiko_tidak_terjadi: int}
     * }
     */
    protected function buildOpdIkuBundle(Opd $opd, PeriodePenilaian $periode, int $resolvedTriwulan): array
    {
        $konteks2B = KonteksPenilaian::where('opd_id', $opd->id)
            ->where('periode_penilaian_id', $periode->id)
            ->with(['tujuan', 'sasarans', 'indikators.sasaran'])
            ->first();

        $monitor = LaporanIkuMonitor::with('items')
            ->where('periode_penilaian_id', $periode->id)
            ->where('opd_id', $opd->id)
            ->where('triwulan', $resolvedTriwulan)
            ->first();

        $savedItemsByIndikator = $monitor
            ? $monitor->items->keyBy(fn (LaporanIkuItem $item) => (string) $item->indikator_penilaian_id)
            : collect();

        $sasaranMap = $konteks2B
            ? $konteks2B->sasarans->pluck('sasaran', 'id')
            : collect();

        $ikuIndikators = $konteks2B
            ? $konteks2B->indikators
                ->filter(fn (IndikatorPenilaian $ind) => strtoupper((string) ($ind->jenis ?? '')) === 'IKU')
                ->values()
            : collect();

        $riskOptions = $this->riskContextResolver->getRiskOptions(
            (string) $opd->id,
            (string) $periode->id,
            (int) $periode->tahun_penilaian,
            $resolvedTriwulan
        );
        $riskByKey = collect($riskOptions)->keyBy('key');
        $autoRiskByIndikator = collect($riskOptions)
            ->filter(fn (array $opt) => $opt['source_type'] === '3b' && ! empty($opt['indikator_penilaian_id']))
            ->groupBy('indikator_penilaian_id')
            ->map(fn ($group) => $group->first());

        $rows = [];
        $ikuTercapai = 0;
        $risikoTerjadi = 0;
        $risikoTidakTerjadi = 0;

        foreach ($ikuIndikators as $idx => $ind) {
            /** @var LaporanIkuItem|null $saved */
            $saved = $savedItemsByIndikator->get((string) $ind->id);
            $target = $ind->target !== null ? (string) $ind->target : null;
            $realisasi = $saved?->realisasi;

            [$capaianPersen, $statusCapaian] = $this->calculator->computeCapaianAndStatus(
                $target,
                $realisasi,
                $saved?->capaian_persen,
                $saved?->status_capaian
            );

            if ($capaianPersen !== null && $capaianPersen >= 100.0) {
                $ikuTercapai++;
            }

            $riskSourceType = $saved?->risk_source_type;
            $riskItemId = $riskSourceType === '3b'
                ? ($saved?->risiko_opd_item_id ? (string) $saved->risiko_opd_item_id : null)
                : ($riskSourceType === '3c'
                    ? ($saved?->risiko_operasional_item_id ? (string) $saved->risiko_operasional_item_id : null)
                    : null);

            $isAutoLinkedRisk = false;
            if ($saved === null) {
                $autoRisk = $autoRiskByIndikator->get((string) $ind->id);
                if (is_array($autoRisk)) {
                    $riskSourceType = $autoRisk['source_type'];
                    $riskItemId = $autoRisk['risk_item_id'];
                    $isAutoLinkedRisk = true;
                }
            }

            $riskOption = ($riskSourceType && $riskItemId)
                ? $riskByKey->get("{$riskSourceType}:{$riskItemId}")
                : null;

            $hasForm10QuarterEvent = (bool) ($riskOption['has_form10_quarter_event'] ?? false);
            $keterjadianSource = null;

            if ($hasForm10QuarterEvent) {
                $keterjadian = 'ya';
                $uraianKeterjadian = $riskOption['default_uraian_keterjadian'] ?? $saved?->uraian_keterjadian;
                $keterjadianSource = 'form_10';
            } elseif ($saved?->keterjadian_risiko !== null) {
                $keterjadian = $saved->keterjadian_risiko;
                $uraianKeterjadian = $saved->uraian_keterjadian;
            } elseif (($riskOption['default_keterjadian'] ?? null) === 'tidak') {
                $keterjadian = 'tidak';
                $uraianKeterjadian = $saved?->uraian_keterjadian;
                $keterjadianSource = 'form_10_nihil';
            } else {
                $keterjadian = null;
                $uraianKeterjadian = $saved?->uraian_keterjadian;
            }

            if ($keterjadian === 'ya') {
                $risikoTerjadi++;
            } elseif ($keterjadian === 'tidak') {
                $risikoTidakTerjadi++;
            }

            $rows[] = [
                'no' => $idx + 1,
                'opd_id' => (string) $opd->id,
                'opd_nama' => $opd->nama,
                'opd_kode' => $opd->kode,
                'indikator_penilaian_id' => (string) $ind->id,
                'sasaran_penilaian_id' => (string) $ind->sasaran_penilaian_id,
                'sasaran' => $ind->sasaran?->sasaran ?? ($sasaranMap[(string) $ind->sasaran_penilaian_id] ?? '-'),
                'indikator' => $ind->indikator,
                'kode_indikator' => $ind->kode_indikator,
                'satuan' => $ind->satuan,
                'target' => $target,
                'realisasi' => $realisasi,
                'capaian_persen' => $capaianPersen ?? 0.0,
                'has_capaian' => $capaianPersen !== null,
                'status_capaian' => $statusCapaian,
                'hambatan' => $saved?->hambatan,
                'risk_source_type' => $riskSourceType,
                'risk_item_id' => $riskItemId,
                'is_auto_linked_risk' => $isAutoLinkedRisk,
                'risiko_teridentifikasi' => $riskOption['label'] ?? $saved?->risiko_teridentifikasi,
                'keterjadian_risiko' => $keterjadian,
                'keterjadian_source' => $keterjadianSource,
                'uraian_keterjadian' => $uraianKeterjadian,
                'dampak_iku' => $riskOption['default_dampak'] ?? $saved?->dampak_iku,
                'pengendalian_dilaksanakan' => $riskOption['default_pengendalian'] ?? $saved?->pengendalian_dilaksanakan,
                'rencana_tindak_lanjut' => $riskOption['default_rencana_tindak_lanjut'] ?? $saved?->rencana_tindak_lanjut,
                'pic_batas_waktu' => $riskOption['default_pic_batas_waktu'] ?? $saved?->pic_batas_waktu,
                'source_locks' => [
                    'keterjadian' => $hasForm10QuarterEvent,
                    'dampak_iku' => ($riskOption['default_dampak'] ?? null) !== null,
                    'pengendalian_dilaksanakan' => ($riskOption['default_pengendalian'] ?? null) !== null,
                    'rencana_tindak_lanjut' => ($riskOption['default_rencana_tindak_lanjut'] ?? null) !== null,
                    'pic_batas_waktu' => ($riskOption['default_pic_batas_waktu'] ?? null) !== null,
                ],
            ];
        }

        return [
            'monitor' => $monitor,
            'has_form_2b' => $konteks2B !== null,
            'rows' => $rows,
            'risk_options' => $riskOptions,
            'summary' => [
                'total_iku' => count($rows),
                'iku_tercapai' => $ikuTercapai,
                'risiko_terjadi' => $risikoTerjadi,
                'risiko_tidak_terjadi' => $risikoTidakTerjadi,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatPeriodePayload(PeriodePenilaian $periode): array
    {
        return [
            'id' => (string) $periode->id,
            'nama' => $periode->nama_periode,
            'tahun' => $periode->tahun_penilaian,
            'rentang_tahun' => "{$periode->tahun_mulai} - {$periode->tahun_akhir}",
            'status' => (string) $periode->status,
            'fase_waktu' => $periode->resolveTimePhase(),
            'is_masa_toleransi' => $periode->isInTolerance(),
            'is_kadaluarsa' => $periode->isExpired(),
            'batas_akhir_efektif' => $periode->getEffectiveEndDate()?->format('Y-m-d'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function getAvailablePeriodes(): array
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

    /**
     * Save or update quarterly Laporan IKU monitoring rows.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(array $data, User $user): array
    {
        $opd = $this->riskContextResolver->resolveOpd($data['opd_id'] ?? null, $user);
        if (! $this->canEdit($user, $opd)) {
            throw new AuthorizationException('Anda hanya memiliki akses lihat (read-only) untuk Laporan IKU ini.');
        }

        $periode = $this->riskContextResolver->resolvePeriode(isset($data['tahun']) ? (int) $data['tahun'] : null);
        $triwulan = (int) $data['triwulan'];

        $konteks2B = KonteksPenilaian::where('opd_id', $opd->id)
            ->where('periode_penilaian_id', $periode->id)
            ->with(['indikators'])
            ->first();

        $allowedIndikators = $konteks2B
            ? $konteks2B->indikators
                ->filter(fn (IndikatorPenilaian $ind) => strtoupper((string) ($ind->jenis ?? '')) === 'IKU')
                ->keyBy(fn (IndikatorPenilaian $ind) => (string) $ind->id)
            : collect();

        $riskOptionsByKey = collect($this->riskContextResolver->getRiskOptions(
            (string) $opd->id,
            (string) $periode->id,
            (int) $periode->tahun_penilaian,
            $triwulan
        ))->keyBy('key');

        foreach ($data['items'] as $index => $item) {
            $indikatorId = (string) $item['indikator_penilaian_id'];
            if (! $allowedIndikators->has($indikatorId)) {
                throw ValidationException::withMessages([
                    "items.{$index}.indikator_penilaian_id" => 'Indikator Kinerja Utama (IKU) tidak termasuk pada Form 2B OPD dan periode aktif ini.',
                ]);
            }

            $riskSourceType = $item['risk_source_type'] ?? null;
            $riskItemId = $item['risk_item_id'] ?? null;
            if ($riskSourceType && $riskItemId && ! $riskOptionsByKey->has("{$riskSourceType}:{$riskItemId}")) {
                throw ValidationException::withMessages([
                    "items.{$index}.risk_item_id" => 'Risiko teridentifikasi yang dipilih bukan milik OPD atau periode penilaian aktif ini.',
                ]);
            }
        }

        DB::transaction(function () use ($periode, $opd, $triwulan, $data, $user, $allowedIndikators, $riskOptionsByKey) {
            $monitor = LaporanIkuMonitor::firstOrNew([
                'periode_penilaian_id' => $periode->id,
                'opd_id' => $opd->id,
                'triwulan' => $triwulan,
            ]);

            if (! $monitor->exists) {
                $monitor->created_by = $user->id;
            }
            $resolvedPenanggungJawab = $this->calculator->cleanText($data['penanggung_jawab'] ?? null);
            if ($resolvedPenanggungJawab === null) {
                $kepalaResolved = $this->kepalaResolver->resolve($opd, $periode);
                $resolvedPenanggungJawab = $this->calculator->cleanText($kepalaResolved['nama']);
            }
            $monitor->penanggung_jawab = $resolvedPenanggungJawab;
            $monitor->updated_by = $user->id;
            $monitor->save();

            $submittedIndikatorIds = [];

            foreach (array_values($data['items']) as $idx => $itemData) {
                $indikatorId = (string) $itemData['indikator_penilaian_id'];
                /** @var IndikatorPenilaian $indikatorModel */
                $indikatorModel = $allowedIndikators->get($indikatorId);
                $submittedIndikatorIds[] = $indikatorId;

                $realisasi = $this->calculator->cleanText($itemData['realisasi'] ?? null);
                $manualCapaian = isset($itemData['capaian_persen']) && $itemData['capaian_persen'] !== ''
                    ? (float) $itemData['capaian_persen']
                    : null;

                [$capaianPersen, $statusCapaian] = $this->calculator->computeCapaianAndStatus(
                    $indikatorModel->target !== null ? (string) $indikatorModel->target : null,
                    $realisasi,
                    $manualCapaian,
                    $this->calculator->cleanText($itemData['status_capaian'] ?? null)
                );

                $riskSourceType = $this->calculator->cleanText($itemData['risk_source_type'] ?? null);
                $riskItemId = $this->calculator->cleanText($itemData['risk_item_id'] ?? null);
                $selectedRisk = ($riskSourceType && $riskItemId)
                    ? $riskOptionsByKey->get("{$riskSourceType}:{$riskItemId}")
                    : null;

                $risikoText = ($selectedRisk['label'] ?? null)
                    ?? $this->calculator->cleanText($itemData['risiko_teridentifikasi'] ?? null);

                // Hybrid rule: authoritative Pengelolaan Risiko fields always sync; manual input is kept only when source is empty.
                $hasForm10Event = (bool) ($selectedRisk['has_form10_quarter_event'] ?? false);
                $keterjadian = $hasForm10Event
                    ? 'ya'
                    : $this->calculator->cleanText($itemData['keterjadian_risiko'] ?? null);
                $uraianKeterjadian = $hasForm10Event
                    ? ($selectedRisk['default_uraian_keterjadian'] ?? $this->calculator->cleanText($itemData['uraian_keterjadian'] ?? null))
                    : $this->calculator->cleanText($itemData['uraian_keterjadian'] ?? null);

                $dampakIku = ($selectedRisk['default_dampak'] ?? null)
                    ?? $this->calculator->cleanText($itemData['dampak_iku'] ?? null);
                $pengendalianDilaksanakan = ($selectedRisk['default_pengendalian'] ?? null)
                    ?? $this->calculator->cleanText($itemData['pengendalian_dilaksanakan'] ?? null);
                $rencanaTindakLanjut = ($selectedRisk['default_rencana_tindak_lanjut'] ?? null)
                    ?? $this->calculator->cleanText($itemData['rencana_tindak_lanjut'] ?? null);
                $picBatasWaktu = ($selectedRisk['default_pic_batas_waktu'] ?? null)
                    ?? $this->calculator->cleanText($itemData['pic_batas_waktu'] ?? null);

                LaporanIkuItem::updateOrCreate(
                    [
                        'laporan_iku_monitor_id' => $monitor->id,
                        'indikator_penilaian_id' => $indikatorId,
                    ],
                    [
                        'urutan' => $idx + 1,
                        'realisasi' => $realisasi,
                        'capaian_persen' => $capaianPersen,
                        'status_capaian' => $statusCapaian,
                        'hambatan' => $this->calculator->cleanText($itemData['hambatan'] ?? null),
                        'risk_source_type' => $riskSourceType,
                        'risiko_opd_item_id' => $riskSourceType === '3b' ? $riskItemId : null,
                        'risiko_operasional_item_id' => $riskSourceType === '3c' ? $riskItemId : null,
                        'risiko_teridentifikasi' => $risikoText,
                        'keterjadian_risiko' => $keterjadian,
                        'uraian_keterjadian' => $uraianKeterjadian,
                        'dampak_iku' => $dampakIku,
                        'pengendalian_dilaksanakan' => $pengendalianDilaksanakan,
                        'rencana_tindak_lanjut' => $rencanaTindakLanjut,
                        'pic_batas_waktu' => $picBatasWaktu,
                    ]
                );
            }

            if ($submittedIndikatorIds !== []) {
                LaporanIkuItem::where('laporan_iku_monitor_id', $monitor->id)
                    ->whereNotIn('indikator_penilaian_id', $submittedIndikatorIds)
                    ->delete();
            }
        });

        return $this->getLaporan((string) $opd->id, (int) $periode->tahun_penilaian, $triwulan, $user);
    }

    public function exportExcel(?string $opdId, ?int $tahun, int $triwulan, User $user): StreamedResponse
    {
        if (! $this->canExport($user)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengekspor Laporan IKU.');
        }

        $report = $this->getLaporan($opdId, $tahun, $triwulan, $user);

        return $this->excelExporter->export($report);
    }

    public function canEdit(User $user, Opd $opd): bool
    {
        if ($user->hasRole(['Superadmin', 'Admin Office'])) {
            return true;
        }

        if (! ($user->can('laporan_iku.edit') || $user->hasRole(['Operator OPD', 'OPD']))) {
            return false;
        }

        if ($user->isRestrictedToOpd()) {
            return (string) $user->opd_id === (string) $opd->id
                && ! ($user->hasRole(['Executive', 'Kepala OPD']) && ! $user->hasRole(['Operator OPD', 'OPD']));
        }

        return ! $user->isScopedAuditor()
            && ! $user->hasRole(['Koordinator Pengawas', 'Inspektorat', 'Bapperida', 'Executive']);
    }

    public function canExport(User $user): bool
    {
        return $user->can('laporan_iku.export')
            || $user->can('laporan_iku.view')
            || $user->hasRole([
                'Superadmin',
                'Administrator',
                'Admin Office',
                'Inspektorat',
                'Koordinator Pengawas',
                'Evaluator / Reviewer',
                'Auditor',
                'Bapperida',
                'Executive',
                'Kepala OPD',
                'Operator OPD',
                'OPD',
            ]);
    }
}
