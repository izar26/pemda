<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Master\MasterPemilikRisiko;
use App\Models\Master\MasterPenyebabRisiko;
use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUnsurSpip;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\User;
use App\Services\Risiko\Handlers\KomunikasiPengendalian8Handler;
use App\Services\Risiko\Handlers\PemantauanPengendalian9Handler;
use App\Services\Risiko\Handlers\PetaRisiko7Handler;
use App\Services\Risiko\Handlers\RisikoPrioritas5Handler;
use App\Services\Risiko\LaporanRisikoService;
use App\Services\Risiko\Registry\RiskFormRegistry;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\OpensMonitoringYear;
use Tests\Concerns\SeedsRisikoPrerequisites;
use Tests\TestCase;

class SuperiorRevisionWorkflowTest extends TestCase
{
    use OpensMonitoringYear;
    use RefreshDatabase;
    use SeedsRisikoPrerequisites;

    protected Opd $opd;

    protected PeriodePenilaian $periode;

    protected User $opdUser;

    protected User $auditorUser;

    protected MasterUrusanPemerintahan $urusan;

    protected MasterUrusanPemerintahan $urusanLain;

    protected SasaranPenilaian $sasaran;

    protected IndikatorPenilaian $indikator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Pekerjaan Umum dan Penataan Ruang',
            'kode' => 'DPUPR',
            'singkatan' => 'DPUPR',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => '2027',
            'tahun_penilaian' => 2027,
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2030-12-31',
            'status' => 'aktif',
        ]);

        $this->opdUser = User::factory()->create(['opd_id' => $this->opd->id]);
        $this->opdUser->assignRole('OPD');

        $this->auditorUser = User::factory()->create();
        $this->auditorUser->assignRole('Auditor');

        $this->urusan = MasterUrusanPemerintahan::firstOrCreate(
            ['kode' => '1.03'],
            ['nama' => 'Pekerjaan Umum dan Penataan Ruang', 'is_active' => true, 'urutan' => 1]
        );
        $this->urusanLain = MasterUrusanPemerintahan::firstOrCreate(
            ['kode' => '1.04'],
            ['nama' => 'Perumahan Rakyat dan Kawasan Permukiman', 'is_active' => true, 'urutan' => 2]
        );

        MasterPemilikRisiko::firstOrCreate(['nama' => 'Kepala Dinas'], ['is_active' => true, 'urutan' => 1]);
        MasterPemilikRisiko::firstOrCreate(['nama' => 'Kepala Bidang'], ['is_active' => true, 'urutan' => 2]);
        foreach (['Man', 'Money', 'Method', 'Machine', 'Material', 'Eksternal'] as $idx => $namaPenyebab) {
            MasterPenyebabRisiko::firstOrCreate(['nama' => $namaPenyebab], ['is_active' => true, 'urutan' => $idx + 1]);
        }

        $sumber = MasterSumberData::firstOrCreate(['nama' => 'Renstra DPUPR'], ['is_active' => true, 'urutan' => 1]);
        $tujuan = TujuanPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $sumber->id,
            'kode_tujuan' => 'T1',
            'tujuan' => 'Infrastruktur Daerah Berkualitas',
        ]);
        $this->sasaran = SasaranPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'kode_sasaran' => 'S1',
            'sasaran' => 'Meningkatnya Kondisi Jalan Mantap',
        ]);
        $this->indikator = IndikatorPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $this->sasaran->id,
            'kode_indikator' => 'I1',
            'indikator' => 'Persentase Jalan Kondisi Mantap',
        ]);

        $konteks2b = KonteksPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $sumber->id,
            'tujuan_penilaian_id' => $tujuan->id,
        ]);
        $konteks2b->sasarans()->attach([$this->sasaran->id]);
        $konteks2b->indikators()->attach([$this->indikator->id]);

        $konteks2c = KonteksOperasional::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'konteks_penilaian_id' => $konteks2b->id,
            'sumber_data_id' => $sumber->id,
        ]);
        KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'jenis' => 'program',
            'kode' => '1.03.10',
            'nama' => 'Program Penyelenggaraan Jalan',
            'urutan' => 1,
        ]);
    }

    protected function assignAuditor(): void
    {
        AuditorOpdAssignment::create([
            'opd_id' => $this->opd->id,
            'auditor_id' => $this->auditorUser->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);
    }

    public function test_form_3a_endpoints_removed_and_workflow_registers_13_forms(): void
    {
        Sanctum::actingAs($this->opdUser);

        $this->getJson('/api/risiko/identifikasi-pemda/current')->assertNotFound();
        $this->postJson('/api/risiko/identifikasi-pemda/header', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
        ])->assertNotFound();

        $codes = app(RiskFormRegistry::class)->getCodes();
        $this->assertCount(11, $codes);
        $this->assertNotContains('3a', $codes);
        $this->assertNotContains('9', $codes);
        $this->assertNotContains('10', $codes);
    }

    public function test_form_3b_sets_urusan_directly_propagates_to_3c_and_requires_auditor(): void
    {
        Sanctum::actingAs($this->opdUser);

        // Without auditor assigned, Form 3B header save is forbidden
        $this->postJson('/api/risiko/identifikasi-opd/header', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
        ])->assertForbidden();

        $this->assignAuditor();

        // Save Urusan directly on Form 3B without Form 3A and add 1 risk item so Form 3B is complete
        $doc3bRes = $this->postJson('/api/risiko/identifikasi-opd/header', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DPUPR',
        ])->assertOk()->assertJsonPath('data.master_urusan_pemerintahan_id', $this->urusan->id);

        $this->postJson('/api/risiko/identifikasi-opd/'.$doc3bRes->json('data.id').'/items', [
            'sasaran_penilaian_id' => $this->sasaran->id,
            'indikator_penilaian_id' => $this->indikator->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko strategis infrastruktur',
            'pemilik_risiko' => 'Kepala Dinas',
            'sifat_risiko' => 'C',
        ])->assertCreated();

        // Form 3C inherits Urusan from Form 3B automatically
        $this->postJson('/api/risiko/identifikasi-operasional/header', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
        ])->assertOk()->assertJsonPath('data.master_urusan_pemerintahan_id', $this->urusan->id);

        // Changing Urusan on Form 3B automatically syncs to Form 3C
        $this->postJson('/api/risiko/identifikasi-opd/header', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusanLain->id,
        ])->assertOk();

        $this->assertDatabaseHas('identifikasi_risiko_opd_operasionals', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusanLain->id,
        ]);

        // Form 8 & 9 Laporan expose urusan_pemerintahan from 3B/3C
        $laporan8 = app(LaporanRisikoService::class)->getLaporan('8', $this->opd->id, 2027, $this->opdUser);
        $laporan9 = app(LaporanRisikoService::class)->getLaporan('9', $this->opd->id, 2027, $this->opdUser);
        $this->assertSame('Perumahan Rakyat dan Kawasan Permukiman', $laporan8['content']['urusan_pemerintahan']['nama'] ?? null);
        $this->assertSame('Perumahan Rakyat dan Kawasan Permukiman', $laporan9['content']['urusan_pemerintahan']['nama'] ?? null);
    }

    public function test_form_3b_and_3c_store_direct_sebab_and_sumber_independent_of_rca(): void
    {
        $this->assignAuditor();
        Sanctum::actingAs($this->opdUser);

        $doc3b = IdentifikasiRisikoOpd::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DPUPR',
        ]);
        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DPUPR',
        ]);
        $program = KonteksOperasionalItem::where('jenis', 'program')->firstOrFail();

        $res3b = $this->postJson("/api/risiko/identifikasi-opd/{$doc3b->id}/items", [
            'sasaran_penilaian_id' => $this->sasaran->id,
            'indikator_penilaian_id' => $this->indikator->id,
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Keterlambatan paket pekerjaan jalan',
            'pemilik_risiko' => 'Kepala Dinas',
            'sifat_risiko' => 'C',
            'uraian_sebab' => 'Sebab langsung Form 3B',
            'sumber_risiko' => 'Man',
        ])->assertCreated();

        $res3c = $this->postJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/items", [
            'operasional_sub_kegiatan_id' => $program->id,
            'probis' => 'Pengadaan',
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Keterlambatan lelang dini',
            'pemilik_risiko' => 'Kepala Bidang',
            'sifat_risiko' => 'C',
            'uraian_sebab' => 'Sebab langsung Form 3C',
            'sumber_risiko' => 'Method',
        ])->assertCreated();

        // Update RCA for both items with different values
        $rca3b = RootCauseAnalysis::where('identifikasi_risiko_opd_item_id', $res3b->json('data.id'))->firstOrFail();
        $rca3c = RootCauseAnalysis::where('identifikasi_risiko_opd_operasional_item_id', $res3c->json('data.id'))->firstOrFail();

        $this->putJson("/api/risiko/rca/{$rca3b->id}", [
            'why_1' => 'Akar masalah RCA 3B',
            'jenis_penyebab' => 'Money',
            'kegiatan_pengendalian' => 'Pengendalian 3B',
        ])->assertOk();
        $this->putJson("/api/risiko/rca/{$rca3c->id}", [
            'why_1' => 'Akar masalah RCA 3C',
            'jenis_penyebab' => 'Material',
            'kegiatan_pengendalian' => 'Pengendalian 3C',
        ])->assertOk();

        // Own uraian_sebab and sumber_risiko MUST remain preserved on Form 3B & 3C (not overwritten by RCA)
        $this->getJson("/api/risiko/identifikasi-opd/current?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.uraian_sebab', 'Sebab langsung Form 3B')
            ->assertJsonPath('data.items.0.sumber_risiko', 'Man')
            ->assertJsonPath('data.items.0.rca_uraian_sebab', 'Akar masalah RCA 3B')
            ->assertJsonPath('data.items.0.rca_sumber_risiko', 'Money');

        $this->getJson("/api/risiko/identifikasi-operasional/current?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.uraian_sebab', 'Sebab langsung Form 3C')
            ->assertJsonPath('data.items.0.sumber_risiko', 'Method')
            ->assertJsonPath('data.items.0.rca_uraian_sebab', 'Akar masalah RCA 3C')
            ->assertJsonPath('data.items.0.rca_sumber_risiko', 'Material');
    }

    public function test_form_3c_dynamic_hierarchy_tree_syncs_with_2c_and_blocks_deleting_used_nodes(): void
    {
        $this->assignAuditor();
        $this->ensureForm3bComplete((string) $this->opd->id, (string) $this->periode->id);
        Sanctum::actingAs($this->opdUser);

        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DPUPR',
        ]);
        $konteks2c = KonteksOperasional::where('opd_id', $this->opd->id)
            ->where('periode_penilaian_id', $this->periode->id)
            ->firstOrFail();

        // Create Program -> Kegiatan -> Sub-Kegiatan directly from Form 3C endpoint
        $progRes = $this->postJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/konteks-items", [
            'jenis' => 'program',
            'kode' => '1.03.99',
            'nama' => 'Program Dinamis Form 3C',
        ])->assertCreated();
        $progId = $progRes->json('data.id');

        $kegRes = $this->postJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/konteks-items", [
            'parent_id' => $progId,
            'jenis' => 'kegiatan',
            'kode' => '1.03.99.2.01',
            'nama' => 'Kegiatan Dinamis Form 3C',
        ])->assertCreated();
        $kegId = $kegRes->json('data.id');

        $subRes = $this->postJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/konteks-items", [
            'parent_id' => $kegId,
            'jenis' => 'sub_kegiatan',
            'kode' => '1.03.99.2.01.0001',
            'nama' => 'Sub Kegiatan Tidak Terpakai',
        ])->assertCreated();
        $subId = $subRes->json('data.id');

        // Verify synced to Form 2C
        $this->assertDatabaseHas('konteks_operasional_items', [
            'id' => $kegId,
            'konteks_operasional_id' => $konteks2c->id,
            'parent_id' => $progId,
            'jenis' => 'kegiatan',
        ]);

        // Attach Form 3C risk directly to Program and Kegiatan levels
        $this->postJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/items", [
            'operasional_sub_kegiatan_id' => $progId,
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Risiko pada tingkat Program',
            'pemilik_risiko' => 'Kepala Dinas',
            'sifat_risiko' => 'C',
        ])->assertCreated()
            ->assertJsonPath('data.konteks_item_jenis', 'program')
            ->assertJsonPath('data.konteks_item_kode', $progRes->json('data.kode'));

        $this->postJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/items", [
            'operasional_sub_kegiatan_id' => $kegId,
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Risiko pada tingkat Kegiatan',
            'pemilik_risiko' => 'Kepala Bidang',
            'sifat_risiko' => 'C',
        ])->assertCreated()
            ->assertJsonPath('data.konteks_item_jenis', 'kegiatan');

        // Deleting a node referenced by Form 3C risk must be blocked with 422
        $this->deleteJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/konteks-items/{$kegId}")
            ->assertUnprocessable();

        // Deleting an unused node succeeds
        $this->deleteJson("/api/risiko/identifikasi-operasional/{$doc3c->id}/konteks-items/{$subId}")
            ->assertOk();
        $this->assertDatabaseMissing('konteks_operasional_items', ['id' => $subId]);
    }

    public function test_form_4_auto_prefills_pengendalian_uraian_and_form_5_6_8_9_handle_manual_priority_and_tables(): void
    {
        $this->assignAuditor();
        $this->seedPrerequisitesBefore((string) $this->opd->id, (string) $this->periode->id, '4');
        Sanctum::actingAs($this->opdUser);

        $item3b = IdentifikasiRisikoOpdItem::whereHas('dokumen', fn ($q) => $q->where('opd_id', $this->opd->id)->where('periode_penilaian_id', $this->periode->id))->firstOrFail();
        $item3c = IdentifikasiRisikoOpdOperasionalItem::whereHas('dokumen', fn ($q) => $q->where('opd_id', $this->opd->id)->where('periode_penilaian_id', $this->periode->id))->firstOrFail();

        $rca3b = RootCauseAnalysis::where('identifikasi_risiko_opd_item_id', $item3b->id)->firstOrFail();
        $rca3b->update([
            'jenis_penyebab' => 'Method',
            'akar_penyebab' => 'SOP pengawasan mutu belum berjalan',
            'kegiatan_pengendalian' => 'Audit SOP mutu rutin triwulanan dari RCA',
        ]);

        // Before Form 4 is complete, promoting manual priority must fail 422
        $this->patchJson("/api/risiko/tindak-pengendalian/3b/{$item3b->id}/prioritas", [
            'is_prioritas_manual' => true,
        ])->assertUnprocessable();

        // Revision 4: Form 4 index exposes RCA context & auto-prefills pengendalian_uraian when pengendalian_ada = true
        $form4Index = $this->getJson("/api/risiko/analisis-risiko?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk();
        $row3b = collect($form4Index->json('data'))->firstWhere('id', $item3b->id);
        $this->assertSame('Audit SOP mutu rutin triwulanan dari RCA', $row3b['rca_kegiatan_pengendalian']);
        $this->assertSame('Method', $row3b['rca_sumber_risiko']);

        $unsur = MasterUnsurSpip::firstOrCreate(
            ['nama' => 'Lingkungan Pengendalian'],
            ['nomor' => '1', 'urutan' => 1, 'is_active' => true]
        );
        $subUnsur = MasterSubUnsurSpip::firstOrCreate(
            ['unsur_spip_id' => $unsur->id, 'nama' => 'Penegakan Integritas dan Nilai Etika'],
            ['urutan' => 1, 'is_active' => true]
        );

        // Save 3B with skala_residual <= 9 (2x2 = 7) and empty pengendalian_uraian -> must prefill from RCA
        $save4Res = $this->putJson("/api/risiko/analisis-risiko/3b/{$item3b->id}", [
            'kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'inheren_kemungkinan' => 3,
            'kriteria_dampak' => 'Penurunan kinerja',
            'inheren_dampak' => 3,
            'pengendalian_ada' => true,
            'pengendalian_uraian' => null,
            'sub_unsur_spip_id' => $subUnsur->id,
            'pengendalian_memadai' => true,
            'residual_kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'residual_kemungkinan' => 2,
            'residual_kriteria_dampak' => 'Penurunan kinerja',
            'residual_dampak' => 2,
            'rencana_tindak' => 'Pelatihan QA lapangan dan review berkala',
        ])->assertOk();
        $this->assertSame('Audit SOP mutu rutin triwulanan dari RCA', $save4Res->json('data.pengendalian_uraian'));

        // Explicit edit is preserved; setting pengendalian_ada = false clears it
        $this->putJson("/api/risiko/analisis-risiko/3b/{$item3b->id}", [
            'kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'inheren_kemungkinan' => 3,
            'kriteria_dampak' => 'Penurunan kinerja',
            'inheren_dampak' => 3,
            'pengendalian_ada' => true,
            'pengendalian_uraian' => 'Uraian pengendalian hasil suntingan OPD',
            'sub_unsur_spip_id' => $subUnsur->id,
            'pengendalian_memadai' => true,
            'residual_kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'residual_kemungkinan' => 2,
            'residual_kriteria_dampak' => 'Penurunan kinerja',
            'residual_dampak' => 2,
            'rencana_tindak' => 'Pelatihan QA lapangan dan review berkala',
        ])->assertOk()->assertJsonPath('data.pengendalian_uraian', 'Uraian pengendalian hasil suntingan OPD');

        // Also complete 3C with skala_residual <= 9 so no >9 risks exist initially
        $this->putJson("/api/risiko/analisis-risiko/3c/{$item3c->id}", [
            'kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'inheren_kemungkinan' => 2,
            'kriteria_dampak' => 'Penurunan kinerja',
            'inheren_dampak' => 2,
            'pengendalian_ada' => false,
            'residual_kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'residual_kemungkinan' => 1,
            'residual_kriteria_dampak' => 'Penurunan kinerja',
            'residual_dampak' => 2,
            'rencana_tindak' => 'Monitoring harian operator',
        ])->assertOk();

        // Revision 5: Priority list initially empty, candidates list includes both <= 9 risks
        $this->getJson("/api/risiko/tindak-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/risiko/tindak-pengendalian/candidates?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Promote 3B (skala_residual = 7) as manual priority
        $this->patchJson("/api/risiko/tindak-pengendalian/3b/{$item3b->id}/prioritas", [
            'is_prioritas_manual' => true,
        ])->assertOk()->assertJsonPath('data.is_prioritas_manual', true);

        // Revision 5 & 6: Appears in Form 5/6 with RCA source & Form 4 data
        $this->getJson("/api/risiko/tindak-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $item3b->id)
            ->assertJsonPath('data.0.is_prioritas_manual', true)
            ->assertJsonPath('data.0.rca_sumber_risiko', 'Method')
            ->assertJsonPath('data.0.pengendalian_uraian', 'Uraian pengendalian hasil suntingan OPD')
            ->assertJsonPath('data.0.rencana_tindak', 'Pelatihan QA lapangan dan review berkala');

        $excel5 = app(RisikoPrioritas5Handler::class);
        $laporan5Data = $excel5->getLaporanData($this->opd, $this->periode, $this->opdUser);
        $rows5 = iterator_to_array($excel5->getExcelRows($laporan5Data));
        $this->assertContains('Sumber Risiko (RCA)', $excel5->getExcelHeaders());
        $this->assertSame('Method', $rows5[0][8]);
        $this->assertSame('Prioritas Manual', $rows5[0][10]);

        // Fill Form 6
        $this->putJson("/api/risiko/tindak-pengendalian/3b/{$item3b->id}", [
            'celah_pengendalian' => 'Belum ada audit checklist digital',
            'rencana_tindak' => 'Pelatihan QA lapangan dan review berkala',
            'penanggung_jawab' => 'Kabid Bina Marga',
            'target_waktu' => 'Triwulan II 2027',
            'treated_kemungkinan' => 1,
            'treated_dampak' => 1,
        ])->assertOk();

        // Revision 7: Form 7 returns all 5 tables in API & Excel export
        $petaRes = $this->getJson("/api/risiko/peta-risiko?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'matrices' => [
                        'referensi' => ['cells'],
                        'inherent' => ['cells', 'total_risks'],
                        'residual' => ['cells', 'total_risks'],
                        'treated' => ['cells', 'total_risks'],
                    ],
                    'rekapitulasi',
                ],
            ]);
        $this->assertCount(5, $petaRes->json('data.rekapitulasi'));

        $petaHandler = app(PetaRisiko7Handler::class);
        $petaRows = iterator_to_array($petaHandler->getExcelRows($petaHandler->getLaporanData($this->opd, $this->periode, $this->opdUser)));
        $sectionHeaders = array_map(fn ($r) => (string) ($r[0] ?? ''), $petaRows);
        $joinedHeaders = implode("\n", $sectionHeaders);
        $this->assertStringContainsString('A. TABEL REFERENSI MATRIKS SKALA RISIKO', $joinedHeaders);
        $this->assertStringContainsString('B. PETA INHERENT RISK', $joinedHeaders);
        $this->assertStringContainsString('C. PETA RESIDUAL RISK', $joinedHeaders);
        $this->assertStringContainsString('D. PETA TREATED RISK', $joinedHeaders);
        $this->assertStringContainsString('E. REKAPITULASI JUMLAH RISIKO PER ZONA', $joinedHeaders);

        // Form 8 tidak meng-invalidate Form 9 karena Form 9 sekarang berada di menu pasca-approval
        $handler8 = app(KomunikasiPengendalian8Handler::class);
        $handler9 = app(PemantauanPengendalian9Handler::class);
        $this->assertSame([], $handler8->getDownstreamFormCodes());

        // 3B tidak muncul di Form 8 dan gagal disimpan ke Form 8 (khusus 3C)
        $this->getJson("/api/risiko/komunikasi-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->putJson("/api/risiko/komunikasi-pengendalian/3b/{$item3b->id}", [
            'media_komunikasi' => 'Ditolak 3B',
            'penyedia_informasi' => 'Kabid Bina Marga',
            'penerima_informasi' => 'Kepala DPUPR',
            'rencana_waktu' => 'Mei 2027',
        ])->assertUnprocessable();

        // Promosikan 3C agar muncul di Form 8 & Form 9
        $this->patchJson("/api/risiko/tindak-pengendalian/3c/{$item3c->id}/prioritas", [
            'is_prioritas_manual' => true,
        ])->assertOk();
        $this->putJson("/api/risiko/tindak-pengendalian/3c/{$item3c->id}", [
            'celah_pengendalian' => 'Celah operasional 3C',
            'rencana_tindak' => 'Monitoring harian operator',
            'penanggung_jawab' => 'Kasie Operasional',
            'target_waktu' => 'Triwulan II 2027',
            'treated_kemungkinan' => 1,
            'treated_dampak' => 1,
        ])->assertOk();

        // Form 8 hanya menampilkan item 3C (bukan 3B)
        $this->getJson("/api/risiko/komunikasi-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $item3c->id)
            ->assertJsonPath('data.0.source', '3c');

        // Form 9 tetap menampilkan 3B & 3C via LEFT JOIN sebelum Form 8 terisi
        $this->getJson("/api/risiko/pemantauan-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->assertFalse($handler9->isComplete($this->opd->id, $this->periode->id));

        // Save Form 8 (3C) with realisasi_waktu
        $this->putJson("/api/risiko/komunikasi-pengendalian/3c/{$item3c->id}", [
            'media_komunikasi' => 'Rapat Evaluasi Infrastruktur',
            'penyedia_informasi' => 'Kabid Bina Marga',
            'penerima_informasi' => 'Kepala DPUPR',
            'rencana_waktu' => 'Mei 2027',
            'realisasi_waktu' => 'Juni 2027',
        ])->assertOk();

        // Form 9 menampilkan realisasi_waktu_pemantauan 3C ter-prefill dari Form 8 sekaligus tetap mengizinkan 3B tanpa Form 8
        $this->getJson("/api/risiko/pemantauan-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}&source=3c")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.media_komunikasi', 'Rapat Evaluasi Infrastruktur')
            ->assertJsonPath('data.0.komunikasi_realisasi_waktu', 'Juni 2027')
            ->assertJsonPath('data.0.realisasi_waktu_pemantauan', 'Juni 2027');

        // Sebelum pengajuan disahkan Pengawas, penyimpanan Form 9 terkunci 403
        $this->openMonitoringYear($this->periode);
        $this->putJson("/api/risiko/pemantauan-pengendalian/3c/{$item3c->id}", [
            'bentuk_pemantauan' => 'Audit Mutu Lapangan',
            'penanggung_jawab_pemantauan' => 'Irban Teknis',
            'rencana_waktu_pemantauan' => 'Triwulan III 2027',
        ])->assertForbidden();

        // Setelah pengajuan disahkan Pengawas, saving Form 9 (3C) persists Form 8 realisasi_waktu & 3B juga dapat diisi
        PengajuanPenilaianRisiko::updateOrCreate(
            ['opd_id' => $this->opd->id, 'periode_penilaian_id' => $this->periode->id],
            [
                'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
                'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
                'approved_at' => now(),
            ]
        );

        $this->putJson("/api/risiko/pemantauan-pengendalian/3c/{$item3c->id}", [
            'bentuk_pemantauan' => 'Audit Mutu Lapangan',
            'penanggung_jawab_pemantauan' => 'Irban Teknis',
            'rencana_waktu_pemantauan' => 'Triwulan III 2027',
        ])->assertOk()
            ->assertJsonPath('data.realisasi_waktu_pemantauan', 'Juni 2027')
            ->assertJsonPath('data.complete', true);
        $this->putJson("/api/risiko/pemantauan-pengendalian/3b/{$item3b->id}", [
            'bentuk_pemantauan' => 'Reviu Strategis Kepala OPD',
            'penanggung_jawab_pemantauan' => 'Irban Khusus',
            'rencana_waktu_pemantauan' => 'Triwulan IV 2027',
        ])->assertOk()
            ->assertJsonPath('data.complete', true);
        $this->assertTrue($handler9->isComplete($this->opd->id, $this->periode->id));
        $this->restorePlanningYear($this->periode);

        // Demoting manual priorities cleanly removes them from priority list (in draft state before submission)
        PengajuanPenilaianRisiko::where('opd_id', $this->opd->id)
            ->where('periode_penilaian_id', $this->periode->id)
            ->update(['status' => PengajuanPenilaianRisiko::STATUS_DRAFT, 'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR]);

        AnalisisRisiko::where('risiko_opd_item_id', $item3b->id)->firstOrFail();
        $this->patchJson("/api/risiko/tindak-pengendalian/3b/{$item3b->id}/prioritas", [
            'is_prioritas_manual' => false,
        ])->assertOk()->assertJsonPath('data.is_prioritas_manual', false);
        $this->patchJson("/api/risiko/tindak-pengendalian/3c/{$item3c->id}/prioritas", [
            'is_prioritas_manual' => false,
        ])->assertOk()->assertJsonPath('data.is_prioritas_manual', false);
        $this->getJson("/api/risiko/tindak-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_priority_context_and_filters_match_report_before_pagination(): void
    {
        $this->seedPrerequisitesBefore($this->opd->id, $this->periode->id, '6', true);
        Sanctum::actingAs($this->opdUser);
        $url = "/api/risiko/tindak-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}&per_page=1";
        $this->getJson($url.'&source=3c')->assertOk()->assertJsonPath('data.0.program', null)->assertJsonPath('data.0.sub_kegiatan', 'Sub Kegiatan Prasyarat');
        $item = IdentifikasiRisikoOpdOperasionalItem::firstOrFail();
        $program = KonteksOperasionalItem::where('jenis', 'program')->firstOrFail();
        $program->update(['nama' => 'Program Jalan']);
        $parent = $program;
        foreach (['kegiatan' => 'Perbaikan', 'sub_kegiatan' => 'Aspal'] as $kind => $name) {
            $parent = KonteksOperasionalItem::create(['parent_id' => $parent->id, 'konteks_operasional_id' => $program->konteks_operasional_id, 'jenis' => $kind, 'nama' => $name, 'kode' => $kind === 'kegiatan' ? '9.02' : '9.03', 'urutan' => 1]);
        }
        $item->update(['operasional_sub_kegiatan_id' => $parent->id, 'sub_kegiatan_kustom' => null, 'indikator_keluaran_kustom' => 'Panjang jalan']);
        $this->getJson($url.'&program=jalan&category=operasional&priority=automatic')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.program', 'Program Jalan')
            ->assertJsonPath('data.0.kegiatan', 'Perbaikan')->assertJsonPath('data.0.sub_kegiatan', '9.03 Aspal')
            ->assertJsonPath('data.0.indikator', 'Panjang jalan')->assertJsonPath('data.0.residual_dampak', 4);
        $this->getJson($url.'&sasaran=mantap')->assertOk()->assertJsonPath('data.0.tujuan', 'Infrastruktur Daerah Berkualitas');
        $this->getJson($url.'&priority=manual')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson($url.'&priority=unknown')->assertUnprocessable();
        $handler = app(RisikoPrioritas5Handler::class);
        $report = $handler->getLaporanData($this->opd, $this->periode, $this->opdUser);
        $rows = iterator_to_array($handler->getExcelRows($report));
        $this->assertCount(2, $rows);
        $this->assertSame('Program Jalan', array_combine($handler->getExcelHeaders(), $rows[1])['3C · Program']);
    }

    public function test_priority_export_falls_back_to_original_cause_only_when_rca_is_missing(): void
    {
        $handler = app(RisikoPrioritas5Handler::class);
        $original = ['source' => '3c', 'uraian_sebab' => 'Sebab awal', 'sumber_risiko' => 'Internal', 'skala_residual' => 12, 'pengendalian_memadai' => false];
        $rows = iterator_to_array($handler->getExcelRows(['raw' => [
            $original,
            ['akar_penyebab' => 'Hasil RCA', 'rca_sumber_risiko' => 'Method'] + $original,
        ]]));
        $first = array_combine($handler->getExcelHeaders(), $rows[0]);
        $second = array_combine($handler->getExcelHeaders(), $rows[1]);
        $this->assertSame('Sebab awal', $first['Penyebab (Akar Masalah)']);
        $this->assertSame('Internal', $first['Sumber Risiko (RCA)']);
        $this->assertSame('Tidak', $first['4 · Pengendalian Memadai']);
        $this->assertSame('Hasil RCA', $second['Penyebab (Akar Masalah)']);
        $this->assertSame('Method', $second['Sumber Risiko (RCA)']);
        $this->assertSame('Sebab awal', $second['3B/3C · Sebab Awal']);
    }
}
