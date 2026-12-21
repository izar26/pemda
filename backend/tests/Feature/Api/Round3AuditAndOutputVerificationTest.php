<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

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
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\OpensMonitoringYear;
use Tests\TestCase;
use ZipArchive;

class Round3AuditAndOutputVerificationTest extends TestCase
{
    use OpensMonitoringYear;
    use RefreshDatabase;

    private Opd $opd;

    private Opd $otherOpd;

    private PeriodePenilaian $periode;

    private User $superadmin;

    private User $operator;

    private User $otherOperator;

    private User $kepalaOpd;

    private User $evaluator;

    private User $pengawas;

    private MasterSumberData $sumberData;

    private MasterUrusanPemerintahan $urusan;

    private TujuanPenilaian $tujuan;

    private SasaranPenilaian $sasaran;

    private IndikatorPenilaian $indikator;

    private KonteksOperasionalItem $subKegiatan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Komunikasi dan Informatika',
            'kode' => '2.16.01',
            'singkatan' => 'DISKOMINFO',
            'kategori' => 'Dinas',
            'kepala' => 'Kepala Diskominfo Default',
            'is_active' => true,
        ]);

        $this->otherOpd = Opd::create([
            'nama' => 'Dinas Pekerjaan Umum',
            'kode' => '1.03.01',
            'singkatan' => 'DPUTR',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026-2030',
            'tahun_penilaian' => 2026,
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2030-12-31',
            'is_active' => true,
            'status' => 'aktif',
        ]);

        $this->superadmin = User::factory()->create(['name' => 'Superadmin Audit']);
        $this->superadmin->assignRole('Superadmin');

        $this->operator = User::factory()->create(['name' => 'Operator Diskominfo', 'opd_id' => $this->opd->id]);
        $this->operator->assignRole('OPD');

        $this->otherOperator = User::factory()->create(['name' => 'Operator DPUTR', 'opd_id' => $this->otherOpd->id]);
        $this->otherOperator->assignRole('OPD');

        $this->kepalaOpd = User::factory()->create([
            'name' => 'Dr. Andi Kepala Diskominfo',
            'nip' => '197901012005011009',
            'opd_id' => $this->opd->id,
        ]);
        $this->kepalaOpd->assignRole('Executive');

        $this->evaluator = User::factory()->create(['name' => 'Evaluator Inspektorat']);
        $this->evaluator->assignRole('Auditor');

        $this->pengawas = User::factory()->create(['name' => 'Koordinator Pengawas']);
        $this->pengawas->assignRole('Koordinator Pengawas');

        AuditorOpdAssignment::create([
            'opd_id' => $this->opd->id,
            'auditor_id' => $this->evaluator->id,
            'assigned_by' => $this->pengawas->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);

        foreach (['Kepala SKPD', 'Kepala Bidang', 'Kepala Bidang Teknologi Informasi'] as $idx => $pemilik) {
            MasterPemilikRisiko::create(['nama' => $pemilik, 'is_active' => true, 'urutan' => $idx + 1]);
        }

        foreach (['Man', 'Money', 'Method', 'Machine', 'Material', 'Eksternal'] as $idx => $penyebab) {
            MasterPenyebabRisiko::create(['nama' => $penyebab, 'is_active' => true, 'urutan' => $idx + 1]);
        }

        $this->sumberData = MasterSumberData::create(['kode' => 'RENSTRA', 'nama' => 'Renstra OPD', 'is_active' => true, 'urutan' => 1]);
        $this->urusan = MasterUrusanPemerintahan::create(['kode' => '2.16', 'nama' => 'Komunikasi dan Informatika', 'is_active' => true, 'urutan' => 1]);

        $this->tujuan = TujuanPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'kode_tujuan' => 'T.01',
            'tujuan' => 'Mewujudkan Tata Kelola Pemerintahan Berbasis Elektronik',
        ]);
        $this->sasaran = SasaranPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $this->tujuan->id,
            'kode_sasaran' => 'S.01',
            'sasaran' => 'Meningkatnya Keandalan Layanan Digital Pemerintah Daerah',
        ]);
        $this->indikator = IndikatorPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $this->tujuan->id,
            'sasaran_penilaian_id' => $this->sasaran->id,
            'kode_indikator' => 'IK.01',
            'indikator' => 'Indeks SPBE Daerah',
            'target' => '3.8',
            'satuan' => 'Indeks',
        ]);
    }

    public function test_round3_comprehensive_api_scenarios_and_all_13_excel_outputs(): void
    {
        // =========================================================================
        // 1. MASTER PENYEBAB RISIKO: Tambah kategori dinamis & cek propagasi 3B/3C
        // =========================================================================
        Sanctum::actingAs($this->superadmin);
        $masterRes = $this->postJson('/api/master/penyebab-risiko', [
            'nama' => 'Regulasi',
            'is_active' => true,
        ])->assertCreated();
        $regulasiMasterId = $masterRes->json('data.id');

        // Form 2B
        Sanctum::actingAs($this->operator);
        $this->postJson('/api/risiko/konteks-strategis', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $this->tujuan->id,
            'sasaran_ids' => [$this->sasaran->id],
            'indikator_ids' => [$this->indikator->id],
        ])->assertSuccessful();

        // Form 2C
        $this->postJson('/api/risiko/konteks-operasional', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $this->sumberData->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'items' => [
                [
                    'jenis' => 'program',
                    'kode' => '2.16.02',
                    'nama' => 'Program Pengelolaan Informasi dan Komunikasi Publik',
                    'urutan' => 1,
                    'indikators' => [['indikator' => 'Persentase layanan informasi aktif', 'target' => '100', 'satuan' => '%']],
                ],
                [
                    'jenis' => 'kegiatan',
                    'kode' => '2.16.02.2.01',
                    'parent_kode' => '2.16.02',
                    'nama' => 'Pengelolaan Aplikasi Informatika',
                    'urutan' => 1,
                    'indikators' => [['indikator' => 'Jumlah aplikasi terintegrasi', 'target' => '12', 'satuan' => 'Aplikasi']],
                ],
                [
                    'jenis' => 'sub_kegiatan',
                    'kode' => '2.16.02.2.01.03',
                    'parent_kode' => '2.16.02.2.01',
                    'nama' => 'Pengelolaan E-Government di Lingkup Pemerintah Daerah Kabupaten/Kota',
                    'urutan' => 1,
                    'indikators' => [['indikator' => 'Uptime layanan pusat data', 'target' => '99.5', 'satuan' => '%']],
                ],
            ],
        ])->assertSuccessful();

        $this->subKegiatan = KonteksOperasionalItem::where('jenis', 'sub_kegiatan')->firstOrFail();

        // Form 3B Header & Item
        $this->postJson('/api/risiko/identifikasi-opd/header', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DISKOMINFO',
        ])->assertOk();

        $cur3b = $this->getJson("/api/risiko/identifikasi-opd/current?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk();
        $this->assertContains('Regulasi', $cur3b->json('meta.penyebab_risiko_options'));
        $doc3bId = $cur3b->json('data.id');

        // Reject invalid sumber_risiko (422)
        $this->postJson("/api/risiko/identifikasi-opd/{$doc3bId}/items", [
            'sasaran_penilaian_id' => $this->sasaran->id,
            'indikator_penilaian_id' => $this->indikator->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko invalid sumber',
            'pemilik_risiko' => 'Kepala SKPD',
            'sifat_risiko' => 'C',
            'sumber_risiko' => 'Sumber Tidak Terdaftar',
        ])->assertUnprocessable()->assertJsonValidationErrors('sumber_risiko');

        $res3bItem = $this->postJson("/api/risiko/identifikasi-opd/{$doc3bId}/items", [
            'sasaran_penilaian_id' => $this->sasaran->id,
            'indikator_penilaian_id' => $this->indikator->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko Ketidakpatuhan Regulasi SPBE Nasional',
            'pemilik_risiko' => 'Kepala SKPD',
            'sifat_risiko' => 'UC',
            'uraian_sebab' => 'Perubahan pedoman SPBE nasional belum diikuti penyesuaian arsitektur daerah',
            'sumber_risiko' => 'Regulasi',
            'uraian_dampak' => 'Penilaian indeks SPBE daerah menurun signifikan',
            'pihak_terkena' => 'Seluruh Perangkat Daerah',
        ])->assertCreated();
        $item3bId = $res3bItem->json('data.id');
        $kode3b = $res3bItem->json('data.kode_risiko');

        // Form 3C Header & Item (pernyataan panjang untuk menguji wrapText & tinggi baris dinamis)
        $this->postJson('/api/risiko/identifikasi-operasional/header', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'singkatan_opd' => 'DISKOMINFO',
        ])->assertOk();

        $cur3c = $this->getJson("/api/risiko/identifikasi-operasional/current?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk();
        $this->assertContains('Regulasi', $cur3c->json('meta.penyebab_risiko_options'));
        $doc3cId = $cur3c->json('data.id');

        $longStatement3c = 'Tingkat penggunaan persentase pengelolaan e-government dan keamanan informasi terpadu di lingkup perangkat daerah kabupaten masih rendah dan belum merata';
        $res3cItem = $this->postJson("/api/risiko/identifikasi-operasional/{$doc3cId}/items", [
            'operasional_sub_kegiatan_id' => $this->subKegiatan->id,
            'probis' => 'Perencanaan',
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => $longStatement3c,
            'pemilik_risiko' => 'Kepala SKPD',
            'sifat_risiko' => 'C',
            'uraian_sebab' => 'Seluruh proses pengelolaan pemerintahan belum memanfaatkan sistem elektronik terpusat',
            'sumber_risiko' => 'Regulasi',
            'uraian_dampak' => 'Layanan publik digital terhambat dan tidak terintegrasi',
            'pihak_terkena' => 'Diskominfo & Masyarakat',
        ])->assertCreated();
        $item3cId = $res3cItem->json('data.id');
        $kode3c = $res3cItem->json('data.kode_risiko');

        // =========================================================================
        // 2. RCA & MASTER RENAME SYNC + GUARD
        // =========================================================================
        $rcaList = $this->getJson("/api/risiko/rca?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk();
        $this->assertContains('Regulasi', $rcaList->json('meta.penyebab_risiko_options'));

        $rca3b = RootCauseAnalysis::where('identifikasi_risiko_opd_item_id', $item3bId)->firstOrFail();
        $rca3c = RootCauseAnalysis::where('identifikasi_risiko_opd_operasional_item_id', $item3cId)->firstOrFail();

        $this->putJson("/api/risiko/rca/{$rca3b->id}", [
            'why_1' => 'Belum ada pembaruan arsitektur SPBE',
            'jenis_penyebab' => 'Regulasi',
            'kegiatan_pengendalian' => 'Reviu regulasi dan arsitektur SPBE berkala',
        ])->assertOk();

        $this->putJson("/api/risiko/rca/{$rca3c->id}", [
            'why_1' => 'Minimnya koordinasi integrasi aplikasi OPD',
            'jenis_penyebab' => 'Method',
            'kegiatan_pengendalian' => 'Sosialisasi dan integrasi SSO kabupaten',
        ])->assertOk();

        // Guard toggle & delete while used in active period, lalu rename sync
        Sanctum::actingAs($this->superadmin);
        $this->patchJson("/api/master/penyebab-risiko/{$regulasiMasterId}/toggle")->assertUnprocessable();
        $this->deleteJson("/api/master/penyebab-risiko/{$regulasiMasterId}")->assertUnprocessable();
        $this->putJson("/api/master/penyebab-risiko/{$regulasiMasterId}", ['nama' => 'Regulasi Eksternal'])->assertOk();

        $this->assertDatabaseHas('identifikasi_risiko_opd_items', ['id' => $item3bId, 'sumber_risiko' => 'Regulasi Eksternal']);
        $this->assertDatabaseHas('identifikasi_risiko_opd_operasional_items', ['id' => $item3cId, 'sumber_risiko' => 'Regulasi Eksternal']);
        $this->assertDatabaseHas('root_cause_analyses', ['id' => $rca3b->id, 'jenis_penyebab' => 'Regulasi Eksternal']);

        // =========================================================================
        // 3. FORM 4 & FORM 6 (Penanggung Jawab Editable dari Kepala SKPD -> Kabid TI)
        // =========================================================================
        $unsur = MasterUnsurSpip::firstOrCreate(['nama' => 'Lingkungan Pengendalian'], ['nomor' => '1', 'urutan' => 1, 'is_active' => true]);
        $subUnsur = MasterSubUnsurSpip::firstOrCreate(
            ['unsur_spip_id' => $unsur->id, 'nama' => 'Penegakan Integritas dan Nilai Etika'],
            ['urutan' => 1, 'is_active' => true]
        );

        Sanctum::actingAs($this->operator);
        $analisisPayload = [
            'kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'inheren_kemungkinan' => 4,
            'kriteria_dampak' => 'Penurunan kinerja',
            'inheren_dampak' => 4,
            'pengendalian_ada' => true,
            'sub_unsur_spip_id' => $subUnsur->id,
            'pengendalian_uraian' => 'Monitoring kebijakan triwulanan',
            'pengendalian_memadai' => false,
            'residual_kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'residual_kemungkinan' => 3,
            'residual_kriteria_dampak' => 'Penurunan kinerja',
            'residual_dampak' => 4,
        ];
        $this->putJson("/api/risiko/analisis-risiko/3b/{$item3bId}", $analisisPayload)->assertOk();
        $this->putJson("/api/risiko/analisis-risiko/3c/{$item3cId}", $analisisPayload)->assertOk();

        $form6Index = $this->getJson("/api/risiko/tindak-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk();
        $this->assertNotEmpty($form6Index->json('meta.pemilik_risiko_options'));

        $this->putJson("/api/risiko/tindak-pengendalian/3b/{$item3bId}", [
            'celah_pengendalian' => 'Belum ada SOP pengawasan arsitektur lintas bidang',
            'rencana_tindak' => 'Penerbitan SK Tim Arsitektur SPBE',
            'penanggung_jawab' => 'Kepala Bidang Teknologi Informasi',
            'target_waktu' => 'Triwulan II 2026',
            'treated_kemungkinan' => 2,
            'treated_dampak' => 2,
        ])->assertOk()->assertJsonPath('data.penanggung_jawab', 'Kepala Bidang Teknologi Informasi');

        $this->putJson("/api/risiko/tindak-pengendalian/3c/{$item3cId}", [
            'celah_pengendalian' => 'Belum terintegrasi pada portal aplikasi kabupaten',
            'rencana_tindak' => 'Integrasi aplikasi layanan publik melalui API Gateway',
            'penanggung_jawab' => 'Kepala Bidang',
            'target_waktu' => 'Triwulan III 2026',
            'treated_kemungkinan' => 1,
            'treated_dampak' => 2,
        ])->assertOk()->assertJsonPath('data.penanggung_jawab', 'Kepala Bidang');

        // Cross-tenant 403 guard on Form 6
        Sanctum::actingAs($this->otherOperator);
        $this->putJson("/api/risiko/tindak-pengendalian/3c/{$item3cId}", [
            'celah_pengendalian' => 'Cross tenant attempt',
        ])->assertForbidden();

        // =========================================================================
        // 4. FORM 8 (Eksklusi 3B) vs FORM 9 (LEFT JOIN 3B + 3C)
        // =========================================================================
        Sanctum::actingAs($this->operator);
        $form8List = $this->getJson("/api/risiko/komunikasi-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk();
        $this->assertSame(1, $form8List->json('meta.total'));
        $this->assertSame('3c', $form8List->json('data.0.source'));

        // Simpan 3B di Form 8 ditolak 422
        $this->putJson("/api/risiko/komunikasi-pengendalian/3b/{$item3bId}", [
            'media_komunikasi' => 'Rapat',
            'penyedia_informasi' => 'Sekretaris',
            'penerima_informasi' => 'Kepala OPD',
            'rencana_waktu' => 'Triwulan II 2026',
        ])->assertUnprocessable();

        // Simpan 3C di Form 8
        $this->putJson("/api/risiko/komunikasi-pengendalian/3c/{$item3cId}", [
            'media_komunikasi' => 'Rapat Koordinasi SPBE',
            'penyedia_informasi' => 'Kepala Bidang TI',
            'penerima_informasi' => 'Seluruh Admin Aplikasi OPD',
            'rencana_waktu' => 'Triwulan III 2026',
            'realisasi_waktu' => '15 Agustus 2026',
        ])->assertOk();

        // is_8_complete harus true meski 3B tidak diisi di Form 8
        $this->getJson("/api/risiko/pengajuan/status?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('data.is_8_complete', true);

        // Form 9 memuat KEDUANYA (3B tanpa Form 8 via LEFT JOIN + 3C ter-prefill Form 8) secara read-only sebelum approval
        $form9List = $this->getJson("/api/risiko/pemantauan-pengendalian?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk();
        $this->assertSame(2, $form9List->json('meta.total'));

        // Sebelum disahkan Pengawas, Form 9 & Form 10 terkunci 403
        $this->openMonitoringYear($this->periode);
        $this->putJson("/api/risiko/pemantauan-pengendalian/3b/{$item3bId}", [
            'bentuk_pemantauan' => 'Reviu Dokumen SK & Implementasi',
            'penanggung_jawab_pemantauan' => 'Inspektorat Pembantu I',
            'rencana_waktu_pemantauan' => 'Triwulan III 2026',
        ])->assertForbidden();
        $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ])->assertForbidden();
        $this->restorePlanningYear($this->periode);

        // Form FRA nihil
        $this->postJson('/api/risiko/fra/confirm-nihil', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ])->assertOk();

        // =========================================================================
        // 5. PENGAJUAN, VALIDASI SIGNATURE PAD (OPSI B), SIKLUS REVISI & PENGESAHAN
        // =========================================================================
        $submitRes = $this->postJson('/api/risiko/pengajuan/submit', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
        ])->assertOk();
        $submissionId = $submitRes->json('data.id');

        Sanctum::actingAs($this->kepalaOpd);
        $workflowCodes = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', 'fra'];
        foreach ($workflowCodes as $code) {
            $this->postJson("/api/risiko/pengajuan/{$submissionId}/review-kepala", [
                'form_code' => $code,
                'status' => 'approved',
            ])->assertOk();
        }

        // Guard otorisasi & validasi TTD
        Sanctum::actingAs($this->operator);
        $this->postJson("/api/risiko/pengajuan/{$submissionId}/forward-auditor", [])->assertForbidden();

        Sanctum::actingAs($this->kepalaOpd);
        $this->postJson("/api/risiko/pengajuan/{$submissionId}/forward-auditor", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ttd_data', 'ttd_nama', 'ttd_jabatan']);

        $oversizedUri = 'data:image/png;base64,'.base64_encode(str_repeat('A', 260 * 1024));
        $this->postJson("/api/risiko/pengajuan/{$submissionId}/forward-auditor", [
            'ttd_data' => $oversizedUri,
            'ttd_nama' => $this->kepalaOpd->name,
            'ttd_jabatan' => 'Kepala Diskominfo',
        ])->assertUnprocessable()->assertJsonValidationErrors(['ttd_data']);

        $signaturePng1 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $this->postJson("/api/risiko/pengajuan/{$submissionId}/forward-auditor", [
            'ttd_data' => $signaturePng1,
            'ttd_nama' => 'Dr. Andi Kepala Diskominfo, M.Kom',
            'ttd_nip' => '197901012005011009',
            'ttd_jabatan' => 'Kepala Dinas Komunikasi dan Informatika',
            'ttd_tempat' => 'Cianjur',
            'ttd_tanggal' => '2026-12-01',
            'catatan' => 'Dokumen ditandatangani tahap 1.',
        ])->assertOk();

        // Evaluator approve all kecuali penolakan singkat Form FRA lalu approve & forward
        Sanctum::actingAs($this->evaluator);
        $this->postJson("/api/pengawasan/review-risiko/{$submissionId}/start")->assertOk();
        $this->postJson("/api/pengawasan/review-risiko/{$submissionId}/item", [
            'form_code' => 'fra',
            'status' => 'rejected',
            'catatan_revisi' => 'Cek ulang konfirmasi nihil Form FRA.',
        ])->assertOk();

        Sanctum::actingAs($this->kepalaOpd);
        $this->postJson("/api/risiko/pengajuan/{$submissionId}/delegate-operator", [
            'form_code' => 'fra',
            'catatan' => 'Teruskan ke operator',
        ])->assertOk();

        Sanctum::actingAs($this->operator);
        $this->postJson('/api/risiko/pengajuan/submit', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'form_code' => 'fra',
        ])->assertOk();

        // Kepala OPD re-approves Form FRA & mengirim ulang dengan TTD baru
        Sanctum::actingAs($this->kepalaOpd);
        $this->postJson("/api/risiko/pengajuan/{$submissionId}/review-kepala", [
            'form_code' => 'fra',
            'status' => 'approved',
        ])->assertOk();

        // Evaluator selesai review seluruh 11 form -> kirim ke Pengawas -> Pengawas Sahkan Final
        Sanctum::actingAs($this->evaluator);
        foreach ($workflowCodes as $code) {
            $this->postJson("/api/pengawasan/review-risiko/{$submissionId}/item", [
                'form_code' => $code,
                'status' => 'approved',
            ])->assertOk();
        }
        $this->postJson("/api/pengawasan/review-risiko/{$submissionId}/forward-pengawas")->assertOk();

        Sanctum::actingAs($this->pengawas);
        foreach ($workflowCodes as $code) {
            $this->postJson("/api/pengawasan/review-risiko/{$submissionId}/review-pengawas", [
                'form_code' => $code,
                'status' => 'approved',
            ])->assertOk();
        }
        $this->postJson("/api/pengawasan/review-risiko/{$submissionId}/finalize-pengawas")->assertOk();

        // Setelah Pengawas Sahkan Final: Operator dapat mengisi Form 9 & 10 secara mandiri (tanpa approval)
        Sanctum::actingAs($this->operator);
        $this->openMonitoringYear($this->periode);
        $this->putJson("/api/risiko/pemantauan-pengendalian/3b/{$item3bId}", [
            'bentuk_pemantauan' => 'Reviu Dokumen SK & Implementasi',
            'penanggung_jawab_pemantauan' => 'Inspektorat Pembantu I',
            'rencana_waktu_pemantauan' => 'Triwulan III 2026',
        ])->assertOk();
        $this->putJson("/api/risiko/pemantauan-pengendalian/3c/{$item3cId}", [
            'bentuk_pemantauan' => 'Uji Integrasi & Log API Gateway',
            'penanggung_jawab_pemantauan' => 'Inspektorat Pembantu II',
            'rencana_waktu_pemantauan' => 'Triwulan IV 2026',
        ])->assertOk()->assertJsonPath('data.realisasi_waktu_pemantauan', '15 Agustus 2026');
        $this->postJson('/api/risiko/kejadian-risiko/confirm-nihil', [
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
        ])->assertOk();

        // =========================================================================
        // 6. VERIFIKASI OUTPUT AKTUAL JSON + KE-13 EXCEL (.xlsx)
        // =========================================================================
        $allLaporanCodes = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10', 'fra'];
        Sanctum::actingAs($this->superadmin);

        // JSON Laporan Check (Penandatangan TTD + Form 6 + Form 8 + Form 9 + Form 3C)
        $json3c = $this->getJson("/api/risiko/laporan/3c?opd_id={$this->opd->id}&tahun=2026")->assertOk();
        $json3c->assertJsonPath('data.penandatangan.nama', 'Dr. Andi Kepala Diskominfo, M.Kom')
            ->assertJsonPath('data.penandatangan.ttd_data', $signaturePng1)
            ->assertJsonPath('data.content.raw.items.0.konteks_item_nama', 'Pengelolaan E-Government di Lingkup Pemerintah Daerah Kabupaten/Kota');

        $json6 = $this->getJson("/api/risiko/laporan/6?opd_id={$this->opd->id}&tahun=2026")->assertOk();
        $this->assertEqualsCanonicalizing(
            ['Kepala Bidang Teknologi Informasi', 'Kepala Bidang'],
            collect($json6->json('data.content.raw'))->pluck('penanggung_jawab')->all()
        );

        // Semua 13 Excel exports valid, bersih dari '&#039;-<' (bug tanda hubung tunggal), & sesuai aturan bisnis
        foreach ($allLaporanCodes as $code) {
            $exportRes = $this->get("/api/risiko/laporan/{$code}/export?opd_id={$this->opd->id}&tahun=2026");
            $exportRes->assertOk();
            [$sheetXml, $stylesXml] = $this->extractXlsxXml($exportRes->streamedContent());

            $this->assertStringContainsString('<cols>', $sheetXml, "Form {$code} wajib punya <cols>");
            $this->assertStringContainsString('customWidth="true"', $sheetXml, "Form {$code} wajib punya customWidth");
            $this->assertStringNotContainsString('>&#039;-<', $sheetXml, "Form {$code} tidak boleh mengubah '-' tunggal jadi apostrof");

            if ($code === '2c') {
                $this->assertStringContainsString('Program: A Program Pengelolaan Informasi dan Komunikasi Publik', $sheetXml);
                $this->assertStringContainsString('Sub-Kegiatan: A.1.1 Pengelolaan E-Government di Lingkup Pemerintah Daerah Kabupaten/Kota', $sheetXml);
            }

            if ($code === '3c') {
                $this->assertStringContainsString('Pengelolaan E-Government di Lingkup Pemerintah Daerah Kabupaten/Kota', $sheetXml);
                $this->assertStringContainsString($longStatement3c, $sheetXml);
                $this->assertMatchesRegularExpression('/ht="(?:[3-9]\d|[1-3]\d\d)(?:\.\d+)?"/', $sheetXml);
                $this->assertStringContainsString('wrapText="1"', $stylesXml);
            }

            if ($code === '6') {
                $this->assertStringContainsString('Kepala Bidang Teknologi Informasi', $sheetXml);
            }

            if ($code === '8') {
                $this->assertStringContainsString('Operasional OPD (3C)', $sheetXml);
                $this->assertStringContainsString($kode3c, $sheetXml);
                $this->assertStringNotContainsString($kode3b, $sheetXml);
            }

            if ($code === '9') {
                $this->assertStringContainsString($kode3b, $sheetXml);
                $this->assertStringContainsString($kode3c, $sheetXml);
                $this->assertStringContainsString('Strategis OPD (3B)', $sheetXml);
                $this->assertStringContainsString('Operasional OPD (3C)', $sheetXml);
            }
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function extractXlsxXml(string $binary): array
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'xlsx_audit_');
        $this->assertNotFalse($tempPath);
        file_put_contents($tempPath, $binary);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempPath));
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $stylesXml = (string) $zip->getFromName('xl/styles.xml');
        $zip->close();
        @unlink($tempPath);

        return [$sheetXml, $stylesXml];
    }
}
