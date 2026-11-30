<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\RiskChainPurger;
use App\Services\Admin\ForceDelete\Support\RiskDocResequencer;
use App\Services\Risiko\KonteksOperasionalService;
use Illuminate\Support\Facades\DB;

class KonteksForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected RiskChainPurger $riskChainPurger,
        protected RiskDocResequencer $resequencer,
        protected KonteksOperasionalService $konteksOperasionalService,
    ) {}

    public function supports(): array
    {
        return ['konteks-strategis', 'konteks-operasional', 'konteks-operasional-item'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        return match ($type) {
            'konteks-strategis' => $this->inspectKonteksStrategis($id),
            'konteks-operasional' => $this->inspectKonteksOperasional($id),
            default => $this->inspectKonteksOperasionalItem($id),
        };
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        match ($type) {
            'konteks-strategis' => $this->deleteKonteksStrategisCascade($id),
            'konteks-operasional' => $this->deleteKonteksOperasionalCascade($id),
            default => $this->deleteKonteksOperasionalItemCascade($id),
        };
    }

    protected function inspectKonteksStrategis(string $id): array
    {
        $konteks = KonteksPenilaian::with('opd')->findOrFail($id);
        $counts = $this->riskChainPurger->inspectForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2b');

        return ForceDeleteImpactBuilder::build(
            'konteks-strategis',
            $id,
            'Form 2B Konteks Strategis: '.($konteks->opd?->nama ?? $id),
            $counts,
            ['Seluruh form lanjutan (Form 2C s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode ini akan ikut terhapus.']
        );
    }

    protected function deleteKonteksStrategisCascade(string $id): void
    {
        $konteks = KonteksPenilaian::findOrFail($id);
        $this->riskChainPurger->purgeForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2b');
    }

    protected function inspectKonteksOperasional(string $id): array
    {
        $konteks = KonteksOperasional::with('opd')->findOrFail($id);
        $counts = $this->riskChainPurger->inspectForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2c');

        return ForceDeleteImpactBuilder::build(
            'konteks-operasional',
            $id,
            'Form 2C Konteks Operasional: '.($konteks->opd?->nama ?? $id),
            $counts,
            ['Seluruh form lanjutan setelah Form 2C (Form 3B/3C s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode ini akan ikut terhapus.']
        );
    }

    protected function deleteKonteksOperasionalCascade(string $id): void
    {
        $konteks = KonteksOperasional::findOrFail($id);
        $this->riskChainPurger->purgeForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2c');
    }

    protected function inspectKonteksOperasionalItem(string $id): array
    {
        $item = KonteksOperasionalItem::findOrFail($id);
        $treeIds = $this->collectKonteksItemTreeBottomUp($id);
        $childNodesCount = max(0, count($treeIds) - 1);

        $risk3cIds = DB::table('identifikasi_risiko_opd_operasional_items')
            ->whereIn('operasional_sub_kegiatan_id', $treeIds)
            ->pluck('id')
            ->all();

        $analisisIds = $this->riskChainPurger->findAnalisisIdsByRiskItems([], $risk3cIds);

        $counts = [
            'Sub-Rincian (Kegiatan / Sub-Kegiatan)' => $childNodesCount,
            'Indikator Keluaran (Form 2C)' => DB::table('konteks_operasional_indikators')->whereIn('item_id', $treeIds)->count(),
            'Butir Risiko Operasional (Form 3C)' => count($risk3cIds),
            'Analisis Sebab / RCA (Form 4)' => $risk3cIds !== [] ? DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_operasional_item_id', $risk3cIds)->count() : 0,
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pencatatan Kejadian Risiko (Form 10)' => $risk3cIds !== [] ? DB::table('pencatatan_kejadian_risikos')->whereIn('identifikasi_risiko_opd_operasional_item_id', $risk3cIds)->count() : 0,
            'Baris Laporan IKU Terkait' => $risk3cIds !== [] ? DB::table('laporan_iku_items')->whereIn('risiko_operasional_item_id', $risk3cIds)->count() : 0,
        ];

        return ForceDeleteImpactBuilder::build(
            'konteks-operasional-item',
            $id,
            "Item Form 2C: {$item->kode} - {$item->nama}",
            $counts
        );
    }

    protected function deleteKonteksOperasionalItemCascade(string $id): void
    {
        $item = KonteksOperasionalItem::findOrFail($id);
        $konteks = KonteksOperasional::findOrFail($item->konteks_operasional_id);
        $treeIds = $this->collectKonteksItemTreeBottomUp($id);

        $risk3cItems = IdentifikasiRisikoOpdOperasionalItem::whereIn('operasional_sub_kegiatan_id', $treeIds)->get();
        $affectedDocIds = $risk3cItems->pluck('identifikasi_risiko_opd_operasional_id')->unique()->all();
        $this->riskChainPurger->deleteOperasionalItemsByIds($risk3cItems->pluck('id')->all());

        foreach ($affectedDocIds as $docId) {
            $doc = IdentifikasiRisikoOpdOperasional::with(['periode', 'opd'])->find($docId);
            if ($doc) {
                $this->resequencer->resequenceOperasional($doc);
            }
        }

        DB::table('konteks_operasional_indikators')->whereIn('item_id', $treeIds)->delete();
        foreach ($treeIds as $nodeId) {
            DB::table('konteks_operasional_items')->where('id', $nodeId)->delete();
        }

        $this->konteksOperasionalService->recalculateTreeCodes($konteks);

        $remainingNodes = DB::table('konteks_operasional_items')
            ->where('konteks_operasional_id', $konteks->id)
            ->count();

        if ($remainingNodes === 0) {
            $this->riskChainPurger->invalidatePengajuanForms(
                (string) $konteks->opd_id,
                (string) $konteks->periode_penilaian_id,
                ['2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10', 'fra'],
                'Persetujuan diulang karena rincian Form 2C menjadi kosong setelah Superadmin Force Delete.'
            );
        } elseif ($risk3cItems->isNotEmpty()) {
            $this->riskChainPurger->invalidatePengajuanForms(
                (string) $konteks->opd_id,
                (string) $konteks->periode_penilaian_id,
                ['2c', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10'],
                'Persetujuan diulang karena rincian Form 2C & risiko 3C dihapus paksa oleh Superadmin.'
            );
        }
    }

    /**
     * Collect all descendant IDs (bottom-up ordered) for a Form 2C hierarchy item.
     *
     * @return list<string>
     */
    protected function collectKonteksItemTreeBottomUp(string $rootId): array
    {
        $children = DB::table('konteks_operasional_items')
            ->where('parent_id', $rootId)
            ->pluck('id')
            ->all();

        $ordered = [];
        foreach ($children as $childId) {
            foreach ($this->collectKonteksItemTreeBottomUp((string) $childId) as $descId) {
                $ordered[] = $descId;
            }
        }
        $ordered[] = $rootId;

        return $ordered;
    }
}
