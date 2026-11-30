<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Support;

use App\Models\User;
use App\Services\Pegawai\PegawaiService;
use Illuminate\Support\Facades\DB;

class UserReferenceCleaner
{
    private const NULLABLE_CREATED_UPDATED_TABLES = [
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

    private const NULLABLE_CREATED_ONLY_TABLES = [
        'periode_penilaians',
        'tujuan_penilaians',
        'tujuan_indikators',
        'sasaran_penilaians',
        'indikator_penilaians',
        'banners',
    ];

    public function __construct(
        protected PegawaiService $pegawaiService,
    ) {}

    /**
     * Detach user/pegawai FK references, revoke tokens/roles, delete user, and re-sync OPD head.
     */
    public function cleanupAndDelete(string $id): void
    {
        $user = User::findOrFail($id);
        $oldOpdId = $user->opd_id ? (string) $user->opd_id : null;

        DB::table('auditor_opd_assignments')->where('auditor_id', $id)->delete();
        DB::table('auditor_opd_assignments')->where('assigned_by', $id)->update(['assigned_by' => null]);

        foreach (self::NULLABLE_CREATED_UPDATED_TABLES as $table) {
            DB::table($table)->where('created_by', $id)->update(['created_by' => null]);
            DB::table($table)->where('updated_by', $id)->update(['updated_by' => null]);
        }

        foreach (self::NULLABLE_CREATED_ONLY_TABLES as $table) {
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
}
