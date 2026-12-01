<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Master\MasterPemilikRisiko;
use App\Models\Master\MasterPenyebabRisiko;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SeedsRisikoPrerequisites;
use Tests\TestCase;

class MasterPenyebabRisikoDynamicTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRisikoPrerequisites;

    private Opd $opd;

    private PeriodePenilaian $periode;

    private User $superadmin;

    private User $opdUser;

    private SasaranPenilaian $sasaran;

    private IndikatorPenilaian $indikator;

    private KonteksOperasionalItem $subKegiatan;

    private IdentifikasiRisikoOpd $doc3b;

    private IdentifikasiRisikoOpdOperasional $doc3c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Komunikasi dan Informatika',
            'kode' => 'DISKOMINFO',
            'kategori' => 'Dinas',
            'is_active' => true,
        ]);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => '2026',
            'tahun_penilaian' => '2026',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2030-12-31',
            'status' => 'aktif',
        ]);

        $this->superadmin = User::factory()->create();
        $this->superadmin->assignRole('Superadmin');

        $this->opdUser = User::factory()->create(['opd_id' => $this->opd->id]);
        $this->opdUser->assignRole('OPD');

        $auditor = User::factory()->create();
        $auditor->assignRole('Auditor');
        AuditorOpdAssignment::create([
            'opd_id' => $this->opd->id,
            'auditor_id' => $auditor->id,
            'periode_penilaian_id' => $this->periode->id,
            'is_active' => true,
        ]);

        foreach (['Man', 'Method'] as $idx => $nama) {
            MasterPenyebabRisiko::create(['nama' => $nama, 'is_active' => true, 'urutan' => $idx + 1]);
        }
        MasterPemilikRisiko::create(['nama' => 'Kepala Dinas', 'is_active' => true, 'urutan' => 1]);
        $urusan = MasterUrusanPemerintahan::create(['kode' => '2.16', 'nama' => 'Komunikasi dan Informatika', 'is_active' => true, 'urutan' => 1]);
        $sumber = MasterSumberData::create(['kode' => 'RENSTRA', 'nama' => 'Renstra', 'is_active' => true, 'urutan' => 1]);

        $tujuan = TujuanPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'sumber_data_id' => $sumber->id,
            'kode_tujuan' => 'T1',
            'tujuan' => 'Transformasi Digital',
        ]);
        $this->sasaran = SasaranPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'kode_sasaran' => 'S1',
            'sasaran' => 'Layanan SPBE Andal',
        ]);
        $this->indikator = IndikatorPenilaian::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'tujuan_penilaian_id' => $tujuan->id,
            'sasaran_penilaian_id' => $this->sasaran->id,
            'kode_indikator' => 'I1',
            'indikator' => 'Indeks SPBE',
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
        $this->subKegiatan = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks2c->id,
            'jenis' => 'program',
            'kode' => '2.16.01',
            'nama' => 'Pengelolaan Aplikasi',
            'urutan' => 1,
        ]);

        $this->doc3b = IdentifikasiRisikoOpd::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $urusan->id,
            'singkatan_opd' => 'DISKOMINFO',
        ]);
        $this->doc3c = IdentifikasiRisikoOpdOperasional::create([
            'opd_id' => $this->opd->id,
            'periode_penilaian_id' => $this->periode->id,
            'master_urusan_pemerintahan_id' => $urusan->id,
            'singkatan_opd' => 'DISKOMINFO',
        ]);
    }

    public function test_master_penyebab_risiko_drives_options_validation_guards_and_rename_sync(): void
    {
        // 1. Nilai di luar master ditolak 422
        Sanctum::actingAs($this->opdUser);
        $this->postJson("/api/risiko/identifikasi-opd/{$this->doc3b->id}/items", [
            'sasaran_penilaian_id' => $this->sasaran->id,
            'indikator_penilaian_id' => $this->indikator->id,
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Server down',
            'pemilik_risiko' => 'Kepala Dinas',
            'sifat_risiko' => 'C',
            'sumber_risiko' => 'Kategori Tidak Terdaftar',
        ])->assertStatus(422)->assertJsonValidationErrors('sumber_risiko');

        // 2. Superadmin menambah kategori baru di Master Penyebab Risiko -> langsung muncul di 3B, 3C, dan RCA
        Sanctum::actingAs($this->superadmin);
        $createRes = $this->postJson('/api/master/penyebab-risiko', [
            'nama' => 'Regulasi',
            'is_active' => true,
        ])->assertCreated();
        $regulasiId = $createRes->json('data.id');

        Sanctum::actingAs($this->opdUser);
        $this->getJson("/api/risiko/identifikasi-opd/current?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('meta.penyebab_risiko_options', ['Man', 'Method', 'Regulasi']);
        $this->getJson("/api/risiko/identifikasi-operasional/current?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('meta.penyebab_risiko_options', ['Man', 'Method', 'Regulasi']);

        // 3. Simpan 'Regulasi' pada 3B, 3C, dan RCA
        $res3b = $this->postJson("/api/risiko/identifikasi-opd/{$this->doc3b->id}/items", [
            'sasaran_penilaian_id' => $this->sasaran->id,
            'indikator_penilaian_id' => $this->indikator->id,
            'kategori_risiko' => 'Risiko Kepatuhan',
            'pernyataan_risiko' => 'Aturan pusat berubah mendadak',
            'pemilik_risiko' => 'Kepala Dinas',
            'sifat_risiko' => 'UC',
            'sumber_risiko' => 'Regulasi',
        ])->assertCreated();
        $item3bId = $res3b->json('data.id');

        $res3c = $this->postJson("/api/risiko/identifikasi-operasional/{$this->doc3c->id}/items", [
            'operasional_sub_kegiatan_id' => $this->subKegiatan->id,
            'probis' => 'Pelaksanaan',
            'kategori_risiko' => 'Risiko Kepatuhan',
            'pernyataan_risiko' => 'Penyesuaian SOP terlambat',
            'pemilik_risiko' => 'Kepala Dinas',
            'sifat_risiko' => 'C',
            'sumber_risiko' => 'Regulasi',
        ])->assertCreated();
        $item3cId = $res3c->json('data.id');

        $rca3b = RootCauseAnalysis::where('identifikasi_risiko_opd_item_id', $item3bId)->firstOrFail();
        $this->putJson("/api/risiko/rca/{$rca3b->id}", [
            'why_1' => 'Perubahan regulasi mendadak',
            'jenis_penyebab' => 'Regulasi',
        ])->assertOk()->assertJsonPath('data.jenis_penyebab', 'Regulasi');

        $this->getJson("/api/risiko/rca?opd_id={$this->opd->id}&periode_penilaian_id={$this->periode->id}")
            ->assertOk()
            ->assertJsonPath('meta.penyebab_risiko_options', ['Man', 'Method', 'Regulasi']);

        // 4. Penonaktifan & penghapusan master yang masih dipakai di periode aktif diblokir 422
        Sanctum::actingAs($this->superadmin);
        $this->patchJson("/api/master/penyebab-risiko/{$regulasiId}/toggle")
            ->assertStatus(422);
        $this->deleteJson("/api/master/penyebab-risiko/{$regulasiId}")
            ->assertStatus(422);

        // 5. Rename di Master Data menyinkronkan string sumber_risiko (3B/3C) & jenis_penyebab (RCA)
        $this->putJson("/api/master/penyebab-risiko/{$regulasiId}", [
            'nama' => 'Regulasi Eksternal',
        ])->assertOk();

        $this->assertDatabaseHas('identifikasi_risiko_opd_items', [
            'id' => $item3bId,
            'sumber_risiko' => 'Regulasi Eksternal',
        ]);
        $this->assertDatabaseHas('identifikasi_risiko_opd_operasional_items', [
            'id' => $item3cId,
            'sumber_risiko' => 'Regulasi Eksternal',
        ]);
        $this->assertDatabaseHas('root_cause_analyses', [
            'id' => $rca3b->id,
            'jenis_penyebab' => 'Regulasi Eksternal',
        ]);

        // 6. Data historis yang master-nya dinonaktifkan tetap dapat diedit bila field sumber tidak diubah
        $legacyMaster = MasterPenyebabRisiko::create(['nama' => 'Legacy Factor', 'is_active' => false, 'urutan' => 99]);
        $this->assertFalse($legacyMaster->is_active);
        IdentifikasiRisikoOpdItem::whereKey($item3bId)->update(['sumber_risiko' => 'Legacy Factor']);

        Sanctum::actingAs($this->opdUser);
        $this->putJson("/api/risiko/identifikasi-opd/{$this->doc3b->id}/items/{$item3bId}", [
            'sasaran_penilaian_id' => $this->sasaran->id,
            'indikator_penilaian_id' => $this->indikator->id,
            'kategori_risiko' => 'Risiko Kepatuhan',
            'pernyataan_risiko' => 'Pernyataan diperbarui tanpa ganti sumber lama',
            'pemilik_risiko' => 'Kepala Dinas',
            'sifat_risiko' => 'UC',
            'sumber_risiko' => 'Legacy Factor',
        ])->assertOk();
    }
}
