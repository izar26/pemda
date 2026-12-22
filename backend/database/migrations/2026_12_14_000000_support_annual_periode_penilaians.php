<?php

use App\Services\Perencanaan\Support\LegacyAuditorMapping;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE periode_penilaians, auditor_opd_assignments IN SHARE ROW EXCLUSIVE MODE');
            }
            $this->migrateCycles();
        });
    }

    private function migrateCycles(): void
    {
        $cycles = DB::table('periode_penilaians')->get();
        $active = $cycles->where('status', 'aktif');
        if ($active->count() > 1) {
            throw new RuntimeException('Lebih dari satu tahun aktif. Jalankan php artisan periode:audit.');
        }
        $years = [];
        $missing = [];
        foreach ($cycles as $cycle) {
            if ($cycle->tahun_akhir - $cycle->tahun_mulai !== 4 || $cycle->tahun_penilaian < $cycle->tahun_mulai || $cycle->tahun_penilaian > $cycle->tahun_akhir) {
                throw new RuntimeException("Rentang tidak valid: {$cycle->id}");
            }
            foreach (range($cycle->tahun_mulai, $cycle->tahun_akhir) as $year) {
                if (isset($years[$year])) {
                    throw new RuntimeException("Siklus bertumpuk pada {$year}. Rekonsiliasi manual diperlukan.");
                }
                $years[$year] = true;
                if ($year !== (int) $cycle->tahun_penilaian) {
                    $missing[] = [
                        'id' => (string) Str::uuid7(), 'tahun_penilaian' => $year,
                        'nama_periode' => $cycle->nama_periode, 'tahun_mulai' => $cycle->tahun_mulai,
                        'tahun_akhir' => $cycle->tahun_akhir, 'created_by' => $cycle->created_by,
                        'tanggal_mulai' => "$year-01-02", 'tanggal_akhir' => "$year-12-30",
                        'status' => $year < ($active->first()?->tahun_penilaian ?? $cycle->tahun_penilaian) ? 'arsip' : 'tidak_aktif',
                        'created_at' => now(), 'updated_at' => now(),
                    ];
                }
            }
        }
        LegacyAuditorMapping::preview($cycles)->apply();

        Schema::table('periode_penilaians', function (Blueprint $table) {
            $table->dropUnique('unique_cycle_periode');
            $table->unique('tahun_penilaian', 'uq_periode_tahun_penilaian');
        });
        DB::statement("CREATE UNIQUE INDEX uq_periode_single_active ON periode_penilaians(status) WHERE status = 'aktif'");
        DB::table('periode_penilaians')->insert($missing);
        Schema::table('auditor_opd_assignments', function (Blueprint $table) {
            $table->dropUnique('auditor_opd_assignments_opd_id_unique');
            $table->unique(['opd_id', 'periode_penilaian_id'], 'uq_auditor_opd_year');
        });
    }

    public function down(): void
    {
        if (DB::table('periode_penilaians')->select('tahun_mulai', 'tahun_akhir')->groupBy('tahun_mulai', 'tahun_akhir')->havingRaw('count(*) > 1')->exists()
            || DB::table('auditor_opd_assignments')->select('opd_id')->groupBy('opd_id')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Rollback akan menghilangkan histori tahunan. Gunakan pemulihan terverifikasi.');
        }
        DB::statement('DROP INDEX uq_periode_single_active');
        Schema::table('periode_penilaians', function (Blueprint $table) {
            $table->dropUnique('uq_periode_tahun_penilaian');
            $table->unique(['tahun_mulai', 'tahun_akhir'], 'unique_cycle_periode');
        });
        Schema::table('auditor_opd_assignments', function (Blueprint $table) {
            $table->dropUnique('uq_auditor_opd_year');
            $table->unique('opd_id', 'auditor_opd_assignments_opd_id_unique');
        });
    }
};
