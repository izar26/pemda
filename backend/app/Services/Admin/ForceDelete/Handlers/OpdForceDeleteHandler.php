<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Opd;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\RiskChainPurger;
use App\Services\Admin\ForceDelete\Support\UserReferenceCleaner;
use Illuminate\Support\Facades\DB;

class OpdForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected RiskChainPurger $riskChainPurger,
        protected UserReferenceCleaner $userReferenceCleaner,
    ) {}

    public function supports(): array
    {
        return ['opd'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        $opd = Opd::findOrFail($id);

        $opdUsers = User::where('opd_id', $id)->get();
        $totalSuperadmin = User::role('Superadmin')->count();
        $opdSuperadminCount = $opdUsers->filter(fn (User $u) => $u->hasRole('Superadmin'))->count();

        $canForce = true;
        $blockedReason = null;
        if ($opdUsers->contains(fn (User $u) => (string) $u->id === (string) $actor->id)) {
            $canForce = false;
            $blockedReason = 'OPD ini berisi akun Anda sendiri yang sedang login. Pindahkan akun Anda terlebih dahulu sebelum menghapus paksa OPD ini.';
        } elseif ($opdSuperadminCount > 0 && ($totalSuperadmin - $opdSuperadminCount) < 1) {
            $canForce = false;
            $blockedReason = 'OPD ini menampung satu-satunya akun Superadmin aktif di sistem.';
        }

        $counts = [
            'Pegawai / Akun Pengguna' => $opdUsers->count(),
            'Penugasan Evaluator / Auditor' => DB::table('auditor_opd_assignments')->where('opd_id', $id)->count(),
            'Tujuan Renstra' => DB::table('tujuan_penilaians')->where('opd_id', $id)->count(),
            'Indikator Tujuan' => DB::table('tujuan_indikators')->where('opd_id', $id)->count(),
            'Sasaran Strategis' => DB::table('sasaran_penilaians')->where('opd_id', $id)->count(),
            'Indikator / IKU' => DB::table('indikator_penilaians')->where('opd_id', $id)->count(),
        ];

        foreach ($this->riskChainPurger->collectPeriodeIdsForOpd($id) as $periodeId) {
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectForScope($id, $periodeId, '2b'));
        }

        return ForceDeleteImpactBuilder::build(
            'opd',
            $id,
            "OPD: {$opd->kode} - {$opd->nama}",
            $counts,
            ['Seluruh akun pegawai, data Renstra, dan dokumen manajemen risiko OPD ini akan terhapus permanen.'],
            $canForce,
            $blockedReason
        );
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        foreach ($this->riskChainPurger->collectPeriodeIdsForOpd($id) as $periodeId) {
            $this->riskChainPurger->purgeForScope($id, $periodeId, '2b');
        }

        $pemdaDocIds = DB::table('identifikasi_risiko_pemdas')->where('opd_id', $id)->pluck('id');
        if ($pemdaDocIds->isNotEmpty()) {
            $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')
                ->whereIn('identifikasi_risiko_pemda_id', $pemdaDocIds)
                ->pluck('id')
                ->all();
            $this->riskChainPurger->deletePemdaItemsByIds($pemdaItemIds);
            DB::table('identifikasi_risiko_pemdas')->whereIn('id', $pemdaDocIds)->delete();
        }

        DB::table('indikator_penilaians')->where('opd_id', $id)->delete();
        DB::table('sasaran_penilaians')->where('opd_id', $id)->delete();
        DB::table('tujuan_indikators')->where('opd_id', $id)->delete();
        DB::table('tujuan_penilaians')->where('opd_id', $id)->delete();
        DB::table('auditor_opd_assignments')->where('opd_id', $id)->delete();

        $userIds = DB::table('users')->where('opd_id', $id)->pluck('id');
        foreach ($userIds as $userId) {
            $this->userReferenceCleaner->cleanupAndDelete((string) $userId);
        }

        DB::table('opds')->where('id', $id)->delete();
    }
}
