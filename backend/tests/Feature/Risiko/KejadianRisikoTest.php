<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\PencatatanKejadianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\StatusKejadianRisikoOpd;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\User;
use App\Services\Risiko\KejadianRisikoService;
use App\Services\Risiko\LaporanRisikoService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\OpensMonitoringYear;
use Tests\Concerns\SeedsRisikoPrerequisites;
use Tests\TestCase;

class KejadianRisikoTest extends TestCase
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

    protected IdentifikasiRisikoOpdItem $item3b;

    protected IdentifikasiRisikoOpdOperasionalItem $item3c;

    protected AnalisisRisiko $analysis3b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Pekerjaan Umum',
            'kode' => 'DPU',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        $this->otherOpd = Opd::create([
            'nama' => 'Dinas Kesehatan',
            'kode' => 'DINKES',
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

        $sumber = MasterSumberData::create(['nama' => 'Renstra DPU', 'is_active' => true]);
        $tujuan = TujuanPenilaian::create(['opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id, 'sumber_data_id' => $sumber->id, 'kode_tujuan' => 'T1', 'tujuan' => 'Infrastruktur Mantap']);
        $sasaran = SasaranPenilaian::create(['opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id, 'tujuan_penilaian_id' => $tujuan->id, 'kode_sasaran' => 'S1', 'sasaran' => 'Jalan Mantap']);
        $urusan = MasterUrusanPemerintahan::firstOrCreate(['kode' => '03'], ['nama' => 'Pekerjaan Umum', 'is_active' => true]);

        // Form 3B item with Form 6 RTP
        $doc3b = IdentifikasiRisikoOpd::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $urusan->id,
        ]);
        $this->item3b = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'kode_risiko' => 'RSO.001',
            'pernyataan_risiko' => 'Longsor Tebing Jalan Kabupaten',
            'kategori_risiko' => 'Operasional',
            'pemilik_risiko' => 'Kadis PU',
            'sifat_risiko' => 'C',
            'uraian_dampak' => 'Akses warga terhambat',
        ]);

        $this->analysis3b = AnalisisRisiko::create([
            'risiko_opd_item_id' => $this->item3b->id,
            'kriteria_kemungkinan' => 'Frekuensi',
            'inheren_kemungkinan' => 4,
            'kriteria_dampak' => 'Biaya',
            'inheren_dampak' => 4,
            'residual_kriteria_kemungkinan' => 'Frekuensi',
            'residual_kemungkinan' => 4,
            'residual_kriteria_dampak' => 'Biaya',
            'residual_dampak' => 4,
            'pengendalian_ada' => false,
            'rencana_tindak' => 'Pemasangan bronjong kawat',
        ]);

        TindakPengendalianRisiko::create([
            'analisis_risiko_id' => $this->analysis3b->id,
            'celah_pengendalian' => 'Belum ada tanggul penahan',
            'penanggung_jawab' => 'Kabid Bina Marga',
            'target_waktu' => 'Triwulan III 2026',
            'treated_kemungkinan' => 2,
            'treated_dampak' => 2,
        ]);

        // Form 3C item
        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
        ]);
        $this->item3c = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'kode_risiko' => 'ROO.001',
            'pernyataan_risiko' => 'Keterlambatan Aspal Hotmix',
            'kategori_risiko' => 'Operasional',
            'pemilik_risiko' => 'PPK Jalan',
            'sifat_risiko' => 'C',
            'uraian_dampak' => 'Proyek molor',
        ]);

        $this->seedPrerequisitesBefore((string) $this->opd->id, (string) $this->periode->id, 'fra');
        $this->openMonitoringYear($this->periode);
        $this->ensurePengajuanApproved((string) $this->opd->id, (string) $this->periode->id);
    }

    public function test_writing_kejadian_risiko_is_forbidden_before_pengawas_approval(): void
    {
        PengajuanPenilaianRisiko::where('opd_id', $this->opd->id)
            ->where('periode_penilaian_id', $this->periode->id)
            ->update([
                'status' => PengajuanPenilaianRisiko::STATUS_DRAFT,
                'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
                'approved_at' => null,
            ]);

        Sanctum::actingAs($this->opdUser);

        $this->postJson('/api/risiko/kejadian-risiko', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'risk_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-05-12',
            'sebab' => 'Belum approved',
            'dampak' => 'Belum approved',
        ])->assertForbidden();

        $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ])->assertForbidden();
    }

    public function test_opd_can_list_risk_options_across_3b_3c(): void
    {
        Sanctum::actingAs($this->opdUser);

        $response = $this->getJson("/api/risiko/kejadian-risiko/risk-options?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}");

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'opd',
                    'operasional',
                    'all',
                ],
            ]);

        $all = $response->json('data.all');
        $this->assertCount(2, $all);

        // Check that 3b risk has RTP linked
        $opdRisk = collect($all)->firstWhere('kode_risiko', 'RSO.001');
        $this->assertNotNull($opdRisk);
        $this->assertSame('Pemasangan bronjong kawat', $opdRisk['rencana_tindak']);
        $this->assertSame('Triwulan III 2026', $opdRisk['target_waktu']);
        $this->assertSame(1, $opdRisk['has_rtp']);
    }

    public function test_opd_can_create_update_and_delete_kejadian_risiko(): void
    {
        Sanctum::actingAs($this->opdUser);

        $this->postJson('/api/risiko/kejadian-risiko', [
            'opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b', 'risk_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2027-01-01', 'sebab' => 'Hujan', 'dampak' => 'Banjir',
        ])->assertJsonValidationErrors('tanggal_kejadian');

        // 1. Create incident linked to 3B
        $createRes = $this->postJson('/api/risiko/kejadian-risiko', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'risk_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-05-12',
            'sebab' => 'Hujan lebat selama 3 hari berturut-turut memicu pergerakan tanah.',
            'dampak' => 'Sebagian badan jalan amblas sepanjang 15 meter.',
            'keterangan' => 'Arus lalu lintas dialihkan sementara ke jalur alternatif.',
            'realisasi_waktu_rtp' => 'Juni 2026',
            'keterangan_rtp' => 'Pemasangan bronjong darurat telah diselesaikan.',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.kode_risiko', 'RSO.001')
            ->assertJsonPath('data.rencana_tindak', 'Pemasangan bronjong kawat')
            ->assertJsonPath('data.target_waktu', 'Triwulan III 2026')
            ->assertJsonPath('data.realisasi_waktu_rtp', 'Juni 2026')
            ->assertJsonPath('data.has_rtp', true);

        $incidentId = $createRes->json('data.id');

        // 2. List incident
        $listRes = $this->getJson("/api/risiko/kejadian-risiko?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}");
        $listRes->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('is_nihil', false)
            ->assertJsonPath('is_complete', true);

        // 3. Update incident
        $updateRes = $this->putJson("/api/risiko/kejadian-risiko/{$incidentId}", [
            'tanggal_kejadian' => '2026-05-14',
            'sebab' => 'Hujan lebat disertai luapan air saluran irigasi.',
            'dampak' => 'Sebagian badan jalan amblas 15 meter dan tiang listrik miring.',
        ]);

        $updateRes->assertOk()
            ->assertJsonPath('data.tanggal_kejadian', '2026-05-14')
            ->assertJsonPath('data.sebab', 'Hujan lebat disertai luapan air saluran irigasi.');

        // 4. Delete incident
        $deleteRes = $this->deleteJson("/api/risiko/kejadian-risiko/{$incidentId}");
        $deleteRes->assertOk();

        $this->assertDatabaseMissing('pencatatan_kejadian_risikos', ['id' => $incidentId]);
    }

    public function test_creating_incident_auto_resets_nihil_status(): void
    {
        Sanctum::actingAs($this->opdUser);

        // First set status to nihil
        $nihilRes = $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ]);
        $nihilRes->assertOk()->assertJsonPath('data.is_nihil', true);

        $this->assertDatabaseHas('status_kejadian_risiko_opds', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ]);

        // Creating an incident must automatically flip is_nihil to false
        $this->postJson('/api/risiko/kejadian-risiko', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3c',
            'risk_item_id' => $this->item3c->id,
            'tanggal_kejadian' => '2026-08-01',
            'sebab' => 'Erosi bantaran sungai menghantam pilar jembatan.',
            'dampak' => 'Retakan pada pilar jembatan utama.',
        ])->assertCreated();

        $this->assertDatabaseHas('status_kejadian_risiko_opds', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => false,
        ]);
    }

    public function test_cannot_confirm_nihil_when_incidents_exist(): void
    {
        Sanctum::actingAs($this->opdUser);

        // Add incident
        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-06-01',
            'sebab' => 'Penyebab nyata',
            'dampak' => 'Dampak nyata',
        ]);

        // Attempting to set nihil must fail with 422
        $res = $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ]);

        $res->assertUnprocessable()
            ->assertJsonValidationErrors(['is_nihil']);
    }

    public function test_is_complete_evaluates_correctly(): void
    {
        $service = app(KejadianRisikoService::class);

        // Initially: no incident, not nihil -> not complete
        $this->assertFalse($service->isComplete($this->opd->id, $this->periode->id));

        // Confirm nihil -> complete
        StatusKejadianRisikoOpd::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ]);
        $this->assertTrue($service->isComplete($this->opd->id, $this->periode->id));

        // Add incomplete incident -> not complete even if nihil row was there
        $incident = PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-06-01',
            'sebab' => '',
            'dampak' => 'Dampak saja',
        ]);
        $this->assertFalse($service->isComplete($this->opd->id, $this->periode->id));

        // Complete incident -> complete
        $incident->update(['sebab' => 'Penyebab terisi']);
        $this->assertTrue($service->isComplete($this->opd->id, $this->periode->id));
    }

    public function test_tenant_isolation_prevents_cross_opd_editing(): void
    {
        Sanctum::actingAs($this->otherOpdUser);

        // Trying to save incident to another OPD must be forbidden (403)
        $this->postJson('/api/risiko/kejadian-risiko', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'risk_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-05-12',
            'sebab' => 'Sebab',
            'dampak' => 'Dampak',
        ])->assertForbidden();

        // Trying to confirm nihil for another OPD must be forbidden (403)
        $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ])->assertForbidden();
    }

    public function test_locked_submission_prevents_mutating_incident(): void
    {
        $incident = PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-05-12',
            'sebab' => 'Sebab',
            'dampak' => 'Dampak',
        ]);

        PengajuanPenilaianRisiko::updateOrCreate(
            ['opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id],
            [
                'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
                'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
                'submitted_at' => now(),
                'submitted_by' => $this->opdUser->id,
                'approved_at' => null,
            ]
        );

        Sanctum::actingAs($this->opdUser);

        // Updating or creating should be rejected while locked
        $this->putJson("/api/risiko/kejadian-risiko/{$incident->id}", [
            'sebab' => 'Coba ubah saat terkunci',
        ])->assertForbidden();

        $this->deleteJson("/api/risiko/kejadian-risiko/{$incident->id}")->assertForbidden();
    }

    public function test_form_10_excluded_from_review_workflow_but_available_in_laporan(): void
    {
        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-05-12',
            'sebab' => 'Sebab kejadian',
            'dampak' => 'Dampak nyata',
            'realisasi_waktu_rtp' => 'Juli 2026',
        ]);

        $submission = PengajuanPenilaianRisiko::where('opd_id', $this->opd->id)
            ->where('periode_penilaian_id', $this->periode->id)
            ->firstOrFail();

        Sanctum::actingAs($this->auditorUser);
        $this->getJson("/api/pengawasan/review-risiko/{$submission->id}/forms/10")->assertNotFound();

        $laporan = app(LaporanRisikoService::class)->getLaporan('10', $this->opd->id, 2026, $this->opdUser);
        $this->assertSame('RSO.001', $laporan['content']['raw'][0]['kode_risiko'] ?? null);
        $this->assertSame('Juli 2026', $laporan['content']['raw'][0]['realisasi_waktu_rtp'] ?? null);
    }

    public function test_auditor_or_view_only_user_cannot_delete_incident(): void
    {
        $incident = PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-05-12',
            'sebab' => 'Sebab kejadian',
            'dampak' => 'Dampak nyata',
        ]);

        // Auditor must be rejected with 403 Forbidden
        Sanctum::actingAs($this->auditorUser);
        $this->deleteJson("/api/risiko/kejadian-risiko/{$incident->id}")->assertForbidden();

        // User without kejadian_risiko.delete permission must be rejected with 403 Forbidden
        $viewOnlyUser = User::factory()->create(['opd_id' => $this->opd->id]);
        $viewOnlyUser->givePermissionTo('kejadian_risiko.view');
        Sanctum::actingAs($viewOnlyUser);
        $this->deleteJson("/api/risiko/kejadian-risiko/{$incident->id}")->assertForbidden();

        $this->assertDatabaseHas('pencatatan_kejadian_risikos', ['id' => $incident->id]);
    }

    public function test_search_and_source_filters(): void
    {
        Sanctum::actingAs($this->opdUser);

        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3c',
            'identifikasi_risiko_opd_operasional_item_id' => $this->item3c->id,
            'tanggal_kejadian' => '2026-03-01',
            'sebab' => 'Banjir bandang luapan sungai',
            'dampak' => 'Pilar jembatan retak',
        ]);

        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-04-01',
            'sebab' => 'Longsor lereng bukit',
            'dampak' => 'Jalan tertutup material tanah',
        ]);

        // Filter by source=3c
        $res3c = $this->getJson("/api/risiko/kejadian-risiko?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}&source=3c");
        $res3c->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.source_type', '3c');

        // Filter by source=3b
        $res3b = $this->getJson("/api/risiko/kejadian-risiko?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}&source=3b");
        $res3b->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.source_type', '3b');

        // Search by keyword "banjir"
        $resSearch = $this->getJson("/api/risiko/kejadian-risiko?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}&search=banjir");
        $resSearch->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.sebab', 'Banjir bandang luapan sungai');
    }

    public function test_update_requires_coupled_source_type_and_risk_item_id(): void
    {
        Sanctum::actingAs($this->opdUser);

        $incident = PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->item3b->id,
            'tanggal_kejadian' => '2026-05-12',
            'sebab' => 'Sebab kejadian',
            'dampak' => 'Dampak nyata',
        ]);

        // Sending source_type without risk_item_id must fail validation
        $res = $this->putJson("/api/risiko/kejadian-risiko/{$incident->id}", [
            'source_type' => '3c',
        ]);
        $res->assertUnprocessable()->assertJsonValidationErrors(['risk_item_id']);

        // Sending risk_item_id without source_type must fail validation
        $res2 = $this->putJson("/api/risiko/kejadian-risiko/{$incident->id}", [
            'risk_item_id' => $this->item3c->id,
        ]);
        $res2->assertUnprocessable()->assertJsonValidationErrors(['source_type']);
    }

    public function test_laporan_includes_rows_beyond_first_thousand(): void
    {
        foreach (array_chunk(range(1, 1001), 50) as $batch) {
            $records = [];
            foreach ($batch as $i) {
                $records[] = ['id' => (string) Str::uuid7(), 'opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id, 'source_type' => '3b', 'identifikasi_risiko_opd_item_id' => $this->item3b->id, 'tanggal_kejadian' => '2026-05-12', 'sebab' => "Kejadian $i", 'dampak' => 'Dampak nyata'];
            }
            PencatatanKejadianRisiko::insert($records);
        }
        $laporan = app(LaporanRisikoService::class)->getLaporan('10', $this->opd->id, 2026, $this->opdUser);
        $this->assertCount(1001, collect($laporan['content']['raw'])->unique('sebab'));
    }

    public function test_monitoring_context_enforces_year_approval_and_schedule_boundaries(): void
    {
        Sanctum::actingAs($this->opdUser);
        $active = PeriodePenilaian::aktif()->firstOrFail();
        $url = '/api/risiko/monitoring/context?opd_id='.$this->opd->id;
        $write = '/api/risiko/kejadian-risiko/confirm-nihil';
        $data = ['opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id, 'is_nihil' => true];
        $this->getJson($url)->assertOk()->assertJsonPath('data.active_period.id', $active->id)->assertJsonPath('data.evaluation_period.id', $this->periode->id)->assertJsonPath('data.permissions.create_form_10', true);
        $this->getJson('/api/risiko/monitoring/context?opd_id='.$this->otherOpd->id)->assertForbidden();
        $this->postJson($write, array_replace($data, ['periode_penilaian_id' => $active->id]))->assertConflict();
        $this->withHeader('X-Periode-Id', $this->periode->id)->postJson($write, $data)->assertConflict();
        $this->withHeader('X-Periode-Id', $active->id);
        foreach (['2027-01-01' => 'NOT_STARTED', '2027-01-02' => 'OPEN', '2027-03-31' => 'OPEN', '2027-04-01' => 'EXPIRED'] as $date => $status) {
            $this->travelTo(now()->parse($date.' 23:59:59'));
            $this->getJson($url)->assertOk()->assertJsonPath('data.status', $status);
            $this->postJson($write, $data)->assertStatus($status === 'OPEN' ? 200 : 423);
        }
        $this->assertDatabaseMissing('status_kejadian_risiko_opds', ['periode_penilaian_id' => $active->id]);
        $active->update(['status' => 'tidak_aktif']);
        $this->getJson($url)->assertJsonPath('data.status', 'NO_ACTIVE_YEAR');
        $this->periode->update(['status' => 'aktif']);
        $this->getJson($url)->assertJsonPath('data.status', 'NO_EVALUATION_YEAR')->assertJsonPath('data.evaluation_period', null);
        $this->withHeader('X-Periode-Id', $this->periode->id)->postJson($write, $data)->assertStatus(423);
    }

    public function test_schedule_requires_permissions_and_reason_and_preserves_legacy_data(): void
    {
        $active = PeriodePenilaian::aktif()->firstOrFail();
        $active->forceFill(['monitoring_tanggal_mulai' => null, 'monitoring_tanggal_akhir' => null])->save();
        $url = '/api/risiko/monitoring/context?opd_id='.$this->opd->id;
        $config = '/api/perencanaan/periode/'.$active->id.'/monitoring';
        $dates = ['start' => '2027-01-01', 'end' => '2027-02-09'];
        Sanctum::actingAs($this->opdUser);
        $this->getJson($url)->assertJsonPath('data.status', 'NOT_CONFIGURED');
        $this->patchJson($config, $dates)->assertForbidden();
        $this->patchJson($config, ['extended_until' => '2027-04-01', 'reason' => 'Tambahan'])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('Superadmin');
        Sanctum::actingAs($admin);
        $this->patchJson($config, array_replace($dates, ['start' => '2026-12-01']))->assertUnprocessable();
        $this->patchJson($config, $dates)->assertOk();
        $this->patchJson($config, ['extended_until' => '2027-02-15'])->assertJsonValidationErrors('reason');
        $this->patchJson($config, ['extended_until' => '2027-02-15', 'reason' => 'Tambahan'])->assertOk();
        $this->patchJson($config, ['extended_until' => '2027-02-12', 'reason' => 'Lebih singkat'])->assertUnprocessable();
        Sanctum::actingAs($this->opdUser);
        $this->getJson($url)->assertJsonPath('data.status', 'EXTENDED');
        $this->travelTo(now()->parse('2027-02-16'));
        $this->getJson($url)->assertJsonPath('data.status', 'EXPIRED');
    }

    public function test_monitoring_crosses_rpjmd_and_uses_previous_assignments_and_separate_progress(): void
    {
        $active = PeriodePenilaian::aktif()->firstOrFail();
        $this->periode->update(['tahun_mulai' => 2022, 'tahun_akhir' => 2026]);
        $active->update(['tahun_mulai' => 2027, 'tahun_akhir' => 2031]);
        AuditorOpdAssignment::create([
            'opd_id' => $this->otherOpd->id, 'auditor_id' => $this->auditorUser->id,
            'periode_penilaian_id' => $active->id, 'is_active' => true,
        ]);
        Sanctum::actingAs($this->auditorUser);
        $url = '/api/risiko/monitoring/context?opd_id=';
        $this->getJson($url.$this->opd->id)->assertForbidden();
        $this->auditorUser->givePermissionTo('kejadian_risiko.view');
        $this->getJson($url.$this->opd->id.'&periode_penilaian_id='.$active->id)
            ->assertOk()->assertJsonPath('data.evaluation_period.id', $this->periode->id)
            ->assertJsonPath('data.permissions.create_form_10', false);
        $this->getJson($url.$this->otherOpd->id)->assertForbidden();

        Sanctum::actingAs($this->opdUser);
        $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [
            'opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id, 'is_nihil' => true,
        ])->assertOk();
        Sanctum::actingAs(User::factory()->create()->assignRole('Superadmin'));
        $rows = collect($this->getJson('/api/risiko/progres-opd?tahun=2027')->assertOk()->json('data.items'))->keyBy('opd_id');
        $row = $rows[$this->opd->id];
        $this->assertSame(2026, $row['monitoring']['year']);
        $this->assertTrue($row['monitoring']['form_10']);
        $this->assertSame(0, $row['progress_percent']);
        $this->assertSame(15, $row['total_steps']);
        $this->assertNull($rows[$this->otherOpd->id]['monitoring']);
    }

    public function test_monitoring_does_not_skip_a_missing_year_or_override_approval(): void
    {
        $admin = User::factory()->create()->assignRole('Superadmin');
        Sanctum::actingAs($admin);
        $url = '/api/risiko/monitoring/context?opd_id='.$this->opd->id;
        $payload = ['opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id, 'is_nihil' => true];
        $submission = PengajuanPenilaianRisiko::where('periode_penilaian_id', $this->periode->id)->where('opd_id', $this->opd->id)->firstOrFail();
        foreach (['draft', 'in_review_auditor', 'revision_by_pengawas'] as $status) {
            $submission->update(['status' => $status]);
            $this->getJson($url)->assertJsonPath('data.status', 'WAITING_APPROVAL');
            $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', $payload)->assertForbidden();
        }
        $submission->delete();
        $this->getJson($url)->assertJsonPath('data.status', 'NO_SUBMISSION');
        PeriodePenilaian::aktif()->update(['tahun_penilaian' => 2028]);
        $this->getJson($url)->assertJsonPath('data.status', 'NO_EVALUATION_YEAR');
        $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', $payload)->assertStatus(423);
    }
}
