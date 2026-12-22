<?php

declare(strict_types=1);

namespace Tests\Feature\Perencanaan;

use App\Models\Master\MasterSumberData;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PeriodeExpirationAndExtensionTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private User $operatorOpd;

    private Opd $opd;

    private PeriodePenilaian $periode;

    private MasterSumberData $sumberData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        Carbon::setTestNow(Carbon::create(2026, 12, 30, 10, 0, 0));

        $this->opd = Opd::create([
            'nama' => 'Dinas Komunikasi dan Informatika',
            'kode' => '2.16.01',
            'singkatan' => 'DISKOMINFO',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026-2030',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2026,
            'tanggal_mulai' => '2026-01-02',
            'tanggal_akhir' => '2026-12-30',
            'status' => 'aktif',
        ]);

        $this->superadmin = User::factory()->create(['name' => 'Superadmin Test']);
        $this->superadmin->assignRole('Superadmin');

        $this->operatorOpd = User::factory()->create([
            'name' => 'Operator Diskominfo',
            'opd_id' => $this->opd->id,
        ]);
        $this->operatorOpd->assignRole('OPD');

        $this->sumberData = MasterSumberData::create([
            'kode' => 'RENSTRA',
            'nama' => 'Renstra OPD',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $evaluator = User::factory()->create(['name' => 'Evaluator Test']);
        $evaluator->assignRole('Auditor');

        AuditorOpdAssignment::create([
            'opd_id' => $this->opd->id,
            'auditor_id' => $evaluator->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_active_periode_exposes_normal_toleransi_and_kadaluarsa_phases(): void
    {
        Sanctum::actingAs($this->operatorOpd);

        // 1. Tepat di tanggal_akhir (2026-12-30): masih normal (inklusif)
        $this->getJson('/api/perencanaan/periode/active')
            ->assertOk()
            ->assertJsonPath('data.fase_waktu', 'normal')
            ->assertJsonPath('data.is_masa_toleransi', false)
            ->assertJsonPath('data.is_kadaluarsa', false)
            ->assertJsonPath('data.sisa_hari', 0);

        // 2. Lewat 2 hari (2027-01-01) tanpa perpanjangan -> kadaluarsa
        Carbon::setTestNow(Carbon::create(2027, 1, 1, 9, 0, 0));
        $this->getJson('/api/perencanaan/periode/active')
            ->assertOk()
            ->assertJsonPath('data.fase_waktu', 'kadaluarsa')
            ->assertJsonPath('data.is_masa_toleransi', false)
            ->assertJsonPath('data.is_kadaluarsa', true);

        // 3. Admin memberi perpanjangan lintas tahun sampai 2027-01-10 -> toleransi
        Sanctum::actingAs($this->superadmin);
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2027-01-10',
            'catatan_perpanjangan' => 'Toleransi rekonsiliasi OPD awal tahun.',
        ])
            ->assertOk()
            ->assertJsonPath('data.tanggal_perpanjangan', '2027-01-10')
            ->assertJsonPath('data.fase_waktu', 'toleransi')
            ->assertJsonPath('data.is_masa_toleransi', true)
            ->assertJsonPath('data.is_kadaluarsa', false)
            ->assertJsonPath('data.sisa_hari_toleransi', 9);

        // 4. Lewat tanggal perpanjangan (2027-01-11) -> kadaluarsa kembali
        Carbon::setTestNow(Carbon::create(2027, 1, 11, 8, 0, 0));
        $this->getJson('/api/perencanaan/periode/active')
            ->assertOk()
            ->assertJsonPath('data.fase_waktu', 'kadaluarsa')
            ->assertJsonPath('data.is_kadaluarsa', true);
    }

    public function test_expired_periode_blocks_cross_module_writes_with_423_and_allows_extend_and_reports(): void
    {
        // Geser tanggal melewati tanggal_akhir (2027-01-02)
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 9, 0, 0));

        Sanctum::actingAs($this->operatorOpd);

        // Operator tidak boleh memperpanjang periode (403)
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2027-01-15',
        ])->assertForbidden();

        // Aksi tulis lintas modul ditolak 423 Locked
        $this->postJson('/api/perencanaan/tujuan', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'T.01',
            'tujuan' => 'Tujuan saat kadaluarsa',
        ])->assertStatus(423)->assertJsonPath('code', 'PERIODE_EXPIRED');

        $this->postJson('/api/risiko/konteks-strategis', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
        ])->assertStatus(423)->assertJsonPath('code', 'PERIODE_EXPIRED');

        $this->putJson('/api/risiko/laporan-iku', [
            'opd_id' => $this->opd->id,
            'triwulan' => 1,
            'penanggung_jawab' => 'Kepala Dinas',
            'items' => [],
        ])->assertStatus(423)->assertJsonPath('code', 'PERIODE_EXPIRED');

        // Endpoint pengawasan juga terkunci 423
        Sanctum::actingAs($this->superadmin);
        $this->postJson('/api/pengawasan/penugasan-evaluator', [
            'auditor_id' => $this->superadmin->id,
            'opd_ids' => [$this->opd->id],
        ])->assertStatus(423)->assertJsonPath('code', 'PERIODE_EXPIRED');

        // Cek readiness & Laporan IKU permissions saat kadaluarsa
        $this->getJson("/api/risiko/pengajuan/status?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.is_periode_kadaluarsa', true)
            ->assertJsonPath('data.periode_fase', 'kadaluarsa');

        Sanctum::actingAs($this->superadmin);
        $this->getJson("/api/risiko/laporan-iku?opd_id={$this->opd->id}&tahun=2026&triwulan=1")
            ->assertOk()
            ->assertJsonPath('data.permissions.can_edit', false)
            ->assertJsonPath('data.periode.is_kadaluarsa', true);

        // GET laporan & ekspor Laporan (termasuk laporan resmi yg sudah disahkan & Laporan IKU) tetap diizinkan
        $approvedOpd = Opd::create([
            'nama' => 'Dinas Pendidikan',
            'kode' => '1.01.01',
            'singkatan' => 'DISDIK',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        PengajuanPenilaianRisiko::create([
            'opd_id' => $approvedOpd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_PENGAWAS,
            'approved_at' => now(),
        ]);

        $this->getJson("/api/risiko/laporan/2b?opd_id={$approvedOpd->id}&tahun=2026")->assertOk();
        $this->get("/api/risiko/laporan/2b/export?opd_id={$approvedOpd->id}&tahun=2026")->assertOk();
        $this->get("/api/risiko/laporan-iku/export?opd_id={$this->opd->id}&triwulan=1")->assertOk();

        // Validasi tanggal_perpanjangan <= tanggal_akhir ditolak 422
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2026-12-30',
        ])->assertUnprocessable()->assertJsonValidationErrors('tanggal_perpanjangan');

        // Superadmin menetapkan perpanjangan -> modul terbuka kembali
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2027-01-20',
            'catatan_perpanjangan' => 'Perpanjangan resmi',
        ])->assertOk();

        $this->getJson("/api/risiko/laporan-iku?opd_id={$this->opd->id}&tahun=2026&triwulan=1")
            ->assertOk()
            ->assertJsonPath('data.permissions.can_edit', true)
            ->assertJsonPath('data.periode.is_masa_toleransi', true);

        // Tujuan (Superadmin) & Form 2B (Operator OPD) kembali berhasil saat periode toleransi
        $tujuanRes = $this->postJson('/api/perencanaan/tujuan', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'T.01',
            'tujuan' => 'Tujuan berhasil saat periode toleransi',
        ])->assertCreated();
        $tujuanId = $tujuanRes->json('data.id');

        $sasaran = SasaranPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanId,
            'kode_sasaran' => 'S.01',
            'sasaran' => 'Sasaran SPBE',
        ]);
        $indikator = IndikatorPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanId,
            'sasaran_penilaian_id' => $sasaran->id,
            'kode_indikator' => 'IK.01',
            'indikator' => 'Indeks SPBE',
            'target' => '3.8',
            'satuan' => 'Indeks',
        ]);

        Sanctum::actingAs($this->operatorOpd);
        $this->postJson('/api/risiko/konteks-strategis', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuanId,
            'sasaran_ids' => [$sasaran->id],
            'indikator_ids' => [$indikator->id],
        ])->assertSuccessful();

        // Cabut perpanjangan -> langsung terkunci 423 lagi
        Sanctum::actingAs($this->superadmin);
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => null,
            'catatan_perpanjangan' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.tanggal_perpanjangan', null)
            ->assertJsonPath('data.fase_waktu', 'kadaluarsa');

        Sanctum::actingAs($this->operatorOpd);
        $this->postJson('/api/risiko/konteks-strategis', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuanId,
        ])->assertStatus(423);
    }

    public function test_switch_tahun_keeps_extension_on_source_only(): void
    {
        $this->periode->replicate()->fill(['tahun_penilaian' => 2027, 'tanggal_mulai' => '2027-01-02', 'tanggal_akhir' => '2027-12-30', 'status' => 'tidak_aktif'])->save();
        Sanctum::actingAs($this->superadmin);
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2027-01-10',
            'catatan_perpanjangan' => 'Toleransi 2026',
        ])->assertOk();

        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/switch-tahun", [
            'tahun_penilaian' => 2027,
        ])
            ->assertOk()
            ->assertJsonPath('data.tahun_penilaian', 2027)
            ->assertJsonPath('data.tanggal_perpanjangan', null)
            ->assertJsonPath('data.catatan_perpanjangan', null);
        $this->assertSame('Toleransi 2026', $this->periode->fresh()->catatan_perpanjangan);
    }

    public function test_security_spoofed_periode_id_boundary_hours_all_roles_and_admin_unblocked(): void
    {
        // Buat periode tidak aktif & submission untuk uji skenario bypass & 4 role
        $inactivePeriode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD Masa Depan 2031-2035',
            'tahun_mulai' => 2031,
            'tahun_akhir' => 2035,
            'tahun_penilaian' => 2031,
            'tanggal_mulai' => '2031-01-02',
            'tanggal_akhir' => '2031-12-30',
            'status' => 'tidak_aktif',
        ]);

        $submission = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
        ]);

        // Batas resmi 2026-12-30 diperpanjang sampai 2027-01-05
        Sanctum::actingAs($this->superadmin);
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2027-01-05',
            'catatan_perpanjangan' => 'Perpanjangan batas jam 23:59',
        ])->assertOk();

        // Batas hari terakhir toleransi pukul 23:59:59 tetap inklusif (toleransi, sisa_hari_toleransi = 0)
        Carbon::setTestNow(Carbon::create(2027, 1, 5, 23, 59, 59));
        $this->getJson('/api/perencanaan/periode/active')
            ->assertOk()
            ->assertJsonPath('data.fase_waktu', 'toleransi')
            ->assertJsonPath('data.sisa_hari_toleransi', 0)
            ->assertJsonPath('data.is_masa_toleransi', true)
            ->assertJsonPath('data.is_kadaluarsa', false);

        $this->postJson('/api/perencanaan/tujuan', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'T.99',
            'tujuan' => 'Berhasil di menit terakhir toleransi',
        ])->assertCreated();

        // 2 detik kemudian (2027-01-06 00:00:01) otomatis KADALUARSA
        Carbon::setTestNow(Carbon::create(2027, 1, 6, 0, 0, 1));
        $this->getJson('/api/perencanaan/periode/stats')
            ->assertOk()
            ->assertJsonPath('aktif.fase_waktu', 'kadaluarsa')
            ->assertJsonPath('aktif.is_kadaluarsa', true);

        // 1. Uji Anti-Bypass: mengirim periode_penilaian_id milik periode tidak aktif/acak TETAP ditolak 423
        Sanctum::actingAs($this->operatorOpd);
        $this->postJson('/api/risiko/konteks-strategis', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $inactivePeriode->id,
            'sumber_data_id' => $this->sumberData->id,
        ])->assertStatus(423)->assertJsonPath('code', 'PERIODE_EXPIRED');

        $this->postJson('/api/risiko/pengajuan/submit', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $inactivePeriode->id,
        ])->assertStatus(423)->assertJsonPath('code', 'PERIODE_EXPIRED');

        // 2. Seluruh modul & 4 tier peran ditolak 423 saat kadaluarsa
        $kepala = User::factory()->create(['opd_id' => $this->opd->id]);
        $kepala->assignRole('Executive');
        Sanctum::actingAs($kepala);
        $this->postJson("/api/risiko/pengajuan/{$submission->id}/review-kepala", [
            'form_code' => '2b',
            'status' => 'approved',
        ])->assertStatus(423);

        $evaluator = User::factory()->create();
        $evaluator->assignRole('Auditor');
        Sanctum::actingAs($evaluator);
        $this->postJson("/api/pengawasan/review-risiko/{$submission->id}/item", [
            'form_code' => '2b',
            'status' => 'approved',
        ])->assertStatus(423);

        $pengawas = User::factory()->create();
        $pengawas->assignRole('Koordinator Pengawas');
        Sanctum::actingAs($pengawas);
        $this->postJson("/api/pengawasan/review-risiko/{$submission->id}/finalize-pengawas")->assertStatus(423);

        Sanctum::actingAs($this->superadmin);
        $this->postJson('/api/perencanaan/sasaran', ['tujuan_penilaian_id' => '00000000-0000-0000-0000-000000000000'])
            ->assertStatus(423);
        $this->postJson('/api/perencanaan/iku', ['sasaran_penilaian_id' => '00000000-0000-0000-0000-000000000000'])
            ->assertStatus(423);
        $this->putJson('/api/risiko/rca/00000000-0000-0000-0000-000000000000', [])->assertStatus(423);
        $this->putJson('/api/risiko/analisis-risiko/3b/00000000-0000-0000-0000-000000000000', [])->assertStatus(423);
        $this->putJson('/api/risiko/tindak-pengendalian/3b/00000000-0000-0000-0000-000000000000', [])->assertStatus(423);
        $this->putJson('/api/risiko/komunikasi-pengendalian/3c/00000000-0000-0000-0000-000000000000', [])->assertStatus(423);
        $this->withHeader('X-Periode-Id', $this->periode->id);
        $this->putJson('/api/risiko/pemantauan-pengendalian/3b/00000000-0000-0000-0000-000000000000', [])->assertStatus(423);
        $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [])->assertStatus(423);
        $this->postJson('/api/risiko/fra/confirm-nihil', [])->assertStatus(423);

        // 3. Master Data & Ekspor Perencanaan & Periode Management tetap berjalan saat kadaluarsa
        $this->postJson('/api/master/penyebab-risiko', [
            'nama' => 'Regulasi Darurat',
            'is_active' => true,
        ])->assertCreated();
        $this->get('/api/perencanaan/tujuan/export')->assertOk();
        $this->get('/api/perencanaan/periode/export')->assertOk();

        // 4. updatePeriode yg memperpanjang tanggal_akhir resmi >= tanggal_perpanjangan otomatis membersihkan field toleransi
        $this->periode->update(['tanggal_akhir' => '2026-12-20']);
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2026-12-30',
            'catatan_perpanjangan' => 'Toleransi test cleanup',
        ])->assertOk();

        $this->putJson("/api/perencanaan/periode/{$this->periode->id}", [
            'nama_periode' => $this->periode->nama_periode,
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2026,
            'tanggal_mulai' => '2026-01-02',
            'tanggal_akhir' => '2026-12-30',
            'status' => 'aktif',
        ])
            ->assertOk()
            ->assertJsonPath('data.tanggal_perpanjangan', null)
            ->assertJsonPath('data.catatan_perpanjangan', null);
    }

    public function test_prescheduled_extension_role_matrix_and_no_active_period_behavior(): void
    {
        // Skenario A: Jadwal perpanjangan diatur SEBELUM jatuh tempo (2026-12-28 <= 2026-12-30)
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 10, 0, 0));

        // Hanya role berhak (Administrator / Superadmin dengan permission periode.edit) yang boleh mengatur perpanjangan; role lain 403
        $administrator = User::factory()->create();
        $administrator->assignRole('Administrator');
        $auditor = User::factory()->create();
        $auditor->assignRole('Evaluator / Reviewer');
        $pengawas = User::factory()->create();
        $pengawas->assignRole('Koordinator Pengawas');
        $kepala = User::factory()->create(['opd_id' => $this->opd->id]);
        $kepala->assignRole('Executive');

        foreach ([$this->operatorOpd, $auditor, $pengawas, $kepala] as $unauthorized) {
            Sanctum::actingAs($unauthorized);
            $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
                'tanggal_perpanjangan' => '2027-01-10',
            ])->assertForbidden();
        }

        Sanctum::actingAs($administrator);
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2027-01-10',
            'catatan_perpanjangan' => 'Dijadwalkan Administrator lebih awal',
        ])
            ->assertOk()
            ->assertJsonPath('data.tanggal_perpanjangan', '2027-01-10')
            ->assertJsonPath('data.fase_waktu', 'normal')
            ->assertJsonPath('data.is_masa_toleransi', false)
            ->assertJsonPath('data.is_kadaluarsa', false);

        // Begitu masuk 2026-12-31 -> otomatis beralih ke PERIODE TOLERANSI
        Carbon::setTestNow(Carbon::create(2026, 12, 31, 0, 1, 0));
        $this->getJson('/api/perencanaan/periode/active')
            ->assertOk()
            ->assertJsonPath('data.fase_waktu', 'toleransi')
            ->assertJsonPath('data.is_masa_toleransi', true)
            ->assertJsonPath('data.is_kadaluarsa', false);

        // Skenario B: Periode arsip masa lalu tidak memicu 423 jika tidak ada periode aktif (validasi normal 422 tetap jalan)
        $this->periode->update(['status' => 'arsip']);
        Sanctum::actingAs($this->superadmin);
        $this->getJson('/api/perencanaan/periode/active')
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->postJson('/api/perencanaan/tujuan', [
            'opd_id' => $this->opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'T.01',
            'tujuan' => 'Harus 422 bukan 423',
        ])->assertUnprocessable();
    }

    public function test_4_tier_revision_workflow_locks_on_expiry_and_completes_under_toleransi(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 29, 10, 0, 0));

        $administrator = User::factory()->create();
        $administrator->assignRole('Administrator');
        $kepala = User::factory()->create([
            'name' => 'Kepala Diskominfo',
            'nip' => '198001012005011001',
            'opd_id' => $this->opd->id,
        ]);
        $kepala->assignRole('Executive');
        $evaluator = User::factory()->create(['name' => 'Evaluator Satu']);
        $evaluator->assignRole('Auditor');
        $pengawas = User::factory()->create(['name' => 'Koordinator Pengawas']);
        $pengawas->assignRole('Koordinator Pengawas');

        AuditorOpdAssignment::updateOrCreate(
            ['opd_id' => $this->opd->id],
            [
                'auditor_id' => $evaluator->id,
                'assigned_by' => $pengawas->id,
                'periode_penilaian_id' => $this->periode->id,
                'is_active' => true,
            ]
        );

        $tujuan = TujuanPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'T.01',
            'tujuan' => 'Tujuan Digital',
        ]);
        $sasaran = SasaranPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'kode_sasaran' => 'S.01',
            'sasaran' => 'Sasaran SPBE',
        ]);
        $indikator = IndikatorPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'kode_indikator' => 'IK.01',
            'indikator' => 'Indeks SPBE',
            'target' => '4.0',
            'satuan' => 'Nilai',
        ]);

        Sanctum::actingAs($this->operatorOpd);
        $this->postJson('/api/risiko/konteks-strategis', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_ids' => [$sasaran->id],
            'indikator_ids' => [$indikator->id],
        ])->assertSuccessful();

        // Buat paket Pengajuan pada tahap Evaluator (siap direview, lengkap 13 item)
        $submission = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'auditor_id' => $evaluator->id,
            'kepala_opd_id' => $kepala->id,
            'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
            'kepala_opd_ttd_data' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            'kepala_opd_ttd_nama' => 'Kepala Diskominfo',
            'kepala_opd_ttd_jabatan' => 'Kepala Dinas',
            'submitted_at' => now(),
            'kepala_opd_approved_at' => now(),
        ]);
        $allCodes = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', 'fra'];
        foreach ($allCodes as $code) {
            PengajuanPenilaianRisikoItem::create([
                'pengajuan_id' => $submission->id,
                'form_code' => $code,
                'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
                'status' => 'pending',
                'status_kepala_opd' => 'approved',
            ]);
        }
        $subId = $submission->id;

        // Periode kadaluarsa (2027-01-02) -> Evaluator maupun Kepala OPD terkunci 423
        Carbon::setTestNow(Carbon::create(2027, 1, 2, 10, 0, 0));
        Sanctum::actingAs($evaluator);
        $this->postJson("/api/pengawasan/review-risiko/{$subId}/start")->assertStatus(423);

        // Administrator memperpanjang hingga 2027-01-15 -> PERIODE TOLERANSI aktif
        Sanctum::actingAs($administrator);
        $this->patchJson("/api/perencanaan/periode/{$this->periode->id}/extend", [
            'tanggal_perpanjangan' => '2027-01-15',
            'catatan_perpanjangan' => 'Perpanjangan penyelesaian review APIP',
        ])->assertOk()->assertJsonPath('data.fase_waktu', 'toleransi');

        // Selama toleransi, Evaluator menolak 2B -> Kepala delegasi -> Operator kirim ulang -> Kepala approve -> Evaluator & Pengawas Sahkan Final!
        Sanctum::actingAs($evaluator);
        $this->postJson("/api/pengawasan/review-risiko/{$subId}/start")->assertOk();
        $this->postJson("/api/pengawasan/review-risiko/{$subId}/item", [
            'form_code' => '2b',
            'status' => 'rejected',
            'catatan_revisi' => 'Perbaiki catatan di masa toleransi.',
        ])->assertOk();

        Sanctum::actingAs($kepala);
        $this->postJson("/api/risiko/pengajuan/{$subId}/delegate-operator", [
            'form_code' => '2b',
        ])->assertOk();

        Sanctum::actingAs($this->operatorOpd);
        $this->postJson('/api/risiko/pengajuan/submit', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'form_code' => '2b',
        ])->assertOk();

        Sanctum::actingAs($kepala);
        $this->postJson("/api/risiko/pengajuan/{$subId}/review-kepala", [
            'form_code' => '2b',
            'status' => 'approved',
        ])->assertOk();

        $allCodes = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', 'fra'];
        Sanctum::actingAs($evaluator);
        foreach ($allCodes as $c) {
            $this->postJson("/api/pengawasan/review-risiko/{$subId}/item", [
                'form_code' => $c,
                'status' => 'approved',
            ])->assertOk();
        }
        $this->postJson("/api/pengawasan/review-risiko/{$subId}/forward-pengawas")->assertOk();

        Sanctum::actingAs($pengawas);
        foreach ($allCodes as $c) {
            $this->postJson("/api/pengawasan/review-risiko/{$subId}/review-pengawas", [
                'form_code' => $c,
                'status' => 'approved',
            ])->assertOk();
        }
        $this->postJson("/api/pengawasan/review-risiko/{$subId}/finalize-pengawas")->assertOk();

        // Setelah batas toleransi berakhir (2027-01-16), mutasi kembali 423 namun cetak laporan disahkan tetap 200 OK
        Carbon::setTestNow(Carbon::create(2027, 1, 16, 9, 0, 0));
        Sanctum::actingAs($this->operatorOpd);
        $this->postJson('/api/risiko/konteks-strategis', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
        ])->assertStatus(423);
        $this->get('/api/risiko/laporan/2b/export?tahun=2026')->assertOk();
    }
}
