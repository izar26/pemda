<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Master\MasterJenisFraud;
use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUnsurSpip;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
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
use App\Models\Risiko\KomunikasiPengendalianRisiko;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\LaporanIkuItem;
use App\Models\Risiko\LaporanIkuMonitor;
use App\Models\Risiko\PemantauanPengendalianRisiko;
use App\Models\Risiko\PencatatanKejadianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoHistory;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ForceDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected User $superadmin;

    protected User $adminOffice;

    protected Opd $opd;

    protected PeriodePenilaian $periode;

    protected MasterSumberData $sumberData;

    protected MasterUrusanPemerintahan $urusan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Pekerjaan Umum',
            'kode' => 'PUTR',
            'kategori' => 'Dinas',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->superadmin = User::factory()->create([
            'email' => 'superadmin@pemda.go.id',
            'status' => 'active',
        ]);
        $this->superadmin->assignRole('Superadmin');

        $this->adminOffice = User::factory()->create([
            'email' => 'adminoffice@pemda.go.id',
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $this->adminOffice->assignRole('Admin Office');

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
            'nama' => 'Renstra OPD',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->urusan = MasterUrusanPemerintahan::create([
            'kode' => '1.03',
            'nama' => 'Pekerjaan Umum',
            'is_active' => true,
            'urutan' => 1,
        ]);
    }

    public function test_non_superadmin_is_forbidden_from_force_delete_endpoints(): void
    {
        Sanctum::actingAs($this->adminOffice);

        $this->getJson("/api/force-delete/impact?type=periode&id={$this->periode->id}")
            ->assertForbidden();

        $this->postJson('/api/force-delete/execute', [
            'type' => 'periode',
            'id' => $this->periode->id,
            'confirmation_text' => 'HAPUS',
        ])->assertForbidden();
    }

    public function test_confirmation_phrase_must_match_exactly(): void
    {
        Sanctum::actingAs($this->superadmin);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'periode',
            'id' => $this->periode->id,
            'confirmation_text' => 'hapus',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['confirmation_text']);
    }

    public function test_superadmin_can_force_delete_tujuan_and_cascade_entire_risk_chain_without_orphan(): void
    {
        Sanctum::actingAs($this->superadmin);

        $tujuan = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'TUJ-01',
            'tujuan' => 'Meningkatkan infrastruktur daerah',
            'urutan' => 1,
            'created_by' => $this->adminOffice->id,
        ]);
        $tujuanIndikator = TujuanIndikator::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'indikator' => 'Indeks Infrastruktur',
            'urutan' => 1,
        ]);
        $sasaran = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'opd_id' => $this->opd->id,
            'kode_sasaran' => 'SAS-01',
            'sasaran' => 'Jalan mantap',
            'urutan' => 1,
        ]);
        $indikator = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'opd_id' => $this->opd->id,
            'kode_indikator' => 'IKU-01',
            'indikator' => 'Persentase jalan mantap',
            'jenis' => 'IKU',
            'urutan' => 1,
        ]);

        // Form 2B + pivots
        $form2b = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
        ]);
        $form2b->sasarans()->attach($sasaran->id, ['urutan' => 1]);
        $form2b->indikators()->attach($indikator->id, ['urutan' => 1]);
        $form2b->tujuanIndikators()->attach($tujuanIndikator->id, ['urutan' => 1]);

        // Form 2C
        $form2c = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'konteks_penilaian_id' => $form2b->id,
        ]);
        $program = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $form2c->id,
            'jenis' => 'program',
            'kode' => 'P.01',
            'nama' => 'Program Jalan',
            'urutan' => 1,
        ]);

        // Form 3B + 3C + RCA + 4..9 + 10 + FRA + Laporan IKU + Pengajuan
        $doc3b = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
        ]);
        $item3b = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'indikator_penilaian_id' => $indikator->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko 3B',
            'kode_risiko' => 'RSO.26.PUTR.RS.001',
            'sifat_risiko' => 'C',
        ]);

        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
        ]);
        $item3c = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'operasional_sub_kegiatan_id' => $program->id,
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Risiko 3C',
            'kode_risiko' => 'ROO.26.PUTR.RO.001',
            'sifat_risiko' => 'C',
        ]);

        RootCauseAnalysis::create([
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $item3b->id,
            'akar_penyebab' => 'Kurang personel',
            'jenis_penyebab' => 'Man',
        ]);

        $analisis = AnalisisRisiko::create([
            'risiko_opd_item_id' => $item3b->id,
            'inheren_kemungkinan' => 3,
            'inheren_dampak' => 4,
            'inheren_skala' => 12,
        ]);
        TindakPengendalianRisiko::create(['analisis_risiko_id' => $analisis->id, 'uraian_rtp' => 'RTP 1']);
        KomunikasiPengendalianRisiko::create(['analisis_risiko_id' => $analisis->id, 'pihak_terkait' => 'OPD']);
        PemantauanPengendalianRisiko::create(['analisis_risiko_id' => $analisis->id, 'hasil_pemantauan' => 'Berjalan']);

        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $item3b->id,
            'tanggal_kejadian' => '2026-05-01',
            'sebab' => 'Hujan',
            'dampak' => 'Terlambat',
        ]);

        $jenisFraud = MasterJenisFraud::create(['nama' => 'Suap', 'is_active' => true, 'urutan' => 1]);
        FraudRiskAssessment::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'proses_bisnis' => 'Lelang',
            'identifikasi_risiko_kecurangan' => 'Suap panitia',
            'skenario_kecurangan' => 'Gratifikasi',
            'jenis_fraud_id' => $jenisFraud->id,
            'jenis_risiko_kecurangan' => 'Suap',
            'pemilik_risiko' => 'PPK',
            'penyebab' => 'Man',
            'existing_control' => 'Pakta integritas',
            'kemungkinan_kriteria' => 'Jarang',
            'kemungkinan_skor' => 2,
            'dampak_kriteria' => 'Besar',
            'dampak_skor' => 4,
            'skala_risiko' => 8,
            'mitigasi' => 'Audit',
        ]);

        $monitor = LaporanIkuMonitor::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'triwulan' => 1,
        ]);
        LaporanIkuItem::create([
            'laporan_iku_monitor_id' => $monitor->id,
            'indikator_penilaian_id' => $indikator->id,
            'urutan' => 1,
            'risk_source_type' => '3b',
            'risiko_opd_item_id' => $item3b->id,
        ]);

        $pengajuan = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => 'submitted',
        ]);
        PengajuanPenilaianRisikoItem::create([
            'pengajuan_id' => $pengajuan->id,
            'form_code' => '2b',
            'status' => 'submitted',
        ]);
        PengajuanPenilaianRisikoHistory::create([
            'pengajuan_id' => $pengajuan->id,
            'form_code' => '2b',
            'action' => 'submitted',
            'created_at' => now(),
        ]);

        // 1. Inspect impact
        $impactRes = $this->getJson("/api/force-delete/impact?type=tujuan&id={$tujuan->id}")
            ->assertOk()
            ->assertJsonPath('data.can_force_delete', true);
        $this->assertGreaterThan(10, $impactRes->json('data.total_affected'));

        // 2. Execute force delete
        $this->postJson('/api/force-delete/execute', [
            'type' => 'tujuan',
            'id' => $tujuan->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();

        // 3. Verify zero leftovers across entire sequential chain
        foreach ([
            'tujuan_penilaians',
            'tujuan_indikators',
            'sasaran_penilaians',
            'indikator_penilaians',
            'konteks_penilaians',
            'konteks_operasionals',
            'konteks_operasional_items',
            'identifikasi_risiko_opds',
            'identifikasi_risiko_opd_items',
            'identifikasi_risiko_opd_operasionals',
            'identifikasi_risiko_opd_operasional_items',
            'root_cause_analyses',
            'analisis_risikos',
            'tindak_pengendalian_risikos',
            'komunikasi_pengendalian_risikos',
            'pemantauan_pengendalian_risikos',
            'pencatatan_kejadian_risikos',
            'fraud_risk_assessments',
            'laporan_iku_monitors',
            'laporan_iku_items',
            'pengajuan_penilaian_risikos',
            'pengajuan_penilaian_risiko_items',
            'pengajuan_penilaian_risiko_histories',
        ] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "Expected table {$table} to be empty after force delete.");
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SUPERADMIN_FORCE_DELETE',
            'auditable_type' => 'tujuan',
            'auditable_id' => $tujuan->id,
        ]);
    }

    public function test_superadmin_can_force_delete_program_2c_item_and_resequence_remaining_3c_items(): void
    {
        Sanctum::actingAs($this->superadmin);

        $konteks2c = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]);
        $program1 = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'jenis' => 'program',
            'kode' => 'P.01',
            'nama' => 'Program 1',
            'urutan' => 1,
        ]);
        $kegiatan1 = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'parent_id' => $program1->id,
            'jenis' => 'kegiatan',
            'kode' => 'K.01.01',
            'nama' => 'Kegiatan 1',
            'urutan' => 1,
        ]);
        $sub1 = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'parent_id' => $kegiatan1->id,
            'jenis' => 'sub_kegiatan',
            'kode' => 'S.01.01.01',
            'nama' => 'Sub 1',
            'urutan' => 1,
        ]);
        $program2 = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'jenis' => 'program',
            'kode' => 'P.02',
            'nama' => 'Program 2',
            'urutan' => 2,
        ]);

        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'PUTR',
        ]);
        $item1 = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'operasional_sub_kegiatan_id' => $sub1->id,
            'kategori_risiko' => 'Risiko Operasional',
            'nomor_urut' => 1,
            'pernyataan_risiko' => 'Risiko Sub 1',
            'kode_risiko' => 'ROO.26.PUTR.RO.001',
            'sifat_risiko' => 'C',
            'urutan' => 1,
        ]);
        $item2 = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'operasional_sub_kegiatan_id' => $program2->id,
            'kategori_risiko' => 'Risiko Operasional',
            'nomor_urut' => 2,
            'pernyataan_risiko' => 'Risiko Program 2',
            'kode_risiko' => 'ROO.26.PUTR.RO.002',
            'sifat_risiko' => 'C',
            'urutan' => 2,
        ]);
        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3c',
            'identifikasi_risiko_opd_operasional_item_id' => $item1->id,
            'tanggal_kejadian' => '2026-08-01',
            'sebab' => 'Sebab',
            'dampak' => 'Dampak',
        ]);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'konteks-operasional-item',
            'id' => $program1->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();

        $this->assertDatabaseMissing('konteks_operasional_items', ['id' => $program1->id]);
        $this->assertDatabaseMissing('konteks_operasional_items', ['id' => $kegiatan1->id]);
        $this->assertDatabaseMissing('konteks_operasional_items', ['id' => $sub1->id]);
        $this->assertDatabaseMissing('identifikasi_risiko_opd_operasional_items', ['id' => $item1->id]);
        $this->assertSame(0, PencatatanKejadianRisiko::count());
        $this->assertDatabaseHas('identifikasi_risiko_opd_operasional_items', [
            'id' => $item2->id,
            'nomor_urut' => 1,
            'kode_risiko' => 'ROO.26.PUTR.RO.001',
        ]);
    }

    public function test_superadmin_can_force_delete_opd_unsur_spip_pegawai_and_custom_role(): void
    {
        Sanctum::actingAs($this->superadmin);

        // 1. Custom Role attached to user
        $customRole = Role::create(['name' => 'Reviewer Khusus', 'guard_name' => 'web', 'is_system' => false]);
        $staff = User::factory()->create([
            'email' => 'reviewer@pemda.go.id',
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $staff->assignRole($customRole);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'role',
            'id' => (string) $customRole->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('roles', ['id' => $customRole->id]);

        // 2. Pegawai who authored a Tujuan -> Tujuan survives with created_by = null
        $tujuan = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'kode_tujuan' => 'TUJ-09',
            'tujuan' => 'Tujuan tetap ada',
            'urutan' => 1,
            'created_by' => $staff->id,
        ]);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'pegawai',
            'id' => (string) $staff->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
        $this->assertDatabaseHas('tujuan_penilaians', ['id' => $tujuan->id, 'created_by' => null]);

        // 3. Unsur SPIP with Sub-Unsur used in AnalisisRisiko
        $unsur = MasterUnsurSpip::create(['nomor' => '1', 'nama' => 'Lingkungan Pengendalian', 'is_active' => true, 'urutan' => 1]);
        $sub = MasterSubUnsurSpip::create(['unsur_spip_id' => $unsur->id, 'nama' => 'Integritas', 'is_active' => true, 'urutan' => 1]);
        $doc3b = IdentifikasiRisikoOpd::create(['periode_penilaian_id' => $this->periode->id, 'opd_id' => $this->opd->id]);
        $item3b = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko Uji',
            'kode_risiko' => 'RSO.26.PUTR.RS.001',
            'sifat_risiko' => 'C',
        ]);
        $analisis = AnalisisRisiko::create(['risiko_opd_item_id' => $item3b->id, 'sub_unsur_spip_id' => $sub->id]);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'unsur-spip',
            'id' => $unsur->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('master_unsur_spips', ['id' => $unsur->id]);
        $this->assertDatabaseMissing('master_sub_unsur_spips', ['id' => $sub->id]);
        $this->assertDatabaseMissing('analisis_risikos', ['id' => $analisis->id]);

        // 4. OPD force delete wipes remaining OPD data & OPD itself
        $this->postJson('/api/force-delete/execute', [
            'type' => 'opd',
            'id' => $this->opd->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();
        $this->assertDatabaseMissing('opds', ['id' => $this->opd->id]);
        $this->assertDatabaseMissing('tujuan_penilaians', ['id' => $tujuan->id]);
    }

    public function test_absolute_security_guards_cannot_be_bypassed_by_force_delete(): void
    {
        Sanctum::actingAs($this->superadmin);

        // Cannot force delete self / last Superadmin
        $this->getJson("/api/force-delete/impact?type=pegawai&id={$this->superadmin->id}")
            ->assertOk()
            ->assertJsonPath('data.can_force_delete', false);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'pegawai',
            'id' => $this->superadmin->id,
            'confirmation_text' => 'HAPUS',
        ])->assertStatus(422);

        // Cannot force delete system role (Superadmin)
        $superRole = Role::where('name', 'Superadmin')->firstOrFail();
        $this->getJson("/api/force-delete/impact?type=role&id={$superRole->id}")
            ->assertOk()
            ->assertJsonPath('data.can_force_delete', false);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'role',
            'id' => (string) $superRole->id,
            'confirmation_text' => 'HAPUS',
        ])->assertStatus(422);
    }

    public function test_force_deleting_risk_item_on_approved_submission_resets_header_status_to_draft(): void
    {
        Sanctum::actingAs($this->superadmin);

        $doc3b = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]);
        $item3b = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko Approved',
            'kode_risiko' => 'RSO.26.PUTR.RS.099',
            'sifat_risiko' => 'C',
        ]);

        $submission = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
            'approved_by' => $this->superadmin->id,
            'pengawas_approved_at' => now(),
        ]);
        $submission->items()->create([
            'form_code' => '3b',
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'status' => 'approved',
            'status_kepala_opd' => 'approved',
            'status_auditor' => 'approved',
            'status_pengawas' => 'approved',
        ]);

        $this->postJson('/api/force-delete/execute', [
            'type' => 'identifikasi-opd-item',
            'id' => $item3b->id,
            'confirmation_text' => 'HAPUS',
        ])->assertOk();

        $submission->refresh();
        $this->assertEquals(PengajuanPenilaianRisiko::STATUS_DRAFT, $submission->status);
        $this->assertEquals(PengajuanPenilaianRisiko::TIER_OPERATOR, $submission->current_tier);
        $this->assertNull($submission->approved_at);
    }
}
