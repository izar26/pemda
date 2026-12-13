<?php

declare(strict_types=1);

namespace Tests\Feature\Survei;

class SurveiSimpulanTest extends SurveiTestCase
{
    private function saveCeeDenganSatuTemuan(): void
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

        $this->actingAs($this->operator)->putJson('/api/survei/cee', [
            ...$this->contextPayload(),
            'jawabans' => $jawabans,
        ])->assertOk();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function saveKelemahan(array $items): void
    {
        $this->actingAs($this->operator)->putJson('/api/survei/kelemahan', [
            ...$this->contextPayload(),
            'sumbers' => [
                [
                    'master_sumber_data_id' => $this->sumberLhp->id,
                    'items' => $items,
                ],
            ],
        ])->assertOk();
    }

    public function test_simpulan_dihitung_otomatis_dari_cee_dan_kelemahan(): void
    {
        $this->saveCeeDenganSatuTemuan();
        $this->saveKelemahan([
            ['uraian_kelemahan' => 'Temuan pada sub unsur A.', 'klasifikasi_sub_unsur' => ['A']],
            ['uraian_kelemahan' => 'Temuan pada sub unsur C.', 'klasifikasi_sub_unsur' => ['C']],
        ]);

        $response = $this->actingAs($this->operator)->getJson('/api/survei/simpulan?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]));

        $response->assertOk()
            ->assertJsonMissingPath('data.nama_pemda')
            ->assertJsonPath('data.has_cee', true)
            ->assertJsonPath('data.has_kelemahan', true)
            ->assertJsonPath('data.items.0.sub_unsur', 'A')
            ->assertJsonPath('data.items.0.hasil_reviu_dokumen', 'Kurang Memadai')
            ->assertJsonPath('data.items.0.hasil_survei_persepsi', 'Kurang Memadai')
            ->assertJsonPath('data.items.0.simpulan', 'Kurang Memadai')
            ->assertJsonPath('data.items.1.sub_unsur', 'B')
            ->assertJsonPath('data.items.1.hasil_reviu_dokumen', 'Memadai')
            ->assertJsonPath('data.items.1.hasil_survei_persepsi', 'Memadai')
            ->assertJsonPath('data.items.1.simpulan', 'Memadai')
            ->assertJsonPath('data.items.2.sub_unsur', 'C')
            ->assertJsonPath('data.items.2.hasil_reviu_dokumen', 'Kurang Memadai')
            ->assertJsonPath('data.items.2.hasil_survei_persepsi', 'Memadai')
            ->assertJsonPath('data.items.2.simpulan', 'Kurang Memadai');

        $this->assertStringContainsString('Temuan pada sub unsur A.', (string) $response->json('data.items.0.uraian_reviu_dokumen'));
    }

    public function test_simpulan_null_ketika_sumber_belum_tersedia(): void
    {
        $response = $this->actingAs($this->operator)->getJson('/api/survei/simpulan?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]));

        $response->assertOk()
            ->assertJsonPath('data.has_cee', false)
            ->assertJsonPath('data.has_kelemahan', false)
            ->assertJsonPath('data.items.0.hasil_reviu_dokumen', null)
            ->assertJsonPath('data.items.0.hasil_survei_persepsi', null)
            ->assertJsonPath('data.items.0.simpulan', null);
    }

    public function test_operator_dapat_menyimpan_catatan_dan_penjelasan_simpulan(): void
    {
        $this->saveCeeDenganSatuTemuan();
        $this->saveKelemahan([
            ['uraian_kelemahan' => 'Temuan pada sub unsur A.', 'klasifikasi_sub_unsur' => ['A']],
        ]);

        $response = $this->actingAs($this->operator)->putJson('/api/survei/simpulan', [
            ...$this->contextPayload(),
            'items' => [
                [
                    'sub_unsur' => 'A',
                    'uraian_survei_persepsi' => 'Sebagian responden menilai penegakan integritas belum optimal.',
                    'penjelasan' => 'Perlu penguatan fungsi pengaduan.',
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.items.0.uraian_survei_persepsi', 'Sebagian responden menilai penegakan integritas belum optimal.')
            ->assertJsonPath('data.items.0.penjelasan', 'Perlu penguatan fungsi pengaduan.')
            ->assertJsonPath('data.items.0.simpulan', 'Kurang Memadai');

        $this->assertDatabaseCount('survei_simpulans', 1);
        $this->assertDatabaseCount('survei_simpulan_items', 8);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SURVEI_1C_SAVED',
            'module' => 'Survei 1C',
        ]);
    }

    public function test_sinkronisasi_menghitung_ulang_tanpa_menimpa_catatan_manual(): void
    {
        $this->saveCeeDenganSatuTemuan();
        $this->saveKelemahan([
            ['uraian_kelemahan' => 'Temuan pada sub unsur A.', 'klasifikasi_sub_unsur' => ['A']],
        ]);

        $this->actingAs($this->operator)->putJson('/api/survei/simpulan', [
            ...$this->contextPayload(),
            'items' => [
                [
                    'sub_unsur' => 'A',
                    'uraian_survei_persepsi' => 'Catatan manual A.',
                    'penjelasan' => 'Penjelasan manual A.',
                ],
            ],
        ])->assertOk();

        $this->saveKelemahan([]);

        $sync = $this->actingAs($this->operator)->postJson('/api/survei/simpulan/sinkronisasi', $this->contextPayload());

        $sync->assertOk()
            ->assertJsonPath('data.items.0.hasil_reviu_dokumen', 'Memadai')
            ->assertJsonPath('data.items.0.hasil_survei_persepsi', 'Kurang Memadai')
            ->assertJsonPath('data.items.0.simpulan', 'Kurang Memadai')
            ->assertJsonPath('data.items.0.uraian_survei_persepsi', 'Catatan manual A.')
            ->assertJsonPath('data.items.0.penjelasan', 'Penjelasan manual A.');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SURVEI_1C_SYNCED',
            'module' => 'Survei 1C',
        ]);
    }

    public function test_validasi_menolak_sub_unsur_duplikat(): void
    {
        $response = $this->actingAs($this->operator)->putJson('/api/survei/simpulan', [
            ...$this->contextPayload(),
            'items' => [
                ['sub_unsur' => 'A', 'penjelasan' => 'Pertama.'],
                ['sub_unsur' => 'A', 'penjelasan' => 'Kedua.'],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.sub_unsur']);
    }

    public function test_operator_tidak_dapat_mengakses_opd_lain(): void
    {
        $response = $this->actingAs($this->otherOperator)->getJson('/api/survei/simpulan?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ]));

        $response->assertForbidden();
    }
}
