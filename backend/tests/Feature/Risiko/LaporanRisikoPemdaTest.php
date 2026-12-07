<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterUnsurSpip;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LaporanRisikoPemdaTest extends TestCase
{
    use RefreshDatabase;

    private Opd $opdA;

    private Opd $opdB;

    private PeriodePenilaian $periode;

    private MasterSubUnsurSpip $subUnsur;

    private User $bapperidaUser;

    private User $superadminUser;

    private User $operatorOpdUser;

    private User $bupatiUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(SystemSettingSeeder::class);

        SystemSetting::where('key', 'instance_name')->update([
            'value' => 'Pemerintah Kabupaten Cianjur',
        ]);

        $this->opdA = Opd::create([
            'nama' => 'Dinas Pekerjaan Umum dan Tata Ruang',
            'kode' => 'DPUTR',
            'kategori' => 'Dinas',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->opdB = Opd::create([
            'nama' => 'Dinas Kesehatan',
            'kode' => 'DINKES',
            'kategori' => 'Dinas',
            'is_active' => true,
            'urutan' => 2,
        ]);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026-2030',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2027,
            'tanggal_mulai' => '2027-01-01',
            'tanggal_akhir' => '2027-12-31',
            'status' => 'aktif',
        ]);

        $urusan = MasterUrusanPemerintahan::create([
            'kode' => '1.03',
            'nama' => 'Pekerjaan Umum dan Penataan Ruang',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $unsur = MasterUnsurSpip::create([
            'nomor' => '2',
            'nama' => 'Penilaian Risiko',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $this->subUnsur = MasterSubUnsurSpip::create([
            'unsur_spip_id' => $unsur->id,
            'kode' => '2.1',
            'nama' => 'Penilaian Risiko Pengendalian',
            'is_active' => true,
            'urutan' => 1,
        ]);

        $tujuanA = TujuanPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdA->id,
            'kode_tujuan' => 'T1',
            'tujuan' => 'Infrastruktur Berkualitas',
            'urutan' => 1,
        ]);

        $sasaranA = SasaranPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanA->id,
            'opd_id' => $this->opdA->id,
            'kode_sasaran' => 'S1',
            'sasaran' => 'Meningkatnya Kemantapan Jalan Kabupaten',
            'urutan' => 1,
        ]);

        $indikatorA = IndikatorPenilaian::create([
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuanA->id,
            'sasaran_penilaian_id' => $sasaranA->id,
            'opd_id' => $this->opdA->id,
            'kode_indikator' => 'IKU1',
            'indikator' => 'Persentase Jalan Kondisi Mantap',
            'jenis' => 'IKU',
            'satuan' => '%',
            'target' => '85%',
            'urutan' => 1,
        ]);

        $docA = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdA->id,
            'master_urusan_pemerintahan_id' => $urusan->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'singkatan_opd' => 'DPUTR',
        ]);

        $itemA = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $docA->id,
            'sasaran_penilaian_id' => $sasaranA->id,
            'indikator_penilaian_id' => $indikatorA->id,
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Keterlambatan lelang proyek perbaikan jalan',
            'kode_risiko' => 'RSO.27.DPUTR.RO.001',
            'pemilik_risiko' => 'Kepala DPUTR',
            'uraian_sebab' => 'Sebab bawaan 3B',
            'sumber_risiko' => 'Internal',
            'sifat_risiko' => 'C',
            'uraian_dampak' => 'Target kemantapan jalan meleset',
            'pihak_terkena' => 'Masyarakat pengguna jalan',
            'urutan' => 1,
        ]);

        RootCauseAnalysis::create([
            'source_type' => '3b',
            'identifikasi_risiko_opd_item_id' => $itemA->id,
            'why_1' => 'Perencanaan dokumen lelang terlambat',
            'akar_penyebab' => 'Keterlambatan penyusunan HPS dan dokumen teknis',
            'jenis_penyebab' => 'Method',
            'kegiatan_pengendalian' => 'Pendampingan PBJ sejak triwulan I',
        ]);

        AnalisisRisiko::create([
            'risiko_opd_item_id' => $itemA->id,
            'kriteria_kemungkinan' => 'Frekuensi',
            'inheren_kemungkinan' => 4,
            'kriteria_dampak' => 'Operasional',
            'inheren_dampak' => 4,
            'pengendalian_ada' => true,
            'pengendalian_uraian' => 'Reviu dokumen PBJ oleh PPK dan UKPBJ',
            'sub_unsur_spip_id' => $this->subUnsur->id,
            'pengendalian_memadai' => true,
            'residual_kriteria_kemungkinan' => 'Frekuensi',
            'residual_kemungkinan' => 2,
            'residual_kriteria_dampak' => 'Operasional',
            'residual_dampak' => 3,
        ]);

        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opdA->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_APPROVED,
            'current_tier' => PengajuanPenilaianRisiko::TIER_COMPLETED,
            'approved_at' => now(),
        ]);

        $docB = IdentifikasiRisikoOpd::create([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opdB->id,
            'master_urusan_pemerintahan_id' => $urusan->id,
            'nama_pemda' => 'Pemerintah Kabupaten Cianjur',
            'singkatan_opd' => 'DINKES',
        ]);

        IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $docB->id,
            'sasaran_kustom' => 'Menurunnya Angka Stunting Daerah',
            'indikator_kustom' => 'Prevalensi Stunting Balita',
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Distribusi PMT tidak tepat sasaran',
            'kode_risiko' => 'RSO.27.DINKES.RS.001',
            'pemilik_risiko' => 'Kepala Dinkes',
            'uraian_sebab' => 'Validasi data posyandu belum seragam',
            'sumber_risiko' => 'Internal & Masyarakat',
            'sifat_risiko' => 'UC',
            'uraian_dampak' => 'Prevalensi stunting stagnan',
            'pihak_terkena' => 'Balita rentan & Pemda',
            'urutan' => 1,
        ]);

        PengajuanPenilaianRisiko::create([
            'opd_id' => $this->opdB->id,
            'periode_penilaian_id' => $this->periode->id,
            'status' => PengajuanPenilaianRisiko::STATUS_DRAFT,
            'current_tier' => PengajuanPenilaianRisiko::TIER_OPERATOR,
        ]);

        $this->bapperidaUser = User::factory()->create(['jabatan' => 'Analis Perencanaan', 'opd_id' => null]);
        $this->bapperidaUser->assignRole('Bapperida');

        $this->superadminUser = User::factory()->create(['jabatan' => 'Superadmin', 'opd_id' => null]);
        $this->superadminUser->assignRole('Superadmin');

        $this->operatorOpdUser = User::factory()->create(['jabatan' => 'Operator', 'opd_id' => $this->opdA->id]);
        $this->operatorOpdUser->assignRole('Operator OPD');

        $this->bupatiUser = User::factory()->create(['jabatan' => 'Bupati', 'opd_id' => null]);
        $this->bupatiUser->assignRole('Executive');
    }

    public function test_bapperida_and_superadmin_can_view_and_filter_consolidated_cross_opd_report(): void
    {
        Sanctum::actingAs($this->bapperidaUser);

        $response = $this->getJson('/api/risiko/laporan-seluruh-opd?tahun=2027');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.meta.nama_pemda', 'Pemerintah Kabupaten Cianjur')
            ->assertJsonPath('data.meta.periode.tahun_penilaian', 2027)
            ->assertJsonPath('data.meta.periode.tahun_kode', '27')
            ->assertJsonPath('data.meta.periode.rentang_tahun', '2026 - 2030')
            ->assertJsonPath('data.summary.total_risiko', 2)
            ->assertJsonPath('data.summary.total_opd', 2)
            ->assertJsonPath('data.summary.opd_approved', 1)
            ->assertJsonPath('data.summary.sudah_dianalisis', 1)
            ->assertJsonPath('data.permissions.can_export', true);

        $items = $response->json('data.items');
        $this->assertCount(2, $items);

        // Item 1 (DPUTR - approved + RCA + Form 4)
        $this->assertSame('Dinas Pekerjaan Umum dan Tata Ruang', $items[0]['skpd_pengampu']);
        $this->assertSame('RSO.27.DPUTR.RO.001', $items[0]['kode_risiko']);
        $this->assertSame('Keterlambatan penyusunan HPS dan dokumen teknis', $items[0]['sebab_uraian']);
        $this->assertSame('Method', $items[0]['sebab_sumber']);
        $this->assertSame('Ada', $items[0]['existing_control']['ada_label']);
        $this->assertSame('Penilaian Risiko Pengendalian', $items[0]['existing_control']['sub_unsur_spip']);
        $this->assertSame('Memadai', $items[0]['existing_control']['memadai_label']);
        $this->assertSame('12 (Sedang)', $items[0]['nilai_risiko_residu']['display']);

        // Item 2 (DINKES - draft + belum ada Form 4)
        $this->assertSame('Dinas Kesehatan', $items[1]['skpd_pengampu']);
        $this->assertSame('RSO.27.DINKES.RS.001', $items[1]['kode_risiko']);
        $this->assertSame('Validasi data posyandu belum seragam', $items[1]['sebab_uraian']);
        $this->assertSame('-', $items[1]['nilai_risiko_residu']['display']);

        // Filter audit_status = approved
        $approvedRes = $this->getJson('/api/risiko/laporan-seluruh-opd?tahun=2027&audit_status=approved');
        $approvedRes->assertStatus(200)
            ->assertJsonPath('data.summary.total_risiko', 1)
            ->assertJsonPath('data.items.0.kode_risiko', 'RSO.27.DPUTR.RO.001');

        // Filter search + kategori_risiko
        $searchRes = $this->getJson('/api/risiko/laporan-seluruh-opd?tahun=2027&kategori_risiko=Risiko%20Strategis&search=stunting');
        $searchRes->assertStatus(200)
            ->assertJsonPath('data.summary.total_risiko', 1)
            ->assertJsonPath('data.items.0.kode_risiko', 'RSO.27.DINKES.RS.001');

        // Superadmin can also access
        Sanctum::actingAs($this->superadminUser);
        $this->getJson('/api/risiko/laporan-seluruh-opd?tahun=2027')->assertStatus(200);
    }

    public function test_kategori_options_are_deduplicated_when_multiple_items_share_the_same_category(): void
    {
        $docA = IdentifikasiRisikoOpd::where('opd_id', $this->opdA->id)->firstOrFail();
        IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $docA->id,
            'sasaran_kustom' => 'Sasaran Tambahan',
            'indikator_kustom' => 'Indikator Tambahan',
            'kategori_risiko' => 'Risiko Strategis ',
            'pernyataan_risiko' => 'Risiko kedua dengan kategori sama',
            'kode_risiko' => 'RSO.27.DPUTR.RS.002',
            'sifat_risiko' => 'C',
            'urutan' => 2,
        ]);

        Sanctum::actingAs($this->bapperidaUser);
        $response = $this->getJson('/api/risiko/laporan-seluruh-opd?tahun=2027');

        $response->assertStatus(200);
        $this->assertSame(
            ['Risiko Operasional', 'Risiko Strategis'],
            $response->json('data.meta.kategori_options')
        );
    }

    public function test_unauthorized_roles_and_regional_leaders_are_forbidden_and_dynamic_rbac_grant_works(): void
    {
        Sanctum::actingAs($this->operatorOpdUser);
        $this->getJson('/api/risiko/laporan-seluruh-opd')->assertStatus(403);
        $this->get('/api/risiko/laporan-seluruh-opd/export')->assertStatus(403);

        Sanctum::actingAs($this->bupatiUser);
        $this->getJson('/api/risiko/laporan-seluruh-opd')->assertStatus(403);

        // Role lain dapat diaktifkan secara dinamis melalui Manajemen Hak Akses (RBAC)
        $pengawasUser = User::factory()->create(['jabatan' => 'Pengawas', 'opd_id' => null]);
        $pengawasUser->assignRole('Koordinator Pengawas');
        Sanctum::actingAs($pengawasUser);
        $this->getJson('/api/risiko/laporan-seluruh-opd')->assertStatus(403);

        $rolePengawas = Role::where('name', 'Koordinator Pengawas')->firstOrFail();
        $rolePengawas->givePermissionTo('laporan_risiko_pemda.view');

        Sanctum::actingAs($pengawasUser->fresh());
        $this->getJson('/api/risiko/laporan-seluruh-opd')
            ->assertStatus(200)
            ->assertJsonPath('data.permissions.can_export', false);
    }

    public function test_bapperida_can_export_multi_header_xlsx_even_when_draft_opd_included(): void
    {
        Sanctum::actingAs($this->bapperidaUser);

        $response = $this->get('/api/risiko/laporan-seluruh-opd/export?tahun=2027');

        $response->assertStatus(200);
        $contentType = (string) $response->headers->get('content-type');
        $this->assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $contentType);
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString('Laporan_Risiko_Seluruh_OPD_2027', $disposition);

        ob_start();
        $response->sendContent();
        $binary = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $binary);
    }
}
