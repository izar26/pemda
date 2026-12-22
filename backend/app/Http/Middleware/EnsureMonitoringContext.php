<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Perencanaan\PeriodePenilaian;
use App\Services\Perencanaan\Support\PeriodeWriteGuard;
use App\Services\Risiko\Monitoring\MonitoringContextResolver;
use Illuminate\Http\Request;

final class EnsureMonitoringContext
{
    public function __construct(private MonitoringContextResolver $resolver) {}

    public function check(Request $request, PeriodePenilaian $active): void
    {
        PeriodeWriteGuard::assertSame($active->id, $request->header('X-Periode-Id'));
        $evaluation = $this->resolver->evaluation($active);
        abort_unless($evaluation, 423, 'Tahun evaluasi tidak tersedia.');
        if ($request->has('periode_penilaian_id')) {
            PeriodeWriteGuard::assertSame($evaluation->id, $request->input('periode_penilaian_id'));
        }
        abort_unless(in_array($this->resolver->phase($active), ['OPEN', 'EXTENDED']), 423, 'Jadwal pemantauan tidak terbuka.');
        $request->attributes->set('write_periode_id', $evaluation->id);
        $request->attributes->set('incident_year', $evaluation->tahun_penilaian);
    }
}
