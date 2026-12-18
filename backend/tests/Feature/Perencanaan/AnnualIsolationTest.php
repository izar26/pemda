<?php

declare(strict_types=1);

namespace Tests\Feature\Perencanaan;

use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsRisikoPrerequisites;
use Tests\TestCase;

final class AnnualIsolationTest extends TestCase
{
    use RefreshDatabase, SeedsRisikoPrerequisites;

    public function test_annual_lists_match_exact_year_and_operator_even_with_another_opd_filter(): void
    {
        $this->travelTo('2026-06-10');
        $this->seed(RbacSeeder::class);
        foreach (['A', 'B'] as $code) {
            $units[$code] = Opd::create(['nama' => "Dinas $code", 'kode' => $code, 'singkatan' => "DIN$code", 'kategori' => 'Dinas', 'is_active' => true]);
        }
        foreach ([2025 => 'arsip', 2026 => 'aktif', 2027 => 'tidak_aktif'] as $year => $status) {
            $periods[$year] = PeriodePenilaian::create(['nama_periode' => 'RPJMD 2025 - 2029', 'tahun_mulai' => 2025, 'tahun_akhir' => 2029, 'tahun_penilaian' => $year, 'tanggal_mulai' => "$year-01-02", 'tanggal_akhir' => "$year-12-30", 'status' => $status]);
            foreach ($units as $unit) {
                $this->seedPrerequisitesBefore($unit->id, $periods[$year]->id, '2c');
            }
        }
        $this->actingAs(User::factory()->create(['opd_id' => $units['A']->id, 'status' => 'active'])->assignRole('OPD'));
        foreach (['tujuan' => TujuanPenilaian::class, 'sasaran' => SasaranPenilaian::class, 'iku' => IndikatorPenilaian::class] as $route => $model) {
            foreach ($periods as $period) {
                $expected = $model::where('opd_id', $units['A']->id)->where('periode_penilaian_id', $period->id)->sole();
                foreach (['true', 'false'] as $all) {
                    $url = "/api/perencanaan/$route?all=$all&opd_id={$units['B']->id}&periode_penilaian_id={$period->id}";
                    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $expected->id);
                }
            }
        }
    }

    public function test_archived_and_active_api_responses_do_not_include_records_from_other_years(): void
    {
        $this->travelTo('2026-06-10');
        $this->seed(RbacSeeder::class);
        $unit = Opd::create(['nama' => 'Dinas A', 'kode' => 'A', 'singkatan' => 'DINA', 'kategori' => 'Dinas', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['opd_id' => $unit->id, 'status' => 'active'])->assignRole('OPD'));
        $markers = [];
        foreach ([2025 => 'arsip', 2026 => 'aktif'] as $year => $status) {
            $period = PeriodePenilaian::create(['nama_periode' => 'RPJMD 2025 - 2029', 'tahun_mulai' => 2025, 'tahun_akhir' => 2029, 'tahun_penilaian' => $year, 'tanggal_mulai' => "$year-01-02", 'tanggal_akhir' => "$year-12-30", 'status' => $status]);
            $periods[$year] = $period;
            $this->seedPrerequisitesBefore($unit->id, $period->id, 'fra', true);
            $goal = TujuanPenilaian::where('periode_penilaian_id', $period->id)->sole();
            SasaranPenilaian::where('periode_penilaian_id', $period->id)->update(['sasaran' => "Sasaran unik $year"]);
            $goal->update(['tujuan' => "Tujuan unik $year"]);
            $risk = IdentifikasiRisikoOpd::where('periode_penilaian_id', $period->id)->sole();
            $risk->items()->update(['pernyataan_risiko' => "Risiko unik $year"]);
            $markers[$year] = ["Sasaran unik $year", $goal->id, $risk->id, $risk->items()->sole()->id, "Tujuan unik $year", "Risiko unik $year"];
        }
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (! Schema::hasColumns($table, ['id', 'periode_penilaian_id'])) {
                continue;
            }
            foreach ($periods as $year => $period) {
                $ids = DB::table($table)->where('periode_penilaian_id', $period->id)->pluck('id');
                foreach ($ids as $id) {
                    if (Str::isUuid($id)) {
                        $markers[$year][] = $id;
                    }
                }
            }
        }
        $failures = [];
        foreach ($periods as $year => $period) {
            $other = $year === 2025 ? 2026 : 2025;
            $paths = ['konteks-strategis/current', 'konteks-operasional/current', 'identifikasi-opd/current', 'identifikasi-operasional/current', 'analisis-risiko', 'tindak-pengendalian', 'peta-risiko', 'komunikasi-pengendalian', 'pemantauan-pengendalian', 'kejadian-risiko', 'fra', 'pengajuan/status', 'laporan-iku'];
            foreach (['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8'] as $form) {
                $paths[] = "laporan/$form";
            }
            $urls = array_map(fn ($path) => "risiko/$path", $paths);
            foreach ([...$urls, 'survei/cee', 'survei/kelemahan', 'survei/simpulan'] as $path) {
                $query = str_starts_with($path, 'risiko/laporan') ? "tahun=$year" : "periode_penilaian_id={$period->id}";
                $response = $this->getJson("/api/$path?opd_id={$unit->id}&$query");
                $body = $response->getContent();
                if (! $response->isOk() || Str::contains($body, $markers[$other])) {
                    $failures[] = "$year $path ".$response->status().' '.substr($body, 0, 125);
                }
                if (in_array($path, ['risiko/konteks-strategis/current', 'risiko/identifikasi-opd/current', 'risiko/laporan/2b', 'risiko/laporan/3b'], true) && ! Str::contains($body, $markers[$year])) {
                    $failures[] = "$year $path missing expected marker";
                }
            }
        }
        $this->assertSame([], $failures);

        $this->actingAs(User::factory()->create(['status' => 'active'])->assignRole('Superadmin'), 'sanctum');
        foreach ($periods as $period) {
            $this->ensurePengajuanApproved($unit->id, $period->id);
        }
        foreach ([2025 => 2026, 2026 => 2025] as $year => $other) {
            foreach (['2b' => 'Sasaran', '3b' => 'Risiko'] as $code => $label) {
                $export = $this->get("/api/risiko/laporan/$code/export?opd_id={$unit->id}&tahun=$year")->assertOk();
                $file = tmpfile();
                try {
                    fwrite($file, $export->streamedContent());
                    fflush($file);
                    $zip = new \ZipArchive;
                    $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));
                    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml');
                    $zip->close();
                    $this->assertStringContainsString("$label unik $year", $sheet);
                    $this->assertStringNotContainsString("$label unik $other", $sheet);
                } finally {
                    fclose($file);
                }
            }
        }
    }
}
