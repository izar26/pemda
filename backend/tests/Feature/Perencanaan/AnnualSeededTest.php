<?php

declare(strict_types=1);

namespace Tests\Feature\Perencanaan;

use App\Models\Master\MasterSumberData;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\OpdSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsRisikoPrerequisites;
use Tests\TestCase;

final class AnnualSeededTest extends TestCase
{
    use RefreshDatabase, SeedsRisikoPrerequisites;

    private function cycle(int $start, int $year, string $status): PeriodePenilaian
    {
        return PeriodePenilaian::create(['nama_periode' => "RPJMD $start", 'tahun_mulai' => $start, 'tahun_akhir' => $start + 4, 'tahun_penilaian' => $year, 'tanggal_mulai' => "$year-01-02", 'tanggal_akhir' => "$year-12-30", 'status' => $status]);
    }

    private function snapshot(): array
    {
        $tables = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table === 'periode_penilaians') {
                continue;
            }
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode($row, JSON_THROW_ON_ERROR))->sort()->values();
            if ($rows->isNotEmpty()) {
                $tables[$table] = hash('sha256', $rows->toJson());
            }
        }
        ksort($tables);

        return $tables;
    }

    public function test_two_legacy_cycles_preserve_seeded_records_and_assignments(): void
    {
        $this->travelTo('2026-06-10');
        $migration = require database_path('migrations/2026_12_14_000000_support_annual_periode_penilaians.php');
        $migration->down();
        $this->seed(DatabaseSeeder::class);
        $units = Opd::orderBy('kode')->get();
        $this->assertGreaterThan(2, $units->count());
        $auditor = User::factory()->create(['status' => 'active'])->assignRole('Auditor');
        $old = $this->cycle(2020, 2024, 'arsip');
        $current = $this->cycle(2025, 2026, 'aktif');
        foreach ($units as $i => $unit) {
            AuditorOpdAssignment::create(['opd_id' => $unit->id, 'periode_penilaian_id' => $current->id, 'auditor_id' => $auditor->id, 'is_active' => true]);
            $this->ensurePengajuanApproved($unit->id, $old->id);
            $current->pengajuanPenilaians()->create(['opd_id' => $unit->id, 'status' => $i % 2 ? 'draft' : 'approved']);
        }
        foreach ([$old, $current] as $period) {
            $this->seedPrerequisitesBefore($units->first()->id, $period->id, 'fra', true);
        }
        $this->artisan('periode:audit --json')->assertSuccessful();
        $before = $this->snapshot();
        $migration->up();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(range(2020, 2029), PeriodePenilaian::orderBy('tahun_penilaian')->pluck('tahun_penilaian')->all());
        $this->assertSame($current->id, PeriodePenilaian::where('status', 'aktif')->sole()->id);
        $this->assertSame($old->id, PeriodePenilaian::where('tahun_penilaian', 2024)->sole()->id);
        $this->artisan('periode:audit --json')->assertSuccessful();
    }

    public function test_overlap_fails_before_schema_or_data_changes(): void
    {
        $migration = require database_path('migrations/2026_12_14_000000_support_annual_periode_penilaians.php');
        $migration->down();
        $this->cycle(2020, 2023, 'arsip');
        $this->cycle(2024, 2026, 'aktif');
        $this->artisan('periode:audit --json')->assertFailed();
        try {
            $migration->up();
            $this->fail('Siklus bertumpuk diterima');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('bertumpuk', $e->getMessage());
        }
        $this->assertDatabaseCount('periode_penilaians', 2);
        $this->assertTrue(Schema::hasIndex('periode_penilaians', 'unique_cycle_periode'));
    }

    public function test_unassigned_year_is_not_inferred_from_active_cycle(): void
    {
        $migration = require database_path('migrations/2026_12_14_000000_support_annual_periode_penilaians.php');
        $migration->down();
        $this->seed(OpdSeeder::class);
        $assignment = AuditorOpdAssignment::create(['opd_id' => Opd::firstOrFail()->id, 'auditor_id' => User::factory()->create()->id, 'is_active' => true]);
        $this->cycle(2025, 2026, 'aktif');
        $this->artisan('periode:audit --json')->assertFailed();
        try {
            $migration->up();
            $this->fail('Penugasan tanpa tahun diterima');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('tanpa tahun', $e->getMessage());
        }
        $this->assertNull($assignment->fresh()->periode_penilaian_id);
        $this->assertDatabaseCount('periode_penilaians', 1);
    }

    public function test_existing_custom_permissions_survive_repeated_override_migration(): void
    {
        $this->seed(RbacSeeder::class);
        $migration = require database_path('migrations/2026_12_14_000100_add_periode_override_permission.php');
        $migration->down();
        $custom = Role::create(['name' => 'Pengelola Tahunan', 'guard_name' => 'web']);
        $custom->givePermissionTo('periode.edit');
        $operator = User::factory()->create()->assignRole($custom);
        $super = User::factory()->create()->assignRole('Superadmin');
        $password = $super->getAuthPassword();
        $migration->up();
        $migration->up();
        $this->assertTrue($operator->fresh()->hasRole($custom));
        $this->assertSame($password, $super->fresh()->getAuthPassword());
        $this->assertSame(['periode.edit'], $custom->fresh()->permissions->pluck('name')->all());
        $this->assertSame(['Superadmin'], Role::permission('periode.override_tahun')->pluck('name')->all());
    }

    public function test_seeded_active_crud_and_archive_writes_with_current_header(): void
    {
        $this->travelTo('2026-06-10');
        $this->seed(DatabaseSeeder::class);
        $old = $this->cycle(2020, 2024, 'arsip');
        $current = $this->cycle(2025, 2026, 'aktif');
        $opd = Opd::where('kode', 'Dinkes')->sole();
        $auditor = User::factory()->create(['status' => 'active'])->assignRole('Auditor');
        foreach ([$old, $current] as $period) {
            AuditorOpdAssignment::create(['opd_id' => $opd->id, 'periode_penilaian_id' => $period->id, 'auditor_id' => $auditor->id, 'is_active' => true]);
        }
        $this->seedPrerequisitesBefore($opd->id, $old->id, 'fra', true);
        $submission = $this->ensurePengajuanApproved($opd->id, $old->id);
        $this->withHeader('X-Periode-Id', $current->id)->actingAs(User::factory()->create(['status' => 'active'])->assignRole('Superadmin'));
        $payload = ['opd_id' => $opd->id, 'sumber_data_id' => MasterSumberData::where('is_active', true)->firstOrFail()->id, 'tujuan' => 'Tujuan tahun berjalan', 'periode_penilaian_id' => $current->id];
        $base = '/api/perencanaan/tujuan';
        $id = $this->postJson($base, $payload)->assertCreated()->json('data.id');
        $this->getJson("$base/$id")->assertOk()->assertJsonPath('data.tujuan', $payload['tujuan']);
        $payload['tujuan'] = 'Hasil revisi tahun berjalan';
        $this->putJson("$base/$id", $payload)->assertOk()->assertJsonPath('data.tujuan', $payload['tujuan']);
        $this->deleteJson("$base/$id")->assertSuccessful();
        $this->assertDatabaseMissing('tujuan_penilaians', ['id' => $id]);
        $risk = IdentifikasiRisikoOpd::where('periode_penilaian_id', $old->id)->sole();
        $context = KonteksOperasional::where('periode_penilaian_id', $old->id)->sole();
        $urls = ["/api/risiko/identifikasi-opd/{$risk->id}/items/".$risk->items()->firstOrFail()->id, "/api/risiko/konteks-operasional/{$context->id}/items/".$context->items()->firstOrFail()->id];
        foreach (['tujuan' => 'tujuan_penilaians', 'sasaran' => 'sasaran_penilaians', 'iku' => 'indikator_penilaians'] as $route => $table) {
            $urls[] = "/api/perencanaan/$route/".DB::table($table)->where('periode_penilaian_id', $old->id)->sole()->id;
        }
        $before = $this->snapshot();
        foreach ($urls as $url) {
            $this->deleteJson($url)->assertConflict();
        }
        $this->postJson("/api/pengawasan/review-risiko/{$submission->id}/start")->assertConflict();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_stale_tab_is_rejected_on_every_annual_write_route_before_binding_or_validation(): void
    {
        $this->travelTo('2026-06-10');
        $this->seed(RbacSeeder::class);
        $stale = $this->cycle(2020, 2024, 'arsip');
        $this->cycle(2025, 2026, 'aktif');
        $this->actingAs(User::factory()->create(['status' => 'active'])->assignRole('Superadmin'))->withHeader('X-Periode-Id', $stale->id);
        $before = $this->snapshot();
        $checked = [];
        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (! preg_match('~^api/(risiko|perencanaan|pengawasan|survei)/~', $uri, $match)
                || preg_match('~^api/perencanaan/periode(?:/|$)~', $uri)) {
                continue;
            }
            foreach (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) as $method) {
                foreach (str_contains($uri, '{source}') ? ['3b', '3c'] : [''] as $source) {
                    $path = preg_replace('/\{[^}]+\}/', (string) Str::uuid7(), str_replace('{source}', $source, $uri));
                    $result = $this->json($method, "/$path");
                    $this->assertSame(409, $result->status(), "$method $path: ".$result->getContent());
                    $checked[$match[1]] = true;
                }
            }
        }
        $this->assertEqualsCanonicalizing(['perencanaan', 'risiko', 'pengawasan', 'survei'], array_keys($checked));
        $this->assertSame($before, $this->snapshot());
    }
}
