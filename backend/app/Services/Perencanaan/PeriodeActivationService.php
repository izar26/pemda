<?php

namespace App\Services\Perencanaan;

use App\Models\Perencanaan\PeriodePenilaian;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PeriodeActivationService
{
    public function __construct(private AuditLogService $audit) {}

    // Shared locks let OPDs save concurrently, but never across an activation boundary.
    public static function lock(bool $shared = false): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select($shared ? 'select pg_advisory_xact_lock_shared(702601)' : 'select pg_advisory_xact_lock(702601)');
        }
    }

    public function activate(PeriodePenilaian $cycle, array $options = []): PeriodePenilaian
    {
        abort_unless(auth()->user()?->can('periode.edit'), 403);
        $override = (bool) ($options['override'] ?? false);
        abort_if($override && ! auth()->user()->can('periode.override_tahun'), 403);

        return DB::transaction(function () use ($cycle, $options, $override) {
            self::lock();
            $active = PeriodePenilaian::where('status', 'aktif')->lockForUpdate()->first();
            $year = (int) ($options['tahun_penilaian'] ?? $cycle->tahun_penilaian);
            if ($year < $cycle->tahun_mulai || $year > $cycle->tahun_akhir) {
                throw ValidationException::withMessages(['tahun_penilaian' => 'Tahun di luar rentang RPJMD.']);
            }
            $target = PeriodePenilaian::where('tahun_penilaian', $year)->where('tahun_mulai', $cycle->tahun_mulai)
                ->where('tahun_akhir', $cycle->tahun_akhir)->lockForUpdate()->firstOrFail();
            if ($target->is($active)) {
                return $target->setAttribute('previous_periode_id', $active->id)->setAttribute('override_applied', false);
            }
            if (array_key_exists('expected_active_periode_id', $options) && $options['expected_active_periode_id'] !== $active?->id) {
                abort(409, 'Tahun aktif telah berubah. Muat ulang sebelum mengaktifkan tahun lain.');
            }
            $pending = $active?->pendingSubmissions()->count() ?? 0;
            if ($pending && ! $override) {
                throw ValidationException::withMessages(['status' => "Masih ada {$pending} pengajuan dalam proses. Selesaikan review atau gunakan izin aktivasi paksa."]);
            }
            if ($override && trim($options['alasan'] ?? '') === '') {
                throw ValidationException::withMessages(['alasan' => 'Alasan wajib diisi.']);
            }
            $active?->update(['status' => $active->tahun_penilaian < $year ? 'arsip' : 'tidak_aktif']);
            PeriodePenilaian::where('status', 'tidak_aktif')->where('tahun_penilaian', '<', $year)->update(['status' => 'arsip']);
            $target->update(['status' => 'aktif']);
            $this->audit->log($override ? 'periode.override_tahun' : 'periode.activate', 'Perencanaan Kinerja', "Aktivasi tahun {$year}", auth()->user(), [
                'from_periode_id' => $active?->id, 'from_year' => $active?->tahun_penilaian,
                'to_periode_id' => $target->id, 'to_year' => $year, 'pending_submission_count' => $pending, 'affected_opd_count' => $active?->affectedOpdCount() ?? 0,
                'reason' => $override ? trim($options['alasan']) : null,
            ], PeriodePenilaian::class, $target->id);

            return $target->load('creator')
                ->setAttribute('previous_periode_id', $active?->id)
                ->setAttribute('override_applied', $override);
        });
    }
}
