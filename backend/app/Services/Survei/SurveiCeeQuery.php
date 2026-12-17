<?php

declare(strict_types=1);

namespace App\Services\Survei;

use App\Enums\Survei\SubUnsurCee;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Survei\SurveiCee;
use App\Support\Survei\CeeHasilCalculator;

final class SurveiCeeQuery
{
    /**
     * Ringkasan hasil per sub-unsur untuk dipakai Form 1C.
     *
     * @return array<string, string|null>
     */
    public function summaryByOpd(PeriodePenilaian $periode, Opd $opd): array
    {
        $cee = $this->find($periode, $opd);

        if (! $cee instanceof SurveiCee) {
            return array_fill_keys(array_map(static fn ($case): string => $case->value, SubUnsurCee::cases()), null);
        }

        $hasilByNomor = $cee->jawabans->pluck('hasil', 'nomor')->all();
        $summary = [];

        foreach (CeeHasilCalculator::summary($hasilByNomor) as $row) {
            $summary[$row['kode']] = $row['hasil'];
        }

        return $summary;
    }

    public function find(PeriodePenilaian $periode, Opd $opd): ?SurveiCee
    {
        return SurveiCee::query()
            ->with('jawabans')
            ->where('periode_penilaian_id', $periode->id)
            ->where('opd_id', $opd->id)
            ->first();
    }
}
