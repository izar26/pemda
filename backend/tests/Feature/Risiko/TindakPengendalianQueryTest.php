<?php

declare(strict_types=1);

namespace Tests\Feature\Risiko;

use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\User;
use App\Services\Risiko\TindakPengendalianService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsRisikoPrerequisites;
use Tests\TestCase;

class TindakPengendalianQueryTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRisikoPrerequisites;

    public function test_hanya_analisis_lengkap_di_atas_ambang_dari_kedua_sumber_yang_prioritas(): void
    {
        $opd = Opd::create(['nama' => 'Dinas', 'kode' => 'DIN', 'kategori' => 'Dinas', 'is_active' => true]);
        $periode = PeriodePenilaian::create(['nama_periode' => '2026', 'tahun_penilaian' => '2026', 'tahun_mulai' => 2026, 'tahun_akhir' => 2030, 'tanggal_mulai' => '2026-01-01', 'tanggal_akhir' => '2030-12-31', 'status' => 'aktif']);
        $strategis = IdentifikasiRisikoOpd::create(['opd_id' => $opd->id, 'periode_penilaian_id' => $periode->id]);
        $operasional = IdentifikasiRisikoOpdOperasional::create(['opd_id' => $opd->id, 'periode_penilaian_id' => $periode->id]);
        $a = IdentifikasiRisikoOpdItem::create(['identifikasi_risiko_opd_id' => $strategis->id, 'kategori_risiko' => 'Risiko Strategis', 'pernyataan_risiko' => 'A', 'kode_risiko' => 'A']);
        $b = IdentifikasiRisikoOpdOperasionalItem::create(['identifikasi_risiko_opd_operasional_id' => $operasional->id, 'pernyataan_risiko' => 'B', 'kode_risiko' => 'B']);
        $c = IdentifikasiRisikoOpdItem::create(['identifikasi_risiko_opd_id' => $strategis->id, 'kategori_risiko' => 'Risiko Strategis', 'pernyataan_risiko' => 'C', 'kode_risiko' => 'C']);
        $common = ['kriteria_kemungkinan' => 'Frekuensi', 'kriteria_dampak' => 'Kinerja', 'inheren_kemungkinan' => 1, 'inheren_dampak' => 1, 'residual_kriteria_kemungkinan' => 'Frekuensi', 'residual_kriteria_dampak' => 'Kinerja', 'pengendalian_ada' => false];
        AnalisisRisiko::create($common + ['risiko_opd_item_id' => $a->id, 'residual_kemungkinan' => 1, 'residual_dampak' => 5]);
        AnalisisRisiko::create($common + ['risiko_operasional_item_id' => $b->id, 'residual_kemungkinan' => 1, 'residual_dampak' => 5]);
        AnalisisRisiko::create($common + ['risiko_opd_item_id' => $c->id, 'residual_kemungkinan' => 5, 'residual_dampak' => 1]);

        $rows = app(TindakPengendalianService::class)->query((string) $opd->id, (string) $periode->id)->get();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $rows->pluck('id')->all());
        $this->assertEqualsCanonicalizing(['3b', '3c'], $rows->pluck('source')->all());
    }

    public function test_penanggung_jawab_rtp_dapat_diubah_dari_pemilik_risiko_awal(): void
    {
        $this->seed(RbacSeeder::class);
        $opd = Opd::create(['nama' => 'Dinas Kesehatan', 'kode' => 'DINKES', 'kategori' => 'Dinas', 'is_active' => true]);
        $periode = PeriodePenilaian::create(['nama_periode' => '2026', 'tahun_penilaian' => '2026', 'tahun_mulai' => 2026, 'tahun_akhir' => 2030, 'tanggal_mulai' => '2026-01-01', 'tanggal_akhir' => '2030-12-31', 'status' => 'aktif']);
        $user = User::factory()->create(['opd_id' => $opd->id]);
        $user->assignRole('OPD');
        $auditor = User::factory()->create();
        $auditor->assignRole('Auditor');
        AuditorOpdAssignment::create([
            'opd_id' => $opd->id,
            'auditor_id' => $auditor->id,
            'periode_penilaian_id' => $periode->id,
            'is_active' => true,
        ]);

        $strategis = IdentifikasiRisikoOpd::create(['opd_id' => $opd->id, 'periode_penilaian_id' => $periode->id]);
        $item = IdentifikasiRisikoOpdItem::create([
            'identifikasi_risiko_opd_id' => $strategis->id,
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Stunting meningkat',
            'kode_risiko' => 'RSO.01',
            'pemilik_risiko' => 'Kepala SKPD',
        ]);
        AnalisisRisiko::create([
            'risiko_opd_item_id' => $item->id,
            'kriteria_kemungkinan' => 'Frekuensi',
            'kriteria_dampak' => 'Kinerja',
            'inheren_kemungkinan' => 3,
            'inheren_dampak' => 4,
            'residual_kriteria_kemungkinan' => 'Frekuensi',
            'residual_kriteria_dampak' => 'Kinerja',
            'residual_kemungkinan' => 3,
            'residual_dampak' => 4,
            'pengendalian_ada' => false,
        ]);

        $saved = app(TindakPengendalianService::class);
        $this->seedPrerequisitesBefore((string) $opd->id, (string) $periode->id, '6');

        $saved = $saved->save('3b', (string) $item->id, [
            'celah_pengendalian' => 'Koordinasi lintas bidang kurang',
            'rencana_tindak' => 'Pembentukan tim teknis bidang',
            'penanggung_jawab' => 'Kepala Bidang Kesehatan Masyarakat',
            'target_waktu' => 'Triwulan II 2026',
            'treated_kemungkinan' => 2,
            'treated_dampak' => 2,
        ], $user);

        $this->assertSame('Kepala SKPD', $saved->pemilik_risiko);
        $this->assertSame('Kepala Bidang Kesehatan Masyarakat', $saved->penanggung_jawab);
    }
}
