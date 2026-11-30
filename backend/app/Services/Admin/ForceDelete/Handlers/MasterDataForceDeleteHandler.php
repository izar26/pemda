<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Master\MasterJenisFraud;
use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUnsurSpip;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\RiskChainPurger;
use Illuminate\Support\Facades\DB;

class MasterDataForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected RiskChainPurger $riskChainPurger,
        protected TujuanForceDeleteHandler $tujuanForceDeleteHandler,
    ) {}

    public function supports(): array
    {
        return ['unsur-spip', 'sub-unsur-spip', 'jenis-fraud', 'sumber-data'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        return match ($type) {
            'unsur-spip' => $this->inspectUnsurSpip($id),
            'sub-unsur-spip' => $this->inspectSubUnsurSpip($id),
            'jenis-fraud' => $this->inspectJenisFraud($id),
            default => $this->inspectSumberData($id),
        };
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        match ($type) {
            'unsur-spip' => $this->deleteUnsurSpipCascade($id),
            'sub-unsur-spip' => $this->deleteSubUnsurSpipCascade($id),
            'jenis-fraud' => $this->deleteJenisFraudCascade($id),
            default => $this->deleteSumberDataCascade($id),
        };
    }

    protected function inspectUnsurSpip(string $id): array
    {
        $unsur = MasterUnsurSpip::findOrFail($id);
        $subIds = DB::table('master_sub_unsur_spips')->where('unsur_spip_id', $id)->pluck('id')->all();
        $analisisIds = $subIds !== []
            ? DB::table('analisis_risikos')->whereIn('sub_unsur_spip_id', $subIds)->pluck('id')->all()
            : [];

        $counts = [
            'Sub-Unsur SPIP' => count($subIds),
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
        ];

        return ForceDeleteImpactBuilder::build('unsur-spip', $id, "Unsur SPIP: {$unsur->nama}", $counts);
    }

    protected function deleteUnsurSpipCascade(string $id): void
    {
        $subIds = DB::table('master_sub_unsur_spips')->where('unsur_spip_id', $id)->pluck('id')->all();
        if ($subIds !== []) {
            $analisisIds = DB::table('analisis_risikos')->whereIn('sub_unsur_spip_id', $subIds)->pluck('id')->all();
            foreach ($this->riskChainPurger->resolveScopesFromAnalisisIds($analisisIds) as $scope) {
                $this->riskChainPurger->invalidatePengajuanForms(
                    $scope['opd_id'],
                    $scope['periode_penilaian_id'],
                    ['4', '5', '6', '7', '8', '9'],
                    'Persetujuan diulang karena Unsur SPIP dihapus paksa oleh Superadmin.'
                );
            }
            $this->riskChainPurger->deleteAnalisisRecordsByIds($analisisIds);
            DB::table('master_sub_unsur_spips')->whereIn('id', $subIds)->delete();
        }
        DB::table('master_unsur_spips')->where('id', $id)->delete();
    }

    protected function inspectSubUnsurSpip(string $id): array
    {
        $sub = MasterSubUnsurSpip::findOrFail($id);
        $analisisIds = DB::table('analisis_risikos')->where('sub_unsur_spip_id', $id)->pluck('id')->all();

        $counts = [
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
        ];

        return ForceDeleteImpactBuilder::build('sub-unsur-spip', $id, "Sub-Unsur SPIP: {$sub->nama}", $counts);
    }

    protected function deleteSubUnsurSpipCascade(string $id): void
    {
        $analisisIds = DB::table('analisis_risikos')->where('sub_unsur_spip_id', $id)->pluck('id')->all();
        foreach ($this->riskChainPurger->resolveScopesFromAnalisisIds($analisisIds) as $scope) {
            $this->riskChainPurger->invalidatePengajuanForms(
                $scope['opd_id'],
                $scope['periode_penilaian_id'],
                ['4', '5', '6', '7', '8', '9'],
                'Persetujuan diulang karena Sub-Unsur SPIP dihapus paksa oleh Superadmin.'
            );
        }
        $this->riskChainPurger->deleteAnalisisRecordsByIds($analisisIds);
        DB::table('master_sub_unsur_spips')->where('id', $id)->delete();
    }

    protected function inspectJenisFraud(string $id): array
    {
        $fraud = MasterJenisFraud::findOrFail($id);
        $counts = [
            'Fraud Risk Assessment (FRA)' => DB::table('fraud_risk_assessments')->where('jenis_fraud_id', $id)->count(),
        ];

        return ForceDeleteImpactBuilder::build('jenis-fraud', $id, "Jenis Fraud: {$fraud->nama}", $counts);
    }

    protected function deleteJenisFraudCascade(string $id): void
    {
        DB::table('fraud_risk_assessments')->where('jenis_fraud_id', $id)->delete();
        DB::table('master_jenis_frauds')->where('id', $id)->delete();
    }

    protected function inspectSumberData(string $id): array
    {
        $sumber = MasterSumberData::findOrFail($id);
        $tujuanIds = DB::table('tujuan_penilaians')->where('sumber_data_id', $id)->pluck('id')->all();
        $konteks2bIds = DB::table('konteks_penilaians')->where('sumber_data_id', $id)->pluck('id')->all();
        $konteks2cIds = DB::table('konteks_operasionals')->where('sumber_data_id', $id)->pluck('id')->all();

        $counts = [
            'Tujuan Renstra' => count($tujuanIds),
        ];

        $handledScopes = [];
        $konteks2bViaTujuan = $tujuanIds !== []
            ? DB::table('konteks_penilaians')->whereIn('tujuan_penilaian_id', $tujuanIds)->pluck('id')->all()
            : [];
        $all2bIds = array_values(array_unique(array_merge($konteks2bIds, $konteks2bViaTujuan)));
        foreach ($this->riskChainPurger->resolveScopesFromKonteksIds($all2bIds) as $scope) {
            $key = $scope['opd_id'].'|'.$scope['periode_penilaian_id'];
            $handledScopes[$key] = true;
            ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($konteks2cIds !== []) {
            $rows2c = DB::table('konteks_operasionals')->whereIn('id', $konteks2cIds)->get(['opd_id', 'periode_penilaian_id']);
            foreach ($rows2c as $row) {
                $key = $row->opd_id.'|'.$row->periode_penilaian_id;
                if (isset($handledScopes[$key])) {
                    continue;
                }
                $handledScopes[$key] = true;
                ForceDeleteImpactBuilder::mergeBuckets($counts, $this->riskChainPurger->inspectForScope((string) $row->opd_id, (string) $row->periode_penilaian_id, '2c'));
            }
        }

        return ForceDeleteImpactBuilder::build('sumber-data', $id, "Sumber Data: {$sumber->nama}", $counts);
    }

    protected function deleteSumberDataCascade(string $id): void
    {
        $tujuanIds = DB::table('tujuan_penilaians')->where('sumber_data_id', $id)->pluck('id')->all();
        $konteks2bIds = DB::table('konteks_penilaians')->where('sumber_data_id', $id)->pluck('id')->all();
        $konteks2cIds = DB::table('konteks_operasionals')->where('sumber_data_id', $id)->pluck('id')->all();

        $handledScopes = [];
        $konteks2bViaTujuan = $tujuanIds !== []
            ? DB::table('konteks_penilaians')->whereIn('tujuan_penilaian_id', $tujuanIds)->pluck('id')->all()
            : [];
        $all2bIds = array_values(array_unique(array_merge($konteks2bIds, $konteks2bViaTujuan)));

        foreach ($this->riskChainPurger->resolveScopesFromKonteksIds($all2bIds) as $scope) {
            $key = $scope['opd_id'].'|'.$scope['periode_penilaian_id'];
            $handledScopes[$key] = true;
            $this->riskChainPurger->purgeForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        if ($konteks2cIds !== []) {
            $rows2c = DB::table('konteks_operasionals')->whereIn('id', $konteks2cIds)->get(['opd_id', 'periode_penilaian_id']);
            foreach ($rows2c as $row) {
                $key = $row->opd_id.'|'.$row->periode_penilaian_id;
                if (isset($handledScopes[$key])) {
                    continue;
                }
                $handledScopes[$key] = true;
                $this->riskChainPurger->purgeForScope((string) $row->opd_id, (string) $row->periode_penilaian_id, '2c');
            }
        }

        foreach ($tujuanIds as $tujuanId) {
            $this->tujuanForceDeleteHandler->deleteTujuanCascade((string) $tujuanId);
        }

        DB::table('master_sumber_datas')->where('id', $id)->delete();
    }
}
