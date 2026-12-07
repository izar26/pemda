<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Master\MasterSumberData;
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
use App\Models\Risiko\KomunikasiPengendalianRisiko;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\Risiko\StatusFraudRiskAssessmentOpd;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProgresOpdTest extends TestCase
{
    use RefreshDatabase;

    private PeriodePenilaian $periode;

    private MasterSumberData $sumberData;

    private MasterUrusanPemerintahan $urusan;

    private Opd $opdApproved;

    private Opd $opdInReview;

    private Opd $opdPartial;

    private Opd $opdNotStarted;

    private Opd $opdRevision;

    private User $superadminUser;

    private User $adminUser;

    private User $evaluatorUser;

    private User $bapperidaUser;

    private User $bupatiUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingSeeder::class);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026-2030',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2027,
            'tanggal_mulai' => '2027-01-01',
            'tanggal_akhir' => '2027-12-31',
            'status' => 'aktif',
        ]);

        $this->sumberData = MasterSumberData::create([
            'nama' => 'Renstra OPD',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->urusan = MasterUrusanPemerintahan::create([
            'kode' => '1.03',
            'nama' => 'Pekerjaan Umum dan Penataan Ruang',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->opdApproved = Opd::create(['nama' => 'Dinas Pekerjaan Umum', 'kode' => 'DPUTR', 'kategori' => 'Dinas', 'is_active' => true, 'urutan' => 1]);
        $this->opdInReview = Opd::create(['nama' => 'Dinas Kesehatan', 'kode' => 'DINKES', 'kategori' => 'Dinas', 'is_active' => true, 'urutan' => 2]);
        $this->opdPartial = Opd::create(['nama' => 'Badan Keuangan Daerah', 'kode' => 'BKAD', 'kategori' => 'Badan', 'is_active' => true, 'urutan' => 3]);
        $this->opdNotStarted = Opd::create(['nama' => 'Kecamatan Cianjur', 'kode' => 'KEC-CJR', 'kategori' => 'Kecamatan', 'is_active' => true, 'urutan' => 4]);
        $this->opdRevision = Opd::create(['nama' => 'Dinas Pendidikan', 'kode' => 'DISDIK', 'kategori' => 'Dinas', 'is_active' => true, 'urutan' => 5]);

        $this->superadminUser = User::factory()->create(['jabatan' => 'Superadmin', 'opd_id' => null]);
        $this->superadminUser->assignRole('Superadmin');

        $this->adminUser = User::factory()->create(['jabatan' => 'Administrator', 'opd_id' => null]);
        $this->adminUser->assignRole('Administrator');

        $this->evaluatorUser = User::factory()->create(['name' => 'Budi Evaluator', 'jabatan' => 'Auditor', 'opd_id' => null]);
        $this->evaluatorUser->assignRole('Evaluator / Reviewer');

        $this->bapperidaUser = User::factory()->create(['jabatan' => 'Analis', 'opd_id' => null]);
        $this->bapperidaUser->assignRole('Bapperida');

        $this->bupatiUser = User::factory()->create(['jabatan' => 'Bupati', 'opd_id' => null]);
        $this->bupatiUser->assignRole('Executive');

        AuditorOpdAssignment::create([
            'auditor_id' => $this->evaluatorUser->id,
            'opd_id' => $this->opdInReview->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);

        // OPD 1: 11/11 lengkap + Approved (15/15 = 100%)
        $this->seedComplete11FormsForOpd($this->opdApproved);
        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opdApproved->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
        ]);

        // OPD 2: 11/11 lengkap + Submitted to Auditor (13/15 = 87%)
        $this->seedComplete11FormsForOpd($this->opdInReview);
        $subInReview = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opdInReview->id,
            'periode_penilaian_id' => $this->periode->id,
            'auditor_id' => $this->evaluatorUser->id,
            'status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR,
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
        ]);
        PengajuanPenilaianRisikoItem::create([
            'pengajuan_id' => $subInReview->id,
            'form_code' => '2b',
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
            'status' => PengajuanPenilaianRisikoItem::STATUS_SUBMITTED,
        ]);

        // OPD 3: Partial 2/11 (2b & 2c) + Draft (2/15 = 13%)
        $this->seed2BAnd2COnly($this->opdPartial);

        // OPD 4: Not started (0/15 = 0%) - no form records created

        // OPD 5: Revision status (11/11 + revision_by_auditor at tier auditor -> 13/15 = 87%, category revision)
        $this->seedComplete11FormsForOpd($this->opdRevision);
        $subRevision = PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opdRevision->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_REVISION_BY_AUDITOR,
            'current_tier' => PengajuanPenilaianRisiko::TIER_AUDITOR,
        ]);
        PengajuanPenilaianRisikoItem::create([
            'pengajuan_id' => $subRevision->id,
            'form_code' => '3b',
            'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
            'status' => PengajuanPenilaianRisikoItem::STATUS_REJECTED,
            'catatan_auditor' => 'Lengkapi uraian dampak risiko 3B',
            'catatan_revisi' => 'Lengkapi uraian dampak risiko 3B',
        ]);
    }

    public function test_administrator_and_superadmin_can_view_15_step_progress_across_all_opds_with_filters_and_sorting(): void
    {
        Sanctum::actingAs($this->adminUser);

        $response = $this->getJson('/api/risiko/progres-opd?tahun=2027');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.meta.periode.tahun_penilaian', 2027)
            ->assertJsonPath('data.summary.total_opd', 5)
            ->assertJsonPath('data.summary.approved_count', 1)
            ->assertJsonPath('data.summary.in_progress_or_review_count', 2)
            ->assertJsonPath('data.summary.revision_count', 1)
            ->assertJsonPath('data.summary.not_started_count', 1)
            ->assertJsonPath('data.summary.average_progress', 57) // round((100+87+13+0+87)/5 = 57.4) = 57
            ->assertJsonPath('data.permissions.can_export', true);

        $items = collect($response->json('data.items'))->keyBy('kode_opd');
        $this->assertCount(5, $items);

        // 15/15 = 100% Approved
        $this->assertSame(100, $items['DPUTR']['progress_percent']);
        $this->assertSame(11, $items['DPUTR']['completed_forms_count']);
        $this->assertSame(4, $items['DPUTR']['approval_stage']);
        $this->assertSame('approved', $items['DPUTR']['progress_category']);

        // 13/15 = 87% In Review + Evaluator assignment
        $this->assertSame(87, $items['DINKES']['progress_percent']);
        $this->assertSame(['Budi Evaluator'], $items['DINKES']['evaluator_names']);
        $this->assertSame('in_review', $items['DINKES']['progress_category']);

        // 2/15 = 13% In Progress
        $this->assertSame(13, $items['BKAD']['progress_percent']);
        $this->assertSame(2, $items['BKAD']['completed_forms_count']);
        $this->assertSame('in_progress', $items['BKAD']['progress_category']);

        // 0/15 = 0% Not Started
        $this->assertSame(0, $items['KEC-CJR']['progress_percent']);
        $this->assertSame('not_started', $items['KEC-CJR']['progress_category']);

        // Revision pill + catatan_auditor surfaced on form 3b
        $this->assertSame('revision', $items['DISDIK']['progress_category']);
        $disdikForm3b = collect($items['DISDIK']['forms'])->firstWhere('code', '3b');
        $this->assertSame('revisi', $disdikForm3b['pill_status']);
        $this->assertSame('Lengkapi uraian dampak risiko 3B', $disdikForm3b['revision_note']);

        // Sorting progress_asc puts 0% first
        $sortedAsc = $this->getJson('/api/risiko/progres-opd?tahun=2027&sort_by=progress_asc');
        $sortedAsc->assertStatus(200)
            ->assertJsonPath('data.items.0.kode_opd', 'KEC-CJR');

        // Filter progress_stage=revision returns DISDIK only
        $revisionRes = $this->getJson('/api/risiko/progres-opd?tahun=2027&progress_stage=revision');
        $revisionRes->assertStatus(200);
        $this->assertCount(1, $revisionRes->json('data.items'));
        $this->assertSame('DISDIK', $revisionRes->json('data.items.0.kode_opd'));

        // Superadmin works too
        Sanctum::actingAs($this->superadminUser);
        $this->getJson('/api/risiko/progres-opd')->assertStatus(200);
    }

    public function test_rbac_blocks_other_roles_by_default_and_regional_leaders_remain_forbidden(): void
    {
        Sanctum::actingAs($this->bapperidaUser);
        $this->getJson('/api/risiko/progres-opd')->assertStatus(403);
        $this->get('/api/risiko/progres-opd/export')->assertStatus(403);

        Sanctum::actingAs($this->bupatiUser);
        $this->getJson('/api/risiko/progres-opd')->assertStatus(403);

        // Grant progres_opd.view dynamically via RBAC
        $bapperidaRole = Role::where('name', 'Bapperida')->firstOrFail();
        $bapperidaRole->givePermissionTo('progres_opd.view');

        Sanctum::actingAs($this->bapperidaUser->fresh());
        $this->getJson('/api/risiko/progres-opd')
            ->assertStatus(200)
            ->assertJsonPath('data.permissions.can_export', false);
        $this->get('/api/risiko/progres-opd/export')->assertStatus(403);
    }

    public function test_administrator_can_export_progres_opd_xlsx(): void
    {
        Sanctum::actingAs($this->adminUser);

        $response = $this->get('/api/risiko/progres-opd/export?tahun=2027');

        $response->assertStatus(200);
        $contentType = (string) $response->headers->get('content-type');
        $this->assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $contentType);

        ob_start();
        $response->sendContent();
        $binary = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $binary);
    }

    private function seed2BAnd2COnly(Opd $opd): array
    {
        $tujuan = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $opd->id,
            'kode_tujuan' => 'T1',
            'tujuan' => 'Tujuan '.$opd->kode,
            'urutan' => 1,
        ]);

        $sasaran = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'opd_id' => $opd->id,
            'kode_sasaran' => 'S1',
            'sasaran' => 'Sasaran '.$opd->kode,
            'urutan' => 1,
        ]);

        $indikator = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'opd_id' => $opd->id,
            'kode_indikator' => 'IKU1',
            'indikator' => 'Indikator '.$opd->kode,
            'jenis' => 'IKU',
            'target' => '100%',
            'urutan' => 1,
        ]);

        $konteks2b = KonteksPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $opd->id,
            'sumber_data_id' => $this->sumberData->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'nama_kepala' => 'Kepala '.$opd->kode,
            'status' => 'ditetapkan',
        ]);
        $konteks2b->sasarans()->attach($sasaran->id);
        $konteks2b->indikators()->attach($indikator->id);

        $konteks2c = KonteksOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $opd->id,
            'status' => 'draft',
        ]);
        KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'jenis' => 'program',
            'kode' => '1',
            'nama' => 'Program '.$opd->kode,
            'urutan' => 1,
        ]);

        return [$sasaran, $indikator];
    }

    private function seedComplete11FormsForOpd(Opd $opd): void
    {
        [$sasaran, $indikator] = $this->seed2BAnd2COnly($opd);

        $doc3b = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'singkatan_opd' => $opd->kode,
        ]);

        $item3b = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $doc3b->id,
            'sasaran_penilaian_id' => $sasaran->id,
            'indikator_penilaian_id' => $indikator->id,
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Risiko Strategis '.$opd->kode,
            'kode_risiko' => 'RSO.27.'.$opd->kode.'.RO.001',
            'sifat_risiko' => 'C',
            'urutan' => 1,
        ]);

        RootCauseAnalysis::create([
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $item3b->id,
            'why_1' => 'Sebab 3B',
            'akar_penyebab' => 'Akar penyebab 3B',
            'jenis_penyebab' => 'Method',
            'kegiatan_pengendalian' => 'Pengendalian 3B',
        ]);

        $doc3c = IdentifikasiRisikoOpdOperasional::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $opd->id,
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'singkatan_opd' => $opd->kode,
            'status' => 'draft',
        ]);

        $item3c = IdentifikasiRisikoOpdOperasionalItem::create([
            'identifikasi_risiko_opd_operasional_id' => $doc3c->id,
            'sub_kegiatan_kustom' => 'Sub Kegiatan '.$opd->kode,
            'probis' => 'Pelaksanaan',
            'kategori_risiko' => 'Risiko Operasional',
            'nomor_urut' => 1,
            'pernyataan_risiko' => 'Risiko Operasional '.$opd->kode,
            'kode_risiko' => 'ROO.27.'.$opd->kode.'.RO.001',
            'pemilik_risiko' => 'Sekretaris',
            'sifat_risiko' => 'C',
            'uraian_dampak' => 'Dampak 3C',
            'pihak_terkena' => 'OPD',
            'urutan' => 1,
        ]);

        RootCauseAnalysis::create([
            'source_type' => '3c',
            'identifikasi_risiko_opd_operasional_item_id' => $item3c->id,
            'why_1' => 'Sebab 3C',
            'akar_penyebab' => 'Akar penyebab 3C',
            'jenis_penyebab' => 'Material',
            'kegiatan_pengendalian' => 'Pengendalian 3C',
        ]);

        foreach ([['risiko_opd_item_id' => $item3b->id], ['risiko_operasional_item_id' => $item3c->id]] as $source) {
            $analisis = AnalisisRisiko::create(array_merge([
                'kriteria_kemungkinan' => 'Frekuensi',
                'inheren_kemungkinan' => 3,
                'kriteria_dampak' => 'Dampak',
                'inheren_dampak' => 4,
                'pengendalian_ada' => false,
                'rencana_tindak' => 'Perbaiki prosedur pengendalian',
                'residual_kriteria_kemungkinan' => 'Frekuensi',
                'residual_kemungkinan' => 2,
                'residual_kriteria_dampak' => 'Dampak',
                'residual_dampak' => 3,
            ], $source));

            TindakPengendalianRisiko::create([
                'analisis_risiko_id' => $analisis->id,
                'celah_pengendalian' => 'Celah',
                'penanggung_jawab' => 'Kabid',
                'target_waktu' => 'TW IV',
                'treated_kemungkinan' => 1,
                'treated_dampak' => 1,
            ]);

            KomunikasiPengendalianRisiko::create([
                'analisis_risiko_id' => $analisis->id,
                'media_komunikasi' => 'Rapat',
                'penyedia_informasi' => 'Operator',
                'penerima_informasi' => 'Kepala OPD',
                'rencana_waktu' => 'TW IV',
            ]);
        }

        StatusFraudRiskAssessmentOpd::create([
            'opd_id' => $opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_nihil' => true,
            'confirmed_by' => $this->adminUser->id,
            'confirmed_at' => now(),
        ]);
    }
}
