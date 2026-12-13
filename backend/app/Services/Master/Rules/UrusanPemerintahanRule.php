<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Models\Master\MasterUrusanPemerintahan;

class UrusanPemerintahanRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return ['urusan-pemerintahan'];
    }

    public function getDeactivationBlocker(object $item): ?string
    {
        if (! $item instanceof MasterUrusanPemerintahan) {
            return null;
        }

        $form3bAktifCount = $item->identifikasiRisikoOpds()
            ->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))
            ->count();
        $form3cAktifCount = $item->identifikasiRisikoOperasionals()
            ->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))
            ->count();
        $form1bAktifCount = $item->surveiKelemahans()
            ->whereHas('periode', fn ($q) => $q->where('status', 'aktif'))
            ->count();

        if ($form3bAktifCount > 0 || $form3cAktifCount > 0 || $form1bAktifCount > 0) {
            $usageText = $this->formatFormCounts($form3bAktifCount, $form3cAktifCount, $form1bAktifCount);

            return "Tidak dapat menonaktifkan Urusan Pemerintahan '{$item->nama}' karena sedang digunakan pada {$usageText} di periode penilaian aktif.";
        }

        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        if (! $item instanceof MasterUrusanPemerintahan) {
            return null;
        }

        $form3bCount = $item->identifikasiRisikoOpds()->count();
        $form3cCount = $item->identifikasiRisikoOperasionals()->count();
        $form1bCount = $item->surveiKelemahans()->count();

        if ($form3bCount > 0 || $form3cCount > 0 || $form1bCount > 0) {
            $usageText = $this->formatFormCounts($form3bCount, $form3cCount, $form1bCount);

            return "Tidak dapat menghapus Urusan Pemerintahan '{$item->nama}' karena masih digunakan pada {$usageText}. Lepaskan rujukan pada dokumen terkait terlebih dahulu atau nonaktifkan data ini.";
        }

        return null;
    }

    private function formatFormCounts(int $form3bCount, int $form3cCount, int $form1bCount = 0): string
    {
        $usages = [];
        if ($form1bCount > 0) {
            $usages[] = "{$form1bCount} Survei Kelemahan (Form 1B)";
        }
        if ($form3bCount > 0) {
            $usages[] = "{$form3bCount} Form 3B";
        }
        if ($form3cCount > 0) {
            $usages[] = "{$form3cCount} Form 3C";
        }

        return implode(' dan ', $usages);
    }
}
