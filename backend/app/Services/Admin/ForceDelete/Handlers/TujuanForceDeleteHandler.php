<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Perencanaan\TujuanIndikator;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\RiskChainPurger;
use Illuminate\Support\Facades\DB;

class TujuanForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected RiskChainPurger $riskChainPurger,
    ) {}

    public function supports(): array
    {
        return ['tujuan', 'tujuan-indikator'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        return $type === 'tujuan'
            ? $this->inspectTujuan($id)
            : $this->inspectTujuanIndikator($id);
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        if ($type === 'tujuan') {
            $this->deleteTujuanCascade($id);

            return;
        }

        $this->deleteTujuanIndikatorCascade($id);
    }

    public function deleteTujuanCascade(string $id): void
    {
        $sasaranIds = DB::table('sasaran_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();
        $indikatorIds = DB::table('indikator_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();

        $konteksIds = DB::table('konteks_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();
        foreach ($this->riskChainPurger->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->riskChainPurger->purgeForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        if ($sasaranIds !== [] || $indikatorIds !== []) {
            $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')
                ->where(function ($q) use ($sasaranIds, $indikatorIds) {
                    if ($sasaranIds !== []) {
                        $q->orWhereIn('sasaran_penilaian_id', $sasaranIds);
                    }
                    if ($indikatorIds !== []) {
                        $q->orWhereIn('indikator_penilaian_id', $indikatorIds);
                    }
                })
                ->pluck('id')
                ->all();
            $this->riskChainPurger->deletePemdaItemsByIds($pemdaItemIds);

            $opdItemIds = DB::table('identifikasi_risiko_opd_items')
                ->where(function ($q) use ($sasaranIds, $indikatorIds) {
                    if ($sasaranIds !== []) {
                        $q->orWhereIn('sasaran_penilaian_id', $sasaranIds);
                    }
                    if ($indikatorIds !== []) {
                        $q->orWhereIn('indikator_penilaian_id', $indikatorIds);
                    }
                })
                ->pluck('id')
                ->all();
            $this->riskChainPurger->deleteOpdItemsByIds($opdItemIds);
        }

        if ($indikatorIds !== []) {
            DB::table('laporan_iku_items')->whereIn('indikator_penilaian_id', $indikatorIds)->delete();
            DB::table('indikator_penilaians')->whereIn('id', $indikatorIds)->delete();
        }
        if ($sasaranIds !== []) {
            DB::table('sasaran_penilaians')->whereIn('id', $sasaranIds)->delete();
        }
        DB::table('tujuan_indikators')->where('tujuan_penilaian_id', $id)->delete();
        DB::table('tujuan_penilaians')->where('id', $id)->delete();
    }

    protected function inspectTujuan(string $id): array
    {
        $tujuan = TujuanPenilaian::findOrFail($id);
        $sasaranIds = DB::table('sasaran_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();
        $indikatorIds = DB::table('indikator_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();

        $counts = [
            'Indikator Tujuan' => DB::table('tujuan_indikators')->where('tujuan_penilaian_id', $id)->count(),
            'Sasaran Strategis' => count($sasaranIds),
            'Indikator / IKU' => count($indikatorIds),
        ];

        $konteksIds = DB::table('konteks_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();
        $scopes = $this->riskChainPurger->resolveScopesFromKonteksIds($konteksIds);
        foreach ($scopes as $scope) {
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($scopes === []) {
            $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                ->where('indikator_penilaian_id', $id)
                ->pluck('id')
                ->all();
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectStandaloneOpdRiskItems($standaloneOpdIds));
        }

        if ($sasaranIds !== [] || $indikatorIds !== []) {
            $counts['Butir Risiko Pemda (Form 3A)'] = DB::table('identifikasi_risiko_pemda_items')
                ->where(function ($q) use ($sasaranIds, $indikatorIds) {
                    if ($sasaranIds !== []) {
                        $q->orWhereIn('sasaran_penilaian_id', $sasaranIds);
                    }
                    if ($indikatorIds !== []) {
                        $q->orWhereIn('indikator_penilaian_id', $indikatorIds);
                    }
                })
                ->count();

            if ($scopes === []) {
                $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                    ->where(function ($q) use ($sasaranIds, $indikatorIds) {
                        if ($sasaranIds !== []) {
                            $q->orWhereIn('sasaran_penilaian_id', $sasaranIds);
                        }
                        if ($indikatorIds !== []) {
                            $q->orWhereIn('indikator_penilaian_id', $indikatorIds);
                        }
                    })
                    ->pluck('id')
                    ->all();
                ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectStandaloneOpdRiskItems($standaloneOpdIds));
            }
        }

        $warnings = $scopes !== []
            ? ['Karena Tujuan ini terhubung ke Form 2B, seluruh form lanjutan (Form 2C s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut akan ikut terhapus sesuai prinsip tidak bisa skip langkah.']
            : [];

        return ForceDeleteImpactBuilder::build(
            'tujuan',
            $id,
            "Tujuan: {$tujuan->kode_tujuan} - {$tujuan->tujuan}",
            $counts,
            $warnings
        );
    }

    protected function inspectTujuanIndikator(string $id): array
    {
        $ind = TujuanIndikator::findOrFail($id);
        $konteksIds = DB::table('konteks_penilaian_tujuan_indikators')
            ->where('tujuan_indikator_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();

        $counts = [];
        $scopes = $this->riskChainPurger->resolveScopesFromKonteksIds($konteksIds);
        foreach ($scopes as $scope) {
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($scopes === []) {
            $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                ->where('indikator_penilaian_id', $id)
                ->pluck('id')
                ->all();
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectStandaloneOpdRiskItems($standaloneOpdIds));
        }

        $warnings = $scopes !== []
            ? ['Indikator Tujuan ini terpakai di Form 2B; menghapus paksa akan mereset seluruh form lanjutan (Form 2B s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut.']
            : [];

        return ForceDeleteImpactBuilder::build('tujuan-indikator', $id, "Indikator Tujuan: {$ind->indikator}", $counts, $warnings);
    }

    protected function deleteTujuanIndikatorCascade(string $id): void
    {
        $konteksIds = DB::table('konteks_penilaian_tujuan_indikators')
            ->where('tujuan_indikator_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();

        foreach ($this->riskChainPurger->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->riskChainPurger->purgeForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        DB::table('tujuan_indikators')->where('id', $id)->delete();
    }
}
