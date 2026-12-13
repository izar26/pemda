<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Master\MasterSumberData;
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
use App\Models\Risiko\PemantauanPengendalianRisiko;
use App\Models\Risiko\PencatatanKejadianRisiko;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class LaporanIkuTest extends TestCase
{
    use RefreshDatabase;

    protected PeriodePenilaian $periode;

    protected Opd $opdA;

    protected Opd $opdB;

    protected User $superadmin;

    protected User $operatorA;

    protected User $kepalaA;

    protected User $evaluator;

    protected User $korwas;

    protected User $bapperida;

    protected User $bupati;

    protected IndikatorPenilaian $ikuA;

    protected IndikatorPenilaian $biasaA;

    protected IndikatorPenilaian $ikuB;

    protected IdentifikasiRisikoOpdItem $risk3bA;

    protected IdentifikasiRisikoOpdOperasionalItem $risk3cA;

    protected IdentifikasiRisikoOpdItem $risk3bB;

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
            'status' => 'aktif',
        ]);

        $this->opdA = Opd::create([
            'nama' => 'Dinas Kesehatan',
            'kode' => 'DINKES',
            'kategori' => 'Dinas',
            'kepala' => 'Dr. Ahmad Fauzi',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->opdB = Opd::create([
            'nama' => 'Dinas Pendidikan',
            'kode' => 'DISDIK',
            'kategori' => 'Dinas',
            'kepala' => 'Drs. Budi Santoso',
            'is_active' => true,
            'urutan' => 2,
        ]);

        $this->superadmin = User::factory()->create(['status' => 'active']);
        $this->superadmin->assignRole('Superadmin');

        $this->operatorA = User::factory()->create([
            'opd_id' => $this->opdA->id,
            'status' => 'active',
        ]);
        $this->operatorA->assignRole('Operator OPD');

        $this->kepalaA = User::factory()->create([
            'name' => 'Kepala Dinkes Resmi',
            'nip' => '197505052001121001',
            'opd_id' => $this->opdA->id,
            'jabatan' => 'Kepala OPD',
            'status' => 'active',
        ]);
        $this->kepalaA->assignRole('Executive');

        $this->evaluator = User::factory()->create(['status' => 'active']);
        $this->evaluator->assignRole('Evaluator / Reviewer');
        AuditorOpdAssignment::create([
            'auditor_id' => $this->evaluator->id,
            'opd_id' => $this->opdA->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);

        $this->korwas = User::factory()->create(['status' => 'active']);
        $this->korwas->assignRole('Koordinator Pengawas');

        $this->bapperida = User::factory()->create(['status' => 'active']);
        $this->bapperida->assignRole('Bapperida');

        $this->bupati = User::factory()->create([
            'opd_id' => null,
            'jabatan' => 'Bupati',
            'status' => 'active',
        ]);
        $this->bupati->assignRole('Executive');

        $sumber = MasterSumberData::create([
            'nama' => 'Renstra SKPD',
            'is_active' => true,
            'urutan' => 1,
        ]);

        // OPD A Perencanaan + Form 2B + Form 3B/3C
        $tujuanA = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdA->id,
            'sumber_data_id' => $sumber->id,
            'kode_tujuan' => 'TUJ-01',
            'tujuan' => 'Meningkatkan derajat kesehatan masyarakat',
            'urutan' => 1,
            'created_by' => $this->superadmin->id,
        ]);

        $sasaranA = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanA->id,
            'opd_id' => $this->opdA->id,
            'kode_sasaran' => '1.1',
            'sasaran' => 'Meningkatnya layanan kesehatan primer',
            'urutan' => 1,
            'created_by' => $this->superadmin->id,
        ]);

        $this->ikuA = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanA->id,
            'sasaran_penilaian_id' => $sasaranA->id,
            'opd_id' => $this->opdA->id,
            'kode_indikator' => 'IKU-01',
            'indikator' => 'Cakupan puskesmas terakreditasi paripurna',
            'target' => '80',
            'satuan' => '%',
            'jenis' => 'IKU',
            'urutan' => 1,
            'created_by' => $this->superadmin->id,
        ]);

        $this->biasaA = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanA->id,
            'sasaran_penilaian_id' => $sasaranA->id,
            'opd_id' => $this->opdA->id,
            'kode_indikator' => 'IND-02',
            'indikator' => 'Jumlah kunjungan pembinaan internal',
            'target' => '12',
            'satuan' => 'Kegiatan',
            'jenis' => 'Biasa',
            'urutan' => 2,
            'created_by' => $this->superadmin->id,
        ]);

        $konteks2B = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdA->id,
            'sumber_data_id' => $sumber->id,
            'tujuan_penilaian_id' => $tujuanA->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'status' => 'final',
            'created_by' => $this->operatorA->id,
        ]);
        $konteks2B->sasarans()->sync([$sasaranA->id => ['urutan' => 1]]);
        $konteks2B->indikators()->sync([
            $this->ikuA->id => ['urutan' => 1],
            $this->biasaA->id => ['urutan' => 2],
        ]);

        $doc3B = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdA->id,
            'konteks_penilaian_id' => $konteks2B->id,
            'status' => 'final',
            'created_by' => $this->operatorA->id,
        ]);

        $this->risk3bA = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3B->id,
            'sasaran_penilaian_id' => $sasaranA->id,
            'indikator_penilaian_id' => $this->ikuA->id,
            'kategori_risiko' => 'Risiko Strategis',
            'kode_risiko' => 'RS-01',
            'pernyataan_risiko' => 'Keterlambatan pemenuhan standar akreditasi puskesmas',
            'pemilik_risiko' => 'Kabid Yankes',
            'uraian_dampak' => 'Target akreditasi puskesmas tidak tercapai',
            'urutan' => 1,
        ]);

        RootCauseAnalysis::create([
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->risk3bA->id,
            'kegiatan_pengendalian' => 'Pendampingan intensif tim mutu puskesmas',
        ]);

        $analisisA = AnalisisRisiko::create([
            'risiko_opd_item_id' => $this->risk3bA->id,
            'pengendalian_ada' => true,
            'pengendalian_uraian' => 'Audit mutu internal berkala tiap triwulan',
            'rencana_tindak' => 'Pelatihan surveyor mutu dan pemenuhan sarpras',
        ]);

        TindakPengendalianRisiko::create([
            'analisis_risiko_id' => $analisisA->id,
            'penanggung_jawab' => 'Kabid Yankes Dinkes',
            'target_waktu' => 'Triwulan II 2026',
        ]);

        PemantauanPengendalianRisiko::create([
            'analisis_risiko_id' => $analisisA->id,
            'bentuk_pemantauan' => 'Supervisi lapangan dan evaluasi dokumen akreditasi',
            'penanggung_jawab_pemantauan' => 'Tim Mutu Dinkes',
            'rencana_waktu_pemantauan' => 'Bulanan',
        ]);

        $konteks2C = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdA->id,
            'konteks_penilaian_id' => $konteks2B->id,
            'status' => 'final',
            'created_by' => $this->operatorA->id,
        ]);
        $subA = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2C->id,
            'jenis' => 'sub_kegiatan',
            'kode' => '1.01',
            'nama' => 'Operasional Pelayanan Puskesmas',
            'urutan' => 1,
        ]);
        $doc3C = IdentifikasiRisikoOpdOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdA->id,
            'konteks_operasional_id' => $konteks2C->id,
            'status' => 'final',
            'created_by' => $this->operatorA->id,
        ]);
        $this->risk3cA = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3C->id,
            'operasional_sub_kegiatan_id' => $subA->id,
            'kode_risiko' => 'RO-01',
            'pernyataan_risiko' => 'Kekosongan alat medis esensial di puskesmas',
            'pemilik_risiko' => 'Kasubag Farmasi',
            'uraian_dampak' => 'Penurunan kualitas pelayanan kesehatan dasar',
            'urutan' => 1,
        ]);

        // OPD B isolated data
        $tujuanB = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdB->id,
            'sumber_data_id' => $sumber->id,
            'kode_tujuan' => 'TUJ-01',
            'tujuan' => 'Meningkatkan mutu pendidikan',
            'urutan' => 1,
            'created_by' => $this->superadmin->id,
        ]);
        $sasaranB = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanB->id,
            'opd_id' => $this->opdB->id,
            'kode_sasaran' => '1.1',
            'sasaran' => 'Meningkatnya rata-rata lama sekolah',
            'urutan' => 1,
            'created_by' => $this->superadmin->id,
        ]);
        $this->ikuB = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanB->id,
            'sasaran_penilaian_id' => $sasaranB->id,
            'opd_id' => $this->opdB->id,
            'kode_indikator' => 'IKU-B1',
            'indikator' => 'Angka Partisipasi Murni',
            'target' => '95',
            'satuan' => '%',
            'jenis' => 'IKU',
            'urutan' => 1,
            'created_by' => $this->superadmin->id,
        ]);
        $konteks2BB = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdB->id,
            'sumber_data_id' => $sumber->id,
            'tujuan_penilaian_id' => $tujuanB->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'status' => 'final',
            'created_by' => $this->superadmin->id,
        ]);
        $konteks2BB->sasarans()->sync([$sasaranB->id => ['urutan' => 1]]);
        $konteks2BB->indikators()->sync([$this->ikuB->id => ['urutan' => 1]]);
        $doc3BB = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdB->id,
            'konteks_penilaian_id' => $konteks2BB->id,
            'status' => 'final',
            'created_by' => $this->superadmin->id,
        ]);
        $this->risk3bB = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3BB->id,
            'sasaran_penilaian_id' => $sasaranB->id,
            'indikator_penilaian_id' => $this->ikuB->id,
            'kategori_risiko' => 'Risiko Strategis',
            'kode_risiko' => 'RS-DISDIK',
            'pernyataan_risiko' => 'Putus sekolah di wilayah terpencil',
            'urutan' => 1,
        ]);
    }

    public function test_role_permissions_and_opd_scoping_mirror_laporan_risiko_opd(): void
    {
        // Operator A: view + edit own OPD only
        $opOwn = $this->actingAs($this->operatorA, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?triwulan=1');
        $opOwn->assertOk()
            ->assertJsonPath('data.opd.id', $this->opdA->id)
            ->assertJsonPath('data.permissions.can_edit', true)
            ->assertJsonPath('data.permissions.can_export', true)
            ->assertJsonPath('data.summary.total_iku', 1)
            ->assertJsonCount(2, 'data.risk_options');

        $this->actingAs($this->operatorA, 'sanctum')
            ->getJson("/api/risiko/laporan-iku?opd_id={$this->opdB->id}&triwulan=1")
            ->assertForbidden();

        // Kepala OPD (Executive with opd_id): read-only own OPD, forbidden on other OPD and PUT
        $kepalaOwn = $this->actingAs($this->kepalaA, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?triwulan=1');
        $kepalaOwn->assertOk()
            ->assertJsonPath('data.opd.id', $this->opdA->id)
            ->assertJsonPath('data.permissions.can_edit', false);

        $this->actingAs($this->kepalaA, 'sanctum')
            ->getJson("/api/risiko/laporan-iku?opd_id={$this->opdB->id}&triwulan=1")
            ->assertForbidden();

        $this->actingAs($this->kepalaA, 'sanctum')
            ->putJson('/api/risiko/laporan-iku', [
                'triwulan' => 1,
                'items' => [['indikator_penilaian_id' => $this->ikuA->id]],
            ])
            ->assertForbidden();

        // Evaluator / Reviewer: read-only on assigned OPD A, forbidden on unassigned OPD B & PUT
        $evalOwn = $this->actingAs($this->evaluator, 'sanctum')
            ->getJson("/api/risiko/laporan-iku?opd_id={$this->opdA->id}&triwulan=1");
        $evalOwn->assertOk()
            ->assertJsonPath('data.opd.id', $this->opdA->id)
            ->assertJsonPath('data.permissions.can_edit', false);

        $this->actingAs($this->evaluator, 'sanctum')
            ->getJson("/api/risiko/laporan-iku?opd_id={$this->opdB->id}&triwulan=1")
            ->assertForbidden();

        $this->actingAs($this->evaluator, 'sanctum')
            ->putJson('/api/risiko/laporan-iku', [
                'opd_id' => $this->opdA->id,
                'triwulan' => 1,
                'items' => [['indikator_penilaian_id' => $this->ikuA->id]],
            ])
            ->assertForbidden();

        // Koordinator Pengawas, Bapperida, Bupati: read-only across any active OPD
        foreach ([$this->korwas, $this->bapperida, $this->bupati] as $globalViewer) {
            $this->actingAs($globalViewer, 'sanctum')
                ->getJson("/api/risiko/laporan-iku?opd_id={$this->opdB->id}&triwulan=1")
                ->assertOk()
                ->assertJsonPath('data.opd.id', $this->opdB->id)
                ->assertJsonPath('data.permissions.can_edit', false);

            $this->actingAs($globalViewer, 'sanctum')
                ->putJson('/api/risiko/laporan-iku', [
                    'opd_id' => $this->opdA->id,
                    'triwulan' => 1,
                    'items' => [['indikator_penilaian_id' => $this->ikuA->id]],
                ])
                ->assertForbidden();
        }
    }

    public function test_operator_saves_quarterly_iku_monitoring_computes_capaian_and_exports_xlsx(): void
    {
        // Reject cross-OPD risk injection with 422
        $crossRiskRes = $this->actingAs($this->operatorA, 'sanctum')
            ->putJson('/api/risiko/laporan-iku', [
                'triwulan' => 1,
                'items' => [
                    [
                        'indikator_penilaian_id' => $this->ikuA->id,
                        'risk_source_type' => '3b',
                        'risk_item_id' => $this->risk3bB->id,
                    ],
                ],
            ]);
        $crossRiskRes->assertStatus(422);

        // Save valid Triwulan 1 monitoring record
        $saveRes = $this->actingAs($this->operatorA, 'sanctum')
            ->putJson('/api/risiko/laporan-iku', [
                'triwulan' => 1,
                'penanggung_jawab' => 'Kepala Dinkes Resmi',
                'items' => [
                    [
                        'indikator_penilaian_id' => $this->ikuA->id,
                        'realisasi' => '88%',
                        'hambatan' => 'Jadwal survei lapangan padat',
                        'risk_source_type' => '3b',
                        'risk_item_id' => $this->risk3bA->id,
                        'keterjadian_risiko' => 'ya',
                        'uraian_keterjadian' => 'Beberapa puskesmas perlu pendampingan ulang',
                        'dampak_iku' => 'Target akreditasi puskesmas tidak tercapai',
                        'pengendalian_dilaksanakan' => 'Supervisi lapangan dan evaluasi dokumen akreditasi',
                        'rencana_tindak_lanjut' => 'Pelatihan surveyor mutu dan pemenuhan sarpras',
                        'pic_batas_waktu' => 'Kabid Yankes Dinkes (Triwulan II 2026)',
                    ],
                ],
            ]);

        $saveRes->assertOk()
            ->assertJsonPath('data.triwulan', 1)
            ->assertJsonPath('data.penanggung_jawab', 'Kepala Dinkes Resmi')
            ->assertJsonPath('data.summary.total_iku', 1)
            ->assertJsonPath('data.summary.iku_tercapai', 1)
            ->assertJsonPath('data.summary.risiko_terjadi', 1)
            ->assertJsonPath('data.summary.risiko_tidak_terjadi', 0)
            ->assertJsonPath('data.items.0.capaian_persen', 110)
            ->assertJsonPath('data.items.0.status_capaian', 'Tercapai')
            ->assertJsonPath('data.risk_options.0.default_dampak', 'Target akreditasi puskesmas tidak tercapai')
            ->assertJsonPath('data.risk_options.0.default_pengendalian', 'Supervisi lapangan dan evaluasi dokumen akreditasi');

        // Triwulan 2 remains separate and unpopulated
        $tw2Res = $this->actingAs($this->operatorA, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?triwulan=2');
        $tw2Res->assertOk()
            ->assertJsonPath('data.triwulan', 2)
            ->assertJsonPath('data.summary.iku_tercapai', 0)
            ->assertJsonPath('data.items.0.realisasi', null);

        // Excel export works immediately without waiting for Inspektorat Approved
        $exportRes = $this->actingAs($this->operatorA, 'sanctum')
            ->get('/api/risiko/laporan-iku/export?triwulan=1');
        $exportRes->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $exportRes->headers->get('Content-Type'));

        $binary = $exportRes->streamedContent();
        $tmpFile = tempnam(sys_get_temp_dir(), 'liku_').'.xlsx';
        file_put_contents($tmpFile, $binary);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmpFile) === true);
        $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sharedXml = (string) ($zip->getFromName('xl/sharedStrings.xml') ?: '');
        $zip->close();
        @unlink($tmpFile);

        $this->assertStringContainsString('Laporan Manajemen Risiko', $workbookXml);
        $this->assertStringContainsString('ref="A1:P1"', $sheetXml);
        $this->assertStringContainsString('ref="A6:B6"', $sheetXml);

        $combinedXml = $sheetXml."\n".$sharedXml;
        $this->assertStringContainsString('LAPORAN HASIL PEMANTAUAN MANAJEMEN RISIKO', $combinedXml);
        $this->assertStringContainsString('Sasaran Perangkat Daerah', $combinedXml);
        $this->assertStringContainsString('Cakupan puskesmas terakreditasi paripurna', $combinedXml);
        $this->assertStringContainsString('110%', $combinedXml);
        $this->assertStringContainsString('Triwulan I', $combinedXml);
    }

    public function test_hybrid_sync_auto_links_form_3b_and_form_10_quarter_events_and_allows_empty_fallback_input(): void
    {
        PencatatanKejadianRisiko::create([
            'opd_id' => $this->opdA->id,
            'periode_penilaian_id' => $this->periode->id,
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $this->risk3bA->id,
            'tanggal_kejadian' => '2026-03-15',
            'sebab' => 'Tim mutu kekurangan jadwal visitasi',
            'dampak' => 'Visitasi akreditasi tertunda 2 minggu',
            'keterangan' => 'Tercatat di Form 10 TW1',
        ]);

        // TW1 fresh load: auto-links Form 3B + syncs Form 10 incident + locks sourced fields
        $tw1 = $this->actingAs($this->operatorA, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?triwulan=1');
        $tw1->assertOk()
            ->assertJsonPath('data.items.0.is_auto_linked_risk', true)
            ->assertJsonPath('data.items.0.risk_source_type', '3b')
            ->assertJsonPath('data.items.0.risk_item_id', $this->risk3bA->id)
            ->assertJsonPath('data.items.0.keterjadian_risiko', 'ya')
            ->assertJsonPath('data.items.0.keterjadian_source', 'form_10')
            ->assertJsonPath('data.items.0.source_locks.keterjadian', true)
            ->assertJsonPath('data.items.0.source_locks.dampak_iku', true)
            ->assertJsonPath('data.items.0.source_locks.rencana_tindak_lanjut', true)
            ->assertJsonPath('data.items.0.dampak_iku', 'Target akreditasi puskesmas tidak tercapai')
            ->assertJsonPath('data.summary.risiko_terjadi', 1);
        $this->assertStringContainsString(
            'Tim mutu kekurangan jadwal visitasi',
            (string) $tw1->json('data.items.0.uraian_keterjadian')
        );

        // TW2 fresh load: Form 10 event is outside TW2, so keterjadian stays open/editable
        $tw2 = $this->actingAs($this->operatorA, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?triwulan=2');
        $tw2->assertOk()
            ->assertJsonPath('data.items.0.is_auto_linked_risk', true)
            ->assertJsonPath('data.items.0.keterjadian_risiko', null)
            ->assertJsonPath('data.items.0.source_locks.keterjadian', false);

        // Selecting Form 3C operational risk (which has no Form 4/7/9 RTL) allows manual RTL fallback
        $save3c = $this->actingAs($this->operatorA, 'sanctum')
            ->putJson('/api/risiko/laporan-iku', [
                'triwulan' => 2,
                'items' => [
                    [
                        'indikator_penilaian_id' => $this->ikuA->id,
                        'realisasi' => '75',
                        'hambatan' => 'Keterlambatan pengiriman alat medis',
                        'risk_source_type' => '3c',
                        'risk_item_id' => $this->risk3cA->id,
                        'keterjadian_risiko' => 'ya',
                        'uraian_keterjadian' => 'Stok alat medis menipis di TW2',
                        'rencana_tindak_lanjut' => 'Tindak lanjut darurat pengadaan TW2',
                    ],
                ],
            ]);
        $save3c->assertOk()
            ->assertJsonPath('data.items.0.risk_source_type', '3c')
            ->assertJsonPath('data.items.0.source_locks.dampak_iku', true)
            ->assertJsonPath('data.items.0.dampak_iku', 'Penurunan kualitas pelayanan kesehatan dasar')
            ->assertJsonPath('data.items.0.source_locks.rencana_tindak_lanjut', false)
            ->assertJsonPath('data.items.0.rencana_tindak_lanjut', 'Tindak lanjut darurat pengadaan TW2');
    }

    public function test_semua_opd_mode_aggregates_accessible_opds_exposes_nip_and_supports_year_switching(): void
    {
        // Single OPD exposes penanggung_jawab_nip from Kepala OPD user
        $singleRes = $this->actingAs($this->operatorA, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?triwulan=1');
        $singleRes->assertOk()
            ->assertJsonPath('data.penanggung_jawab_nip', '197505052001121001');

        // Operator OPD cannot access opd_id=all
        $this->actingAs($this->operatorA, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?opd_id=all&triwulan=1')
            ->assertForbidden();

        // Superadmin / Bapperida / Bupati sees both OPD A and OPD B in opd_id=all (read-only)
        $allRes = $this->actingAs($this->bapperida, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?opd_id=all&triwulan=1');
        $allRes->assertOk()
            ->assertJsonPath('data.is_all_opd', true)
            ->assertJsonPath('data.opd.id', 'all')
            ->assertJsonPath('data.permissions.can_edit', false)
            ->assertJsonPath('data.summary.total_iku', 2)
            ->assertJsonPath('data.items.0.no', 1)
            ->assertJsonPath('data.items.0.opd_nama', 'Dinas Kesehatan')
            ->assertJsonPath('data.items.1.no', 2)
            ->assertJsonPath('data.items.1.opd_nama', 'Dinas Pendidikan');

        // Scoped Evaluator only sees assigned OPD A in opd_id=all
        $evalAll = $this->actingAs($this->evaluator, 'sanctum')
            ->getJson('/api/risiko/laporan-iku?opd_id=all&triwulan=1');
        $evalAll->assertOk()
            ->assertJsonPath('data.summary.total_iku', 1)
            ->assertJsonPath('data.items.0.opd_nama', 'Dinas Kesehatan');

        // Excel export in opd_id=all mode outputs 17-column sheet with OPD column
        $exportAll = $this->actingAs($this->bapperida, 'sanctum')
            ->get('/api/risiko/laporan-iku/export?opd_id=all&triwulan=1');
        $exportAll->assertOk();

        $binary = $exportAll->streamedContent();
        $tmpFile = tempnam(sys_get_temp_dir(), 'liku_all_').'.xlsx';
        file_put_contents($tmpFile, $binary);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmpFile) === true);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sharedXml = (string) ($zip->getFromName('xl/sharedStrings.xml') ?: '');
        $zip->close();
        @unlink($tmpFile);

        $combinedXml = $sheetXml."\n".$sharedXml;
        $this->assertStringContainsString('ref="A1:Q1"', $sheetXml);
        $this->assertStringContainsString('Perangkat Daerah (OPD)', $combinedXml);
        $this->assertStringContainsString('Dinas Kesehatan', $combinedXml);
        $this->assertStringContainsString('Dinas Pendidikan', $combinedXml);
    }
}
