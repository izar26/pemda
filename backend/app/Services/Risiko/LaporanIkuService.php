<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\LaporanIkuItem;
use App\Models\Risiko\LaporanIkuMonitor;
use App\Models\Risiko\StatusKejadianRisikoOpd;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderStyle;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LaporanIkuService
{
    public const TRIWULAN_LABELS = [
        1 => 'Triwulan I',
        2 => 'Triwulan II',
        3 => 'Triwulan III',
        4 => 'Triwulan IV',
    ];

    /**
     * Retrieve Laporan IKU monitoring data for OPD, period, and quarter.
     *
     * @return array<string, mixed>
     */
    public function getLaporan(?string $opdId, ?int $tahun, int $triwulan, User $user): array
    {
        $opd = $this->resolveOpd($opdId, $user);
        $periode = $this->resolvePeriode($tahun);
        $resolvedTriwulan = ($triwulan >= 1 && $triwulan <= 4) ? $triwulan : 1;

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

        $riskOptions = $this->getRiskOptions(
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

            [$capaianPersen, $statusCapaian] = $this->computeCapaianAndStatus(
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

            $dampakIku = $riskOption['default_dampak'] ?? $saved?->dampak_iku;
            $pengendalianDilaksanakan = $riskOption['default_pengendalian'] ?? $saved?->pengendalian_dilaksanakan;
            $rencanaTindakLanjut = $riskOption['default_rencana_tindak_lanjut'] ?? $saved?->rencana_tindak_lanjut;
            $picBatasWaktu = $riskOption['default_pic_batas_waktu'] ?? $saved?->pic_batas_waktu;

            $rows[] = [
                'no' => $idx + 1,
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
                'dampak_iku' => $dampakIku,
                'pengendalian_dilaksanakan' => $pengendalianDilaksanakan,
                'rencana_tindak_lanjut' => $rencanaTindakLanjut,
                'pic_batas_waktu' => $picBatasWaktu,
                'source_locks' => [
                    'keterjadian' => $hasForm10QuarterEvent,
                    'dampak_iku' => ($riskOption['default_dampak'] ?? null) !== null,
                    'pengendalian_dilaksanakan' => ($riskOption['default_pengendalian'] ?? null) !== null,
                    'rencana_tindak_lanjut' => ($riskOption['default_rencana_tindak_lanjut'] ?? null) !== null,
                    'pic_batas_waktu' => ($riskOption['default_pic_batas_waktu'] ?? null) !== null,
                ],
            ];
        }

        $kepalaUser = User::where('opd_id', $opd->id)
            ->where('jabatan', 'Kepala OPD')
            ->first();
        $penanggungJawab = $monitor?->penanggung_jawab
            ?: ($kepalaUser?->name ?? $opd->kepala ?? '');

        return [
            'opd' => [
                'id' => (string) $opd->id,
                'nama' => $opd->nama,
                'kode' => $opd->kode,
                'kepala' => $opd->kepala,
            ],
            'periode' => [
                'id' => (string) $periode->id,
                'nama' => $periode->nama_periode,
                'tahun' => $periode->tahun_penilaian,
                'rentang_tahun' => "{$periode->tahun_mulai} - {$periode->tahun_akhir}",
            ],
            'triwulan' => $resolvedTriwulan,
            'triwulan_label' => self::TRIWULAN_LABELS[$resolvedTriwulan],
            'penanggung_jawab' => $penanggungJawab,
            'has_form_2b' => $konteks2B !== null,
            'summary' => [
                'total_iku' => count($rows),
                'iku_tercapai' => $ikuTercapai,
                'risiko_terjadi' => $risikoTerjadi,
                'risiko_tidak_terjadi' => $risikoTidakTerjadi,
            ],
            'permissions' => [
                'can_edit' => $this->canEdit($user, $opd),
                'can_export' => $this->canExport($user),
            ],
            'items' => $rows,
            'risk_options' => $riskOptions,
            'updated_at' => $monitor?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Save or update quarterly Laporan IKU monitoring rows.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(array $data, User $user): array
    {
        $opd = $this->resolveOpd($data['opd_id'] ?? null, $user);
        if (! $this->canEdit($user, $opd)) {
            throw new AuthorizationException('Anda hanya memiliki akses lihat (read-only) untuk Laporan IKU ini.');
        }

        $periode = $this->resolvePeriode(isset($data['tahun']) ? (int) $data['tahun'] : null);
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

        $riskOptionsByKey = collect($this->getRiskOptions(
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
            $resolvedPenanggungJawab = $this->cleanText($data['penanggung_jawab'] ?? null);
            if ($resolvedPenanggungJawab === null) {
                $kepalaUser = User::where('opd_id', $opd->id)
                    ->where('jabatan', 'Kepala OPD')
                    ->first();
                $resolvedPenanggungJawab = $this->cleanText($kepalaUser?->name ?? $opd->kepala);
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

                $realisasi = $this->cleanText($itemData['realisasi'] ?? null);
                $manualCapaian = isset($itemData['capaian_persen']) && $itemData['capaian_persen'] !== ''
                    ? (float) $itemData['capaian_persen']
                    : null;

                [$capaianPersen, $statusCapaian] = $this->computeCapaianAndStatus(
                    $indikatorModel->target !== null ? (string) $indikatorModel->target : null,
                    $realisasi,
                    $manualCapaian,
                    $this->cleanText($itemData['status_capaian'] ?? null)
                );

                $riskSourceType = $this->cleanText($itemData['risk_source_type'] ?? null);
                $riskItemId = $this->cleanText($itemData['risk_item_id'] ?? null);
                $selectedRisk = ($riskSourceType && $riskItemId)
                    ? $riskOptionsByKey->get("{$riskSourceType}:{$riskItemId}")
                    : null;

                $risikoText = ($selectedRisk['label'] ?? null)
                    ?? $this->cleanText($itemData['risiko_teridentifikasi'] ?? null);

                // Hybrid rule: authoritative Pengelolaan Risiko fields always sync; manual input is kept only when source is empty.
                $hasForm10Event = (bool) ($selectedRisk['has_form10_quarter_event'] ?? false);
                $keterjadian = $hasForm10Event
                    ? 'ya'
                    : $this->cleanText($itemData['keterjadian_risiko'] ?? null);
                $uraianKeterjadian = $hasForm10Event
                    ? ($selectedRisk['default_uraian_keterjadian'] ?? $this->cleanText($itemData['uraian_keterjadian'] ?? null))
                    : $this->cleanText($itemData['uraian_keterjadian'] ?? null);

                $dampakIku = ($selectedRisk['default_dampak'] ?? null)
                    ?? $this->cleanText($itemData['dampak_iku'] ?? null);
                $pengendalianDilaksanakan = ($selectedRisk['default_pengendalian'] ?? null)
                    ?? $this->cleanText($itemData['pengendalian_dilaksanakan'] ?? null);
                $rencanaTindakLanjut = ($selectedRisk['default_rencana_tindak_lanjut'] ?? null)
                    ?? $this->cleanText($itemData['rencana_tindak_lanjut'] ?? null);
                $picBatasWaktu = ($selectedRisk['default_pic_batas_waktu'] ?? null)
                    ?? $this->cleanText($itemData['pic_batas_waktu'] ?? null);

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
                        'hambatan' => $this->cleanText($itemData['hambatan'] ?? null),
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

    /**
     * Export Laporan IKU (matching the 16-column Pemantauan Manajemen Risiko template).
     */
    public function exportExcel(?string $opdId, ?int $tahun, int $triwulan, User $user): StreamedResponse
    {
        if (! $this->canExport($user)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengekspor Laporan IKU.');
        }

        $report = $this->getLaporan($opdId, $tahun, $triwulan, $user);
        $opdNama = (string) ($report['opd']['nama'] ?? 'OPD');
        $tahunVal = (string) ($report['periode']['tahun'] ?? date('Y'));
        $triwulanVal = (int) $report['triwulan'];
        $cleanOpd = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $opdNama);
        $filename = sprintf('Laporan_IKU_%s_%s_TW%d_%s.xlsx', $cleanOpd, $tahunVal, $triwulanVal, date('Ymd_His'));

        return new StreamedResponse(function () use ($report) {
            $options = new Options;
            $widths = [6, 26, 32, 13, 14, 14, 15, 18, 28, 30, 18, 32, 28, 30, 30, 24];
            foreach ($widths as $colIdx => $width) {
                $options->setColumnWidth((float) $width, $colIdx + 1);
            }

            // Merge layout aligned with Format_IKU_MR.xlsx (0-based cols, 1-based rows)
            $options->mergeCells(0, 1, 15, 1);   // A1:P1 Title
            $options->mergeCells(0, 3, 1, 3);    // A3:B3 OPD Label
            $options->mergeCells(3, 3, 5, 3);    // D3:F3 OPD Value
            $options->mergeCells(6, 3, 7, 3);    // G3:H3 Periode Label
            $options->mergeCells(8, 3, 10, 3);   // I3:K3 Periode Value
            $options->mergeCells(11, 3, 12, 3);  // L3:M3 Penanggung Jawab Label
            $options->mergeCells(13, 3, 15, 3);  // N3:P3 Penanggung Jawab Value
            $options->mergeCells(6, 4, 7, 4);    // G4:H4 Triwulan Label
            $options->mergeCells(8, 4, 10, 4);   // I4:K4 Triwulan Value

            // Row 6: 4 KPI boxes
            $options->mergeCells(0, 6, 1, 6);    // A6:B6 Total IKU Label
            $options->mergeCells(2, 6, 3, 6);    // C6:D6 Total IKU Value
            $options->mergeCells(4, 6, 5, 6);    // E6:F6 IKU Tercapai Label
            $options->mergeCells(6, 6, 7, 6);    // G6:H6 IKU Tercapai Value
            $options->mergeCells(8, 6, 9, 6);    // I6:J6 Risiko Terjadi Label
            $options->mergeCells(10, 6, 11, 6);  // K6:L6 Risiko Terjadi Value
            $options->mergeCells(13, 6, 15, 6);  // N6:P6 Risiko Tidak Terjadi Value

            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Laporan Manajemen Risiko');

            $cellBorder = new Border(
                new BorderPart(BorderName::LEFT, '94A3B8', BorderWidth::THIN, BorderStyle::SOLID),
                new BorderPart(BorderName::RIGHT, '94A3B8', BorderWidth::THIN, BorderStyle::SOLID),
                new BorderPart(BorderName::TOP, '94A3B8', BorderWidth::THIN, BorderStyle::SOLID),
                new BorderPart(BorderName::BOTTOM, '94A3B8', BorderWidth::THIN, BorderStyle::SOLID)
            );
            $headerBorder = new Border(
                new BorderPart(BorderName::LEFT, '1E3A5F', BorderWidth::THIN, BorderStyle::SOLID),
                new BorderPart(BorderName::RIGHT, '1E3A5F', BorderWidth::THIN, BorderStyle::SOLID),
                new BorderPart(BorderName::TOP, '1E3A5F', BorderWidth::THIN, BorderStyle::SOLID),
                new BorderPart(BorderName::BOTTOM, '1E3A5F', BorderWidth::THIN, BorderStyle::SOLID)
            );

            $titleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(14)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $metaLabelStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(30, 41, 59))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $metaColonStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);

            $metaValueStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true);

            $kpiBaseLabelStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            $kpiValueStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(12)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withBorder($cellBorder);

            $tableHeaderStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(10)
                ->withFontColor(Color::WHITE)
                ->withBackgroundColor(Color::rgb(30, 58, 95))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
                ->withShouldWrapText(true)
                ->withBorder($headerBorder);

            $dataLeftStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::LEFT)
                ->withCellVerticalAlignment(CellVerticalAlignment::TOP)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            $dataCenterStyle = (new Style)
                ->withFontSize(10)
                ->withFontColor(Color::rgb(15, 23, 42))
                ->withCellAlignment(CellAlignment::CENTER)
                ->withCellVerticalAlignment(CellVerticalAlignment::TOP)
                ->withShouldWrapText(true)
                ->withBorder($cellBorder);

            // Row 1: Title
            $writer->addRow($this->styledRow(
                array_merge(['LAPORAN HASIL PEMANTAUAN MANAJEMEN RISIKO'], array_fill(0, 15, '')),
                $titleStyle,
                30.0
            ));

            // Row 2: Spacer
            $writer->addRow(new Row([], 10.0));

            // Row 3: Metadata bar line 1
            $opdText = (string) ($report['opd']['nama'] ?? '-');
            $periodeText = ': '.($report['periode']['nama'] ?? (string) ($report['periode']['tahun'] ?? '-'));
            $pjText = ': '.($report['penanggung_jawab'] ?: '-');
            $twText = ': '.($report['triwulan_label'] ?? "Triwulan {$report['triwulan']}");

            $writer->addRow(new Row([
                Cell::fromValue('Perangkat Daerah / Unit Kerja', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue(':', $metaColonStyle),
                Cell::fromValue($opdText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('Periode Pelaporan', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue($periodeText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('Penanggung Jawab', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue($pjText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
            ], 22.0));

            // Row 4: Metadata bar line 2
            $writer->addRow(new Row([
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue(''),
                Cell::fromValue('Triwulan', $metaLabelStyle),
                Cell::fromValue('', $metaLabelStyle),
                Cell::fromValue($twText, $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
                Cell::fromValue('', $metaValueStyle),
            ], 22.0));

            // Row 5: Spacer
            $writer->addRow(new Row([], 10.0));

            // Row 6: 4 KPI summary boxes
            $summary = $report['summary'];
            $kpiSlate = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(241, 245, 249));
            $kpiGreen = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(236, 253, 245));
            $kpiRose = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(255, 241, 242));
            $kpiBlue = $kpiBaseLabelStyle->withBackgroundColor(Color::rgb(239, 246, 255));

            $writer->addRow(new Row([
                Cell::fromValue('Jumlah IKU dipantau', $kpiSlate),
                Cell::fromValue('', $kpiSlate),
                Cell::fromValue((int) ($summary['total_iku'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('IKU tercapai (≥100%)', $kpiGreen),
                Cell::fromValue('', $kpiGreen),
                Cell::fromValue((int) ($summary['iku_tercapai'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('Risiko terjadi', $kpiRose),
                Cell::fromValue('', $kpiRose),
                Cell::fromValue((int) ($summary['risiko_terjadi'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('Risiko tidak terjadi', $kpiBlue),
                Cell::fromValue((int) ($summary['risiko_tidak_terjadi'] ?? 0), $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
                Cell::fromValue('', $kpiValueStyle),
            ], 30.0));

            // Row 7: Spacer
            $writer->addRow(new Row([], 10.0));

            // Row 8: Table Headers
            $headers = [
                'No.',
                'Sasaran Perangkat Daerah',
                'Indikator Kinerja Utama (IKU)',
                'Satuan',
                'Target',
                'Realisasi',
                'Capaian IKU (%)',
                'Status Capaian',
                'Hambatan/Kendala Pencapaian',
                'Risiko Teridentifikasi',
                'Keterjadian Risiko? (Ya/Tidak)',
                'Uraian Keterjadian Risiko / Kondisi Aktual',
                'Dampak terhadap IKU/Tujuan',
                'Pengendalian/Mitigasi yang Dilaksanakan',
                'Rencana Tindak Lanjut',
                'PIC dan Batas Waktu',
            ];
            $writer->addRow($this->styledRow($headers, $tableHeaderStyle, 54.0));

            $centerCols = [0, 3, 4, 5, 6, 7, 10];
            $buildDataRow = function (array $vals) use ($centerCols, $dataCenterStyle, $dataLeftStyle): Row {
                $cells = [];
                foreach ($vals as $colIdx => $val) {
                    $style = in_array($colIdx, $centerCols, true) ? $dataCenterStyle : $dataLeftStyle;
                    $cells[] = Cell::fromValue($val, $style);
                }

                return new Row($cells);
            };

            if (empty($report['items'])) {
                $writer->addRow($buildDataRow(['1', 'Belum ada IKU pada Form 2B OPD periode ini', '-', '-', '-', '-', '0%', '-', '-', '-', '-', '-', '-', '-', '-', '-']));
            } else {
                foreach ($report['items'] as $item) {
                    $keterjadianLabel = match ($item['keterjadian_risiko'] ?? null) {
                        'ya' => 'Ya',
                        'tidak' => 'Tidak',
                        default => '-',
                    };
                    $capaianText = $item['has_capaian']
                        ? rtrim(rtrim(number_format((float) $item['capaian_persen'], 2, '.', ''), '0'), '.').'%'
                        : '0%';

                    $writer->addRow($buildDataRow([
                        $item['no'],
                        $item['sasaran'] ?? '-',
                        $item['indikator'] ?? '-',
                        $item['satuan'] ?? '-',
                        $item['target'] ?? '-',
                        $item['realisasi'] ?? '-',
                        $capaianText,
                        $item['status_capaian'] ?? '-',
                        $item['hambatan'] ?? '-',
                        $item['risiko_teridentifikasi'] ?? '-',
                        $keterjadianLabel,
                        $item['uraian_keterjadian'] ?? '-',
                        $item['dampak_iku'] ?? '-',
                        $item['pengendalian_dilaksanakan'] ?? '-',
                        $item['rencana_tindak_lanjut'] ?? '-',
                        $item['pic_batas_waktu'] ?? '-',
                    ]));
                }
            }

            $writer->close();
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => sprintf('attachment; filename="%s"; filename*=UTF-8\'\'%s', $filename, rawurlencode($filename)),
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            'Pragma' => 'public',
        ]);
    }

    /**
     * Collect all identified risks (Form 3B & 3C) for OPD & Period with prefill metadata and Form 10 quarter events.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getRiskOptions(string $opdId, string $periodeId, int $tahun, int $triwulan): array
    {
        [$kejadianByRiskKey, $isForm10Nihil] = $this->getForm10QuarterContext($opdId, $periodeId, $tahun, $triwulan);

        $sources = [
            ['3b', 'identifikasi_risiko_opd_items', 'identifikasi_risiko_opds', 'identifikasi_risiko_opd_id', 'identifikasi_risiko_opd_item_id', 'risiko_opd_item_id', 'i.indikator_penilaian_id'],
            ['3c', 'identifikasi_risiko_opd_operasional_items', 'identifikasi_risiko_opd_operasionals', 'identifikasi_risiko_opd_operasional_id', 'identifikasi_risiko_opd_operasional_item_id', 'risiko_operasional_item_id', DB::raw('NULL as indikator_penilaian_id')],
        ];

        $collected = collect();
        foreach ($sources as [$sourceType, $itemTable, $docTable, $docKey, $rcaKey, $analysisKey, $indikatorSelect]) {
            $rows = DB::table("{$itemTable} as i")
                ->join("{$docTable} as d", 'd.id', '=', "i.{$docKey}")
                ->leftJoin('root_cause_analyses as r', "r.{$rcaKey}", '=', 'i.id')
                ->leftJoin('analisis_risikos as a', "a.{$analysisKey}", '=', 'i.id')
                ->leftJoin('tindak_pengendalian_risikos as t', 't.analisis_risiko_id', '=', 'a.id')
                ->leftJoin('pemantauan_pengendalian_risikos as p', 'p.analisis_risiko_id', '=', 'a.id')
                ->where('d.opd_id', $opdId)
                ->where('d.periode_penilaian_id', $periodeId)
                ->select(
                    'i.id',
                    'i.kode_risiko',
                    'i.pernyataan_risiko',
                    'i.uraian_dampak',
                    'i.pemilik_risiko',
                    'i.urutan',
                    $indikatorSelect,
                    'r.kegiatan_pengendalian as rca_pengendalian',
                    'a.pengendalian_uraian',
                    'a.rencana_tindak',
                    't.celah_pengendalian',
                    't.penanggung_jawab as tindak_pic',
                    't.target_waktu',
                    'p.bentuk_pemantauan',
                    'p.penanggung_jawab_pemantauan',
                    'p.rencana_waktu_pemantauan'
                )
                ->orderBy('i.urutan')
                ->get()
                ->map(fn (object $row) => $this->formatRiskOption($row, $sourceType, $kejadianByRiskKey, $isForm10Nihil));

            $collected = $collected->concat($rows);
        }

        return $collected->values()->all();
    }

    /**
     * Load Form 10 incidents falling inside the active quarter plus Form 10 Nihil confirmation.
     *
     * @return array{0: array<string, array<int, object>>, 1: bool}
     */
    private function getForm10QuarterContext(string $opdId, string $periodeId, int $tahun, int $triwulan): array
    {
        $startMonth = (($triwulan - 1) * 3) + 1;
        $endMonth = $startMonth + 2;
        $startDate = sprintf('%04d-%02d-01', $tahun, $startMonth);
        $endDate = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $tahun, $endMonth)));

        $events = DB::table('pencatatan_kejadian_risikos')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->whereIn('source_type', ['3b', '3c'])
            ->whereBetween('tanggal_kejadian', [$startDate, $endDate])
            ->orderBy('tanggal_kejadian')
            ->orderBy('created_at')
            ->get();

        $grouped = [];
        foreach ($events as $event) {
            $itemId = $event->source_type === '3b'
                ? $event->identifikasi_risiko_opd_item_id
                : $event->identifikasi_risiko_opd_operasional_item_id;
            if (! $itemId) {
                continue;
            }
            $grouped["{$event->source_type}:{$itemId}"][] = $event;
        }

        $isNihil = (bool) (StatusKejadianRisikoOpd::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->value('is_nihil') ?? false);

        return [$grouped, $isNihil];
    }

    /**
     * @param  array<string, array<int, object>>  $kejadianByRiskKey
     * @return array<string, mixed>
     */
    private function formatRiskOption(object $row, string $sourceType, array $kejadianByRiskKey, bool $isForm10Nihil): array
    {
        $id = (string) $row->id;
        $key = "{$sourceType}:{$id}";
        $kode = trim((string) ($row->kode_risiko ?? ''));
        $pernyataan = trim((string) ($row->pernyataan_risiko ?? ''));
        $label = $kode !== '' ? "[{$kode}] {$pernyataan}" : $pernyataan;

        $pengendalian = $this->firstNonEmpty([
            $row->bentuk_pemantauan ?? null,
            $row->pengendalian_uraian ?? null,
            $row->rca_pengendalian ?? null,
        ]);

        $rtl = $this->firstNonEmpty([
            $row->rencana_tindak ?? null,
            $row->celah_pengendalian ?? null,
        ]);

        $pic = $this->firstNonEmpty([
            $row->tindak_pic ?? null,
            $row->penanggung_jawab_pemantauan ?? null,
            $row->pemilik_risiko ?? null,
        ]);
        $waktu = $this->firstNonEmpty([
            $row->target_waktu ?? null,
            $row->rencana_waktu_pemantauan ?? null,
        ]);

        $picWaktu = match (true) {
            $pic !== null && $waktu !== null => "{$pic} ({$waktu})",
            $pic !== null => $pic,
            $waktu !== null => $waktu,
            default => null,
        };

        $quarterEvents = $kejadianByRiskKey[$key] ?? [];
        $hasQuarterEvents = $quarterEvents !== [];
        $defaultKeterjadian = $hasQuarterEvents ? 'ya' : ($isForm10Nihil ? 'tidak' : null);
        $defaultUraianKeterjadian = $hasQuarterEvents
            ? $this->formatForm10Summaries($quarterEvents)
            : null;

        return [
            'key' => $key,
            'source_type' => $sourceType,
            'risk_item_id' => $id,
            'indikator_penilaian_id' => $row->indikator_penilaian_id ? (string) $row->indikator_penilaian_id : null,
            'kode_risiko' => $kode !== '' ? $kode : null,
            'pernyataan_risiko' => $pernyataan,
            'label' => $label,
            'default_dampak' => $this->cleanText($row->uraian_dampak ?? null),
            'default_pengendalian' => $pengendalian,
            'default_rencana_tindak_lanjut' => $rtl,
            'default_pic_batas_waktu' => $picWaktu,
            'has_form10_quarter_event' => $hasQuarterEvents,
            'default_keterjadian' => $defaultKeterjadian,
            'default_uraian_keterjadian' => $defaultUraianKeterjadian,
        ];
    }

    /**
     * @param  array<int, object>  $events
     */
    private function formatForm10Summaries(array $events): ?string
    {
        $lines = [];
        foreach ($events as $event) {
            $parts = [];
            if (! empty($event->tanggal_kejadian)) {
                $parts[] = "[{$event->tanggal_kejadian}]";
            }
            if ($sebab = $this->cleanText($event->sebab ?? null)) {
                $parts[] = "Sebab: {$sebab}";
            }
            if ($dampak = $this->cleanText($event->dampak ?? null)) {
                $parts[] = "Dampak: {$dampak}";
            }
            if ($ket = $this->cleanText($event->keterangan ?? null)) {
                $parts[] = $ket;
            }
            if ($parts !== []) {
                $lines[] = implode(' — ', $parts);
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * Compute achievement percentage & status uniformly on numeric targets and realizations.
     *
     * @return array{0: ?float, 1: ?string}
     */
    protected function computeCapaianAndStatus(
        ?string $targetRaw,
        ?string $realisasiRaw,
        ?float $manualCapaian,
        ?string $manualStatus
    ): array {
        $targetNum = $this->parseNumeric($targetRaw);
        $realisasiNum = $this->parseNumeric($realisasiRaw);

        if ($targetNum !== null && $realisasiNum !== null) {
            $capaian = $targetNum > 0.0
                ? round(($realisasiNum / $targetNum) * 100, 2)
                : 0.0;
            $status = $capaian >= 100.0 ? 'Tercapai' : 'Belum Tercapai';

            return [$capaian, $status];
        }

        if ($manualCapaian !== null) {
            $status = $manualStatus ?: ($manualCapaian >= 100.0 ? 'Tercapai' : 'Belum Tercapai');

            return [round($manualCapaian, 2), $status];
        }

        return [null, $manualStatus];
    }

    private function parseNumeric(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $clean = trim(str_replace(['%', ' '], '', $value));
        if ($clean === '') {
            return null;
        }

        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $lastComma = strrpos($clean, ',');
            $lastDot = strrpos($clean, '.');
            if ($lastComma > $lastDot) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif (str_contains($clean, ',')) {
            $clean = preg_match('/^-?\d+,\d{1,2}$/', $clean)
                ? str_replace(',', '.', $clean)
                : str_replace(',', '', $clean);
        }

        if (! is_numeric($clean)) {
            return null;
        }

        return (float) $clean;
    }

    protected function resolveOpd(?string $opdId, User $user): Opd
    {
        if ($user->isRestrictedToOpd()) {
            if (! $user->opd_id) {
                throw new AuthorizationException('Akun Anda belum terhubung dengan Perangkat Daerah (OPD).');
            }

            if ($opdId !== null && $opdId !== '' && $opdId !== (string) $user->opd_id) {
                throw new AuthorizationException('Anda tidak memiliki akses untuk melihat laporan Perangkat Daerah lain.');
            }

            $targetOpdId = (string) $user->opd_id;
        } elseif ($user->isScopedAuditor()) {
            $assignedIds = $user->activeAssignedOpdIds();
            if ($assignedIds === []) {
                throw new AuthorizationException('Akun Evaluator Anda belum memiliki penugasan Perangkat Daerah binaan.');
            }

            if ($opdId !== null && $opdId !== '' && ! in_array($opdId, $assignedIds, true)) {
                throw new AuthorizationException('Perangkat Daerah tersebut tidak termasuk dalam penugasan binaan Anda.');
            }

            $targetOpdId = $opdId ?: $assignedIds[0];
        } else {
            $targetOpdId = $opdId ?: (string) $user->opd_id;
        }

        if (! $targetOpdId) {
            $firstOpd = Opd::where('is_active', true)->orderBy('urutan')->first();
            if (! $firstOpd) {
                throw new NotFoundHttpException('Perangkat Daerah tidak ditemukan.');
            }

            return $firstOpd;
        }

        $opd = Opd::find($targetOpdId);
        if (! $opd) {
            throw new NotFoundHttpException('Perangkat Daerah dengan ID tersebut tidak ditemukan.');
        }

        return $opd;
    }

    protected function resolvePeriode(?int $tahun): PeriodePenilaian
    {
        if ($tahun) {
            $periode = PeriodePenilaian::where('tahun_penilaian', $tahun)->first();
            if ($periode) {
                return $periode;
            }
        }

        $activePeriode = PeriodePenilaian::where('status', 'aktif')->first();
        if ($activePeriode) {
            return $activePeriode;
        }

        $latestPeriode = PeriodePenilaian::orderBy('tahun_penilaian', 'desc')->first();
        if (! $latestPeriode) {
            throw new NotFoundHttpException('Periode penilaian belum dikonfigurasi di sistem.');
        }

        return $latestPeriode;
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

    /**
     * @param  array<int, mixed>  $values
     */
    private function firstNonEmpty(array $values): ?string
    {
        foreach ($values as $value) {
            $cleaned = $this->cleanText($value !== null ? (string) $value : null);
            if ($cleaned !== null) {
                return $cleaned;
            }
        }

        return null;
    }

    private function cleanText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Build an OpenSpout Row applying a shared cell Style.
     *
     * @param  array<int, mixed>  $values
     */
    private function styledRow(array $values, Style $style, ?float $height = null): Row
    {
        $cells = [];
        foreach ($values as $value) {
            $cells[] = Cell::fromValue($value, $style);
        }

        return new Row($cells, $height);
    }
}
