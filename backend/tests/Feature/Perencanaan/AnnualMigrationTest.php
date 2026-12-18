<?php

namespace Tests\Feature\Perencanaan;

use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnualMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_existing_uuid_schedule_and_submission(): void
    {
        $migration = require database_path('migrations/2026_12_14_000000_support_annual_periode_penilaians.php');
        $migration->down();
        $year = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2025-2029', 'tahun_mulai' => 2025, 'tahun_akhir' => 2029, 'tahun_penilaian' => 2026,
            'tanggal_mulai' => '2026-01-07', 'tanggal_akhir' => '2026-11-30', 'tanggal_perpanjangan' => '2027-01-10', 'status' => 'aktif',
        ]);
        $opd = Opd::create(['nama' => 'Dinas Kesehatan', 'kode' => '1.02', 'singkatan' => 'DINKES', 'kategori' => 'Dinas', 'is_active' => true]);
        $submission = $year->pengajuanPenilaians()->create(['opd_id' => $opd->id, 'status' => 'approved']);

        $migration->up();

        $this->assertSame(range(2025, 2029), PeriodePenilaian::orderBy('tahun_penilaian')->pluck('tahun_penilaian')->all());
        $this->assertSame($year->id, PeriodePenilaian::where('status', 'aktif')->sole()->id);
        $this->assertSame('2027-01-10', $year->fresh()->tanggal_perpanjangan->toDateString());
        $this->assertDatabaseCount('pengajuan_penilaian_risikos', 1);
        $this->assertDatabaseHas('pengajuan_penilaian_risikos', ['id' => $submission->id, 'periode_penilaian_id' => $year->id, 'status' => 'approved']);
        $this->artisan('periode:audit --json')->assertSuccessful();
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }
}
