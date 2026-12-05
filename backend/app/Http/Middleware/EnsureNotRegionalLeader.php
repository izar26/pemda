<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotRegionalLeader
{
    /**
     * Restrict Regional Leaders (Bupati / Sekda) strictly to Dashboard,
     * Laporan Risiko OPD, and Laporan IKU endpoints.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->isRegionalLeader()) {
            return response()->json([
                'message' => 'Akses ditolak. Akun Pimpinan Daerah hanya memiliki akses ke Dashboard, Laporan Risiko OPD, dan Laporan IKU.',
            ], 403);
        }

        return $next($request);
    }
}
