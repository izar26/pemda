<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\RiskChainPurger;
use Illuminate\Support\Facades\DB;

class SasaranIndikatorForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected RiskChainPurger $riskChainPurger,
    ) {}

    public function supports(): array
    {
        return ['sasaran', 'indikator'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        return $type === 'sasaran'
            ? $this->inspectSasaran($id)
            : $this->inspectIndikator($id);
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        if ($type === 'sasaran') {
            $this->deleteSasaranCascade($id);

            return;
        }

        $this->deleteIndikatorCascade($id);
    }

    protected function inspectSasaran(string $id): array
    {
        $sasaran = SasaranPenilaian::findOrFail($id);
        $indikatorIds = DB::table('indikator_penilaians')->where('sasaran_penilaian_id', $id)->pluck('id')->all();

        $counts = [
            'Indikator / IKU' => count($indikatorIds),
        ];

        $konteksIds = DB::table('konteks_penilaian_sasarans')
            ->where('sasaran_penilaian_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();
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

        $counts['Butir Risiko Pemda (Form 3A)'] = DB::table('identifikasi_risiko_pemda_items')
            ->where('sasaran_penilaian_id', $id)
            ->when($indikatorIds !== [], fn ($q) => $q->orWhereIn('indikator_penilaian_id', $indikatorIds))
            ->count();

        if ($scopes === []) {
            $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                ->where('sasaran_penilaian_id', $id)
                ->when($indikatorIds !== [], fn ($q) => $q->orWhereIn('indikator_penilaian_id', $indikatorIds))
                ->pluck('id')
                ->all();
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectStandaloneOpdRiskItems($standaloneOpdIds));
        }

        $warnings = $scopes !== []
            ? ['Sasaran ini terpakai di Form 2B; menghapus paksa akan mereset seluruh rantai risiko (Form 2B s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut.']
            : [];

        return ForceDeleteImpactBuilder::build(
            'sasaran',
            $id,
            "Sasaran: {$sasaran->kode_sasaran} - {$sasaran->sasaran}",
            $counts,
            $warnings
        );
    }

    protected function deleteSasaranCascade(string $id): void
    {
        $indikatorIds = DB::table('indikator_penilaians')->where('sasaran_penilaian_id', $id)->pluck('id')->all();

        $konteksIds = DB::table('konteks_penilaian_sasarans')
            ->where('sasaran_penilaian_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();
        foreach ($this->riskChainPurger->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->riskChainPurger->purgeForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')
            ->where('sasaran_penilaian_id', $id)
            ->when($indikatorIds !== [], fn ($q) => $q->orWhereIn('indikator_penilaian_id', $indikatorIds))
            ->pluck('id')
            ->all();
        $this->riskChainPurger->deletePemdaItemsByIds($pemdaItemIds);

        $opdItemIds = DB::table('identifikasi_risiko_opd_items')
            ->where('sasaran_penilaian_id', $id)
            ->when($indikatorIds !== [], fn ($q) => $q->orWhereIn('indikator_penilaian_id', $indikatorIds))
            ->pluck('id')
            ->all();
        $this->riskChainPurger->deleteOpdItemsByIds($opdItemIds);

        if ($indikatorIds !== []) {
            DB::table('laporan_iku_items')->whereIn('indikator_penilaian_id', $indikatorIds)->delete();
            DB::table('indikator_penilaians')->whereIn('id', $indikatorIds)->delete();
        }
        DB::table('sasaran_penilaians')->where('id', $id)->delete();
    }

    protected function inspectIndikator(string $id): array
    {
        $indikator = IndikatorPenilaian::findOrFail($id);
        $counts = [
            'Baris Laporan IKU' => DB::table('laporan_iku_items')->where('indikator_penilaian_id', $id)->count(),
            'Butir Risiko Pemda (Form 3A)' => DB::table('identifikasi_risiko_pemda_items')->where('indikator_penilaian_id', $id)->count(),
        ];

        $konteksIds = DB::table('konteks_penilaian_indikators')
            ->where('indikator_penilaian_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();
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
            ? ['Indikator ini terpakai di Form 2B; menghapus paksa akan mereset seluruh rantai risiko (Form 2B s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut.']
            : [];

        return ForceDeleteImpactBuilder::build(
            'indikator',
            $id,
            "Indikator: {$indikator->kode_indikator} - {$indikator->indikator}",
            $counts,
            $warnings
        );
    }

    protected function deleteIndikatorCascade(string $id): void
    {
        $konteksIds = DB::table('konteks_penilaian_indikators')
            ->where('indikator_penilaian_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();
        foreach ($this->riskChainPurger->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->riskChainPurger->purgeForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')->where('indikator_penilaian_id', $id)->pluck('id')->all();
        $this->riskChainPurger->deletePemdaItemsByIds($pemdaItemIds);

        $opdItemIds = DB::table('identifikasi_risiko_opd_items')->where('indikator_penilaian_id', $id)->pluck('id')->all();
        $this->riskChainPurger->deleteOpdItemsByIds($opdItemIds);

        DB::table('laporan_iku_items')->where('indikator_penilaian_id', $id)->delete();
        DB::table('indikator_penilaians')->where('id', $id)->delete();
    }
}
