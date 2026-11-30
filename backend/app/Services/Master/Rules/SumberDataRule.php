<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Models\Master\MasterSumberData;

class SumberDataRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return ['sumber-data'];
    }

    public function getDeactivationBlocker(object $item): ?string
    {
        if (! $item instanceof MasterSumberData) {
            return null;
        }

        $tujuanAktifCount = $item->tujuanPenilaians()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count();
        $konteksAktifCount = $item->konteksPenilaians()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count();
        $operasionalAktifCount = $item->konteksOperasionals()->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))->count();

        $usages = $this->formatUsages($tujuanAktifCount, $konteksAktifCount, $operasionalAktifCount);
        if ($usages !== null) {
            return "Tidak dapat menonaktifkan Sumber Data '{$item->nama}' karena sedang digunakan pada periode penilaian aktif ({$usages}).";
        }

        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        if (! $item instanceof MasterSumberData) {
            return null;
        }

        $tujuanCount = $item->tujuanPenilaians()->count();
        $konteksCount = $item->konteksPenilaians()->count();
        $operasionalCount = $item->konteksOperasionals()->count();

        $usages = $this->formatUsages($tujuanCount, $konteksCount, $operasionalCount);
        if ($usages !== null) {
            return "Tidak dapat menghapus Sumber Data '{$item->nama}' karena sudah digunakan pada {$usages}. Bersihkan data turunannya terlebih dahulu dari bawah.";
        }

        return null;
    }

    private function formatUsages(int $tujuanCount, int $konteksCount, int $operasionalCount): ?string
    {
        $usages = [];
        if ($tujuanCount > 0) {
            $usages[] = "{$tujuanCount} Tujuan Penilaian";
        }
        if ($konteksCount > 0) {
            $usages[] = "{$konteksCount} Konteks Strategis (Form 2B)";
        }
        if ($operasionalCount > 0) {
            $usages[] = "{$operasionalCount} Konteks Operasional (Form 2C)";
        }

        return $usages === [] ? null : implode(', ', $usages);
    }
}
