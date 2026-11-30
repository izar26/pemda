<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Master\MasterJenisFraud;
use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUnsurSpip;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanIndikator;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\FraudRiskAssessment;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\IdentifikasiRisikoPemda;
use App\Models\Risiko\IdentifikasiRisikoPemdaItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalIndikator;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\PencatatanKejadianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\Risiko\StatusFraudRiskAssessmentOpd;
use App\Models\Risiko\StatusKejadianRisikoOpd;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ComprehensiveDeleteAndForceDeleteApiScenarioTest extends TestCase
{
    use RefreshDatabase;

    protected User $superadmin;

    protected User $opdUser;

    protected User $auditorUser;

    protected Opd $opd;

    protected PeriodePenilaian $periode;

    protected MasterSumberData $sumberData;

    protected MasterUrusanPemerintahan $urusan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Kesehatan',
            'kode' => 'DINKES',
            'kategori' => 'Dinas',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->superadmin = User::factory()->create([
            'email' => 'super@pemda.go.id',
            'status' => 'active',
        ]);
        $this->superadmin->assignRole('Superadmin');

        $this->opdUser = User::factory()->create([
            'email' => 'opd@pemda.go.id',
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $this->opdUser->assignRole('OPD');

        $this->auditorUser = User::factory()->create([
            'email' => 'auditor@pemda.go.id',
            'status' => 'active',
        ]);
        $this->auditorUser->assignRole('Auditor');

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026 - 2030',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2026,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->sumberData = MasterSumberData::create([
            'nama' => 'Renstra Dinkes',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->urusan = MasterUrusanPemerintahan::create([
            'kode' => '1.02',
            'nama' => 'Kesehatan',
            'is_active' => true,
            'urutan' => 1,
        ]);
    }

    public function test_api_guards_auth_401_403_404_and_invalid_id_format_422(): void
    {
        // 1. Unauthenticated -> 401
        $this->getJson('/api/force-delete/impact?type=periode&id='.$this->periode->id)->assertStatus(401);
        $this->postJson('/api/force-delete/execute', [
            'type' => 'periode',
            'id' => $this->periode->id,
            'confirmation_text' => 'HAPUS',
        ])->assertStatus(401);

        // 2. Non-Superadmin -> 403
        foreach ([$this->opdUser, $this->auditorUser] as $nonSuper) {
            Sanctum::actingAs($nonSuper);
            $this->getJson('/api/force-delete/impact?type=periode&id='.$this->periode->id)->assertForbidden();
            $this->postJson('/api/force-delete/execute', [
                'type' => 'periode',
                'id' => $this->periode->id,
                'confirmation_text' => 'HAPUS',
            ])->assertForbidden();
        }

        // 3. Superadmin validation edge cases
        Sanctum::actingAs($this->superadmin);

        // Unknown type -> 422 Rule::in
        $this->getJson('/api/force-delete/impact?type=unknown-entity&id='.$this->periode->id)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type']);

        // Malformed UUID -> 422 (prevents PostgreSQL 22P02 500 error)
        $this->getJson('/api/force-delete/impact?type=tujuan&id=not-a-uuid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id']);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'tujuan',
            'id' => 'not-a-uuid',
            'confirmation_text' => 'HAPUS',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id']);

        // Malformed role ID -> 422
        $this->getJson('/api/force-delete/impact?type=role&id=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id']);

        // Valid UUID that doesn't exist -> 404
        $missingUuid = (string) Str::uuid7();
        $this->getJson('/api/force-delete/impact?type=tujuan&id='.$missingUuid)->assertStatus(404);
    }

    public function test_normal_delete_guards_for_form_2b_form_2c_and_opd_block_skip_steps(): void
    {
        Sanctum::actingAs($this->superadmin);

        $tujuan = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'TUJ-01',
            'tujuan' => 'Layanan Kesehatan Prima',
            'urutan' => 1,
        ]);

        AuditorOpdAssignment::create([
            'auditor_id' => $this->auditorUser->id,
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tahun' => 2026,
            'is_active' => true,
        ]);

        $sasaran2b = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'opd_id' => $this->opd->id,
            'kode_sasaran' => 'SAS-01',
            'sasaran' => 'Sasaran Kesehatan',
            'urutan' => 1,
        ]);
        $indikator2b = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran2b->id,
            'opd_id' => $this->opd->id,
            'kode_indikator' => 'IKU-01',
            'indikator' => 'Indikator Kesehatan',
            'jenis' => 'IKU',
            'urutan' => 1,
        ]);

        $form2b = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
        ]);
        $form2b->sasarans()->attach($sasaran2b->id, ['urutan' => 1]);
        $form2b->indikators()->attach($indikator2b->id, ['urutan' => 1]);
        $form2c = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'konteks_penilaian_id' => $form2b->id,
        ]);

        // Even with 0 items in Form 2C, if Form 3B has items, deleting Form 2B or Form 2C normally must fail with 422
        $doc3b = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
        ]);
        $item3b = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Kekosongan obat',
            'kode_risiko' => 'RSO.26.DINKES.RS.001',
            'sifat_risiko' => 'C',
        ]);

        $this->deleteJson("/api/risiko/konteks-strategis/{$form2b->id}")->assertStatus(422);
        $this->deleteJson("/api/risiko/konteks-operasional/{$form2c->id}")->assertStatus(422);

        // OPD delete via both /api/opds and /api/master/opd must block when auditor assignment exists (even on empty OPD)
        $emptyOpd = Opd::create([
            'nama' => 'OPD Uji Guard',
            'kode' => 'OPDGUARD',
            'kategori' => 'Dinas',
            'urutan' => 99,
            'is_active' => true,
        ]);
        $assignment = AuditorOpdAssignment::create([
            'auditor_id' => $this->auditorUser->id,
            'opd_id' => $emptyOpd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tahun' => 2026,
            'is_active' => true,
        ]);

        $this->deleteJson("/api/opds/{$emptyOpd->id}")->assertStatus(422);
        $this->deleteJson("/api/master/opd/{$emptyOpd->id}")->assertStatus(422);

        $assignment->delete();
        $this->deleteJson("/api/opds/{$emptyOpd->id}")->assertOk();

        // Clean up item3b so Form 2C & 2B can be deleted normally once downstream is empty
        $item3b->delete();
        $this->deleteJson("/api/risiko/konteks-operasional/{$form2c->id}")->assertOk();
        $this->deleteJson("/api/risiko/konteks-strategis/{$form2b->id}")->assertOk();
    }

    public function test_force_delete_konteks_operasional_item_deletes_indikators_and_invalidates_submission(): void
    {
        Sanctum::actingAs($this->superadmin);

        $form2c = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
        ]);
        $program = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $form2c->id,
            'jenis' => 'program',
            'kode' => 'P.01',
            'nama' => 'Program Obat',
            'urutan' => 1,
        ]);
        $indikator2c = KonteksOperasionalIndikator::create([
            'item_id' => $program->id,
            'indikator' => 'Ketersediaan obat esensial',
            'target' => '100',
            'satuan' => '%',
            'urutan' => 1,
        ]);

        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DINKES',
        ]);
        $item3c = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'operasional_sub_kegiatan_id' => $program->id,
            'kategori_risiko' => 'Risiko Operasional',
            'nomor_urut' => 1,
            'pernyataan_risiko' => 'Stok obat menipis',
            'kode_risiko' => 'ROO.26.DINKES.RO.001',
            'sifat_risiko' => 'C',
            'urutan' => 1,
        ]);

        $pengajuan = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => 'approved',
        ]);
        $item2cSub = PengajuanPenilaianRisikoItem::create([
            'pengajuan_id' => $pengajuan->id,
            'form_code' => '2c',
            'status' => 'approved',
            'status_kepala_opd' => 'approved',
            'status_auditor' => 'approved',
            'status_pengawas' => 'approved',
        ]);

        // Verify impact counts KonteksOperasionalIndikator (`item_id`) accurately (Bug #1 check)
        $impact = $this->getJson("/api/force-delete/impact?type=konteks-operasional-item&id={$program->id}")
            ->assertOk()
            ->json('data');

        $indikatorImpact = collect($impact['impacts'])->firstWhere('label', 'Indikator Keluaran (Form 2C)');
        $this->assertNotNull($indikatorImpact);
        $this->assertSame(1, $indikatorImpact['count']);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'konteks-operasional-item',
            'id' => $program->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();

        $this->assertDatabaseMissing('konteks_operasional_items', ['id' => $program->id]);
        $this->assertDatabaseMissing('konteks_operasional_indikators', ['id' => $indikator2c->id]);
        $this->assertDatabaseMissing('identifikasi_risiko_opd_operasional_items', ['id' => $item3c->id]);

        // Bug #4 check: Form 2C became empty -> approval invalidated back to draft
        $this->assertDatabaseHas('pengajuan_penilaian_risiko_items', [
            'id' => $item2cSub->id,
            'status' => 'draft',
            'status_pengawas' => 'draft',
        ]);
    }

    public function test_force_delete_all_remaining_entity_types_via_api(): void
    {
        Sanctum::actingAs($this->superadmin);

        // A. tujuan-indikator -> resets 2B..FRA
        $tujuan = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'TUJ-01',
            'tujuan' => 'Tujuan A',
            'urutan' => 1,
        ]);
        $ti = TujuanIndikator::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'indikator' => 'IK Tujuan A',
            'urutan' => 1,
        ]);
        $sasaran2b = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'opd_id' => $this->opd->id,
            'kode_sasaran' => 'SAS-01',
            'sasaran' => 'Sasaran Kesehatan',
            'urutan' => 1,
        ]);
        $indikator2b = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran2b->id,
            'opd_id' => $this->opd->id,
            'kode_indikator' => 'IKU-01',
            'indikator' => 'Indikator Kesehatan',
            'jenis' => 'IKU',
            'urutan' => 1,
        ]);

        $form2b = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
        ]);
        $form2b->sasarans()->attach($sasaran2b->id, ['urutan' => 1]);
        $form2b->indikators()->attach($indikator2b->id, ['urutan' => 1]);
        $form2b->tujuanIndikators()->attach($ti->id, ['urutan' => 1]);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'tujuan-indikator',
            'id' => $ti->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('tujuan_indikators', ['id' => $ti->id]);
        $this->assertDatabaseMissing('konteks_penilaians', ['id' => $form2b->id]);

        // B. standalone Form 3B under Sasaran / Indikator (Bug #3 sync check) + indikator & sasaran force delete
        $sasaran = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'opd_id' => $this->opd->id,
            'kode_sasaran' => 'SAS-01',
            'sasaran' => 'Sasaran A',
            'urutan' => 1,
        ]);
        $ind1 = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'opd_id' => $this->opd->id,
            'kode_indikator' => 'IKU-01',
            'indikator' => 'Indikator 1',
            'jenis' => 'IKU',
            'urutan' => 1,
        ]);
        $ind2 = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'opd_id' => $this->opd->id,
            'kode_indikator' => 'IKU-02',
            'indikator' => 'Indikator 2',
            'jenis' => 'IKU',
            'urutan' => 2,
        ]);
        $doc3b = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]);
        $item3b1 = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'indikator_penilaian_id' => $ind1->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko 1',
            'kode_risiko' => 'RSO.26.DINKES.RS.001',
            'sifat_risiko' => 'C',
            'urutan' => 1,
        ]);
        $item3b2 = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'indikator_penilaian_id' => $ind2->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko 2',
            'kode_risiko' => 'RSO.26.DINKES.RS.002',
            'sifat_risiko' => 'C',
            'urutan' => 2,
        ]);

        // Impact on ind1 counts standalone 3B item (Bug #3)
        $indImpact = $this->getJson("/api/force-delete/impact?type=indikator&id={$ind1->id}")
            ->assertOk()
            ->json('data');
        $this->assertSame(1, collect($indImpact['impacts'])->firstWhere('label', 'Butir Risiko Strategis (Form 3B)')['count']);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'indikator',
            'id' => $ind1->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('indikator_penilaians', ['id' => $ind1->id]);
        $this->assertDatabaseMissing('identifikasi_risiko_opd_items', ['id' => $item3b1->id]);

        // Force delete sasaran wipes remaining ind2 & item3b2
        $this->postJson('/api/force-delete/execute', [
            'type' => 'sasaran',
            'id' => $sasaran->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('sasaran_penilaians', ['id' => $sasaran->id]);
        $this->assertDatabaseMissing('indikator_penilaians', ['id' => $ind2->id]);
        $this->assertDatabaseMissing('identifikasi_risiko_opd_items', ['id' => $item3b2->id]);

        // C. kontekstual: konteks-strategis & konteks-operasional & identifikasi-opd-item & identifikasi-operasional-item & identifikasi-pemda-item
        $form2b2 = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
        ]);
        $form2c2 = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'konteks_penilaian_id' => $form2b2->id,
        ]);
        $this->postJson('/api/force-delete/execute', [
            'type' => 'konteks-operasional',
            'id' => $form2c2->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('konteks_operasionals', ['id' => $form2c2->id]);
        $this->assertDatabaseHas('konteks_penilaians', ['id' => $form2b2->id]);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'konteks-strategis',
            'id' => $form2b2->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('konteks_penilaians', ['id' => $form2b2->id]);

        // D. Form 3A, 3B, 3C single items
        $doc3a = IdentifikasiRisikoPemda::create(['periode_penilaian_id' => $this->periode->id, 'opd_id' => $this->opd->id]);
        $item3a = IdentifikasiRisikoPemdaItem::create([
            'identifikasi_risiko_pemda_id' => $doc3a->id,
            'kategori_risiko' => 'Risiko Strategis',
            'nomor_urut' => 1,
            'pernyataan_risiko' => 'Risiko Pemda',
            'kode_risiko' => 'RSP.26.RS.001',
            'sifat_risiko' => 'C',
            'urutan' => 1,
        ]);
        $this->postJson('/api/force-delete/execute', [
            'type' => 'identifikasi-pemda-item',
            'id' => $item3a->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('identifikasi_risiko_pemda_items', ['id' => $item3a->id]);

        $doc3bFresh = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]);
        $item3bSingle = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3bFresh->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko Single 3B',
            'kode_risiko' => 'RSO.26.DINKES.RS.001',
            'sifat_risiko' => 'C',
            'urutan' => 1,
        ]);
        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $item3bSingle->id,
            'tanggal_kejadian' => '2026-04-01',
            'sebab' => 'Sebab',
            'dampak' => 'Dampak',
        ]);
        $this->postJson('/api/force-delete/execute', [
            'type' => 'identifikasi-opd-item',
            'id' => $item3bSingle->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('identifikasi_risiko_opd_items', ['id' => $item3bSingle->id]);

        $doc3c = IdentifikasiRisikoOpdOperasional::create(['periode_penilaian_id' => $this->periode->id, 'opd_id' => $this->opd->id]);
        $item3cSingle = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'kategori_risiko' => 'Risiko Operasional',
            'nomor_urut' => 1,
            'pernyataan_risiko' => 'Risiko Single 3C',
            'kode_risiko' => 'ROO.26.DINKES.RO.001',
            'sifat_risiko' => 'C',
            'urutan' => 1,
        ]);
        $this->postJson('/api/force-delete/execute', [
            'type' => 'identifikasi-operasional-item',
            'id' => $item3cSingle->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('identifikasi_risiko_opd_operasional_items', ['id' => $item3cSingle->id]);

        // E. sub-unsur-spip (invalidates Form 4-9), jenis-fraud, sumber-data, user, & periode (including nihil status)
        $unsur = MasterUnsurSpip::create(['nomor' => '2', 'nama' => 'Penilaian Risiko', 'is_active' => true, 'urutan' => 1]);
        $sub = MasterSubUnsurSpip::create(['unsur_spip_id' => $unsur->id, 'nama' => 'Identifikasi', 'is_active' => true, 'urutan' => 1]);
        $itemForSpip = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3bFresh->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko SPIP',
            'kode_risiko' => 'RSO.26.DINKES.RS.001',
            'sifat_risiko' => 'C',
        ]);
        $analisis = AnalisisRisiko::create(['risiko_opd_item_id' => $itemForSpip->id, 'sub_unsur_spip_id' => $sub->id]);
        TindakPengendalianRisiko::create(['analisis_risiko_id' => $analisis->id, 'uraian_rtp' => 'RTP']);

        $pengajuanSpip = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => 'approved',
        ]);
        $itemSpipSub = PengajuanPenilaianRisikoItem::create([
            'pengajuan_id' => $pengajuanSpip->id,
            'form_code' => '4',
            'status' => 'approved',
            'status_pengawas' => 'approved',
        ]);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'sub-unsur-spip',
            'id' => $sub->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('master_sub_unsur_spips', ['id' => $sub->id]);
        $this->assertDatabaseMissing('analisis_risikos', ['id' => $analisis->id]);
        $this->assertDatabaseHas('pengajuan_penilaian_risiko_items', ['id' => $itemSpipSub->id, 'status' => 'draft']);

        $fraudType = MasterJenisFraud::create(['nama' => 'Penggelapan', 'is_active' => true, 'urutan' => 1]);
        FraudRiskAssessment::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'proses_bisnis' => 'Kas',
            'identifikasi_risiko_kecurangan' => 'Penggelapan kas',
            'skenario_kecurangan' => 'Manipulasi kuitansi',
            'jenis_fraud_id' => $fraudType->id,
            'jenis_risiko_kecurangan' => 'Penggelapan',
            'pemilik_risiko' => 'Bendahara',
            'penyebab' => 'Man',
            'existing_control' => 'Rekonsiliasi',
            'kemungkinan_kriteria' => 'Jarang',
            'kemungkinan_skor' => 2,
            'dampak_kriteria' => 'Besar',
            'dampak_skor' => 4,
            'skala_risiko' => 8,
            'mitigasi' => 'Audit mendadak',
        ]);
        $this->postJson('/api/force-delete/execute', [
            'type' => 'jenis-fraud',
            'id' => $fraudType->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('master_jenis_frauds', ['id' => $fraudType->id]);
        $this->assertSame(0, FraudRiskAssessment::count());

        // Nihil status on active period (Bug #2 check) + sumber-data + user + periode
        StatusKejadianRisikoOpd::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
            'confirmed_at' => now(),
            'confirmed_by' => $this->opdUser->id,
        ]);
        StatusFraudRiskAssessmentOpd::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
            'confirmed_at' => now(),
            'confirmed_by' => $this->opdUser->id,
        ]);

        // Type `user`
        $extraUser = User::factory()->create(['email' => 'extra@pemda.go.id', 'status' => 'active']);
        $this->postJson('/api/force-delete/execute', [
            'type' => 'user',
            'id' => (string) $extraUser->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $extraUser->id]);

        // Type `sumber-data` wipes remaining Tujuan referencing it
        $this->postJson('/api/force-delete/execute', [
            'type' => 'sumber-data',
            'id' => $this->sumberData->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('master_sumber_datas', ['id' => $this->sumberData->id]);
        $this->assertDatabaseMissing('tujuan_penilaians', ['id' => $tujuan->id]);

        // Type `periode` wipes everything including nihil status tables
        $periodeImpact = $this->getJson("/api/force-delete/impact?type=periode&id={$this->periode->id}")
            ->assertOk()
            ->json('data');
        $this->assertNotNull(collect($periodeImpact['impacts'])->firstWhere('label', 'Konfirmasi Nihil (Form 10 / FRA)'));

        $this->postJson('/api/force-delete/execute', [
            'type' => 'periode',
            'id' => $this->periode->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();

        $this->assertDatabaseMissing('periode_penilaians', ['id' => $this->periode->id]);
        $this->assertSame(0, StatusKejadianRisikoOpd::count());
        $this->assertSame(0, StatusFraudRiskAssessmentOpd::count());
    }
}
