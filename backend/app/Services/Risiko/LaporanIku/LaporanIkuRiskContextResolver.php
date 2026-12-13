<?php

declare(strict_types=1);

namespace App\Services\Risiko\LaporanIku;

use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\StatusKejadianRisikoOpd;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LaporanIkuRiskContextResolver
{
    public function __construct(
        protected LaporanIkuCapaianCalculator $calculator,
    ) {}

    public function resolveOpd(?string $opdId, User $user): Opd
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

    /**
     * Resolve all accessible active OPDs when viewing consolidated "Semua OPD" Laporan IKU.
     *
     * @return Collection<int, Opd>
     */
    public function resolveTargetOpds(User $user): Collection
    {
        if ($user->isRestrictedToOpd()) {
            throw new AuthorizationException('Anda tidak memiliki akses untuk melihat Laporan IKU seluruh Perangkat Daerah.');
        }

        $query = Opd::where('is_active', true)
            ->orderBy('urutan')
            ->orderBy('nama');

        if ($user->isScopedAuditor()) {
            $assignedIds = $user->activeAssignedOpdIds();
            if ($assignedIds === []) {
                throw new AuthorizationException('Akun Evaluator Anda belum memiliki penugasan Perangkat Daerah binaan.');
            }
            $query->whereIn('id', $assignedIds);
        }

        return $query->get();
    }

    public function resolvePeriode(?int $tahun): PeriodePenilaian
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

    /**
     * Collect all identified risks (Form 3B & 3C) for OPD & Period with prefill metadata and Form 10 quarter events.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRiskOptions(string $opdId, string $periodeId, int $tahun, int $triwulan): array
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

        $pengendalian = $this->calculator->firstNonEmpty([
            $row->bentuk_pemantauan ?? null,
            $row->pengendalian_uraian ?? null,
            $row->rca_pengendalian ?? null,
        ]);

        $rtl = $this->calculator->firstNonEmpty([
            $row->rencana_tindak ?? null,
            $row->celah_pengendalian ?? null,
        ]);

        $pic = $this->calculator->firstNonEmpty([
            $row->tindak_pic ?? null,
            $row->penanggung_jawab_pemantauan ?? null,
            $row->pemilik_risiko ?? null,
        ]);
        $waktu = $this->calculator->firstNonEmpty([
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
            'default_dampak' => $this->calculator->cleanText($row->uraian_dampak ?? null),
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
            if ($sebab = $this->calculator->cleanText($event->sebab ?? null)) {
                $parts[] = "Sebab: {$sebab}";
            }
            if ($dampak = $this->calculator->cleanText($event->dampak ?? null)) {
                $parts[] = "Dampak: {$dampak}";
            }
            if ($ket = $this->calculator->cleanText($event->keterangan ?? null)) {
                $parts[] = $ket;
            }
            if ($parts !== []) {
                $lines[] = implode(' — ', $parts);
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }
}
