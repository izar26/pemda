<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RiskChainPurger
{
    /**
     * Tables carrying both opd_id and periode_penilaian_id for transaction scope discovery.
     *
     * @var list<string>
     */
    private const SCOPE_TABLES = [
        'konteks_penilaians',
        'konteks_operasionals',
        'identifikasi_risiko_opds',
        'identifikasi_risiko_opd_operasionals',
        'pengajuan_penilaian_risikos',
        'laporan_iku_monitors',
        'fraud_risk_assessments',
        'status_fraud_risk_assessment_opds',
        'pencatatan_kejadian_risikos',
        'status_kejadian_risiko_opds',
    ];

    /**
     * Inspect all downstream risk & submission records for an OPD + Period scope starting at `2b` or `2c`.
     *
     * @return array<string, int>
     */
    public function inspectForScope(string $opdId, string $periodeId, string $startFromForm = '2b'): array
    {
        $counts = [];

        $counts['Pengajuan Penilaian Risiko'] = DB::table('pengajuan_penilaian_risikos')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->count();

        $monitorIds = DB::table('laporan_iku_monitors')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->pluck('id');
        if ($monitorIds->isNotEmpty()) {
            $counts['Laporan Monitoring IKU'] = $monitorIds->count();
            $counts['Baris Laporan IKU'] = DB::table('laporan_iku_items')
                ->whereIn('laporan_iku_monitor_id', $monitorIds)
                ->count();
        }

        $counts['Fraud Risk Assessment (FRA)'] = DB::table('fraud_risk_assessments')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->count();

        $counts['Pencatatan Kejadian Risiko (Form 10)'] = DB::table('pencatatan_kejadian_risikos')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->count();
        $counts['Konfirmasi Nihil (Form 10 / FRA)'] = DB::table('status_kejadian_risiko_opds')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->count()
            + DB::table('status_fraud_risk_assessment_opds')
                ->where('opd_id', $opdId)
                ->where('periode_penilaian_id', $periodeId)
                ->count();

        $opdItemIds = in_array($startFromForm, ['2b', '2c'], true)
            ? DB::table('identifikasi_risiko_opd_items')
                ->whereIn('identifikasi_risiko_opd_id', DB::table('identifikasi_risiko_opds')
                    ->where('opd_id', $opdId)
                    ->where('periode_penilaian_id', $periodeId)
                    ->select('id'))
                ->pluck('id')
            : collect();

        $operasionalItemIds = DB::table('identifikasi_risiko_opd_operasional_items')
            ->whereIn('identifikasi_risiko_opd_operasional_id', DB::table('identifikasi_risiko_opd_operasionals')
                ->where('opd_id', $opdId)
                ->where('periode_penilaian_id', $periodeId)
                ->select('id'))
            ->pluck('id');

        $counts['Butir Risiko Strategis (Form 3B)'] = $opdItemIds->count();
        $counts['Butir Risiko Operasional (Form 3C)'] = $operasionalItemIds->count();

        $rcaCount = 0;
        if ($opdItemIds->isNotEmpty()) {
            $rcaCount += DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_item_id', $opdItemIds)->count();
        }
        if ($operasionalItemIds->isNotEmpty()) {
            $rcaCount += DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_operasional_item_id', $operasionalItemIds)->count();
        }
        $counts['Analisis Sebab / RCA (Form 4)'] = $rcaCount;

        $analisisIds = $this->findAnalisisIdsByRiskItems($opdItemIds->all(), $operasionalItemIds->all());
        $counts['Analisis Risiko (Form 5)'] = count($analisisIds);
        if ($analisisIds !== []) {
            $counts['Rencana Tindak Pengendalian / RTP (Form 6)'] = DB::table('tindak_pengendalian_risikos')
                ->whereIn('analisis_risiko_id', $analisisIds)->count();
            $counts['Komunikasi Pengendalian (Form 8)'] = DB::table('komunikasi_pengendalian_risikos')
                ->whereIn('analisis_risiko_id', $analisisIds)->count();
            $counts['Pemantauan Pengendalian (Form 9)'] = DB::table('pemantauan_pengendalian_risikos')
                ->whereIn('analisis_risiko_id', $analisisIds)->count();
        }

        $konteks2cIds = DB::table('konteks_operasionals')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->pluck('id');
        if ($konteks2cIds->isNotEmpty()) {
            $counts['Dokumen Form 2C (Konteks Operasional)'] = $konteks2cIds->count();
            $counts['Rincian Program/Kegiatan/Sub-Kegiatan (Form 2C)'] = DB::table('konteks_operasional_items')
                ->whereIn('konteks_operasional_id', $konteks2cIds)->count();
        }

        if ($startFromForm === '2b') {
            $counts['Dokumen Form 2B (Konteks Strategis)'] = DB::table('konteks_penilaians')
                ->where('opd_id', $opdId)
                ->where('periode_penilaian_id', $periodeId)
                ->count();
        }

        return $counts;
    }

    /**
     * Purge all risk forms & submission records for an OPD + Period scope from bottom to top.
     */
    public function purgeForScope(string $opdId, string $periodeId, string $startFromForm = '2b'): void
    {
        $pengajuanIds = DB::table('pengajuan_penilaian_risikos')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->pluck('id');
        if ($pengajuanIds->isNotEmpty()) {
            DB::table('pengajuan_penilaian_risiko_histories')->whereIn('pengajuan_id', $pengajuanIds)->delete();
            DB::table('pengajuan_penilaian_risiko_items')->whereIn('pengajuan_id', $pengajuanIds)->delete();
            DB::table('pengajuan_penilaian_risikos')->whereIn('id', $pengajuanIds)->delete();
        }

        $monitorIds = DB::table('laporan_iku_monitors')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->pluck('id');
        if ($monitorIds->isNotEmpty()) {
            DB::table('laporan_iku_items')->whereIn('laporan_iku_monitor_id', $monitorIds)->delete();
            DB::table('laporan_iku_monitors')->whereIn('id', $monitorIds)->delete();
        }

        DB::table('fraud_risk_assessments')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->delete();
        DB::table('status_fraud_risk_assessment_opds')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->delete();

        DB::table('pencatatan_kejadian_risikos')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->delete();
        DB::table('status_kejadian_risiko_opds')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->delete();

        $doc3cIds = DB::table('identifikasi_risiko_opd_operasionals')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->pluck('id');
        $item3cIds = $doc3cIds->isNotEmpty()
            ? DB::table('identifikasi_risiko_opd_operasional_items')
                ->whereIn('identifikasi_risiko_opd_operasional_id', $doc3cIds)
                ->pluck('id')
                ->all()
            : [];

        $doc3bIds = DB::table('identifikasi_risiko_opds')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->pluck('id');
        $item3bIds = $doc3bIds->isNotEmpty()
            ? DB::table('identifikasi_risiko_opd_items')
                ->whereIn('identifikasi_risiko_opd_id', $doc3bIds)
                ->pluck('id')
                ->all()
            : [];

        $this->deleteAnalisisChainByRiskItems($item3bIds, $item3cIds);

        if ($item3cIds !== []) {
            DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_operasional_item_id', $item3cIds)->delete();
            DB::table('identifikasi_risiko_opd_operasional_items')->whereIn('id', $item3cIds)->delete();
        }
        if ($doc3cIds->isNotEmpty()) {
            DB::table('identifikasi_risiko_opd_operasionals')->whereIn('id', $doc3cIds)->delete();
        }

        if ($item3bIds !== []) {
            DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_item_id', $item3bIds)->delete();
            DB::table('identifikasi_risiko_opd_items')->whereIn('id', $item3bIds)->delete();
        }
        if ($doc3bIds->isNotEmpty()) {
            DB::table('identifikasi_risiko_opds')->whereIn('id', $doc3bIds)->delete();
        }

        $konteks2cIds = DB::table('konteks_operasionals')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->pluck('id');
        if ($konteks2cIds->isNotEmpty()) {
            $konteks2cItemIds = DB::table('konteks_operasional_items')
                ->whereIn('konteks_operasional_id', $konteks2cIds)
                ->pluck('id');
            if ($konteks2cItemIds->isNotEmpty()) {
                DB::table('konteks_operasional_indikators')
                    ->whereIn('item_id', $konteks2cItemIds)
                    ->delete();
                DB::table('konteks_operasional_items')->whereIn('id', $konteks2cItemIds)->delete();
            }
            DB::table('konteks_operasionals')->whereIn('id', $konteks2cIds)->delete();
        }

        if ($startFromForm === '2b') {
            $konteks2bIds = DB::table('konteks_penilaians')
                ->where('opd_id', $opdId)
                ->where('periode_penilaian_id', $periodeId)
                ->pluck('id');
            if ($konteks2bIds->isNotEmpty()) {
                DB::table('konteks_penilaian_sasarans')->whereIn('konteks_penilaian_id', $konteks2bIds)->delete();
                DB::table('konteks_penilaian_indikators')->whereIn('konteks_penilaian_id', $konteks2bIds)->delete();
                DB::table('konteks_penilaian_tujuan_indikators')->whereIn('konteks_penilaian_id', $konteks2bIds)->delete();
                DB::table('konteks_penilaians')->whereIn('id', $konteks2bIds)->delete();
            }
        }
    }

    /**
     * @param  list<string>  $opdItemIds
     * @param  list<string>  $operasionalItemIds
     * @return list<string>
     */
    public function findAnalisisIdsByRiskItems(array $opdItemIds, array $operasionalItemIds): array
    {
        if ($opdItemIds === [] && $operasionalItemIds === []) {
            return [];
        }

        return DB::table('analisis_risikos')
            ->where(function ($q) use ($opdItemIds, $operasionalItemIds) {
                if ($opdItemIds !== []) {
                    $q->orWhereIn('risiko_opd_item_id', $opdItemIds);
                }
                if ($operasionalItemIds !== []) {
                    $q->orWhereIn('risiko_operasional_item_id', $operasionalItemIds);
                }
            })
            ->pluck('id')
            ->all();
    }

    /**
     * @param  list<string>  $opdItemIds
     * @param  list<string>  $operasionalItemIds
     */
    public function deleteAnalisisChainByRiskItems(array $opdItemIds, array $operasionalItemIds): void
    {
        $analisisIds = $this->findAnalisisIdsByRiskItems($opdItemIds, $operasionalItemIds);
        $this->deleteAnalisisRecordsByIds($analisisIds);
    }

    /**
     * @param  list<string>  $analisisIds
     */
    public function deleteAnalisisRecordsByIds(array $analisisIds): void
    {
        if ($analisisIds === []) {
            return;
        }

        DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->delete();
        DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->delete();
        DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->delete();
        DB::table('analisis_risikos')->whereIn('id', $analisisIds)->delete();
    }

    /**
     * @param  list<string>  $pemdaItemIds
     */
    public function deletePemdaItemsByIds(array $pemdaItemIds): void
    {
        if ($pemdaItemIds === []) {
            return;
        }

        DB::table('pencatatan_kejadian_risikos')->whereIn('identifikasi_risiko_pemda_item_id', $pemdaItemIds)->delete();
        DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_pemda_item_id', $pemdaItemIds)->delete();
        DB::table('identifikasi_risiko_pemda_items')->whereIn('id', $pemdaItemIds)->delete();
    }

    /**
     * @param  list<string>  $opdItemIds
     */
    public function deleteOpdItemsByIds(array $opdItemIds): void
    {
        if ($opdItemIds === []) {
            return;
        }

        DB::table('laporan_iku_items')->whereIn('risiko_opd_item_id', $opdItemIds)->delete();
        DB::table('pencatatan_kejadian_risikos')->whereIn('identifikasi_risiko_opd_item_id', $opdItemIds)->delete();
        $this->deleteAnalisisChainByRiskItems($opdItemIds, []);
        DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_item_id', $opdItemIds)->delete();
        DB::table('identifikasi_risiko_opd_items')->whereIn('id', $opdItemIds)->delete();
    }

    /**
     * @param  list<string>  $operasionalItemIds
     */
    public function deleteOperasionalItemsByIds(array $operasionalItemIds): void
    {
        if ($operasionalItemIds === []) {
            return;
        }

        DB::table('laporan_iku_items')->whereIn('risiko_operasional_item_id', $operasionalItemIds)->delete();
        DB::table('pencatatan_kejadian_risikos')->whereIn('identifikasi_risiko_opd_operasional_item_id', $operasionalItemIds)->delete();
        $this->deleteAnalisisChainByRiskItems([], $operasionalItemIds);
        DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_operasional_item_id', $operasionalItemIds)->delete();
        DB::table('identifikasi_risiko_opd_operasional_items')->whereIn('id', $operasionalItemIds)->delete();
    }

    /**
     * Collect all distinct OPD IDs having any planning/risk transaction in a period.
     *
     * @return list<string>
     */
    public function collectOpdIdsForPeriode(string $periodeId): array
    {
        $opdIds = collect();
        foreach (self::SCOPE_TABLES as $table) {
            $opdIds = $opdIds->merge(DB::table($table)->where('periode_penilaian_id', $periodeId)->pluck('opd_id'));
        }

        return $opdIds->filter()->map(fn ($v) => (string) $v)->unique()->values()->all();
    }

    /**
     * Collect all distinct Period IDs having any risk transaction for an OPD.
     *
     * @return list<string>
     */
    public function collectPeriodeIdsForOpd(string $opdId): array
    {
        $periodeIds = collect();
        foreach (self::SCOPE_TABLES as $table) {
            $periodeIds = $periodeIds->merge(DB::table($table)->where('opd_id', $opdId)->pluck('periode_penilaian_id'));
        }

        return $periodeIds->filter()->map(fn ($v) => (string) $v)->unique()->values()->all();
    }

    /**
     * Inspect downstream impact counts for standalone Form 3B items (outside Form 2B scope).
     *
     * @param  list<string>  $opdItemIds
     * @return array<string, int>
     */
    public function inspectStandaloneOpdRiskItems(array $opdItemIds): array
    {
        if ($opdItemIds === []) {
            return [];
        }

        $analisisIds = $this->findAnalisisIdsByRiskItems($opdItemIds, []);

        return [
            'Butir Risiko Strategis (Form 3B)' => count($opdItemIds),
            'Analisis Sebab / RCA (Form 4)' => DB::table('root_cause_analyses')->whereIn('identifikasi_risiko_opd_item_id', $opdItemIds)->count(),
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pencatatan Kejadian Risiko (Form 10)' => DB::table('pencatatan_kejadian_risikos')->whereIn('identifikasi_risiko_opd_item_id', $opdItemIds)->count(),
            'Baris Laporan IKU Terkait' => DB::table('laporan_iku_items')->whereIn('risiko_opd_item_id', $opdItemIds)->count(),
        ];
    }

    /**
     * Invalidate non-draft submission items when underlying risk/context/analysis rows are force-deleted.
     *
     * @param  list<string>  $formCodes
     */
    public function invalidatePengajuanForms(string $opdId, string $periodeId, array $formCodes, string $reason): void
    {
        $submission = DB::table('pengajuan_penilaian_risikos')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->first();

        if (! $submission || $formCodes === []) {
            return;
        }

        $affectedItems = DB::table('pengajuan_penilaian_risiko_items')
            ->where('pengajuan_id', $submission->id)
            ->whereIn('form_code', $formCodes)
            ->where(function ($q) {
                $q->where('status', '!=', 'draft')
                    ->orWhere('status_kepala_opd', '!=', 'draft')
                    ->orWhere('status_auditor', '!=', 'draft')
                    ->orWhere('status_pengawas', '!=', 'draft');
            })
            ->get(['id', 'form_code']);

        if ($affectedItems->isEmpty()) {
            return;
        }

        $now = now();
        DB::table('pengajuan_penilaian_risiko_items')
            ->whereIn('id', $affectedItems->pluck('id')->all())
            ->update([
                'status' => 'draft',
                'status_kepala_opd' => 'draft',
                'status_auditor' => 'draft',
                'status_pengawas' => 'draft',
                'reviewed_at' => null,
                'reviewed_by' => null,
                'updated_at' => $now,
            ]);

        if ($submission->status === 'approved' || $submission->current_tier === 'completed') {
            DB::table('pengajuan_penilaian_risikos')
                ->where('id', $submission->id)
                ->update([
                    'status' => 'draft',
                    'current_tier' => 'operator',
                    'approved_at' => null,
                    'approved_by' => null,
                    'pengawas_approved_at' => null,
                    'updated_at' => $now,
                ]);
        }

        foreach ($affectedItems as $item) {
            DB::table('pengajuan_penilaian_risiko_histories')->insert([
                'id' => (string) Str::uuid7(),
                'pengajuan_id' => $submission->id,
                'form_code' => $item->form_code,
                'action' => 'derived_form_invalidated',
                'catatan' => $reason,
                'user_id' => auth()->id(),
                'created_at' => $now,
            ]);
        }
    }

    /**
     * Collect distinct (opd_id, periode_penilaian_id) scopes for a list of AnalisisRisiko IDs.
     *
     * @param  list<string>  $analisisIds
     * @return list<array{opd_id: string, periode_penilaian_id: string}>
     */
    public function resolveScopesFromAnalisisIds(array $analisisIds): array
    {
        if ($analisisIds === []) {
            return [];
        }

        $scopes = collect();
        $rows3b = DB::table('analisis_risikos as ar')
            ->join('identifikasi_risiko_opd_items as i3b', 'i3b.id', '=', 'ar.risiko_opd_item_id')
            ->join('identifikasi_risiko_opds as d3b', 'd3b.id', '=', 'i3b.identifikasi_risiko_opd_id')
            ->whereIn('ar.id', $analisisIds)
            ->get(['d3b.opd_id', 'd3b.periode_penilaian_id']);
        $scopes = $scopes->merge($rows3b);

        $rows3c = DB::table('analisis_risikos as ar')
            ->join('identifikasi_risiko_opd_operasional_items as i3c', 'i3c.id', '=', 'ar.risiko_operasional_item_id')
            ->join('identifikasi_risiko_opd_operasionals as d3c', 'd3c.id', '=', 'i3c.identifikasi_risiko_opd_operasional_id')
            ->whereIn('ar.id', $analisisIds)
            ->get(['d3c.opd_id', 'd3c.periode_penilaian_id']);
        $scopes = $scopes->merge($rows3c);

        return $scopes
            ->map(fn ($r) => ['opd_id' => (string) $r->opd_id, 'periode_penilaian_id' => (string) $r->periode_penilaian_id])
            ->unique(fn ($s) => $s['opd_id'].'|'.$s['periode_penilaian_id'])
            ->values()
            ->all();
    }

    /**
     * Collect distinct (opd_id, periode_penilaian_id) pairs for impacted Form 2B scopes.
     *
     * @param  list<string>  $konteksIds
     * @return list<array{opd_id: string, periode_penilaian_id: string}>
     */
    public function resolveScopesFromKonteksIds(array $konteksIds): array
    {
        if ($konteksIds === []) {
            return [];
        }

        return DB::table('konteks_penilaians')
            ->whereIn('id', $konteksIds)
            ->get(['opd_id', 'periode_penilaian_id'])
            ->map(fn ($row) => [
                'opd_id' => (string) $row->opd_id,
                'periode_penilaian_id' => (string) $row->periode_penilaian_id,
            ])
            ->unique(fn ($s) => $s['opd_id'].'|'.$s['periode_penilaian_id'])
            ->values()
            ->all();
    }
}
