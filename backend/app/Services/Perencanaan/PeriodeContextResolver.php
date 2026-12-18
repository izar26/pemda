<?php

namespace App\Services\Perencanaan;

use App\Models\Perencanaan\PeriodePenilaian;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PeriodeContextResolver
{
    public static function resolve(?int $year = null): PeriodePenilaian
    {
        $period = $year === null
            ? PeriodePenilaian::where('status', 'aktif')->first()
            : PeriodePenilaian::where('tahun_penilaian', $year)->first();

        return $period ?? throw new NotFoundHttpException($year === null
            ? 'Belum ada tahun penilaian aktif.' : "Tahun penilaian {$year} tidak tersedia.");
    }
}
