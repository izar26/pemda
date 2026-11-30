<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\RiskChainPurger;
use Illuminate\Support\Facades\DB;

class PeriodeForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected RiskChainPurger $riskChainPurger,
    ) {}

    public function supports(): array
    {
        return ['periode'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        $periode = PeriodePenilaian::findOrFail($id);
        $counts = [
            'Tujuan Renstra' => DB::table('tujuan_penilaians')->where('periode_penilaian_id', $id)->count(),
            'Indikator Tujuan' => DB::table('tujuan_indikators')->where('periode_penilaian_id', $id)->count(),
            'Sasaran Strategis' => DB::table('sasaran_penilaians')->where('periode_penilaian_id', $id)->count(),
            'Indikator / IKU' => DB::table('indikator_penilaians')->where('periode_penilaian_id', $id)->count(),
            'Butir Risiko Pemda (Form 3A)' => DB::table('identifikasi_risiko_pemda_items')
                ->whereIn('identifikasi_risiko_pemda_id', DB::table('identifikasi_risiko_pemdas')->where('periode_penilaian_id', $id)->select('id'))
                ->count(),
        ];

        foreach ($this->riskChainPurger->collectOpdIdsForPeriode($id) as $opdId) {
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectForScope($opdId, $id, '2b'));
        }

        $warnings = [];
        if ($periode->status === 'aktif') {
            $warnings[] = 'Periode ini berstatus AKTIF. Menghapusnya akan menghapus seluruh data perencanaan dan manajemen risiko aktif seluruh OPD pada tahun ini.';
        }

        return ForceDeleteImpactBuilder::build(
            'periode',
            $id,
            "Periode: {$periode->nama_periode} (Tahun {$periode->tahun_penilaian})",
            $counts,
            $warnings
        );
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        foreach ($this->riskChainPurger->collectOpdIdsForPeriode($id) as $opdId) {
            $this->riskChainPurger->purgeForScope($opdId, $id, '2b');
        }

        $pemdaDocIds = DB::table('identifikasi_risiko_pemdas')->where('periode_penilaian_id', $id)->pluck('id');
        if ($pemdaDocIds->isNotEmpty()) {
            $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')
                ->whereIn('identifikasi_risiko_pemda_id', $pemdaDocIds)
                ->pluck('id')
                ->all();
            $this->riskChainPurger->deletePemdaItemsByIds($pemdaItemIds);
            DB::table('identifikasi_risiko_pemdas')->whereIn('id', $pemdaDocIds)->delete();
        }

        DB::table('indikator_penilaians')->where('periode_penilaian_id', $id)->delete();
        DB::table('sasaran_penilaians')->where('periode_penilaian_id', $id)->delete();
        DB::table('tujuan_indikators')->where('periode_penilaian_id', $id)->delete();
        DB::table('tujuan_penilaians')->where('periode_penilaian_id', $id)->delete();
        DB::table('periode_penilaians')->where('id', $id)->delete();
    }
}
