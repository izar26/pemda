<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\User;
use App\Services\Export\ExcelExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardService
{
    /**
     * @return array<string, int|float>
     */
    public function getSummaryStats(User $viewer): array
    {
        return [
            'total_instansi' => Opd::count(),
            'active_instansi' => Opd::where('is_active', true)->count(),
            'total_pegawai' => $this->countNonGhostUsers($viewer),
            'total_iku' => IndikatorPenilaian::where('jenis', 'IKU')->count(),
            'mitigation_rate' => 82,
            'high_risk_count' => 18,
            'spip_score' => 3.24,
        ];
    }

    public function streamExport(User $viewer, ExcelExportService $exportService): StreamedResponse
    {
        $totalOpd = Opd::count();
        $activeOpd = Opd::where('is_active', true)->count();
        $totalUsers = $this->countNonGhostUsers($viewer);

        $metadata = [
            'Tahun Anggaran' => (string) date('Y'),
            'Total Profil Risiko Pemda' => '148 Risiko (82% Memiliki Rencana Mitigasi)',
            'Risiko Kritis & Prioritas' => '18 Rekomendasi Pengawasan Khusus Pimpinan',
            'Indeks Maturitas SPIP' => '3.24 (Predikat Terintegrasi Sangat Baik)',
            'Kepatuhan Instansi OPD' => sprintf('%d dari %d OPD Aktif (%d%%)', $activeOpd, $totalOpd, $totalOpd > 0 ? (int) round(($activeOpd / $totalOpd) * 100) : 100),
            'Total Pegawai Terdaftar' => sprintf('%d Pegawai', $totalUsers),
        ];

        $headers = [
            'No',
            'Kode Instansi',
            'Nama Perangkat Daerah (OPD)',
            'Kategori / Jenis',
            'Kepala / Pimpinan OPD',
            'Jumlah Pegawai Terdaftar',
            'Status Operasional',
        ];

        $query = Opd::withCount('users')->orderBy('urutan', 'asc')->orderBy('nama', 'asc');

        $generator = function () use ($query) {
            $no = 1;
            foreach ($query->lazy(200) as $opd) {
                yield [
                    $no++,
                    $opd->kode,
                    $opd->nama,
                    $opd->kategori,
                    $opd->kepala ?? '-',
                    $opd->users_count ?? 0,
                    $opd->is_active ? 'Aktif' : 'Nonaktif',
                ];
            }
        };

        return $exportService->streamExport(
            filename: 'Laporan_Ringkasan_Eksekutif_PEMDA',
            title: 'LAPORAN RINGKASAN EKSEKUTIF TATA KELOLA PEMERINTAH DAERAH',
            headers: $headers,
            rows: $generator(),
            metadata: $metadata
        );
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
