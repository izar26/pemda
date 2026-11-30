<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\IdentifikasiRisikoPemdaItem;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\RiskChainPurger;
use App\Services\Admin\ForceDelete\Support\RiskDocResequencer;
use Illuminate\Support\Facades\DB;

class RiskItemForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected RiskChainPurger $riskChainPurger,
        protected RiskDocResequencer $resequencer,
    ) {}

    public function supports(): array
    {
        return [
            'identifikasi-pemda-item',
            'identifikasi-opd-item',
            'identifikasi-operasional-item',
        ];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        return match ($type) {
            'identifikasi-pemda-item' => $this->inspectPemdaItem($id),
            'identifikasi-opd-item' => $this->inspectOpdItem($id),
            default => $this->inspectOperasionalItem($id),
        };
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        match ($type) {
            'identifikasi-pemda-item' => $this->deletePemdaItemCascade($id),
            'identifikasi-opd-item' => $this->deleteOpdItemCascade($id),
            default => $this->deleteOperasionalItemCascade($id),
        };
    }

    protected function inspectPemdaItem(string $id): array
    {
        $item = IdentifikasiRisikoPemdaItem::findOrFail($id);
        $counts = [
            'Analisis Sebab / RCA (Form 4)' => DB::table('root_cause_analyses')->where('identifikasi_risiko_pemda_item_id', $id)->count(),
            'Pencatatan Kejadian Risiko (Form 10)' => DB::table('pencatatan_kejadian_risikos')->where('identifikasi_risiko_pemda_item_id', $id)->count(),
        ];

        return ForceDeleteImpactBuilder::build('identifikasi-pemda-item', $id, "Risiko 3A: {$item->kode_risiko}", $counts);
    }

    protected function deletePemdaItemCascade(string $id): void
    {
        $item = IdentifikasiRisikoPemdaItem::with('dokumen.periode')->findOrFail($id);
        $dokumen = $item->dokumen;
        $this->riskChainPurger->deletePemdaItemsByIds([$id]);

        if ($dokumen) {
            $this->resequencer->resequencePemda($dokumen);
            $this->riskChainPurger->invalidatePengajuanForms(
                (string) $dokumen->opd_id,
                (string) $dokumen->periode_penilaian_id,
                ['3a', 'rca', '10'],
                'Persetujuan diulang karena butir risiko Form 3A dihapus paksa oleh Superadmin.'
            );
        }
    }

    protected function inspectOpdItem(string $id): array
    {
        $item = IdentifikasiRisikoOpdItem::findOrFail($id);
        $analisisIds = $this->riskChainPurger->findAnalisisIdsByRiskItems([$id], []);

        $counts = [
            'Analisis Sebab / RCA (Form 4)' => DB::table('root_cause_analyses')->where('identifikasi_risiko_opd_item_id', $id)->count(),
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pencatatan Kejadian Risiko (Form 10)' => DB::table('pencatatan_kejadian_risikos')->where('identifikasi_risiko_opd_item_id', $id)->count(),
            'Baris Laporan IKU Terkait' => DB::table('laporan_iku_items')->where('risiko_opd_item_id', $id)->count(),
        ];

        return ForceDeleteImpactBuilder::build('identifikasi-opd-item', $id, "Risiko 3B: {$item->kode_risiko}", $counts);
    }

    protected function deleteOpdItemCascade(string $id): void
    {
        $item = IdentifikasiRisikoOpdItem::with('dokumen.periode', 'dokumen.opd')->findOrFail($id);
        $dokumen = $item->dokumen;
        $this->riskChainPurger->deleteOpdItemsByIds([$id]);

        if ($dokumen) {
            $this->resequencer->resequenceOpd($dokumen);
            $this->riskChainPurger->invalidatePengajuanForms(
                (string) $dokumen->opd_id,
                (string) $dokumen->periode_penilaian_id,
                ['3b', 'rca', '4', '5', '6', '7', '8', '9', '10'],
                'Persetujuan diulang karena butir risiko Form 3B dihapus paksa oleh Superadmin.'
            );
        }
    }

    protected function inspectOperasionalItem(string $id): array
    {
        $item = IdentifikasiRisikoOpdOperasionalItem::findOrFail($id);
        $analisisIds = $this->riskChainPurger->findAnalisisIdsByRiskItems([], [$id]);

        $counts = [
            'Analisis Sebab / RCA (Form 4)' => DB::table('root_cause_analyses')->where('identifikasi_risiko_opd_operasional_item_id', $id)->count(),
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pencatatan Kejadian Risiko (Form 10)' => DB::table('pencatatan_kejadian_risikos')->where('identifikasi_risiko_opd_operasional_item_id', $id)->count(),
            'Baris Laporan IKU Terkait' => DB::table('laporan_iku_items')->where('risiko_operasional_item_id', $id)->count(),
        ];

        return ForceDeleteImpactBuilder::build('identifikasi-operasional-item', $id, "Risiko 3C: {$item->kode_risiko}", $counts);
    }

    protected function deleteOperasionalItemCascade(string $id): void
    {
        $item = IdentifikasiRisikoOpdOperasionalItem::with('dokumen.periode', 'dokumen.opd')->findOrFail($id);
        $dokumen = $item->dokumen;
        $this->riskChainPurger->deleteOperasionalItemsByIds([$id]);

        if ($dokumen) {
            $this->resequencer->resequenceOperasional($dokumen);
            $this->riskChainPurger->invalidatePengajuanForms(
                (string) $dokumen->opd_id,
                (string) $dokumen->periode_penilaian_id,
                ['3c', 'rca', '4', '5', '6', '7', '8', '9', '10'],
                'Persetujuan diulang karena butir risiko Form 3C dihapus paksa oleh Superadmin.'
            );
        }
    }
}
