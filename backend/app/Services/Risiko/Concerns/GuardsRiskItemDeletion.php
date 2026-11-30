<?php

declare(strict_types=1);

namespace App\Services\Risiko\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

trait GuardsRiskItemDeletion
{
    /**
     * Prevent deleting a risk item if it is still referenced by downstream Form 10 or Laporan IKU records.
     *
     * @throws ValidationException
     */
    protected function assertRiskItemNotReferenced(Model $item, string $kodeRisiko): void
    {
        $kejadianCount = method_exists($item, 'kejadianRisikos') ? $item->kejadianRisikos()->count() : 0;
        $laporanIkuCount = method_exists($item, 'laporanIkuItems') ? $item->laporanIkuItems()->count() : 0;

        if ($kejadianCount === 0 && $laporanIkuCount === 0) {
            return;
        }

        $usages = [];
        if ($kejadianCount > 0) {
            $usages[] = "{$kejadianCount} Pencatatan Kejadian Risiko (Form 10)";
        }
        if ($laporanIkuCount > 0) {
            $usages[] = "{$laporanIkuCount} Laporan Monitoring IKU";
        }
        $usageText = implode(' dan ', $usages);

        throw ValidationException::withMessages([
            'item' => "Tidak dapat menghapus risiko {$kodeRisiko} karena masih dirujuk oleh {$usageText}. Bersihkan atau lepaskan rujukan tersebut terlebih dahulu.",
        ]);
    }
}
