<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use App\Services\Risiko\SkalaRisikoService;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    private const ZONE_DESCRIPTIONS = [
        SkalaRisikoService::ZONA_MERAH => 'Perlu mitigasi prioritas pimpinan daerah',
        SkalaRisikoService::ZONA_ORANYE => 'Perlu pengendalian dan monitoring ketat OPD',
        SkalaRisikoService::ZONA_KUNING => 'Perlu rencana tindak pengendalian terukur',
        SkalaRisikoService::ZONA_HIJAU_MUDA => 'Pemantauan pengendalian berkala',
        SkalaRisikoService::ZONA_HIJAU_TUA => 'Tingkat risiko sangat rendah / terkendali',
    ];

    public function __construct(
        protected SkalaRisikoService $skala
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getSummaryStats(User $viewer): array
    {
        $activePeriode = PeriodePenilaian::aktif()
            ->orderByDesc('tahun_penilaian')
            ->first(['id', 'nama_periode', 'tahun_penilaian']);

        $zoneCounts = $this->aggregateResidualRiskZones($activePeriode?->id);
        $highRiskCount = ($zoneCounts[SkalaRisikoService::ZONA_MERAH] ?? 0)
            + ($zoneCounts[SkalaRisikoService::ZONA_ORANYE] ?? 0);

        return [
            'total_instansi' => Opd::count(),
            'active_instansi' => Opd::where('is_active', true)->count(),
            'total_pegawai' => $this->countNonGhostUsers($viewer),
            'total_iku' => $activePeriode
                ? IndikatorPenilaian::where('jenis', 'IKU')
                    ->where('periode_penilaian_id', $activePeriode->id)
                    ->count()
                : 0,
            'high_risk_count' => $highRiskCount,
            'active_periode' => $activePeriode ? [
                'id' => (string) $activePeriode->id,
                'nama_periode' => (string) $activePeriode->nama_periode,
                'tahun_penilaian' => (int) $activePeriode->tahun_penilaian,
            ] : null,
            'risk_distribution' => $this->formatRiskDistribution($zoneCounts),
        ];
    }

    /**
     * Aggregate Form 3b and 3c residual risk score counts by SkalaRisikoService zone.
     *
     * @return array<string, int>
     */
    private function aggregateResidualRiskZones(?string $periodeId): array
    {
        $zoneCounts = array_fill_keys(array_keys(SkalaRisikoService::ZONA_CONFIG), 0);
        if (! $periodeId) {
            return $zoneCounts;
        }

        $sources = [
            ['identifikasi_risiko_opd_items', 'identifikasi_risiko_opds', 'identifikasi_risiko_opd_id', 'risiko_opd_item_id'],
            ['identifikasi_risiko_opd_operasional_items', 'identifikasi_risiko_opd_operasionals', 'identifikasi_risiko_opd_operasional_id', 'risiko_operasional_item_id'],
        ];

        foreach ($sources as [$itemTable, $docTable, $docKey, $analysisKey]) {
            $grouped = DB::table($itemTable.' as i')
                ->join($docTable.' as d', 'd.id', '=', 'i.'.$docKey)
                ->join('analisis_risikos as a', 'a.'.$analysisKey, '=', 'i.id')
                ->where('d.periode_penilaian_id', $periodeId)
                ->whereBetween('a.residual_kemungkinan', [1, 5])
                ->whereBetween('a.residual_dampak', [1, 5])
                ->select('a.residual_kemungkinan', 'a.residual_dampak', DB::raw('COUNT(*) as total'))
                ->groupBy('a.residual_kemungkinan', 'a.residual_dampak')
                ->get();

            foreach ($grouped as $row) {
                $score = $this->skala->hitung((int) $row->residual_kemungkinan, (int) $row->residual_dampak);
                $zona = $this->skala->zona($score);
                if ($zona !== null && isset($zoneCounts[$zona])) {
                    $zoneCounts[$zona] += (int) $row->total;
                }
            }
        }

        return $zoneCounts;
    }

    /**
     * @param  array<string, int>  $zoneCounts
     * @return list<array<string, int|string>>
     */
    private function formatRiskDistribution(array $zoneCounts): array
    {
        $distribution = [];
        foreach (SkalaRisikoService::ZONA_CONFIG as $id => $config) {
            $distribution[] = [
                'id' => $config['id'],
                'name' => $config['short_label'],
                'label' => $config['label'],
                'range' => $config['range'],
                'color' => $config['color'],
                'desc' => self::ZONE_DESCRIPTIONS[$id] ?? $config['label'],
                'value' => $zoneCounts[$id] ?? 0,
            ];
        }

        return $distribution;
    }

    private function countNonGhostUsers(User $viewer): int
    {
        $query = User::whereNotNull('password');

        if (! $viewer->hasRole('Superadmin')) {
            $query->whereDoesntHave('roles', function ($q) {
                $q->where('name', 'Superadmin');
            })->where(function ($q) {
                $q->whereNull('role')->orWhere('role', '!=', 'Superadmin');
            });
        }

        return $query->count();
    }
}
