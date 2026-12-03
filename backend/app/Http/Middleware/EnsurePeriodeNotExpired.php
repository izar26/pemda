<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Perencanaan\PeriodePenilaian;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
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

        $activePeriode = PeriodePenilaian::where('status', 'aktif')->first();
        if ($activePeriode instanceof PeriodePenilaian && $activePeriode->isExpired()) {
            return $this->lockedResponse($activePeriode);
        }

        $periodeId = $request->input('periode_penilaian_id');
        if (is_string($periodeId) && $periodeId !== '') {
            $requestedPeriode = PeriodePenilaian::find($periodeId);
            if ($requestedPeriode instanceof PeriodePenilaian && $requestedPeriode->isExpired()) {
                return $this->lockedResponse($requestedPeriode);
            }
        }

        return $next($request);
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
