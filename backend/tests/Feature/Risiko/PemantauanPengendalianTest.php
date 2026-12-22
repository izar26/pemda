<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\PemantauanPengendalianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\User;
use App\Services\Risiko\Handlers\PemantauanPengendalian9Handler;
use App\Services\Risiko\Handlers\RisikoPrioritas5Handler;
use App\Services\Risiko\LaporanRisikoService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\OpensMonitoringYear;
use Tests\Concerns\SeedsRisikoPrerequisites;
use Tests\TestCase;

class PemantauanPengendalianTest extends TestCase
{
    use OpensMonitoringYear;
    use RefreshDatabase;
    use SeedsRisikoPrerequisites;

    protected Opd $opd;

    protected Opd $otherOpd;

    protected PeriodePenilaian $periode;

    protected User $opdUser;

    protected User $otherOpdUser;

    protected User $auditorUser;

    protected IdentifikasiRisikoOpdItem $priorityItem;

    protected AnalisisRisiko $priorityAnalysis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Perhubungan',
            'kode' => 'DISHUB',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        $this->otherOpd = Opd::create([
            'nama' => 'Dinas Sosial',
            'kode' => 'DINSOS',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => '2026',
            'tahun_penilaian' => '2026',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2030-12-31',
            'status' => 'aktif',
        ]);

        $this->opdUser = User::factory()->create(['opd_id' => $this->opd->id]);
        $this->opdUser->assignRole('OPD');

        $this->otherOpdUser = User::factory()->create(['opd_id' => $this->otherOpd->id]);
        $this->otherOpdUser->assignRole('OPD');

        $this->auditorUser = User::factory()->create();
        $this->auditorUser->assignRole('Auditor');

        AuditorOpdAssignment::create([
            'opd_id' => $this->opd->id,
            'auditor_id' => $this->auditorUser->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);

        $doc = IdentifikasiRisikoOpd::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
        ]);

        // Priority risk: residual (4, 4) -> score 22 (> 9)
        $this->priorityItem = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc->id,
            'kode_risiko' => 'RSO.010',
            'pernyataan_risiko' => 'Kerusakan Rambu Lalu Lintas',
            'kategori_risiko' => 'Operasional',
            'pemilik_risiko' => 'Bidang Lalu Lintas',
        ]);

        $this->priorityAnalysis = AnalisisRisiko::create([
            'risiko_opd_item_id' => $this->priorityItem->id,
            'kriteria_kemungkinan' => 'Frekuensi',
            'inheren_kemungkinan' => 4,
            'kriteria_dampak' => 'Keamanan',
            'inheren_dampak' => 5,
            'residual_kriteria_kemungkinan' => 'Frekuensi',
            'residual_kemungkinan' => 4,
            'residual_kriteria_dampak' => 'Keamanan',
            'residual_dampak' => 4,
            'pengendalian_ada' => false,
            'rencana_tindak' => 'Patroli rambu mingguan',
        ]);

        TindakPengendalianRisiko::create([
            'analisis_risiko_id' => $this->priorityAnalysis->id,
            'celah_pengendalian' => 'Personel patroli terbatas',
            'penanggung_jawab' => 'Kasie Rekayasa LL',
            'target_waktu' => 'Triwulan III 2026',
            'treated_kemungkinan' => 2,
            'treated_dampak' => 2,
        ]);

        $this->seedPrerequisitesBefore((string) $this->opd->id, (string) $this->periode->id, 'fra');
        $this->openMonitoringYear($this->periode);
    }

    public function test_opd_can_list_pemantauan_pengendalian(): void
    {
        Sanctum::actingAs($this->opdUser);

        $response = $this->getJson("/api/risiko/pemantauan-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}");

        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kode_risiko', 'RSO.010')
            ->assertJsonPath('data.0.rencana_tindak', 'Patroli rambu mingguan')
            ->assertJsonPath('data.0.complete', false);
    }

    public function test_saving_pemantauan_is_forbidden_before_pengawas_final_approval(): void
    {
        Sanctum::actingAs($this->opdUser);

        $payload = [
            'bentuk_pemantauan' => 'Observasi Fisik Lapangan',
            'penanggung_jawab_pemantauan' => 'Irban Wilayah II',
            'rencana_waktu_pemantauan' => 'Triwulan III 2026',
        ];

        $this->putJson("/api/risiko/pemantauan-pengendalian/3b/{$this->priorityItem->id}", $payload)
            ->assertForbidden();
    }

    public function test_opd_can_save_pemantauan_pengendalian_after_pengawas_approval(): void
    {
        $this->ensurePengajuanApproved((string) $this->opd->id, (string) $this->periode->id);
        Sanctum::actingAs($this->opdUser);

        $payload = [
            'bentuk_pemantauan' => 'Observasi Fisik Lapangan & Cek Log Patroli',
            'penanggung_jawab_pemantauan' => 'Irban Wilayah II',
            'rencana_waktu_pemantauan' => 'Triwulan III 2026',
            'realisasi_waktu_pemantauan' => '20 Agustus 2026',
            'keterangan' => 'Pemantauan berkala bersama tim APIP',
        ];

        $response = $this->putJson("/api/risiko/pemantauan-pengendalian/3b/{$this->priorityItem->id}", $payload);

        $response->assertOk()
            ->assertJsonPath('message', 'Rancangan pemantauan pengendalian intern tersimpan.')
            ->assertJsonPath('data.bentuk_pemantauan', 'Observasi Fisik Lapangan & Cek Log Patroli')
            ->assertJsonPath('data.penanggung_jawab_pemantauan', 'Irban Wilayah II')
            ->assertJsonPath('data.complete', true);

        $this->assertDatabaseHas('pemantauan_pengendalian_risikos', [
            'analisis_risiko_id' => $this->priorityAnalysis->id,
            'bentuk_pemantauan' => 'Observasi Fisik Lapangan & Cek Log Patroli',
            'penanggung_jawab_pemantauan' => 'Irban Wilayah II',
            'rencana_waktu_pemantauan' => 'Triwulan III 2026',
        ]);
    }

    public function test_tenant_isolation_and_rbac_on_pemantauan_pengendalian(): void
    {
        $this->ensurePengajuanApproved((string) $this->opd->id, (string) $this->periode->id);
        Sanctum::actingAs($this->otherOpdUser);

        $this->putJson("/api/risiko/pemantauan-pengendalian/3b/{$this->priorityItem->id}", [
            'bentuk_pemantauan' => 'Bypass attempt',
            'penanggung_jawab_pemantauan' => 'Attacker',
            'rencana_waktu_pemantauan' => 'Today',
        ])->assertForbidden();

        $this->getJson("/api/risiko/pemantauan-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertForbidden();

        // User without pemantauan_pengendalian permissions cannot access endpoint
        $noPermUser = User::factory()->create(['opd_id' => $this->opd->id]);
        Sanctum::actingAs($noPermUser);
        $this->getJson("/api/risiko/pemantauan-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertForbidden();
    }

    public function test_form_9_excluded_from_review_workflow_but_available_in_laporan(): void
    {
        $handler = app(PemantauanPengendalian9Handler::class);

        $this->assertFalse($handler->isComplete($this->opd->id, $this->periode->id));

        PemantauanPengendalianRisiko::create([
            'analisis_risiko_id' => $this->priorityAnalysis->id,
            'bentuk_pemantauan' => 'Reviu Dokumen dan Wawancara',
            'penanggung_jawab_pemantauan' => 'Irban Khusus',
            'rencana_waktu_pemantauan' => 'Triwulan IV',
        ]);

        $this->assertTrue($handler->isComplete($this->opd->id, $this->periode->id));

        $submission = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'auditor_id' => $this->auditorUser->id,
            'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
        ]);

        // Review endpoint no longer exposes Form 9
        Sanctum::actingAs($this->auditorUser);
        $this->getJson("/api/pengawasan/review-risiko/{$submission->id}/forms/9")->assertNotFound();

        // Laporan still returns Form 9 data for authorized laporan viewer
        Sanctum::actingAs($this->auditorUser);
        $laporan = app(LaporanRisikoService::class)->getLaporan('9', $this->opd->id, 2026, $this->opdUser);
        $this->assertSame('Reviu Dokumen dan Wawancara', $laporan['content']['rows'][0]->bentuk_pemantauan ?? null);
    }

    public function test_laporan_includes_rows_beyond_first_thousand(): void
    {
        foreach (array_chunk(range(1, 1000), 25) as $batch) {
            $items = $analyses = [];
            foreach ($batch as $i) {
                $id = (string) Str::uuid7();
                $items[] = ['id' => $id, 'kode_risiko' => "UJI.$i"] + $this->priorityItem->getAttributes();
                $analyses[] = ['id' => (string) Str::uuid7(), 'risiko_opd_item_id' => $id] + $this->priorityAnalysis->getAttributes();
            }
            IdentifikasiRisikoOpdItem::insert($items);
            AnalisisRisiko::insert($analyses);
        }
        $data = app(PemantauanPengendalian9Handler::class)->getLaporanData($this->opd, $this->periode, $this->opdUser);
        $this->assertCount(1001, collect($data['rows'])->unique('id'));
        $priority = app(RisikoPrioritas5Handler::class)->getLaporanData($this->opd, $this->periode, $this->opdUser);
        $this->assertCount(1001, collect($priority['raw'])->unique('id'));
    }
}
