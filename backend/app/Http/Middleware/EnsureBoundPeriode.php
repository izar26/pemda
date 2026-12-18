<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Perencanaan\Support\PeriodeWriteGuard;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureBoundPeriode
{
    public function handle(Request $request, Closure $next): Response
    {
        $active = $request->attributes->get('write_periode_id');
        if ($active !== null) {
            foreach ($request->route()->parameters() as $record) {
                if ($record instanceof Model && array_key_exists('periode_penilaian_id', $record->getAttributes())) {
                    PeriodeWriteGuard::assertSame($active, $record->getAttribute('periode_penilaian_id'));
                }
            }
        }

        return $next($request);
    }
}
