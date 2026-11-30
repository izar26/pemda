<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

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
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiAuditRound2ScenarioTest extends TestCase
{
    use RefreshDatabase;

    protected User $superadmin;

    protected User $opdUser;

    protected User $auditorUser;

    protected User $auditorReplacement;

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
            'kode' => 'DPUPR',
            'kategori' => 'Dinas',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->superadmin = User::factory()->create([
            'email' => 'superadmin-r2@pemda.go.id',
            'status' => 'active',
        ]);
        $this->superadmin->assignRole('Superadmin');

        $this->opdUser = User::factory()->create([
            'email' => 'opd-r2@pemda.go.id',
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $this->opdUser->assignRole('OPD');

        $this->auditorUser = User::factory()->create([
            'email' => 'auditor-r2@pemda.go.id',
            'status' => 'active',
        ]);
        $this->auditorUser->assignRole('Auditor');

        $this->auditorReplacement = User::factory()->create([
            'email' => 'auditor2-r2@pemda.go.id',
            'status' => 'active',
        ]);
        $this->auditorReplacement->assignRole('Evaluator / Reviewer');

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
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->urusan = MasterUrusanPemerintahan::create([
            'kode' => '1.03',
            'nama' => 'Pekerjaan Umum dan Penataan Ruang',
            'urutan' => 1,
            'is_active' => true,
        ]);
    }

    public function test_form_2b_reset_2c_sync_batch_and_3c_konteks_lock_bypass_are_blocked(): void
    {
        AuditorOpdAssignment::create([
            'opd_id' => $this->opd->id,
            'auditor_id' => $this->auditorUser->id,
            'is_active' => true,
        ]);

        $tujuan = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'TUJ-01',
            'tujuan' => 'Tujuan Infrastruktur',
            'urutan' => 1,
        ]);
        $ti = TujuanIndikator::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'indikator' => 'Indeks Infrastruktur',
            'target' => '90',
            'satuan' => 'Poin',
            'urutan' => 1,
        ]);
        $sasaran = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'opd_id' => $this->opd->id,
            'kode_sasaran' => 'SAS-01',
            'sasaran' => 'Sasaran Infrastruktur',
            'urutan' => 1,
        ]);
        $indikator = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'kode_indikator' => 'IKU-01',
            'indikator' => 'Persentase Jalan Mantap',
            'target' => '85%',
            'satuan' => '%',
            'jenis' => 'IKU',
            'urutan' => 1,
        ]);

        $konteks2b = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'status' => 'final',
        ]);
        $konteks2b->tujuanIndikators()->attach($ti->id, ['urutan' => 1]);
        $konteks2b->sasarans()->attach($sasaran->id, ['urutan' => 1]);
        $konteks2b->indikators()->attach($indikator->id, ['urutan' => 1]);

        $konteks2c = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'konteks_penilaian_id' => $konteks2b->id,
            'status' => 'final',
        ]);

        $program = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'jenis' => 'program',
            'kode' => 'A',
            'nama' => 'Program Jalan',
            'urutan' => 1,
        ]);
        $kegiatan = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'parent_id' => $program->id,
            'jenis' => 'kegiatan',
            'kode' => 'A.1',
            'nama' => 'Kegiatan Peningkatan Jalan',
            'urutan' => 1,
        ]);
        $subKegiatan = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'parent_id' => $kegiatan->id,
            'jenis' => 'sub_kegiatan',
            'kode' => 'A.1.1',
            'nama' => 'Sub Kegiatan Pengaspalan',
            'urutan' => 1,
        ]);

        $dokumen3c = IdentifikasiRisikoOpdOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DPUPR',
        ]);
        $item3c = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $dokumen3c->id,
            'operasional_sub_kegiatan_id' => $subKegiatan->id,
            'kategori_risiko' => 'Risiko Operasional',
            'nomor_urut' => 1,
            'pernyataan_risiko' => 'Keterlambatan lelang pengaspalan',
            'kode_risiko' => 'ROO.26.DPUPR.RO.001',
            'pemilik_risiko' => 'Kepala Dinas',
            'urutan' => 1,
        ]);

        Sanctum::actingAs($this->opdUser);

        // 1. Form 2B with reset_operasional_items=true must fail 422 because Form 3C exists
        $this->postJson('/api/risiko/konteks-strategis', [
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'tujuan_indikator_ids' => [$ti->id],
            'sasaran_ids' => [$sasaran->id],
            'indikator_ids' => [$indikator->id],
            'reset_operasional_items' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['reset_operasional_items']);

        $this->assertDatabaseHas('konteks_operasional_items', ['id' => $subKegiatan->id]);

        // 2. Form 2C batch sync with `items` must fail 422 because Form 3C exists
        $this->putJson("/api/risiko/konteks-operasional/{$konteks2c->id}", [
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'items' => [
                [
                    'jenis' => 'program',
                    'kode' => 'A',
                    'nama' => 'Program Pengganti',
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['items']);

        $this->assertDatabaseHas('konteks_operasional_items', ['id' => $program->id]);

        // 3. Post-submit where Form 2C is approved (locked) and only Form 3C is returned for revision:
        // Mutating Form 2C via Form 3C konteks-items endpoints must be forbidden (403)
        $submission = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'auditor_id' => $this->auditorUser->id,
            'status' => PengajuanPenilaianRisiko::STATUS_REVISION_BY_KEPALA,
            'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
            'submitted_at' => now(),
            'submitted_by' => $this->opdUser->id,
        ]);

        PengajuanPenilaianRisikoItem::create([
            'pengajuan_id' => $submission->id,
            'form_code' => '2c',
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
            'status' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
            'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_APPROVED,
        ]);
        PengajuanPenilaianRisikoItem::create([
            'pengajuan_id' => $submission->id,
            'form_code' => '3c',
            'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
            'status' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
            'status_kepala_opd' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
            'catatan_kepala_opd' => 'Revisi uraian risiko 3C saja',
        ]);

        $this->postJson("/api/risiko/identifikasi-operasional/{$dokumen3c->id}/konteks-items", [
            'jenis' => 'program',
            'nama' => 'Program Bypass 2C',
        ])->assertStatus(403);

        $this->deleteJson("/api/risiko/identifikasi-operasional/{$dokumen3c->id}/konteks-items/{$subKegiatan->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('identifikasi_risiko_opd_operasional_items', ['id' => $item3c->id]);
    }

    public function test_master_spip_parent_active_check_and_urusan_pemerintahan_guards(): void
    {
        Sanctum::actingAs($this->superadmin);

        // 1. Sub-Unsur SPIP reactivation must fail 422 when parent Unsur SPIP is inactive
        $inactiveUnsur = MasterUnsurSpip::create([
            'nomor' => '99',
            'nama' => 'Unsur Nonaktif',
            'urutan' => 99,
            'is_active' => false,
        ]);
        $subUnsur = MasterSubUnsurSpip::create([
            'unsur_spip_id' => $inactiveUnsur->id,
            'nama' => 'Sub Unsur Tertaut Nonaktif',
            'urutan' => 1,
            'is_active' => false,
        ]);

        $this->patchJson("/api/master/sub-unsur-spip/{$subUnsur->id}/toggle")
            ->assertStatus(422);
        $this->assertFalse($subUnsur->fresh()->is_active);

        // 2. Master Urusan Pemerintahan used by Form 3B/3C cannot be deactivated or deleted (422)
        IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DPUPR',
        ]);

        $this->patchJson("/api/master/urusan-pemerintahan/{$this->urusan->id}/toggle")
            ->assertStatus(422);
        $this->deleteJson("/api/master/urusan-pemerintahan/{$this->urusan->id}")
            ->assertStatus(422);

        $this->assertTrue($this->urusan->fresh()->is_active);
        $this->assertDatabaseHas('master_urusan_pemerintahans', ['id' => $this->urusan->id]);
    }

    public function test_sasaran_and_indikator_deletion_blocked_when_referenced_by_standalone_form_3b(): void
    {
        Sanctum::actingAs($this->superadmin);

        $tujuan = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'TUJ-01',
            'tujuan' => 'Tujuan Utama',
            'urutan' => 1,
        ]);
        $sasaran = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'opd_id' => $this->opd->id,
            'kode_sasaran' => 'SAS-01',
            'sasaran' => 'Sasaran Terikat 3B',
            'urutan' => 1,
        ]);
        $indikator = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'kode_indikator' => 'IKU-01',
            'indikator' => 'Indikator Terikat 3B',
            'target' => '100',
            'satuan' => '%',
            'jenis' => 'IKU',
            'urutan' => 1,
        ]);

        $dokumen3b = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DPUPR',
        ]);
        $item3b = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $dokumen3b->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'indikator_penilaian_id' => $indikator->id,
            'kategori_risiko' => 'Risiko Strategis',
            'nomor_urut' => 1,
            'pernyataan_risiko' => 'Risiko standalone mengacu IKU dan Sasaran',
            'kode_risiko' => 'RSO.26.DPUPR.RS.001',
            'pemilik_risiko' => 'Kepala OPD',
            'urutan' => 1,
        ]);

        $this->deleteJson("/api/perencanaan/iku/{$indikator->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['indikator']);

        $indikator->update(['sasaran_penilaian_id' => $sasaran->id]);
        $item3b->update(['indikator_penilaian_id' => null]);
        $indikator->delete();

        // Even with 0 indicators, Sasaran still referenced directly by 3B item must fail 422
        $this->deleteJson("/api/perencanaan/sasaran/{$sasaran->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sasaran']);

        $this->assertDatabaseHas('sasaran_penilaians', ['id' => $sasaran->id]);
    }

    public function test_auditor_account_lifecycle_and_assignment_removal_guards(): void
    {
        $auditor = User::create([
            'name' => 'Evaluator Aktif',
            'email' => 'eval-guard@pemda.go.id',
            'nip' => '199001012020121001',
            'phone' => '081234567890',
            'opd_id' => $this->opd->id,
            'pangkat_gol' => 'III/a',
            'jabatan' => 'Auditor Pertama',
            'role' => 'Evaluator / Reviewer',
            'status' => 'active',
            'password' => Hash::make('Password@123'),
        ]);
        $auditor->assignRole('Evaluator / Reviewer');

        $assignment = AuditorOpdAssignment::create([
            'opd_id' => $this->opd->id,
            'auditor_id' => $auditor->id,
            'is_active' => true,
        ]);

        $submission = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'auditor_id' => $auditor->id,
            'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
            'submitted_at' => now(),
            'submitted_by' => $this->opdUser->id,
        ]);

        Sanctum::actingAs($this->superadmin);

        // 1. Revoking/deactivating/changing role or deleting Pegawai while actively assigned must return 422
        $this->deleteJson("/api/user-accounts/{$auditor->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['user']);

        $this->putJson("/api/user-accounts/{$auditor->id}", [
            'role' => 'Evaluator / Reviewer',
            'status' => 'inactive',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->putJson("/api/user-accounts/{$auditor->id}", [
            'role' => 'Operator OPD',
            'status' => 'active',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['role']);

        $this->deleteJson("/api/pegawai/{$auditor->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pegawai']);

        // 2. Removing the sole assignment while OPD has in-flight submission must return 422
        $this->deleteJson("/api/pengawasan/penugasan-evaluator/{$assignment->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['penugasan']);

        $this->deleteJson("/api/pengawasan/penugasan-evaluator/evaluator/{$auditor->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['penugasan']);

        // 3. Even if auditor becomes inactive at DB level, Readiness must treat OPD as lacking an active auditor
        $auditor->update(['status' => 'inactive']);
        $this->getJson("/api/risiko/pengajuan/status?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('data.has_auditor', false);

        // Once submission is no longer in-flight (e.g., approved), assignment can be deleted
        $submission->update(['status' => PengajuanPenilaianRisiko::STATUS_APPROVED]);
        $this->deleteJson("/api/pengawasan/penugasan-evaluator/{$assignment->id}")
            ->assertOk();
    }

    public function test_malformed_uuid_route_parameters_return_clean_404_never_500(): void
    {
        Sanctum::actingAs($this->superadmin);

        $this->getJson('/api/master/unsur-spip/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/master/unsur-spip/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/perencanaan/tujuan/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/perencanaan/sasaran/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/perencanaan/iku/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/roles/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/pegawai/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/user-accounts/not-a-uuid')->assertStatus(404);
        $this->deleteJson('/api/risiko/konteks-strategis/not-a-uuid')->assertStatus(404);
        $this->getJson('/api/pengawasan/review-risiko/not-a-uuid')->assertStatus(404);
    }
}
