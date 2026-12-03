<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\User;
use App\Services\Risiko\SkalaRisikoService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    public function test_unauthenticated_request_is_rejected_and_export_route_is_removed(): void
    {
        $this->getJson('/api/dashboard/stats')->assertStatus(401);

        $user = User::factory()->create(['role' => 'Superadmin']);
        $user->assignRole('Superadmin');
        Sanctum::actingAs($user);

        $this->getJson('/api/dashboard/export')->assertStatus(404);
    }

    public function test_dashboard_stats_returns_zero_gracefully_when_no_active_period_exists(): void
    {
        Opd::create(['nama' => 'OPD Aktif', 'kode' => 'OPD-A', 'kategori' => 'Dinas', 'is_active' => true]);
        Opd::create(['nama' => 'OPD Nonaktif', 'kode' => 'OPD-B', 'kategori' => 'Dinas', 'is_active' => false]);

        $superadmin = User::factory()->create(['role' => 'Superadmin']);
        $superadmin->assignRole('Superadmin');
        Sanctum::actingAs($superadmin);

        $response = $this->getJson('/api/dashboard/stats')->assertStatus(200);

        $response->assertJson([
            'total_instansi' => 2,
            'active_instansi' => 1,
            'total_pegawai' => 1,
            'total_iku' => 0,
            'high_risk_count' => 0,
            'active_periode' => null,
        ]);
        $response->assertJsonMissingPath('mitigation_rate');
        $response->assertJsonMissingPath('spip_score');

        $zones = collect($response->json('risk_distribution'))->keyBy('id');
        $this->assertCount(5, $zones);
        foreach (array_keys(SkalaRisikoService::ZONA_CONFIG) as $zoneId) {
            $this->assertSame(0, $zones[$zoneId]['value']);
        }
    }

    public function test_dashboard_stats_aggregates_real_opd_iku_and_residual_zones_for_active_period(): void
    {
        $opdAktif1 = Opd::create(['nama' => 'Dinas PU', 'kode' => 'DPU', 'kategori' => 'Dinas', 'is_active' => true]);
        $opdAktif2 = Opd::create(['nama' => 'Dinas Pendidikan', 'kode' => 'DISDIK', 'kategori' => 'Dinas', 'is_active' => true]);
        Opd::create(['nama' => 'OPD Lama', 'kode' => 'OLD', 'kategori' => 'Dinas', 'is_active' => false]);

        $periodeAktif = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026-2030',
            'tahun_penilaian' => '2026',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2030-12-31',
            'status' => 'aktif',
        ]);

        $periodeNonAktif = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2021-2025',
            'tahun_penilaian' => '2025',
            'tahun_mulai' => 2021,
            'tahun_akhir' => 2025,
            'tanggal_mulai' => '2021-01-01',
            'tanggal_akhir' => '2025-12-31',
            'status' => 'selesai',
        ]);

        $superadmin = User::factory()->create(['role' => 'Superadmin']);
        $superadmin->assignRole('Superadmin');

        $operatorOpd = User::factory()->create(['opd_id' => $opdAktif1->id, 'role' => 'Operator OPD']);
        $operatorOpd->assignRole('Operator OPD');

        // Active period IKU (2) & Biasa (1), plus inactive period IKU (1 - must be excluded)
        $tujuanAktif = TujuanPenilaian::create([
            'periode_penilaian_id' => $periodeAktif->id,
            'opd_id' => $opdAktif1->id,
            'tujuan' => 'Tujuan Strategis',
        ]);
        $sasaranAktif = SasaranPenilaian::create([
            'periode_penilaian_id' => $periodeAktif->id,
            'tujuan_penilaian_id' => $tujuanAktif->id,
            'opd_id' => $opdAktif1->id,
            'sasaran' => 'Sasaran Strategis',
        ]);
        IndikatorPenilaian::create([
            'periode_penilaian_id' => $periodeAktif->id,
            'opd_id' => $opdAktif1->id,
            'tujuan_penilaian_id' => $tujuanAktif->id,
            'sasaran_penilaian_id' => $sasaranAktif->id,
            'indikator' => 'IKU 1',
            'jenis' => 'IKU',
        ]);
        IndikatorPenilaian::create([
            'periode_penilaian_id' => $periodeAktif->id,
            'opd_id' => $opdAktif1->id,
            'tujuan_penilaian_id' => $tujuanAktif->id,
            'sasaran_penilaian_id' => $sasaranAktif->id,
            'indikator' => 'IKU 2',
            'jenis' => 'IKU',
        ]);
        IndikatorPenilaian::create([
            'periode_penilaian_id' => $periodeAktif->id,
            'opd_id' => $opdAktif1->id,
            'tujuan_penilaian_id' => $tujuanAktif->id,
            'sasaran_penilaian_id' => $sasaranAktif->id,
            'indikator' => 'Indikator Biasa',
            'jenis' => 'Biasa',
        ]);

        $tujuanLama = TujuanPenilaian::create([
            'periode_penilaian_id' => $periodeNonAktif->id,
            'opd_id' => $opdAktif1->id,
            'tujuan' => 'Tujuan Lama',
        ]);
        $sasaranLama = SasaranPenilaian::create([
            'periode_penilaian_id' => $periodeNonAktif->id,
            'tujuan_penilaian_id' => $tujuanLama->id,
            'opd_id' => $opdAktif1->id,
            'sasaran' => 'Sasaran Lama',
        ]);
        IndikatorPenilaian::create([
            'periode_penilaian_id' => $periodeNonAktif->id,
            'opd_id' => $opdAktif1->id,
            'tujuan_penilaian_id' => $tujuanLama->id,
            'sasaran_penilaian_id' => $sasaranLama->id,
            'indikator' => 'IKU Lama',
            'jenis' => 'IKU',
        ]);

        // Active period Form 3b (Strategis OPD) risk items across zones
        $doc3b = IdentifikasiRisikoOpd::create([
            'opd_id' => $opdAktif1->id,
            'periode_penilaian_id' => $periodeAktif->id,
        ]);
        // (5,5) -> score 25 (merah), (4,3) -> score 18 (oranye), (3,3) -> score 15 (kuning)
        foreach ([
            ['RSO.001', 5, 5],
            ['RSO.002', 4, 3],
            ['RSO.003', 3, 3],
        ] as [$kode, $resK, $resD]) {
            $item = IdentifikasiRisikoOpdItem::create([
                'identifikasi_risiko_opd_id' => $doc3b->id,
                'kode_risiko' => $kode,
                'pernyataan_risiko' => "Pernyataan {$kode}",
                'kategori_risiko' => 'Strategis',
            ]);
            AnalisisRisiko::create([
                'risiko_opd_item_id' => $item->id,
                'inheren_kemungkinan' => 5,
                'inheren_dampak' => 5,
                'residual_kemungkinan' => $resK,
                'residual_dampak' => $resD,
            ]);
        }

        // Active period Form 3c (Operasional OPD) risk items across zones + incomplete residual
        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'opd_id' => $opdAktif2->id,
            'periode_penilaian_id' => $periodeAktif->id,
        ]);
        // (5,4) -> score 23 (merah), (2,2) -> score 7 (hijau_muda), (1,1) -> score 1 (hijau_tua)
        foreach ([
            ['ROP.001', 5, 4],
            ['ROP.002', 2, 2],
            ['ROP.003', 1, 1],
        ] as [$kode, $resK, $resD]) {
            $item = IdentifikasiRisikoOpdOperasionalItem::create([
                'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
                'kode_risiko' => $kode,
                'pernyataan_risiko' => "Operasional {$kode}",
                'kategori_risiko' => 'Operasional',
            ]);
            AnalisisRisiko::create([
                'risiko_operasional_item_id' => $item->id,
                'inheren_kemungkinan' => 4,
                'inheren_dampak' => 4,
                'residual_kemungkinan' => $resK,
                'residual_dampak' => $resD,
            ]);
        }

        // Item without residual score must NOT be counted
        $incompleteItem = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'kode_risiko' => 'ROP.004',
            'pernyataan_risiko' => 'Belum dianalisis',
            'kategori_risiko' => 'Operasional',
        ]);
        AnalisisRisiko::create([
            'risiko_operasional_item_id' => $incompleteItem->id,
            'inheren_kemungkinan' => 5,
            'inheren_dampak' => 5,
            'residual_kemungkinan' => null,
            'residual_dampak' => null,
        ]);

        // Inactive period high risk must NOT be counted
        $docOld = IdentifikasiRisikoOpd::create([
            'opd_id' => $opdAktif1->id,
            'periode_penilaian_id' => $periodeNonAktif->id,
        ]);
        $oldItem = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $docOld->id,
            'kode_risiko' => 'OLD.001',
            'pernyataan_risiko' => 'Risiko Periode Lama',
            'kategori_risiko' => 'Strategis',
        ]);
        AnalisisRisiko::create([
            'risiko_opd_item_id' => $oldItem->id,
            'inheren_kemungkinan' => 5,
            'inheren_dampak' => 5,
            'residual_kemungkinan' => 5,
            'residual_dampak' => 5,
        ]);

        // Verify Operator OPD sees Pemda-wide aggregates (with ghost user filtered out)
        Sanctum::actingAs($operatorOpd);
        $opdResponse = $this->getJson('/api/dashboard/stats')->assertStatus(200);

        $opdResponse->assertJson([
            'total_instansi' => 3,
            'active_instansi' => 2,
            'total_pegawai' => 1, // ghost filter hides Superadmin
            'total_iku' => 2,
            'high_risk_count' => 3, // 2 merah + 1 oranye across 3b & 3c
            'active_periode' => [
                'id' => (string) $periodeAktif->id,
                'nama_periode' => 'RPJMD 2026-2030',
                'tahun_penilaian' => 2026,
            ],
        ]);

        $zones = collect($opdResponse->json('risk_distribution'))->keyBy('id');
        $this->assertSame(2, $zones['merah']['value']);
        $this->assertSame(1, $zones['oranye']['value']);
        $this->assertSame(1, $zones['kuning']['value']);
        $this->assertSame(1, $zones['hijau_muda']['value']);
        $this->assertSame(1, $zones['hijau_tua']['value']);

        // Superadmin sees identical global aggregates + all non-ghost & superadmin users
        Sanctum::actingAs($superadmin);
        $superResponse = $this->getJson('/api/dashboard/stats')->assertStatus(200);
        $superResponse->assertJson([
            'active_instansi' => 2,
            'total_pegawai' => 2,
            'total_iku' => 2,
            'high_risk_count' => 3,
        ]);
    }
}
