<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Models\Master\MasterJenisFraud;

class JenisFraudRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return ['jenis-fraud'];
    }

    public function getDeactivationBlocker(object $item): ?string
    {
        if (! $item instanceof MasterJenisFraud) {
            return null;
        }

        $activeFraCount = $item->fraudRiskAssessments()
            ->whereHas('periodePenilaian', fn ($q) => $q->where('status', 'aktif'))
            ->count();

        if ($activeFraCount > 0) {
            return "Tidak dapat menonaktifkan Jenis Fraud '{$item->nama}' karena sedang digunakan pada {$activeFraCount} data Fraud Risk Assessment (FRA) di periode penilaian aktif.";
        }

        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        if (! $item instanceof MasterJenisFraud) {
            return null;
        }

        $fraCount = $item->fraudRiskAssessments()->count();
        if ($fraCount > 0) {
            return "Tidak dapat menghapus Jenis Fraud '{$item->nama}' karena sudah digunakan pada {$fraCount} data Fraud Risk Assessment (FRA). Bersihkan data FRA terkait terlebih dahulu atau nonaktifkan data ini.";
        }

        return null;
    }
}
