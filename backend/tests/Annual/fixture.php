<?php

declare(strict_types=1);

use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsRisikoPrerequisites;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || DB::connection()->getDriverName() !== 'sqlite'
    || DB::connection()->getDatabaseName() !== getenv('ANNUAL_DB') || $app->configurationIsCached()) {
    throw new RuntimeException('Requires isolated annual test database');
}
Date::setTestNow('2026-06-10 12:00:00');
if (PHP_SAPI === 'cli-server') {
    $app->handleRequest(Request::capture());

    return;
}
(new RbacSeeder)->run();
foreach (['A', 'B', 'C'] as $key) {
    $units[$key] = Opd::create(['nama' => "Dinas $key", 'kode' => "DIN$key", 'singkatan' => "DIN$key", 'kategori' => 'Dinas', 'is_active' => true]);
}
foreach (['super' => 'Superadmin', 'operator' => 'OPD', 'admin' => 'Administrator'] as $login => $role) {
    $users[$login] = User::factory()->create(['email' => "$login@example.test", 'status' => 'active', 'opd_id' => $login === 'operator' ? $units['A']->id : null])->assignRole($role);
}
foreach ([2025 => 'arsip', 2026 => 'aktif', 2027 => 'tidak_aktif'] as $year => $status) {
    $period = PeriodePenilaian::create(['nama_periode' => 'RPJMD 2025 - 2029', 'tahun_mulai' => 2025, 'tahun_akhir' => 2029, 'tahun_penilaian' => $year, 'tanggal_mulai' => "$year-01-02", 'tanggal_akhir' => "$year-12-30", 'status' => $status]);
    foreach ($units as $key => $unit) {
        $goal = TujuanPenilaian::create(['periode_penilaian_id' => $period->id, 'opd_id' => $unit->id, 'kode_tujuan' => "T-$key-$year", 'tujuan' => "Penanda $key $year", 'urutan' => 1, 'created_by' => $users['super']->id]);
        if ($year !== 2027) {
            $state = $year === 2025 ? ($key === 'C' ? 'draft' : 'approved') : ['A' => 'draft', 'B' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR, 'C' => 'approved'][$key];
            $period->pengajuanPenilaians()->create(['opd_id' => $unit->id, 'status' => $state]);
        }
    }
}
$auditor = User::factory()->create(['status' => 'active'])->assignRole('Auditor');
$seed = new class
{
    use SeedsRisikoPrerequisites {seedPrerequisitesBefore as public prepare; }
};
foreach (PeriodePenilaian::all() as $period) {
    AuditorOpdAssignment::create(['opd_id' => $units['A']->id, 'auditor_id' => $auditor->id, 'periode_penilaian_id' => $period->id, 'is_active' => true]);
    if ($period->tahun_penilaian !== 2027) {
        $seed->prepare($units['A']->id, $period->id, 'fra', true);
    }
}
MasterUrusanPemerintahan::create(['kode' => '88', 'nama' => 'Urusan Simulasi', 'is_active' => true, 'urutan' => 2]);
