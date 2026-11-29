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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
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

        $riskOptions = $this->getRiskOptions((string) $opd->id, (string) $periode->id);
        $riskByKey = collect($riskOptions)->keyBy('key');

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

            $keterjadian = $saved?->keterjadian_risiko;
            if ($keterjadian === 'ya') {
                $risikoTerjadi++;
            } elseif ($keterjadian === 'tidak') {
                $risikoTidakTerjadi++;
            }

            $riskSourceType = $saved?->risk_source_type;
            $riskItemId = $riskSourceType === '3b'
                ? ($saved?->risiko_opd_item_id ? (string) $saved->risiko_opd_item_id : null)
                : ($riskSourceType === '3c'
                    ? ($saved?->risiko_operasional_item_id ? (string) $saved->risiko_operasional_item_id : null)
                    : null);
            $riskOption = ($riskSourceType && $riskItemId)
                ? $riskByKey->get("{$riskSourceType}:{$riskItemId}")
                : null;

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
                'risiko_teridentifikasi' => $saved?->risiko_teridentifikasi ?? ($riskOption['label'] ?? null),
                'keterjadian_risiko' => $keterjadian,
                'uraian_keterjadian' => $saved?->uraian_keterjadian,
                'dampak_iku' => $saved?->dampak_iku,
                'pengendalian_dilaksanakan' => $saved?->pengendalian_dilaksanakan,
                'rencana_tindak_lanjut' => $saved?->rencana_tindak_lanjut,
                'pic_batas_waktu' => $saved?->pic_batas_waktu,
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

        $riskOptionsByKey = collect($this->getRiskOptions((string) $opd->id, (string) $periode->id))
            ->keyBy('key');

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
            $monitor->penanggung_jawab = $this->cleanText($data['penanggung_jawab'] ?? null);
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

                $risikoText = $this->cleanText($itemData['risiko_teridentifikasi'] ?? null)
                    ?? ($selectedRisk['label'] ?? null);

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
                        'keterjadian_risiko' => $this->cleanText($itemData['keterjadian_risiko'] ?? null),
                        'uraian_keterjadian' => $this->cleanText($itemData['uraian_keterjadian'] ?? null),
                        'dampak_iku' => $this->cleanText($itemData['dampak_iku'] ?? null),
                        'pengendalian_dilaksanakan' => $this->cleanText($itemData['pengendalian_dilaksanakan'] ?? null),
                        'rencana_tindak_lanjut' => $this->cleanText($itemData['rencana_tindak_lanjut'] ?? null),
                        'pic_batas_waktu' => $this->cleanText($itemData['pic_batas_waktu'] ?? null),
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
            $widths = [6, 28, 34, 14, 14, 14, 16, 18, 28, 32, 18, 30, 28, 30, 28, 24];
            foreach ($widths as $colIdx => $width) {
                $options->setColumnWidth((float) $width, $colIdx + 1);
            }

            $writer = new Writer($options);
            $writer->openToFile('php://output');

            $titleStyle = (new Style)
                ->withFontBold(true)
                ->withFontSize(13)
                ->withFontColor(Color::rgb(20, 50, 40));

            $boldStyle = (new Style)->withFontBold(true);
            $kpiStyle = (new Style)
                ->withFontBold(true)
                ->withBackgroundColor(Color::rgb(240, 245, 242));
            $tableHeaderStyle = (new Style)
                ->withFontBold(true)
                ->withFontColor(Color::WHITE)
                ->withBackgroundColor(Color::rgb(30, 58, 95))
                ->withShouldWrapText(true);
            $wrapStyle = (new Style)->withShouldWrapText(true);

            $writer->addRow($this->styledRow(['LAPORAN HASIL PEMANTAUAN MANAJEMEN RISIKO'], $titleStyle));
            $writer->addRow(Row::fromValues(['']));

            $writer->addRow($this->styledRow([
                'Perangkat Daerah/Unit Kerja',
                ':',
                $report['opd']['nama'] ?? '-',
                '',
                '',
                '',
                'Periode Pelaporan',
                ':',
                $report['periode']['nama'] ?? (string) ($report['periode']['tahun'] ?? '-'),
                '',
                '',
                'Penanggung Jawab',
                ':',
                $report['penanggung_jawab'] ?: '-',
            ], $boldStyle));

            $writer->addRow($this->styledRow([
                '',
                '',
                '',
                '',
                '',
                '',
                'Triwulan',
                ':',
                $report['triwulan_label'] ?? "Triwulan {$report['triwulan']}",
            ], $boldStyle));

            $writer->addRow(Row::fromValues(['']));

            $summary = $report['summary'];
            $writer->addRow($this->styledRow([
                'Jumlah IKU dipantau',
                ':',
                (int) ($summary['total_iku'] ?? 0),
                '',
                'IKU tercapai (≥100%)',
                ':',
                (int) ($summary['iku_tercapai'] ?? 0),
                '',
                'Risiko terjadi',
                ':',
                (int) ($summary['risiko_terjadi'] ?? 0),
                '',
                'Risiko tidak terjadi',
                ':',
                (int) ($summary['risiko_tidak_terjadi'] ?? 0),
            ], $kpiStyle));

            $writer->addRow(Row::fromValues(['']));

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
            $writer->addRow($this->styledRow($headers, $tableHeaderStyle));

            if (empty($report['items'])) {
                $writer->addRow($this->styledRow(['1', 'Belum ada IKU pada Form 2B OPD periode ini', '-', '-', '-', '-', '0', '-', '-', '-', '-', '-', '-', '-', '-', '-'], $wrapStyle));
            } else {
                foreach ($report['items'] as $item) {
                    $keterjadianLabel = match ($item['keterjadian_risiko'] ?? null) {
                        'ya' => 'Ya',
                        'tidak' => 'Tidak',
                        default => '-',
                    };

                    $writer->addRow($this->styledRow([
                        $item['no'],
                        $item['sasaran'] ?? '-',
                        $item['indikator'] ?? '-',
                        $item['satuan'] ?? '-',
                        $item['target'] ?? '-',
                        $item['realisasi'] ?? '-',
                        $item['has_capaian'] ? number_format((float) $item['capaian_persen'], 2, '.', '') : '0',
                        $item['status_capaian'] ?? '-',
                        $item['hambatan'] ?? '-',
                        $item['risiko_teridentifikasi'] ?? '-',
                        $keterjadianLabel,
                        $item['uraian_keterjadian'] ?? '-',
                        $item['dampak_iku'] ?? '-',
                        $item['pengendalian_dilaksanakan'] ?? '-',
                        $item['rencana_tindak_lanjut'] ?? '-',
                        $item['pic_batas_waktu'] ?? '-',
                    ], $wrapStyle));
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
     * Collect all identified risks (Form 3B & 3C) for OPD & Period with prefill metadata.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getRiskOptions(string $opdId, string $periodeId): array
    {
        $opdRisks = DB::table('identifikasi_risiko_opd_items as i')
            ->join('identifikasi_risiko_opds as d', 'd.id', '=', 'i.identifikasi_risiko_opd_id')
            ->leftJoin('root_cause_analyses as r', 'r.identifikasi_risiko_opd_item_id', '=', 'i.id')
            ->leftJoin('analisis_risikos as a', 'a.risiko_opd_item_id', '=', 'i.id')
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
                'i.indikator_penilaian_id',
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
            ->map(fn (object $row) => $this->formatRiskOption($row, '3b'));

        $operasionalRisks = DB::table('identifikasi_risiko_opd_operasional_items as i')
            ->join('identifikasi_risiko_opd_operasionals as d', 'd.id', '=', 'i.identifikasi_risiko_opd_operasional_id')
            ->leftJoin('root_cause_analyses as r', 'r.identifikasi_risiko_opd_operasional_item_id', '=', 'i.id')
            ->leftJoin('analisis_risikos as a', 'a.risiko_operasional_item_id', '=', 'i.id')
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
                DB::raw('NULL as indikator_penilaian_id'),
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
            ->map(fn (object $row) => $this->formatRiskOption($row, '3c'));

        return $opdRisks->concat($operasionalRisks)->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRiskOption(object $row, string $sourceType): array
    {
        $id = (string) $row->id;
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

        return [
            'key' => "{$sourceType}:{$id}",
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
        ];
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
    private function styledRow(array $values, Style $style): Row
    {
        $cells = [];
        foreach ($values as $value) {
            $cells[] = Cell::fromValue($value, $style);
        }

        return new Row($cells);
    }
}
