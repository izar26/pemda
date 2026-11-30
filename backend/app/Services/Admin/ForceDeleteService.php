<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\Master\MasterJenisFraud;
use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUnsurSpip;
use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanIndikator;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\IdentifikasiRisikoPemdaItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Pegawai\PegawaiService;
use App\Services\Risiko\IdentifikasiRisikoOpdOperasionalService;
use App\Services\Risiko\IdentifikasiRisikoOpdService;
use App\Services\Risiko\IdentifikasiRisikoPemdaService;
use App\Services\Risiko\KonteksOperasionalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

class ForceDeleteService
{
    public const CONFIRM_PHRASE = 'HAPUS';

    /**
     * Supported entity types for Superadmin Force Delete.
     *
     * @var list<string>
     */
    public const SUPPORTED_TYPES = [
        'periode',
        'opd',
        'tujuan',
        'tujuan-indikator',
        'sasaran',
        'indikator',
        'konteks-strategis',
        'konteks-operasional',
        'konteks-operasional-item',
        'identifikasi-pemda-item',
        'identifikasi-opd-item',
        'identifikasi-operasional-item',
        'unsur-spip',
        'sub-unsur-spip',
        'jenis-fraud',
        'sumber-data',
        'pegawai',
        'user',
        'role',
    ];

    public function __construct(
        protected AuditLogService $auditLogService,
        protected PegawaiService $pegawaiService,
        protected KonteksOperasionalService $konteksOperasionalService,
        protected IdentifikasiRisikoPemdaService $pemdaRiskService,
        protected IdentifikasiRisikoOpdService $opdRiskService,
        protected IdentifikasiRisikoOpdOperasionalService $operasionalRiskService,
    ) {}

    /**
     * Inspect downstream impact before executing Superadmin Force Delete.
     *
     * @return array<string, mixed>
     */
    public function inspectImpact(string $type, string $id, User $actor): array
    {
        $this->assertSupportedType($type);

        return match ($type) {
            'periode' => $this->inspectPeriode($id),
            'opd' => $this->inspectOpd($id, $actor),
            'tujuan' => $this->inspectTujuan($id),
            'tujuan-indikator' => $this->inspectTujuanIndikator($id),
            'sasaran' => $this->inspectSasaran($id),
            'indikator' => $this->inspectIndikator($id),
            'konteks-strategis' => $this->inspectKonteksStrategis($id),
            'konteks-operasional' => $this->inspectKonteksOperasional($id),
            'konteks-operasional-item' => $this->inspectKonteksOperasionalItem($id),
            'identifikasi-pemda-item' => $this->inspectPemdaItem($id),
            'identifikasi-opd-item' => $this->inspectOpdItem($id),
            'identifikasi-operasional-item' => $this->inspectOperasionalItem($id),
            'unsur-spip' => $this->inspectUnsurSpip($id),
            'sub-unsur-spip' => $this->inspectSubUnsurSpip($id),
            'jenis-fraud' => $this->inspectJenisFraud($id),
            'sumber-data' => $this->inspectSumberData($id),
            'pegawai', 'user' => $this->inspectUser($id, $actor, $type),
            'role' => $this->inspectRole($id),
        };
    }

    /**
     * Execute Superadmin Force Delete atomically inside a transaction.
     *
     * @return array<string, mixed>
     */
    public function execute(string $type, string $id, User $actor): array
    {
        $impact = $this->inspectImpact($type, $id, $actor);

        if (! ($impact['can_force_delete'] ?? false)) {
            throw ValidationException::withMessages([
                'force_delete' => [(string) ($impact['blocked_reason'] ?? 'Penghapusan paksa tidak diizinkan untuk entitas ini.')],
            ]);
        }

        DB::transaction(function () use ($type, $id, $actor, $impact) {
            match ($type) {
                'periode' => $this->deletePeriodeCascade($id),
                'opd' => $this->deleteOpdCascade($id),
                'tujuan' => $this->deleteTujuanCascade($id),
                'tujuan-indikator' => $this->deleteTujuanIndikatorCascade($id),
                'sasaran' => $this->deleteSasaranCascade($id),
                'indikator' => $this->deleteIndikatorCascade($id),
                'konteks-strategis' => $this->deleteKonteksStrategisCascade($id),
                'konteks-operasional' => $this->deleteKonteksOperasionalCascade($id),
                'konteks-operasional-item' => $this->deleteKonteksOperasionalItemCascade($id),
                'identifikasi-pemda-item' => $this->deletePemdaItemCascade($id),
                'identifikasi-opd-item' => $this->deleteOpdItemCascade($id),
                'identifikasi-operasional-item' => $this->deleteOperasionalItemCascade($id),
                'unsur-spip' => $this->deleteUnsurSpipCascade($id),
                'sub-unsur-spip' => $this->deleteSubUnsurSpipCascade($id),
                'jenis-fraud' => $this->deleteJenisFraudCascade($id),
                'sumber-data' => $this->deleteSumberDataCascade($id),
                'pegawai', 'user' => $this->deleteUserCascade($id),
                'role' => $this->deleteRoleCascade($id),
            };

            $this->auditLogService->log(
                action: 'SUPERADMIN_FORCE_DELETE',
                module: 'Force Delete',
                description: "Superadmin Force Delete [{$type}]: {$impact['target_label']}",
                user: $actor,
                context: [
                    'action_type' => 'FORCE_DELETE',
                    'entity_type' => $type,
                    'target_id' => $id,
                    'target_label' => $impact['target_label'],
                    'impacts' => $impact['impacts'],
                    'total_affected' => $impact['total_affected'],
                ],
                auditableType: $type,
                auditableId: $id,
            );
        });

        return [
            'message' => "Berhasil menghapus paksa {$impact['target_label']} beserta seluruh data turunannya.",
            'deleted_label' => $impact['target_label'],
            'total_affected' => $impact['total_affected'],
        ];
    }

    protected function assertSupportedType(string $type): void
    {
        if (! in_array($type, self::SUPPORTED_TYPES, true)) {
            abort(404, "Tipe entitas force delete '{$type}' tidak dikenali.");
        }
    }

    /**
     * Format standard impact response payload.
     *
     * @param  array<string, int>  $counts
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    protected function buildImpactResponse(
        string $type,
        string $id,
        string $targetLabel,
        array $counts,
        array $warnings = [],
        bool $canForceDelete = true,
        ?string $blockedReason = null,
    ): array {
        $impacts = [];
        $total = 0;

        foreach ($counts as $label => $count) {
            if ($count > 0) {
                $impacts[] = ['label' => $label, 'count' => $count];
                $total += $count;
            }
        }

        return [
            'type' => $type,
            'id' => $id,
            'target_label' => $targetLabel,
            'can_force_delete' => $canForceDelete,
            'blocked_reason' => $blockedReason,
            'confirm_phrase' => self::CONFIRM_PHRASE,
            'impacts' => $impacts,
            'total_affected' => $total,
            'warning_notes' => $warnings,
        ];
    }

    /**
     * Add or accumulate counts into an associative impact bucket.
     *
     * @param  array<string, int>  $bucket
     * @param  array<string, int>  $addition
     */
    protected function mergeBuckets(array &$bucket, array $addition): void
    {
        foreach ($addition as $label => $count) {
            $bucket[$label] = ($bucket[$label] ?? 0) + $count;
        }
    }

    /**
     * Inspect all downstream risk & submission records for an OPD + Period scope starting at `2b` or `2c`.
     *
     * @return array<string, int>
     */
    protected function inspectRiskChainForScope(string $opdId, string $periodeId, string $startFromForm = '2b'): array
    {
        $counts = [];

        $pengajuanCount = DB::table('pengajuan_penilaian_risikos')
            ->where('opd_id', $opdId)
            ->where('periode_penilaian_id', $periodeId)
            ->count();
        $counts['Pengajuan Penilaian Risiko'] = $pengajuanCount;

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

        $opdItemIds = $startFromForm === '2b'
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

        if ($startFromForm === '2b') {
            // Sequential principle: deleting 2C resets 3B -> FRA if starting from 2B; from 2C also resets 3B if present
        }

        // Since sequential order is 2B -> 2C -> 3B -> 3C -> RCA -> 4..10 -> FRA,
        // deleting 2C must also reset 3B so sequential workflow cannot be skipped.
        if ($startFromForm === '2c') {
            $opdItemIds = DB::table('identifikasi_risiko_opd_items')
                ->whereIn('identifikasi_risiko_opd_id', DB::table('identifikasi_risiko_opds')
                    ->where('opd_id', $opdId)
                    ->where('periode_penilaian_id', $periodeId)
                    ->select('id'))
                ->pluck('id');
        }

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
    protected function purgeRiskChainForScope(string $opdId, string $periodeId, string $startFromForm = '2b'): void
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
    protected function findAnalisisIdsByRiskItems(array $opdItemIds, array $operasionalItemIds): array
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
    protected function deleteAnalisisChainByRiskItems(array $opdItemIds, array $operasionalItemIds): void
    {
        $analisisIds = $this->findAnalisisIdsByRiskItems($opdItemIds, $operasionalItemIds);
        $this->deleteAnalisisRecordsByIds($analisisIds);
    }

    /**
     * @param  list<string>  $analisisIds
     */
    protected function deleteAnalisisRecordsByIds(array $analisisIds): void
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
    protected function deletePemdaItemsByIds(array $pemdaItemIds): void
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
    protected function deleteOpdItemsByIds(array $opdItemIds): void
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
    protected function deleteOperasionalItemsByIds(array $operasionalItemIds): void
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
    protected function collectOpdIdsForPeriode(string $periodeId): array
    {
        $opdIds = collect();
        foreach ([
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
        ] as $table) {
            $opdIds = $opdIds->merge(DB::table($table)->where('periode_penilaian_id', $periodeId)->pluck('opd_id'));
        }

        return $opdIds->filter()->map(fn ($v) => (string) $v)->unique()->values()->all();
    }

    /**
     * Collect all distinct Period IDs having any risk transaction for an OPD.
     *
     * @return list<string>
     */
    protected function collectPeriodeIdsForOpd(string $opdId): array
    {
        $periodeIds = collect();
        foreach ([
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
        ] as $table) {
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
    protected function inspectStandaloneOpdRiskItems(array $opdItemIds): array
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
    protected function invalidatePengajuanForms(string $opdId, string $periodeId, array $formCodes, string $reason): void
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
    protected function resolveScopesFromAnalisisIds(array $analisisIds): array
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
    protected function resolveScopesFromKonteksIds(array $konteksIds): array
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

    // -------------------------------------------------------------------------
    // 1. PERIODE PENILAIAN
    // -------------------------------------------------------------------------

    protected function inspectPeriode(string $id): array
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

        foreach ($this->collectOpdIdsForPeriode($id) as $opdId) {
            $this->mergeBuckets($counts, $this->inspectRiskChainForScope($opdId, $id, '2b'));
        }

        $warnings = [];
        if ($periode->status === 'aktif') {
            $warnings[] = 'Periode ini berstatus AKTIF. Menghapusnya akan menghapus seluruh data perencanaan dan manajemen risiko aktif seluruh OPD pada tahun ini.';
        }

        return $this->buildImpactResponse(
            'periode',
            $id,
            "Periode: {$periode->nama_periode} (Tahun {$periode->tahun_penilaian})",
            $counts,
            $warnings
        );
    }

    protected function deletePeriodeCascade(string $id): void
    {
        foreach ($this->collectOpdIdsForPeriode($id) as $opdId) {
            $this->purgeRiskChainForScope($opdId, $id, '2b');
        }

        $pemdaDocIds = DB::table('identifikasi_risiko_pemdas')->where('periode_penilaian_id', $id)->pluck('id');
        if ($pemdaDocIds->isNotEmpty()) {
            $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')
                ->whereIn('identifikasi_risiko_pemda_id', $pemdaDocIds)
                ->pluck('id')
                ->all();
            $this->deletePemdaItemsByIds($pemdaItemIds);
            DB::table('identifikasi_risiko_pemdas')->whereIn('id', $pemdaDocIds)->delete();
        }

        DB::table('indikator_penilaians')->where('periode_penilaian_id', $id)->delete();
        DB::table('sasaran_penilaians')->where('periode_penilaian_id', $id)->delete();
        DB::table('tujuan_indikators')->where('periode_penilaian_id', $id)->delete();
        DB::table('tujuan_penilaians')->where('periode_penilaian_id', $id)->delete();
        DB::table('periode_penilaians')->where('id', $id)->delete();
    }

    // -------------------------------------------------------------------------
    // 2. OPD
    // -------------------------------------------------------------------------

    protected function inspectOpd(string $id, User $actor): array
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

        foreach ($this->collectPeriodeIdsForOpd($id) as $periodeId) {
            $this->mergeBuckets($counts, $this->inspectRiskChainForScope($id, $periodeId, '2b'));
        }

        return $this->buildImpactResponse(
            'opd',
            $id,
            "OPD: {$opd->kode} - {$opd->nama}",
            $counts,
            ['Seluruh akun pegawai, data Renstra, dan dokumen manajemen risiko OPD ini akan terhapus permanen.'],
            $canForce,
            $blockedReason
        );
    }

    protected function deleteOpdCascade(string $id): void
    {
        foreach ($this->collectPeriodeIdsForOpd($id) as $periodeId) {
            $this->purgeRiskChainForScope($id, $periodeId, '2b');
        }

        $pemdaDocIds = DB::table('identifikasi_risiko_pemdas')->where('opd_id', $id)->pluck('id');
        if ($pemdaDocIds->isNotEmpty()) {
            $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')
                ->whereIn('identifikasi_risiko_pemda_id', $pemdaDocIds)
                ->pluck('id')
                ->all();
            $this->deletePemdaItemsByIds($pemdaItemIds);
            DB::table('identifikasi_risiko_pemdas')->whereIn('id', $pemdaDocIds)->delete();
        }

        DB::table('indikator_penilaians')->where('opd_id', $id)->delete();
        DB::table('sasaran_penilaians')->where('opd_id', $id)->delete();
        DB::table('tujuan_indikators')->where('opd_id', $id)->delete();
        DB::table('tujuan_penilaians')->where('opd_id', $id)->delete();
        DB::table('auditor_opd_assignments')->where('opd_id', $id)->delete();

        $userIds = DB::table('users')->where('opd_id', $id)->pluck('id');
        foreach ($userIds as $userId) {
            $this->deleteUserCascade((string) $userId);
        }

        DB::table('opds')->where('id', $id)->delete();
    }

    // -------------------------------------------------------------------------
    // 3. TUJUAN, TUJUAN INDIKATOR, SASARAN, INDIKATOR
    // -------------------------------------------------------------------------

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
        $scopes = $this->resolveScopesFromKonteksIds($konteksIds);
        foreach ($scopes as $scope) {
            $this->mergeBuckets($counts, $this->inspectRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($scopes === []) {
            $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                ->where('indikator_penilaian_id', $id)
                ->pluck('id')
                ->all();
            $this->mergeBuckets($counts, $this->inspectStandaloneOpdRiskItems($standaloneOpdIds));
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
                $this->mergeBuckets($counts, $this->inspectStandaloneOpdRiskItems($standaloneOpdIds));
            }
        }

        $warnings = $scopes !== []
            ? ['Karena Tujuan ini terhubung ke Form 2B, seluruh form lanjutan (Form 2C s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut akan ikut terhapus sesuai prinsip tidak bisa skip langkah.']
            : [];

        return $this->buildImpactResponse(
            'tujuan',
            $id,
            "Tujuan: {$tujuan->kode_tujuan} - {$tujuan->tujuan}",
            $counts,
            $warnings
        );
    }

    protected function deleteTujuanCascade(string $id): void
    {
        $sasaranIds = DB::table('sasaran_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();
        $indikatorIds = DB::table('indikator_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();

        $konteksIds = DB::table('konteks_penilaians')->where('tujuan_penilaian_id', $id)->pluck('id')->all();
        foreach ($this->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->purgeRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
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
            $this->deletePemdaItemsByIds($pemdaItemIds);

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
            $this->deleteOpdItemsByIds($opdItemIds);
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

    protected function inspectTujuanIndikator(string $id): array
    {
        $ind = TujuanIndikator::findOrFail($id);
        $konteksIds = DB::table('konteks_penilaian_tujuan_indikators')
            ->where('tujuan_indikator_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();

        $counts = [];
        $scopes = $this->resolveScopesFromKonteksIds($konteksIds);
        foreach ($scopes as $scope) {
            $this->mergeBuckets($counts, $this->inspectRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($scopes === []) {
            $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                ->where('indikator_penilaian_id', $id)
                ->pluck('id')
                ->all();
            $this->mergeBuckets($counts, $this->inspectStandaloneOpdRiskItems($standaloneOpdIds));
        }

        $warnings = $scopes !== []
            ? ['Indikator Tujuan ini terpakai di Form 2B; menghapus paksa akan mereset seluruh form lanjutan (Form 2B s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut.']
            : [];

        return $this->buildImpactResponse('tujuan-indikator', $id, "Indikator Tujuan: {$ind->indikator}", $counts, $warnings);
    }

    protected function deleteTujuanIndikatorCascade(string $id): void
    {
        $konteksIds = DB::table('konteks_penilaian_tujuan_indikators')
            ->where('tujuan_indikator_id', $id)
            ->pluck('konteks_penilaian_id')
            ->all();

        foreach ($this->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->purgeRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        DB::table('tujuan_indikators')->where('id', $id)->delete();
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
        $scopes = $this->resolveScopesFromKonteksIds($konteksIds);
        foreach ($scopes as $scope) {
            $this->mergeBuckets($counts, $this->inspectRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($scopes === []) {
            $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                ->where('indikator_penilaian_id', $id)
                ->pluck('id')
                ->all();
            $this->mergeBuckets($counts, $this->inspectStandaloneOpdRiskItems($standaloneOpdIds));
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
            $this->mergeBuckets($counts, $this->inspectStandaloneOpdRiskItems($standaloneOpdIds));
        }

        $warnings = $scopes !== []
            ? ['Sasaran ini terpakai di Form 2B; menghapus paksa akan mereset seluruh rantai risiko (Form 2B s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut.']
            : [];

        return $this->buildImpactResponse(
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
        foreach ($this->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->purgeRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')
            ->where('sasaran_penilaian_id', $id)
            ->when($indikatorIds !== [], fn ($q) => $q->orWhereIn('indikator_penilaian_id', $indikatorIds))
            ->pluck('id')
            ->all();
        $this->deletePemdaItemsByIds($pemdaItemIds);

        $opdItemIds = DB::table('identifikasi_risiko_opd_items')
            ->where('sasaran_penilaian_id', $id)
            ->when($indikatorIds !== [], fn ($q) => $q->orWhereIn('indikator_penilaian_id', $indikatorIds))
            ->pluck('id')
            ->all();
        $this->deleteOpdItemsByIds($opdItemIds);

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
        $scopes = $this->resolveScopesFromKonteksIds($konteksIds);
        foreach ($scopes as $scope) {
            $this->mergeBuckets($counts, $this->inspectRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($scopes === []) {
            $standaloneOpdIds = DB::table('identifikasi_risiko_opd_items')
                ->where('indikator_penilaian_id', $id)
                ->pluck('id')
                ->all();
            $this->mergeBuckets($counts, $this->inspectStandaloneOpdRiskItems($standaloneOpdIds));
        }

        $warnings = $scopes !== []
            ? ['Indikator ini terpakai di Form 2B; menghapus paksa akan mereset seluruh rantai risiko (Form 2B s.d. FRA, Laporan IKU, dan Pengajuan Review) pada OPD & periode tersebut.']
            : [];

        return $this->buildImpactResponse(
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
        foreach ($this->resolveScopesFromKonteksIds($konteksIds) as $scope) {
            $this->purgeRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        $pemdaItemIds = DB::table('identifikasi_risiko_pemda_items')->where('indikator_penilaian_id', $id)->pluck('id')->all();
        $this->deletePemdaItemsByIds($pemdaItemIds);

        $opdItemIds = DB::table('identifikasi_risiko_opd_items')->where('indikator_penilaian_id', $id)->pluck('id')->all();
        $this->deleteOpdItemsByIds($opdItemIds);

        DB::table('laporan_iku_items')->where('indikator_penilaian_id', $id)->delete();
        DB::table('indikator_penilaians')->where('id', $id)->delete();
    }

    // -------------------------------------------------------------------------
    // 4. FORM 2B, FORM 2C, ITEM 2C, DAN FORM 3A/3B/3C
    // -------------------------------------------------------------------------

    protected function inspectKonteksStrategis(string $id): array
    {
        $konteks = KonteksPenilaian::with('opd')->findOrFail($id);
        $counts = $this->inspectRiskChainForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2b');

        return $this->buildImpactResponse(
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
        $this->purgeRiskChainForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2b');
    }

    protected function inspectKonteksOperasional(string $id): array
    {
        $konteks = KonteksOperasional::with('opd')->findOrFail($id);
        $counts = $this->inspectRiskChainForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2c');

        return $this->buildImpactResponse(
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
        $this->purgeRiskChainForScope((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id, '2c');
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

    protected function inspectKonteksOperasionalItem(string $id): array
    {
        $item = KonteksOperasionalItem::findOrFail($id);
        $treeIds = $this->collectKonteksItemTreeBottomUp($id);
        $childNodesCount = max(0, count($treeIds) - 1);

        $risk3cIds = DB::table('identifikasi_risiko_opd_operasional_items')
            ->whereIn('operasional_sub_kegiatan_id', $treeIds)
            ->pluck('id')
            ->all();

        $analisisIds = $this->findAnalisisIdsByRiskItems([], $risk3cIds);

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

        return $this->buildImpactResponse(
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
        $this->deleteOperasionalItemsByIds($risk3cItems->pluck('id')->all());

        foreach ($affectedDocIds as $docId) {
            $doc = IdentifikasiRisikoOpdOperasional::with(['periode', 'opd'])->find($docId);
            if ($doc) {
                $this->resequenceOperasionalDoc($doc);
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
            $this->invalidatePengajuanForms(
                (string) $konteks->opd_id,
                (string) $konteks->periode_penilaian_id,
                ['2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10', 'fra'],
                'Persetujuan diulang karena rincian Form 2C menjadi kosong setelah Superadmin Force Delete.'
            );
        } elseif ($risk3cItems->isNotEmpty()) {
            $this->invalidatePengajuanForms(
                (string) $konteks->opd_id,
                (string) $konteks->periode_penilaian_id,
                ['2c', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10'],
                'Persetujuan diulang karena rincian Form 2C & risiko 3C dihapus paksa oleh Superadmin.'
            );
        }
    }

    protected function inspectPemdaItem(string $id): array
    {
        $item = IdentifikasiRisikoPemdaItem::findOrFail($id);
        $counts = [
            'Analisis Sebab / RCA (Form 4)' => DB::table('root_cause_analyses')->where('identifikasi_risiko_pemda_item_id', $id)->count(),
            'Pencatatan Kejadian Risiko (Form 10)' => DB::table('pencatatan_kejadian_risikos')->where('identifikasi_risiko_pemda_item_id', $id)->count(),
        ];

        return $this->buildImpactResponse('identifikasi-pemda-item', $id, "Risiko 3A: {$item->kode_risiko}", $counts);
    }

    protected function deletePemdaItemCascade(string $id): void
    {
        $item = IdentifikasiRisikoPemdaItem::with('dokumen.periode')->findOrFail($id);
        $dokumen = $item->dokumen;
        $this->deletePemdaItemsByIds([$id]);

        if ($dokumen) {
            $remaining = $dokumen->items()->orderBy('urutan', 'asc')->get();
            $tahun = (string) ($dokumen->periode->tahun_mulai ?? date('Y'));
            foreach ($remaining as $idx => $rem) {
                $newNo = $idx + 1;
                $rem->nomor_urut = $newNo;
                $rem->urutan = $newNo;
                $rem->kode_risiko = $this->pemdaRiskService->generateKodeRisiko($tahun, (string) $rem->kategori_risiko, $newNo);
                $rem->saveQuietly();
            }

            $this->invalidatePengajuanForms(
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
        $analisisIds = $this->findAnalisisIdsByRiskItems([$id], []);

        $counts = [
            'Analisis Sebab / RCA (Form 4)' => DB::table('root_cause_analyses')->where('identifikasi_risiko_opd_item_id', $id)->count(),
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pencatatan Kejadian Risiko (Form 10)' => DB::table('pencatatan_kejadian_risikos')->where('identifikasi_risiko_opd_item_id', $id)->count(),
            'Baris Laporan IKU Terkait' => DB::table('laporan_iku_items')->where('risiko_opd_item_id', $id)->count(),
        ];

        return $this->buildImpactResponse('identifikasi-opd-item', $id, "Risiko 3B: {$item->kode_risiko}", $counts);
    }

    protected function deleteOpdItemCascade(string $id): void
    {
        $item = IdentifikasiRisikoOpdItem::with('dokumen.periode', 'dokumen.opd')->findOrFail($id);
        $dokumen = $item->dokumen;
        $this->deleteOpdItemsByIds([$id]);

        if ($dokumen) {
            $remaining = $dokumen->items()->orderBy('urutan', 'asc')->get();
            $tahun = (string) ($dokumen->periode->tahun_mulai ?? date('Y'));
            $singkatan = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');
            foreach ($remaining as $idx => $rem) {
                $newNo = $idx + 1;
                $rem->nomor_urut = $newNo;
                $rem->urutan = $newNo;
                $rem->kode_risiko = $this->opdRiskService->generateKodeRisiko($tahun, $singkatan, (string) $rem->kategori_risiko, $newNo);
                $rem->saveQuietly();
            }

            $this->invalidatePengajuanForms(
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
        $analisisIds = $this->findAnalisisIdsByRiskItems([], [$id]);

        $counts = [
            'Analisis Sebab / RCA (Form 4)' => DB::table('root_cause_analyses')->where('identifikasi_risiko_opd_operasional_item_id', $id)->count(),
            'Analisis Risiko (Form 5)' => count($analisisIds),
            'Rencana Tindak Pengendalian / RTP (Form 6)' => $analisisIds !== [] ? DB::table('tindak_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Komunikasi Pengendalian (Form 8)' => $analisisIds !== [] ? DB::table('komunikasi_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pemantauan Pengendalian (Form 9)' => $analisisIds !== [] ? DB::table('pemantauan_pengendalian_risikos')->whereIn('analisis_risiko_id', $analisisIds)->count() : 0,
            'Pencatatan Kejadian Risiko (Form 10)' => DB::table('pencatatan_kejadian_risikos')->where('identifikasi_risiko_opd_operasional_item_id', $id)->count(),
            'Baris Laporan IKU Terkait' => DB::table('laporan_iku_items')->where('risiko_operasional_item_id', $id)->count(),
        ];

        return $this->buildImpactResponse('identifikasi-operasional-item', $id, "Risiko 3C: {$item->kode_risiko}", $counts);
    }

    protected function deleteOperasionalItemCascade(string $id): void
    {
        $item = IdentifikasiRisikoOpdOperasionalItem::with('dokumen.periode', 'dokumen.opd')->findOrFail($id);
        $dokumen = $item->dokumen;
        $this->deleteOperasionalItemsByIds([$id]);

        if ($dokumen) {
            $this->resequenceOperasionalDoc($dokumen);
            $this->invalidatePengajuanForms(
                (string) $dokumen->opd_id,
                (string) $dokumen->periode_penilaian_id,
                ['3c', 'rca', '4', '5', '6', '7', '8', '9', '10'],
                'Persetujuan diulang karena butir risiko Form 3C dihapus paksa oleh Superadmin.'
            );
        }
    }

    protected function resequenceOperasionalDoc(IdentifikasiRisikoOpdOperasional $dokumen): void
    {
        $remaining = $dokumen->items()->orderBy('urutan', 'asc')->get();
        $tahun = (string) ($dokumen->periode->tahun_mulai ?? date('Y'));
        $singkatan = $dokumen->singkatan_opd ?: ($dokumen->opd?->singkatan ?: 'OPD');
        foreach ($remaining as $idx => $rem) {
            $newNo = $idx + 1;
            $rem->nomor_urut = $newNo;
            $rem->urutan = $newNo;
            $rem->kode_risiko = $this->operasionalRiskService->generateKodeRisiko($tahun, $singkatan, (string) $rem->kategori_risiko, $newNo);
            $rem->saveQuietly();
        }
    }

    // -------------------------------------------------------------------------
    // 5. MASTER DATA (UNSUR SPIP, SUB-UNSUR SPIP, JENIS FRAUD, SUMBER DATA)
    // -------------------------------------------------------------------------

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

        return $this->buildImpactResponse('unsur-spip', $id, "Unsur SPIP: {$unsur->nama}", $counts);
    }

    protected function deleteUnsurSpipCascade(string $id): void
    {
        $subIds = DB::table('master_sub_unsur_spips')->where('unsur_spip_id', $id)->pluck('id')->all();
        if ($subIds !== []) {
            $analisisIds = DB::table('analisis_risikos')->whereIn('sub_unsur_spip_id', $subIds)->pluck('id')->all();
            foreach ($this->resolveScopesFromAnalisisIds($analisisIds) as $scope) {
                $this->invalidatePengajuanForms(
                    $scope['opd_id'],
                    $scope['periode_penilaian_id'],
                    ['4', '5', '6', '7', '8', '9'],
                    'Persetujuan diulang karena Unsur SPIP dihapus paksa oleh Superadmin.'
                );
            }
            $this->deleteAnalisisRecordsByIds($analisisIds);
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

        return $this->buildImpactResponse('sub-unsur-spip', $id, "Sub-Unsur SPIP: {$sub->nama}", $counts);
    }

    protected function deleteSubUnsurSpipCascade(string $id): void
    {
        $analisisIds = DB::table('analisis_risikos')->where('sub_unsur_spip_id', $id)->pluck('id')->all();
        foreach ($this->resolveScopesFromAnalisisIds($analisisIds) as $scope) {
            $this->invalidatePengajuanForms(
                $scope['opd_id'],
                $scope['periode_penilaian_id'],
                ['4', '5', '6', '7', '8', '9'],
                'Persetujuan diulang karena Sub-Unsur SPIP dihapus paksa oleh Superadmin.'
            );
        }
        $this->deleteAnalisisRecordsByIds($analisisIds);
        DB::table('master_sub_unsur_spips')->where('id', $id)->delete();
    }

    protected function inspectJenisFraud(string $id): array
    {
        $fraud = MasterJenisFraud::findOrFail($id);
        $counts = [
            'Fraud Risk Assessment (FRA)' => DB::table('fraud_risk_assessments')->where('jenis_fraud_id', $id)->count(),
        ];

        return $this->buildImpactResponse('jenis-fraud', $id, "Jenis Fraud: {$fraud->nama}", $counts);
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
        foreach ($this->resolveScopesFromKonteksIds($all2bIds) as $scope) {
            $key = $scope['opd_id'].'|'.$scope['periode_penilaian_id'];
            $handledScopes[$key] = true;
            $this->mergeBuckets($counts, $this->inspectRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b'));
        }

        if ($konteks2cIds !== []) {
            $rows2c = DB::table('konteks_operasionals')->whereIn('id', $konteks2cIds)->get(['opd_id', 'periode_penilaian_id']);
            foreach ($rows2c as $row) {
                $key = $row->opd_id.'|'.$row->periode_penilaian_id;
                if (isset($handledScopes[$key])) {
                    continue;
                }
                $handledScopes[$key] = true;
                $this->mergeBuckets($counts, $this->inspectRiskChainForScope((string) $row->opd_id, (string) $row->periode_penilaian_id, '2c'));
            }
        }

        return $this->buildImpactResponse('sumber-data', $id, "Sumber Data: {$sumber->nama}", $counts);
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

        foreach ($this->resolveScopesFromKonteksIds($all2bIds) as $scope) {
            $key = $scope['opd_id'].'|'.$scope['periode_penilaian_id'];
            $handledScopes[$key] = true;
            $this->purgeRiskChainForScope($scope['opd_id'], $scope['periode_penilaian_id'], '2b');
        }

        if ($konteks2cIds !== []) {
            $rows2c = DB::table('konteks_operasionals')->whereIn('id', $konteks2cIds)->get(['opd_id', 'periode_penilaian_id']);
            foreach ($rows2c as $row) {
                $key = $row->opd_id.'|'.$row->periode_penilaian_id;
                if (isset($handledScopes[$key])) {
                    continue;
                }
                $handledScopes[$key] = true;
                $this->purgeRiskChainForScope((string) $row->opd_id, (string) $row->periode_penilaian_id, '2c');
            }
        }

        foreach ($tujuanIds as $tujuanId) {
            $this->deleteTujuanCascade((string) $tujuanId);
        }

        DB::table('master_sumber_datas')->where('id', $id)->delete();
    }

    // -------------------------------------------------------------------------
    // 6. PEGAWAI / USER & ROLE
    // -------------------------------------------------------------------------

    protected function inspectUser(string $id, User $actor, string $type): array
    {
        $user = User::findOrFail($id);

        $canForce = true;
        $blockedReason = null;
        if ((string) $user->id === (string) $actor->id) {
            $canForce = false;
            $blockedReason = 'Anda tidak dapat menghapus paksa akun Anda sendiri yang sedang login.';
        } elseif ($user->hasRole('Superadmin') && User::role('Superadmin')->count() <= 1) {
            $canForce = false;
            $blockedReason = 'Tidak dapat menghapus satu-satunya akun Superadmin yang ada di sistem.';
        }

        $counts = [
            'Penugasan Evaluator / Auditor' => DB::table('auditor_opd_assignments')->where('auditor_id', $id)->count(),
            'Token Login Aktif' => DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->where('tokenable_id', $id)
                ->count(),
        ];

        $warnings = [
            'Riwayat pembuat/pengubah dokumen perencanaan & risiko (created_by / updated_by) akan dilepas (SET NULL) sehingga dokumen OPD tetap utuh.',
        ];
        if ($user->jabatan === 'Kepala OPD') {
            $warnings[] = 'Pegawai ini sedang menjabat Kepala OPD; data kepala OPD terkait akan disinkronkan ulang.';
        }

        return $this->buildImpactResponse(
            $type,
            $id,
            "Pegawai: {$user->name}",
            $counts,
            $warnings,
            $canForce,
            $blockedReason
        );
    }

    protected function deleteUserCascade(string $id): void
    {
        $user = User::findOrFail($id);
        $oldOpdId = $user->opd_id ? (string) $user->opd_id : null;

        DB::table('auditor_opd_assignments')->where('auditor_id', $id)->delete();
        DB::table('auditor_opd_assignments')->where('assigned_by', $id)->update(['assigned_by' => null]);

        $nullableCreatedUpdatedTables = [
            'konteks_penilaians',
            'konteks_operasionals',
            'identifikasi_risiko_pemdas',
            'identifikasi_risiko_pemda_items',
            'identifikasi_risiko_opds',
            'identifikasi_risiko_opd_items',
            'identifikasi_risiko_opd_operasionals',
            'identifikasi_risiko_opd_operasional_items',
            'root_cause_analyses',
            'fraud_risk_assessments',
            'laporan_iku_monitors',
        ];
        foreach ($nullableCreatedUpdatedTables as $table) {
            DB::table($table)->where('created_by', $id)->update(['created_by' => null]);
            DB::table($table)->where('updated_by', $id)->update(['updated_by' => null]);
        }

        foreach (['periode_penilaians', 'tujuan_penilaians', 'tujuan_indikators', 'sasaran_penilaians', 'indikator_penilaians', 'banners'] as $table) {
            DB::table($table)->where('created_by', $id)->update(['created_by' => null]);
        }

        DB::table('status_kejadian_risiko_opds')->where('confirmed_by', $id)->update(['confirmed_by' => null]);
        DB::table('status_fraud_risk_assessment_opds')->where('confirmed_by', $id)->update(['confirmed_by' => null]);
        DB::table('audit_log_archives')->where('user_id', $id)->update(['user_id' => null]);
        DB::table('audit_log_archives')->where('archived_by', $id)->update(['archived_by' => null]);
        DB::table('audit_logs')->where('user_id', $id)->update(['user_id' => null]);
        DB::table('login_logs')->where('user_id', $id)->update(['user_id' => null]);

        foreach (['auditor_id', 'submitted_by', 'approved_by', 'kepala_opd_id', 'pengawas_id'] as $col) {
            DB::table('pengajuan_penilaian_risikos')->where($col, $id)->update([$col => null]);
        }
        DB::table('pengajuan_penilaian_risiko_items')->where('reviewed_by', $id)->update(['reviewed_by' => null]);
        DB::table('pengajuan_penilaian_risiko_histories')->where('user_id', $id)->update(['user_id' => null]);

        $user->tokens()->delete();
        $user->syncRoles([]);
        $user->delete();

        if ($oldOpdId) {
            $this->pegawaiService->syncOpdKepala($oldOpdId);
        }
    }

    protected function inspectRole(string $id): array
    {
        $role = Role::findOrFail($id);
        $canForce = ! $role->is_system;
        $blockedReason = $role->is_system
            ? "Peran sistem bawaan ('{$role->name}') diproteksi mutlak dan tidak dapat dihapus."
            : null;

        $counts = [
            'Pegawai yang Memiliki Peran Ini (Akan Dicabut)' => $role->users()->count(),
        ];

        return $this->buildImpactResponse(
            'role',
            $id,
            "Peran (Role): {$role->name}",
            $counts,
            ['Peran ini akan dicabut dari seluruh pegawai terkait sebelum dihapus.'],
            $canForce,
            $blockedReason
        );
    }

    protected function deleteRoleCascade(string $id): void
    {
        $role = Role::findOrFail($id);
        DB::table('model_has_roles')->where('role_id', $role->id)->delete();
        DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
        $role->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
