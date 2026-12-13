<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Master\MasterSumberData;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalIndikator;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use App\Services\Risiko\Handlers\RootCauseAnalysisHandler;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class LaporanRisikoUnifiedTest extends TestCase
{
    use RefreshDatabase;

    protected User $superadmin;

    protected Opd $opd;

    protected PeriodePenilaian $periode;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026 - 2030',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2026,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2026-12-31',
            'is_active' => true,
            'status' => 'aktif',
        ]);

        $this->opd = Opd::create([
            'nama' => 'Dinas Kesehatan Kabupaten Cianjur',
            'kode' => '1.02.01',
            'kategori' => 'Dinas',
            'kepala' => 'Dr. H. Ahmad Fauzi, M.Kes',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->superadmin = User::factory()->create([
            'name' => 'Superadmin Laporan',
            'email' => 'superadmin.laporan@pemda.test',
        ]);
        $this->superadmin->assignRole('Superadmin');
    }

    public function test_get_laporan_2b_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '2b')
            ->assertJsonPath('data.opd.id', $this->opd->id)
            ->assertJsonPath('data.audit_status.is_approved', false)
            ->assertJsonStructure([
                'data' => [
                    'form_code',
                    'form_title',
                    'opd' => ['id', 'nama', 'kode'],
                    'periode' => ['id', 'tahun', 'nama'],
                    'audit_status' => ['status', 'current_tier', 'is_approved'],
                    'penandatangan' => ['nama', 'nip', 'jabatan', 'tanggal'],
                    'content',
                ],
            ]);
    }

    public function test_get_laporan_2c_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/2c?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '2c')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_3a_returns_not_found_after_removal(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/3a?opd_id={$this->opd->id}&tahun=2026");

        $response->assertNotFound();
    }

    public function test_get_laporan_3b_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/3b?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '3b')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_3c_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/3c?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '3c')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_rca_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/rca?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', 'rca')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_4_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/4?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '4')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_5_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/5?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '5')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_6_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/6?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '6')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_7_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/7?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '7')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_8_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/8?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '8')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_9_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/9?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '9')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_10_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/10?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', '10')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_fra_returns_unified_structure(): void
    {
        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/fra?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.form_code', 'fra')
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_export_excel_denied_when_submission_is_not_approved(): void
    {
        // Belum disetujui (submission draft)
        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_DRAFT,
            'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
        ]);

        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/2b/export?opd_id={$this->opd->id}&tahun=2026");

        $response->assertForbidden();
    }

    public function test_export_excel_allowed_when_submission_is_approved(): void
    {
        // Status sudah Approved oleh Inspektorat
        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
            'approved_by' => $this->superadmin->id,
        ]);

        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/2b/export?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('Content-Type'));

        // Form 3B export
        $response3b = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/3b/export?opd_id={$this->opd->id}&tahun=2026");
        $response3b->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response3b->headers->get('Content-Type'));

        // Form RCA export
        $responseRca = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/rca/export?opd_id={$this->opd->id}&tahun=2026");
        $responseRca->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $responseRca->headers->get('Content-Type'));

        // Form 4 export
        $response4 = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/4/export?opd_id={$this->opd->id}&tahun=2026");
        $response4->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response4->headers->get('Content-Type'));

        // Form 6 export
        $response6 = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/6/export?opd_id={$this->opd->id}&tahun=2026");
        $response6->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response6->headers->get('Content-Type'));

        // Form 7 export
        $response7 = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/7/export?opd_id={$this->opd->id}&tahun=2026");
        $response7->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response7->headers->get('Content-Type'));

        // Form 8 export
        $response8 = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/8/export?opd_id={$this->opd->id}&tahun=2026");
        $response8->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response8->headers->get('Content-Type'));

        // Form 9 export
        $response9 = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/9/export?opd_id={$this->opd->id}&tahun=2026");
        $response9->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response9->headers->get('Content-Type'));

        // Form 10 export
        $response10 = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/10/export?opd_id={$this->opd->id}&tahun=2026");
        $response10->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response10->headers->get('Content-Type'));

        // Form FRA export
        $responseFra = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/fra/export?opd_id={$this->opd->id}&tahun=2026");
        $responseFra->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $responseFra->headers->get('Content-Type'));
    }

    public function test_kepala_opd_executive_can_only_access_own_opd_and_is_forbidden_from_other_opds(): void
    {
        $otherOpd = Opd::create([
            'nama' => 'Dinas Pendidikan Kabupaten Cianjur',
            'kode' => '1.01.01',
            'kategori' => 'Dinas',
            'kepala' => 'Drs. Budi Santoso',
            'is_active' => true,
            'urutan' => 2,
        ]);

        $kepalaOpd = User::factory()->create([
            'name' => 'Kepala Dinas Kesehatan',
            'email' => 'kepala.dinkes@pemda.test',
            'opd_id' => $this->opd->id,
            'jabatan' => 'Kepala Dinas Kesehatan',
        ]);
        $kepalaOpd->assignRole('Executive');

        // Akses tanpa opd_id -> otomatis diarahkan ke OPD miliknya
        $ownDefault = $this->actingAs($kepalaOpd, 'sanctum')
            ->getJson('/api/risiko/laporan/2b?tahun=2026');
        $ownDefault->assertOk()
            ->assertJsonPath('data.opd.id', $this->opd->id);

        // Akses dengan opd_id miliknya -> diizinkan
        $ownExplicit = $this->actingAs($kepalaOpd, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$this->opd->id}&tahun=2026");
        $ownExplicit->assertOk()
            ->assertJsonPath('data.opd.id', $this->opd->id);

        // Akses ke OPD lain -> 403 Forbidden
        $foreignShow = $this->actingAs($kepalaOpd, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$otherOpd->id}&tahun=2026");
        $foreignShow->assertForbidden();

        // Ekspor Excel OPD lain (meskipun approved) -> 403 Forbidden
        PengajuanPenilaianRisiko::create([
            'opd_id' => $otherOpd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
            'approved_by' => $this->superadmin->id,
        ]);

        $foreignExport = $this->actingAs($kepalaOpd, 'sanctum')
            ->get("/api/risiko/laporan/2b/export?opd_id={$otherOpd->id}&tahun=2026");
        $foreignExport->assertForbidden();
    }

    public function test_regional_leader_executive_without_opd_can_access_any_opd(): void
    {
        $bupati = User::factory()->create([
            'name' => 'Bupati Cianjur',
            'email' => 'bupati@pemda.test',
            'opd_id' => null,
            'jabatan' => 'Bupati',
        ]);
        $bupati->assignRole('Executive');

        $response = $this->actingAs($bupati, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_get_laporan_prioritizes_saved_kepala_opd_manual_signature(): void
    {
        $fakePng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_SUBMITTED_TO_AUDITOR,
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
            'kepala_opd_ttd_data' => $fakePng,
            'kepala_opd_ttd_nama' => 'dr. Sinta Dewi, M.Kes',
            'kepala_opd_ttd_nip' => '197704052003122004',
            'kepala_opd_ttd_jabatan' => 'Kepala Dinas Kesehatan Kab. Cianjur',
            'kepala_opd_ttd_tempat' => 'Cianjur',
            'kepala_opd_ttd_tanggal' => '2026-12-01',
        ]);

        $response = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$this->opd->id}&tahun=2026");

        $response->assertOk()
            ->assertJsonPath('data.penandatangan.nama', 'dr. Sinta Dewi, M.Kes')
            ->assertJsonPath('data.penandatangan.nip', '197704052003122004')
            ->assertJsonPath('data.penandatangan.jabatan', 'Kepala Dinas Kesehatan Kab. Cianjur')
            ->assertJsonPath('data.penandatangan.tempat', 'Cianjur')
            ->assertJsonPath('data.penandatangan.ttd_data', $fakePng);
    }

    public function test_export_excel_form_2c_and_3c_include_program_kegiatan_sub_kegiatan_and_long_risk_statement(): void
    {
        $sumberData = MasterSumberData::create([
            'kode' => 'RENJA',
            'nama' => 'Renja OPD 2026',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $konteks2c = KonteksOperasional::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $sumberData->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'status' => 'draft',
        ]);

        $program = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'jenis' => 'program',
            'kode' => '1.02.01',
            'nama' => 'Program Pemenuhan Upaya Kesehatan',
            'urutan' => 1,
        ]);

        $kegiatan = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'parent_id' => $program->id,
            'jenis' => 'kegiatan',
            'kode' => '1.02.01.2.01',
            'nama' => 'Penyediaan Layanan Kesehatan Masyarakat',
            'urutan' => 1,
        ]);

        $subKegiatan = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'parent_id' => $kegiatan->id,
            'jenis' => 'sub_kegiatan',
            'kode' => '1.02.01.2.01.03',
            'nama' => 'Pengelolaan Layanan Kesehatan Ibu dan Anak',
            'urutan' => 1,
        ]);

        KonteksOperasionalIndikator::create([
            'item_id' => $subKegiatan->id,
            'indikator' => 'Cakupan layanan KIA terstandar',
            'target' => '95%',
            'satuan' => 'Persen',
            'urutan' => 1,
        ]);

        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'singkatan_opd' => 'DINKES',
            'status' => 'draft',
        ]);

        $longStatement = 'Tingkat penggunaan persentase pengelolaan layanan kesehatan digital terpadu yang masih rendah dan belum merata di puskesmas terpencil';
        IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'operasional_sub_kegiatan_id' => $subKegiatan->id,
            'probis' => 'Pelaksanaan',
            'kategori_risiko' => 'Risiko Operasional',
            'nomor_urut' => 1,
            'kode_risiko' => 'ROO.26.DINKES.RO.001',
            'pernyataan_risiko' => $longStatement,
            'pemilik_risiko' => 'Kepala SKPD',
            'sifat_risiko' => 'C',
            'uraian_sebab' => 'Kurangnya integrasi data operasional puskesmas secara berkala',
            'sumber_risiko' => 'Method',
            'uraian_dampak' => 'Keterlambatan pelaporan capaian kinerja kesehatan',
            'pihak_terkena' => 'Puskesmas dan Masyarakat',
            'urutan' => 1,
        ]);

        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
            'approved_by' => $this->superadmin->id,
        ]);

        // Verify Form 2C Excel content
        $res2c = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/2c/export?opd_id={$this->opd->id}&tahun=2026");
        $res2c->assertOk();
        $xml2c = $this->extractXlsxSheetXml($res2c->streamedContent());
        $this->assertStringContainsString('1.02.01 Program Pemenuhan Upaya Kesehatan', $xml2c);
        $this->assertStringContainsString('1.02.01.2.01.03 Pengelolaan Layanan Kesehatan Ibu dan Anak', $xml2c);
        $this->assertStringContainsString('Cakupan layanan KIA terstandar', $xml2c);

        // Verify Form 3C Excel content & expanded row height
        $res3c = $this->actingAs($this->superadmin, 'sanctum')
            ->get("/api/risiko/laporan/3c/export?opd_id={$this->opd->id}&tahun=2026");
        $res3c->assertOk();
        $xml3c = $this->extractXlsxSheetXml($res3c->streamedContent());
        $this->assertStringContainsString('1.02.01.2.01.03 Pengelolaan Layanan Kesehatan Ibu dan Anak', $xml3c);
        $this->assertStringContainsString($longStatement, $xml3c);
        $this->assertMatchesRegularExpression('/ht="(?:[3-9]\d|[1-3]\d\d)(?:\.\d+)?"/', $xml3c);
    }

    public function test_pengawas_only_sees_and_exports_laporan_for_assigned_opds(): void
    {
        $opdOther = Opd::create([
            'nama' => 'Dinas Pendidikan Kabupaten Cianjur',
            'kode' => '1.01.01',
            'kategori' => 'Dinas',
            'is_active' => true,
            'urutan' => 2,
        ]);

        $pengawas = User::factory()->create([
            'name' => 'Pengawas Satu',
            'email' => 'pengawas1.laporan@pemda.test',
            'status' => 'active',
        ]);
        $pengawas->assignRole('Koordinator Pengawas');

        $inspektorat = User::factory()->create([
            'name' => 'Inspektorat Dua',
            'email' => 'inspektorat2.laporan@pemda.test',
            'status' => 'active',
        ]);
        $inspektorat->assignRole('Inspektorat');

        $evaluator = User::factory()->create([
            'name' => 'Evaluator Satu',
            'email' => 'evaluator1.laporan@pemda.test',
            'status' => 'active',
        ]);
        $evaluator->assignRole('Evaluator / Reviewer');

        // Without any assignment, Pengawas gets 403 even when opd_id is omitted
        $this->actingAs($pengawas, 'sanctum')
            ->getJson('/api/risiko/laporan/2b?tahun=2026')
            ->assertForbidden();

        // Pengawas assigns evaluator to $this->opd; Inspektorat (another Pengawas) has 0 assignments
        AuditorOpdAssignment::create([
            'auditor_id' => $evaluator->id,
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'assigned_by' => $pengawas->id,
            'is_active' => true,
        ]);

        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'auditor_id' => $evaluator->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
            'approved_by' => $pengawas->id,
        ]);

        // Assigned Pengawas can view default & explicit assigned OPD, and export Excel
        $this->actingAs($pengawas, 'sanctum')
            ->getJson('/api/risiko/laporan/2b?tahun=2026')
            ->assertOk()
            ->assertJsonPath('data.opd.id', $this->opd->id);

        $this->actingAs($pengawas, 'sanctum')
            ->get("/api/risiko/laporan/2b/export?opd_id={$this->opd->id}&tahun=2026")
            ->assertOk();

        // Assigned Pengawas cannot view or export unassigned OPD
        $this->actingAs($pengawas, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$opdOther->id}&tahun=2026")
            ->assertForbidden();

        $this->actingAs($pengawas, 'sanctum')
            ->get("/api/risiko/laporan/2b/export?opd_id={$opdOther->id}&tahun=2026")
            ->assertForbidden();

        // Different Pengawas / Inspektorat cannot view OPD assigned by another Pengawas
        $this->actingAs($inspektorat, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$this->opd->id}&tahun=2026")
            ->assertForbidden();
    }

    public function test_evaluator_only_sees_and_exports_laporan_for_active_assigned_opds(): void
    {
        $opdOther = Opd::create([
            'nama' => 'Dinas Sosial Kabupaten Cianjur',
            'kode' => '1.06.01',
            'kategori' => 'Dinas',
            'is_active' => true,
            'urutan' => 2,
        ]);

        $evaluator = User::factory()->create([
            'name' => 'Evaluator Laporan',
            'email' => 'evaluator.laporan@pemda.test',
            'status' => 'active',
        ]);
        $evaluator->assignRole('Evaluator / Reviewer');

        // Without any assignment, Evaluator gets 403 even when opd_id is omitted
        $this->actingAs($evaluator, 'sanctum')
            ->getJson('/api/risiko/laporan/2b?tahun=2026')
            ->assertForbidden();

        $assignment = AuditorOpdAssignment::create([
            'auditor_id' => $evaluator->id,
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);

        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'auditor_id' => $evaluator->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
            'approved_by' => $this->superadmin->id,
        ]);

        // Active assignment allows viewing & exporting assigned OPD, forbids unassigned OPD
        $this->actingAs($evaluator, 'sanctum')
            ->getJson('/api/risiko/laporan/2b?tahun=2026')
            ->assertOk()
            ->assertJsonPath('data.opd.id', $this->opd->id);

        $this->actingAs($evaluator, 'sanctum')
            ->get("/api/risiko/laporan/2b/export?opd_id={$this->opd->id}&tahun=2026")
            ->assertOk();

        $this->actingAs($evaluator, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$opdOther->id}&tahun=2026")
            ->assertForbidden();

        // Once assignment is deactivated, Evaluator loses access even if submission still records auditor_id
        $assignment->update(['is_active' => false]);

        $this->actingAs($evaluator, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$this->opd->id}&tahun=2026")
            ->assertForbidden();

        $this->actingAs($evaluator, 'sanctum')
            ->get("/api/risiko/laporan/2b/export?opd_id={$this->opd->id}&tahun=2026")
            ->assertForbidden();
    }

    public function test_regional_leader_can_view_all_13_laporan_forms_while_administrator_without_permission_is_forbidden(): void
    {
        $bupati = User::factory()->create([
            'name' => 'Bupati Cianjur',
            'email' => 'bupati.laporan@pemda.test',
            'jabatan' => 'Bupati',
            'opd_id' => null,
            'role' => 'Executive',
            'status' => 'active',
        ]);
        $bupati->assignRole('Executive');

        $administrator = User::factory()->create([
            'name' => 'Administrator Sistem',
            'email' => 'admin.laporan@pemda.test',
            'opd_id' => null,
            'role' => 'Administrator',
            'status' => 'active',
        ]);
        $administrator->assignRole('Administrator');

        $allForms = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10', 'fra'];

        foreach ($allForms as $formCode) {
            $this->actingAs($bupati, 'sanctum')
                ->getJson("/api/risiko/laporan/{$formCode}?opd_id={$this->opd->id}&tahun=2026")
                ->assertOk();

            $this->actingAs($administrator, 'sanctum')
                ->getJson("/api/risiko/laporan/{$formCode}?opd_id={$this->opd->id}&tahun=2026")
                ->assertForbidden();
        }
    }

    public function test_laporan_resolves_kepala_nip_fallback_and_periode_options_and_rca_sequential_excel_numbers(): void
    {
        // Draft/unapproved report still resolves NIP Kepala OPD from Kepala OPD user record
        $kepalaUser = User::factory()->create([
            'name' => 'Dr. H. Ahmad Fauzi, M.Kes',
            'nip' => '197001011998031099',
            'opd_id' => $this->opd->id,
            'jabatan' => 'Kepala OPD',
            'status' => 'active',
        ]);
        $kepalaUser->assignRole('Executive');

        $draftRes = $this->actingAs($this->superadmin, 'sanctum')
            ->getJson("/api/risiko/laporan/2b?opd_id={$this->opd->id}&tahun=2026");
        $draftRes->assertOk()
            ->assertJsonPath('data.penandatangan.nama', 'Dr. H. Ahmad Fauzi, M.Kes')
            ->assertJsonPath('data.penandatangan.nip', '197001011998031099')
            ->assertJsonPath('data.available_periodes.0.tahun_penilaian', 2026)
            ->assertJsonPath('data.available_periodes.0.status', 'aktif');

        // Periode options endpoint is accessible to Operator OPD (who lacks periode.view)
        $operator = User::factory()->create([
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $operator->assignRole('Operator OPD');

        $this->actingAs($operator, 'sanctum')
            ->getJson('/api/perencanaan/periode/options')
            ->assertOk()
            ->assertJsonPath('data.0.tahun_penilaian', 2026)
            ->assertJsonPath('data.0.status', 'aktif');

        // RCA Excel rows must number sequentially 1, 2, 3 regardless of source item nomor_urut
        $rcaHandler = app(RootCauseAnalysisHandler::class);
        $excelRows = $rcaHandler->getExcelRows([
            'raw' => [
                ['source_type' => '3b', 'item' => ['nomor_urut' => 4, 'kode_risiko' => 'RSO.004', 'pernyataan_risiko' => 'Risiko 4', 'sifat_risiko' => 'C'], 'why_1' => 'W1'],
                ['source_type' => '3c', 'item' => ['nomor_urut' => 1, 'kode_risiko' => 'ROO.001', 'pernyataan_risiko' => 'Risiko 1', 'sifat_risiko' => 'C'], 'why_1' => 'W2'],
                ['source_type' => '3c', 'item' => ['nomor_urut' => 2, 'kode_risiko' => 'ROO.002', 'pernyataan_risiko' => 'Risiko 2', 'sifat_risiko' => 'C'], 'why_1' => 'W3'],
            ],
        ]);
        $rowsArray = is_array($excelRows) ? $excelRows : iterator_to_array($excelRows);
        $this->assertSame(['1', '2', '3'], array_column($rowsArray, 0));
    }

    private function extractXlsxSheetXml(string $binary): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        $this->assertNotFalse($tempPath);
        file_put_contents($tempPath, $binary);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tempPath);

        return $sheetXml;
    }
}
