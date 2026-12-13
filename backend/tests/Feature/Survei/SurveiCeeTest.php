<?php

declare(strict_types=1);

namespace Tests\Feature\Survei;

use App\Models\AuditLog;

class SurveiCeeTest extends SurveiTestCase
{
    public function test_operator_dapat_menyimpan_dan_melihat_cee(): void
    {
        $response = $this->actingAs($this->operator)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => $this->ceeJawabans(3),
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('data.nama_pemda')
            ->assertJsonPath('data.jawabans.0.modus', 3)
            ->assertJsonPath('data.jawabans.0.hasil', 'Memadai');

        $this->assertDatabaseCount('survei_cees', 1);
        $this->assertDatabaseCount('survei_cee_jawabans', 37);

        $summary = collect($response->json('data.summary'));
        $this->assertCount(8, $summary);
        $this->assertTrue($summary->every(fn (array $row): bool => $row['hasil'] === 'Memadai'));

        $show = $this->actingAs($this->operator)->getJson('/api/survei/cee?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]));

        $show->assertOk()
            ->assertJsonPath('data.id', $response->json('data.id'))
            ->assertJsonCount(37, 'data.jawabans');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SURVEI_1A_SAVED',
            'module' => 'Survei 1A',
        ]);
        $this->assertTrue(AuditLog::where('action', 'SURVEI_1A_SAVED')->exists());
    }

    public function test_modus_seri_memilih_nilai_pertama_seperti_excel(): void
    {
        $jawabans = $this->ceeJawabans(3);
        $jawabans[0] = [
            'nomor' => 1,
            'r1' => 3,
            'r2' => 2,
            'r3' => 2,
            'r4' => 3,
            'r5' => 3,
            'r6' => 2,
        ];

        $response = $this->actingAs($this->operator)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => $jawabans,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.jawabans.0.modus', 3)
            ->assertJsonPath('data.jawabans.0.hasil', 'Memadai');
    }

    public function test_jawaban_belum_lengkap_tidak_menghasilkan_modus(): void
    {
        $response = $this->actingAs($this->operator)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => [
                ['nomor' => 1, 'r1' => 3, 'r2' => 3, 'r3' => 3],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.jawabans.0.modus', null)
            ->assertJsonPath('data.jawabans.0.hasil', null);

        $summary = collect($response->json('data.summary'));
        $this->assertSame('Belum Lengkap', $summary->firstWhere('kode', 'A')['hasil']);
    }

    public function test_sub_unsur_tidak_memadai_jika_salah_satu_pertanyaan_tidak_memadai(): void
    {
        $jawabans = $this->ceeJawabans(3);
        $jawabans[0] = [
            'nomor' => 1,
            'r1' => 2,
            'r2' => 2,
            'r3' => 2,
            'r4' => 2,
            'r5' => 2,
            'r6' => 2,
        ];

        $response = $this->actingAs($this->operator)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => $jawabans,
        ]);

        $summary = collect($response->assertOk()->json('data.summary'));

        $this->assertSame('Tidak Memadai', $summary->firstWhere('kode', 'A')['hasil']);
        $this->assertSame('Memadai', $summary->firstWhere('kode', 'B')['hasil']);
    }

    public function test_validasi_menolak_skor_di_luar_rentang_dan_nomor_duplikat(): void
    {
        $response = $this->actingAs($this->operator)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => [
                ['nomor' => 1, 'r1' => 5, 'r2' => 1, 'r3' => 1, 'r4' => 1, 'r5' => 1, 'r6' => 1],
                ['nomor' => 1, 'r1' => 1, 'r2' => 1, 'r3' => 1, 'r4' => 1, 'r5' => 1, 'r6' => 1],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['jawabans.0.r1', 'jawabans.1.nomor']);
    }

    public function test_operator_tidak_dapat_mengakses_opd_lain(): void
    {
        $response = $this->actingAs($this->operator)->getJson('/api/survei/cee?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->otherOpd->id,
        ]));

        $response->assertForbidden();
    }

    public function test_superadmin_dapat_mengakses_semua_opd(): void
    {
        $response = $this->actingAs($this->superadmin)->getJson('/api/survei/cee?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->otherOpd->id,
        ]));

        $response->assertOk()->assertJsonPath('data.opd.id', $this->otherOpd->id);
    }

    public function test_pimpinan_daerah_ditolak_mengakses_survei(): void
    {
        $response = $this->actingAs($this->regionalLeader)->getJson('/api/survei/cee?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
        ]));

        $response->assertForbidden();
    }

    public function test_kepala_opd_dapat_menyimpan_tetapi_tidak_dapat_menghapus(): void
    {
        $save = $this->actingAs($this->kepalaOpd)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => $this->ceeJawabans(3),
        ]);
        $save->assertOk();

        $delete = $this->actingAs($this->kepalaOpd)->deleteJson('/api/survei/cee', $this->contextPayload());
        $delete->assertForbidden();

        $this->assertDatabaseCount('survei_cees', 1);
    }

    public function test_operator_dapat_menghapus_cee_dan_tercatat_di_audit(): void
    {
        $this->actingAs($this->operator)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => $this->ceeJawabans(3),
        ])->assertOk();

        $this->actingAs($this->operator)
            ->deleteJson('/api/survei/cee', $this->contextPayload())
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertDatabaseCount('survei_cees', 0);
        $this->assertDatabaseCount('survei_cee_jawabans', 0);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SURVEI_1A_DELETED',
            'module' => 'Survei 1A',
        ]);
    }
}
