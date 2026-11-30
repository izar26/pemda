<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Models\Opd;

class OpdMasterRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return ['opd'];
    }

    public function customizeValidationRules(array &$rules, array $config, ?string $ignoreId = null): void
    {
        $rules['kategori'] = ['nullable', 'string', 'max:50'];
        $rules['kepala'] = ['nullable', 'string', 'max:150'];
    }

    public function getDeactivationBlocker(object $item): ?string
    {
        if (! $item instanceof Opd) {
            return null;
        }

        $checks = [
            'Pegawai/Akun Aktif' => $item->users()->where('status', 'active')->count(),
            'Tujuan' => $item->tujuanPenilaians()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count(),
            'Sasaran' => $item->sasaranPenilaians()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count(),
            'Indikator' => $item->indikatorPenilaians()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count(),
            'Konteks Strategis' => $item->konteksPenilaians()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count(),
            'Konteks Operasional' => $item->konteksOperasionals()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count(),
        ];

        $usages = $this->formatUsages($checks);
        if ($usages !== null) {
            return "Tidak dapat menonaktifkan Perangkat Daerah (OPD) '{$item->nama}' karena masih digunakan pada periode penilaian aktif atau memiliki pegawai aktif ({$usages}).";
        }

        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        if (! $item instanceof Opd) {
            return null;
        }

        $checks = [
            'Pegawai' => $item->users()->count(),
            'Penugasan Evaluator' => $item->auditorAssignments()->count(),
            'Tujuan' => $item->tujuanPenilaians()->count(),
            'Sasaran' => $item->sasaranPenilaians()->count(),
            'Indikator' => $item->indikatorPenilaians()->count(),
            'Konteks Strategis' => $item->konteksPenilaians()->count(),
            'Konteks Operasional' => $item->konteksOperasionals()->count(),
            'Identifikasi Risiko Pemda (Form 3A)' => $item->identifikasiRisikoPemdas()->count(),
            'Identifikasi Risiko OPD (Form 3B)' => $item->identifikasiRisikoOpds()->count(),
            'Identifikasi Risiko Operasional (Form 3C)' => $item->identifikasiRisikoOperasionals()->count(),
            'Pengajuan Penilaian Risiko' => $item->pengajuanRisiko()->count(),
            'Laporan Monitoring IKU' => $item->laporanIkuMonitors()->count(),
            'Fraud Risk Assessment (FRA)' => $item->fraudRiskAssessments()->count(),
            'Pencatatan Kejadian Risiko (Form 10)' => $item->pencatatanKejadianRisikos()->count(),
        ];

        $usages = $this->formatUsages($checks);
        if ($usages !== null) {
            return "Tidak dapat menghapus Perangkat Daerah (OPD) '{$item->nama}' karena masih memiliki data terkait ({$usages}). Bersihkan data turunannya terlebih dahulu dari bawah.";
        }

        return null;
    }

    /**
     * @param  array<string, int>  $checks
     */
    private function formatUsages(array $checks): ?string
    {
        $usages = [];
        foreach ($checks as $label => $count) {
            if ($count > 0) {
                $usages[] = "{$count} {$label}";
            }
        }

        return $usages === [] ? null : implode(', ', $usages);
    }
}
