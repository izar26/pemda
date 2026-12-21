<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Perencanaan\PeriodePenilaian;
use App\Services\Perencanaan\PeriodeActivationService;
use App\Services\Perencanaan\Support\PeriodeWriteGuard;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsurePeriodeNotExpired
{
    /**
     * Block mutating requests across planning, risk management, IKU reporting,
     * and supervision when the active evaluation period (including any extension)
     * has expired.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        return DB::transaction(function () use ($request, $next) {
            PeriodeActivationService::lock(true);
            $active = PeriodePenilaian::where('status', 'aktif')->first();
            abort_unless($active, 422, 'Tidak ada tahun penilaian aktif.');
            if ($request->routeIs('monitoring.*')) {
                app(EnsureMonitoringContext::class)->check($request, $active);
            } else {
                if ($active->isExpired()) {
                    return $this->lockedResponse($active);
                }
                PeriodeWriteGuard::check($request, $active);
            }
            try {
                return $next($request);
            } finally {
                $request->attributes->remove('write_periode_id');
                $request->attributes->remove('incident_year');
            }
        });
    }

    private function lockedResponse(PeriodePenilaian $periode): Response
    {
        $effectiveEnd = $periode->getEffectiveEndDate();
        $batasFormatted = $effectiveEnd ? Carbon::parse($effectiveEnd)->format('d/m/Y') : '-';

        return response()->json([
            'message' => "Periode Penilaian {$periode->nama_periode} (Tahun {$periode->tahun_penilaian}) telah kadaluarsa melewati batas akhir ({$batasFormatted}). Formulir berstatus hanya-baca sampai diperpanjang oleh Administrator/Bapperida.",
            'code' => 'PERIODE_EXPIRED',
            'fase_waktu' => 'kadaluarsa',
            'tanggal_akhir' => $periode->tanggal_akhir ? Carbon::parse($periode->tanggal_akhir)->format('Y-m-d') : null,
            'tanggal_perpanjangan' => $periode->tanggal_perpanjangan ? Carbon::parse($periode->tanggal_perpanjangan)->format('Y-m-d') : null,
        ], 423);
    }
}
