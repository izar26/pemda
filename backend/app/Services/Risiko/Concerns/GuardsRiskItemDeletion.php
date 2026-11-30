<?php

declare(strict_types=1);

namespace App\Services\Risiko\Concerns;

use App\Models\Risiko\FraudRiskAssessment;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\LaporanIkuItem;
use App\Models\Risiko\PencatatanKejadianRisiko;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

trait GuardsRiskItemDeletion
{
    /**
     * Collect human-readable labels for downstream forms (3B/3C/10/FRA/Laporan IKU) in an OPD + period scope.
     *
     * @return list<string>
     */
    protected function collectDownstreamScopeUsages(string $opdId, string $periodeId): array
    {
        $usages = [];

        $form3bCount = IdentifikasiRisikoOpd::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->withCount('items')
            ->get()
            ->sum('items_count');
        if ($form3bCount > 0) {
            $usages[] = "{$form3bCount} butir risiko Form 3B";
        }

        $form3cCount = IdentifikasiRisikoOpdOperasional::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->withCount('items')
            ->get()
            ->sum('items_count');
        if ($form3cCount > 0) {
            $usages[] = "{$form3cCount} butir risiko Form 3C";
        }

        $form10Count = PencatatanKejadianRisiko::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->count();
        if ($form10Count > 0) {
            $usages[] = "{$form10Count} Pencatatan Kejadian Risiko (Form 10)";
        }

        $fraCount = FraudRiskAssessment::where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->count();
        if ($fraCount > 0) {
            $usages[] = "{$fraCount} Fraud Risk Assessment (FRA)";
        }

        $laporanIkuCount = LaporanIkuItem::whereHas('monitor', function ($q) use ($opdId, $periodeId) {
            $q->where('opd_id', $opdId)->where('periode_penilaian_id', $periodeId);
        })->count();
        if ($laporanIkuCount > 0) {
            $usages[] = "{$laporanIkuCount} baris Laporan Monitoring IKU";
        }

        return $usages;
    }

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
