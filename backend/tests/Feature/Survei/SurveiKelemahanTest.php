<?php

declare(strict_types=1);

namespace Tests\Feature\Survei;

use App\Models\Master\MasterSumberData;
use Illuminate\Support\Str;

class SurveiKelemahanTest extends SurveiTestCase
{
    public function test_operator_dapat_menyimpan_grup_sumber_dan_uraian_kelemahan(): void
    {
        $response = $this->actingAs($this->operator)->putJson('/api/survei/kelemahan', [
            ...$this->contextPayload(),
            'master_urusan_pemerintahan_id' => $this->urusan->id,
            'sumbers' => [
                [
                    'master_sumber_data_id' => $this->sumberLhp->id,
                    'items' => [
                        [
                            'uraian_kelemahan' => 'Belum ada fungsi pengaduan pelanggaran kode etik.',
                            'klasifikasi_sub_unsur' => ['A'],
                        ],
                        [
                            'uraian_kelemahan' => 'Pendelegasian wewenang belum direviu secara periodik.',
                            'klasifikasi_sub_unsur' => ['E', 'G'],
                        ],
                    ],
                ],
                [
                    'master_sumber_data_id' => $this->sumberMedia->id,
                    'items' => [
                        [
                            'uraian_kelemahan' => 'Pemberitaan terkait keterlambatan pelayanan.',
                            'klasifikasi_sub_unsur' => ['H'],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('data.nama_pemda')
            ->assertJsonPath('data.master_urusan_pemerintahan_id', $this->urusan->id)
            ->assertJsonPath('data.urusan_pemerintahan.nama', $this->urusan->nama)
            ->assertJsonCount(2, 'data.sumbers')
            ->assertJsonPath('data.sumbers.0.master_sumber_data_id', $this->sumberLhp->id)
            ->assertJsonPath('data.sumbers.0.nama_sumber', $this->sumberLhp->nama)
            ->assertJsonPath('data.sumbers.0.items.1.klasifikasi_sub_unsur', ['E', 'G'])
            ->assertJsonPath('data.total_items', 3);

        $this->assertDatabaseCount('survei_kelemahans', 1);
        $this->assertDatabaseCount('survei_kelemahan_sumbers', 2);
        $this->assertDatabaseCount('survei_kelemahan_items', 3);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SURVEI_1B_SAVED',
            'module' => 'Survei 1B',
        ]);
    }

    public function test_menyimpan_ulang_mengganti_seluruh_grup_sumber(): void
    {
        $payload = [
            ...$this->contextPayload(),
            'sumbers' => [
                [
                    'master_sumber_data_id' => $this->sumberMedia->id,
                    'items' => [
                        ['uraian_kelemahan' => 'Temuan awal.', 'klasifikasi_sub_unsur' => ['A']],
                    ],
                ],
            ],
        ];

        $this->actingAs($this->operator)->putJson('/api/survei/kelemahan', $payload)->assertOk();

        $this->actingAs($this->operator)->putJson('/api/survei/kelemahan', [
            ...$this->contextPayload(),
            'sumbers' => [
                [
                    'master_sumber_data_id' => $this->sumberInspektur->id,
                    'items' => [
                        ['uraian_kelemahan' => 'Temuan pengganti.', 'klasifikasi_sub_unsur' => ['D']],
                        ['uraian_kelemahan' => 'Temuan tambahan.', 'klasifikasi_sub_unsur' => ['B']],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('data.total_items', 2);

        $this->assertDatabaseCount('survei_kelemahan_sumbers', 1);
        $this->assertDatabaseCount('survei_kelemahan_items', 2);
        $this->assertDatabaseHas('survei_kelemahan_sumbers', [
            'master_sumber_data_id' => $this->sumberInspektur->id,
            'nama_sumber' => $this->sumberInspektur->nama,
        ]);
        $this->assertDatabaseMissing('survei_kelemahan_sumbers', [
            'master_sumber_data_id' => $this->sumberMedia->id,
        ]);
    }

    public function test_validasi_menolak_klasifikasi_sub_unsur_tidak_dikenal(): void
    {
        $response = $this->actingAs($this->operator)->putJson('/api/survei/kelemahan', [
            ...$this->contextPayload(),
            'sumbers' => [
                [
                    'master_sumber_data_id' => $this->sumberMedia->id,
                    'items' => [
                        ['uraian_kelemahan' => 'Temuan.', 'klasifikasi_sub_unsur' => ['Z']],
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sumbers.0.items.0.klasifikasi_sub_unsur.0']);
    }

    public function test_validasi_menolak_master_urusan_dan_sumber_tidak_valid_atau_nonaktif(): void
    {
        $inactiveSumber = MasterSumberData::create([
            'nama' => 'Sumber Nonaktif',
            'urutan' => 99,
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->operator)->putJson('/api/survei/kelemahan', [
            ...$this->contextPayload(),
            'master_urusan_pemerintahan_id' => (string) Str::uuid(),
            'sumbers' => [
                [
                    'master_sumber_data_id' => $inactiveSumber->id,
                    'items' => [
                        ['uraian_kelemahan' => 'Temuan.', 'klasifikasi_sub_unsur' => ['A']],
                    ],
                ],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'master_urusan_pemerintahan_id',
                'sumbers.0.master_sumber_data_id',
            ]);
    }

    public function test_operator_tidak_dapat_mengakses_opd_lain(): void
    {
        $response = $this->actingAs($this->otherOperator)->putJson('/api/survei/kelemahan', [
            ...$this->contextPayload(),
            'sumbers' => [],
        ]);

        $response->assertForbidden();
    }

    public function test_pimpinan_daerah_ditolak_mengakses_kelemahan(): void
    {
        $response = $this->actingAs($this->regionalLeader)->getJson('/api/survei/kelemahan?'.http_build_query([
            'periode_penilaian_id' => $this->periode->id,
        ]));

        $response->assertForbidden();
    }
}
