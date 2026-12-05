<?php

declare(strict_types=1);

namespace App\Services\Testing;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

class LiveApiScenarioRunner
{
    private string $baseUrl = 'http://127.0.0.1:8000';

    /** @var array<string, string> */
    private array $tokens = [];

    /** @var array<string, mixed> */
    private array $sandbox = [];

    /** @var array<string, mixed> */
    private array $state = [];

    /** @var callable|null */
    private $logger = null;

    /**
     * Execute full S0-S6 fail-fast API scenarios against the live HTTP server.
     *
     * @param  array<string, mixed>  $sandbox
     */
    public function run(
        string $baseUrl,
        array $sandbox,
        bool $viaLogin = false,
        ?callable $logger = null
    ): int {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->sandbox = $sandbox;
        $this->tokens = $sandbox['tokens'] ?? [];
        $this->logger = $logger;
        $this->state = [];

        $assertions = 0;

        if ($viaLogin) {
            $assertions += $this->authenticateViaLoginEndpoint($sandbox['credentials'] ?? []);
        }

        $assertions += $this->runS0SmokeAndGuards();
        $assertions += $this->runS1Perencanaan();
        $assertions += $this->runS2Konteks2B2C();
        $assertions += $this->runS3IdentifikasiToFra();
        $assertions += $this->runS4PengajuanReview4Tier();
        $assertions += $this->runS4bPostApprovalMonitoring();
        $assertions += $this->runS5LaporanRisikoOpd();
        $assertions += $this->runS6LaporanIku();
        $assertions += $this->runS7DashboardAndPeriodeChecks();

        return $assertions;
    }

    private function authenticateViaLoginEndpoint(array $credentials): int
    {
        $count = 0;
        foreach ($credentials as $roleKey => $cred) {
            $resp = $this->http(null)->post('/api/auth/login', [
                'identifier' => $cred['identifier'],
                'password' => $cred['password'],
            ]);
            $this->assertStatus($resp, 200, "Login via HTTP for {$roleKey}");
            $token = (string) $resp->json('token');
            $this->assertTrue($token !== '', "Login {$roleKey} returned Bearer token");
            $this->tokens[$roleKey] = $token;
            $count += 2;
        }
        $this->log('AUTH', 'Authenticated all QA roles via POST /api/auth/login');

        return $count;
    }

    private function runS0SmokeAndGuards(): int
    {
        $ping = $this->http(null)->get('/api/ping');
        $this->assertStatus($ping, 200, 'S0: GET /api/ping');
        $this->assertTrue($ping->json('status') === 'success', 'S0: /api/ping returns success');

        $config = $this->http(null)->get('/api/public/app-config');
        $this->assertStatus($config, 200, 'S0: GET /api/public/app-config');

        $opds = $this->http(null)->get('/api/opds');
        $this->assertStatus($opds, 200, 'S0: GET /api/opds');

        foreach (['/api/auth/me', '/api/perencanaan/tujuan', '/api/risiko/laporan/2b', '/api/risiko/laporan-iku'] as $guarded) {
            $unauth = $this->http(null)->get($guarded);
            $this->assertStatus($unauth, 401, "S0: Unauthenticated {$guarded} must be 401");
        }

        $removed3a = $this->call('superadmin', 'GET', '/api/risiko/laporan/3a', [], [404]);
        $this->assertStatus($removed3a, 404, 'S0: Form 3A report endpoint removed (404)');

        $removedDashExport = $this->call('superadmin', 'GET', '/api/dashboard/export', [], [404]);
        $this->assertStatus($removedDashExport, 404, 'S0: Dummy dashboard export endpoint removed (404)');

        $meOp = $this->call('operator_a', 'GET', '/api/auth/me');
        $perms = $meOp->json('user.permissions', []);
        $this->assertTrue(in_array('laporan_iku.view', $perms, true), 'S0: Operator OPD session includes laporan_iku.view');
        $this->assertTrue(in_array('laporan_iku.edit', $perms, true), 'S0: Operator OPD session includes laporan_iku.edit');

        $this->log('S0', 'Smoke check, 401 guards, RBAC permissions, and Form 3A removal passed');

        return 11;
    }

    private function runS1Perencanaan(): int
    {
        $opdAId = (string) $this->sandbox['opd_a']->id;
        $opdBId = (string) $this->sandbox['opd_b']->id;
        $periodeId = (string) $this->sandbox['periode']->id;
        $sumberId = (string) $this->sandbox['master']['sumber_data']->id;

        // Create Tujuan A
        $tujuanRes = $this->call('bapperida', 'POST', '/api/perencanaan/tujuan', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'sumber_data_id' => $sumberId,
            'tujuan' => 'Mewujudkan tata kelola QA Live API yang akuntabel',
        ], [201]);
        $tujuanAId = (string) $tujuanRes->json('data.id');
        $this->state['tujuan_a_id'] = $tujuanAId;

        // Create 2 Indikator Tujuan with target & satuan
        $ti1Res = $this->call('bapperida', 'POST', "/api/perencanaan/tujuan/{$tujuanAId}/indikators", [
            'indikator' => 'Nilai SAKIP QA Perangkat Daerah',
            'target' => '85',
            'satuan' => 'Poin',
        ], [201]);
        $ti1Id = (string) $ti1Res->json('data.id');

        $ti2Res = $this->call('bapperida', 'POST', "/api/perencanaan/tujuan/{$tujuanAId}/indikators", [
            'indikator' => 'Indeks Kepuasan Layanan QA',
            'target' => '90',
            'satuan' => 'Nilai',
        ], [201]);
        $ti2Id = (string) $ti2Res->json('data.id');

        $this->state['ti_ids'] = [$ti1Id, $ti2Id];

        // Update + Reorder Indikator Tujuan
        $updTi = $this->call('bapperida', 'PUT', "/api/perencanaan/tujuan/{$tujuanAId}/indikators/{$ti1Id}", [
            'indikator' => 'Nilai SAKIP QA Perangkat Daerah (Final)',
            'target' => '88',
            'satuan' => 'Poin',
        ]);
        $this->assertTrue($updTi->json('data.target') === '88', 'S1: Updated Indikator Tujuan target persisted');

        $this->call('bapperida', 'POST', "/api/perencanaan/tujuan/{$tujuanAId}/indikators/reorder", [
            'ids' => [$ti2Id, $ti1Id],
        ]);

        // Cross-OPD guard on Indikator Tujuan
        $this->call('operator_b', 'POST', "/api/perencanaan/tujuan/{$tujuanAId}/indikators", [
            'indikator' => 'Illegal Foreign IK Tujuan',
        ], [403]);

        // Create Sasaran A + IKU (with target & satuan) + Indikator Biasa
        $sasaranRes = $this->call('bapperida', 'POST', '/api/perencanaan/sasaran', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'tujuan_penilaian_id' => $tujuanAId,
            'sasaran' => 'Meningkatnya efektivitas pengendalian risiko QA',
        ], [201]);
        $sasaranAId = (string) $sasaranRes->json('data.id');
        $this->state['sasaran_a_id'] = $sasaranAId;

        $ikuRes = $this->call('bapperida', 'POST', '/api/perencanaan/iku', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'tujuan_penilaian_id' => $tujuanAId,
            'sasaran_penilaian_id' => $sasaranAId,
            'jenis' => 'IKU',
            'indikator' => 'Persentase rekomendasi tindak pengendalian selesai',
            'target' => '80',
            'satuan' => '%',
        ], [201]);
        $ikuAId = (string) $ikuRes->json('data.id');
        $this->state['iku_a_id'] = $ikuAId;

        $biasaRes = $this->call('bapperida', 'POST', '/api/perencanaan/iku', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'tujuan_penilaian_id' => $tujuanAId,
            'sasaran_penilaian_id' => $sasaranAId,
            'jenis' => 'Biasa',
            'indikator' => 'Jumlah rapat koordinasi SPIP internal',
            'target' => '4',
            'satuan' => 'Kegiatan',
        ], [201]);
        $biasaAId = (string) $biasaRes->json('data.id');
        $this->state['biasa_a_id'] = $biasaAId;

        // Seed OPD B Perencanaan for cross-OPD & Laporan IKU negative tests
        $tujuanBRes = $this->call('bapperida', 'POST', '/api/perencanaan/tujuan', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdBId,
            'sumber_data_id' => $sumberId,
            'tujuan' => 'Tujuan Sandbox OPD B',
        ], [201]);
        $tujuanBId = (string) $tujuanBRes->json('data.id');

        $sasaranBRes = $this->call('bapperida', 'POST', '/api/perencanaan/sasaran', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdBId,
            'tujuan_penilaian_id' => $tujuanBId,
            'sasaran' => 'Sasaran Sandbox OPD B',
        ], [201]);
        $sasaranBId = (string) $sasaranBRes->json('data.id');

        $ikuBRes = $this->call('bapperida', 'POST', '/api/perencanaan/iku', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdBId,
            'tujuan_penilaian_id' => $tujuanBId,
            'sasaran_penilaian_id' => $sasaranBId,
            'jenis' => 'IKU',
            'indikator' => 'IKU Sandbox OPD B',
            'target' => '95',
            'satuan' => '%',
        ], [201]);
        $this->state['tujuan_b_id'] = $tujuanBId;
        $this->state['sasaran_b_id'] = $sasaranBId;
        $this->state['iku_b_id'] = (string) $ikuBRes->json('data.id');

        // Verify Perencanaan exports (triggers OpenSpout Excel streaming on real HTTP!)
        $this->verifyXlsxExport('bapperida', "/api/perencanaan/tujuan/export?opd_id={$opdAId}", ['Mewujudkan tata kelola QA Live API']);
        $this->verifyXlsxExport('bapperida', "/api/perencanaan/sasaran/export?opd_id={$opdAId}", ['Meningkatnya efektivitas pengendalian risiko QA']);
        $this->verifyXlsxExport('bapperida', "/api/perencanaan/iku/export?opd_id={$opdAId}", ['Persentase rekomendasi tindak pengendalian selesai']);

        $this->log('S1', 'Bapperida Perencanaan CRUD (Tujuan, Indikator Tujuan, Sasaran, IKU Target/Satuan & Excel exports) passed');

        return 14;
    }

    private function runS2Konteks2B2C(): int
    {
        $opdAId = (string) $this->sandbox['opd_a']->id;
        $opdBId = (string) $this->sandbox['opd_b']->id;
        $periodeId = (string) $this->sandbox['periode']->id;
        $sumberId = (string) $this->sandbox['master']['sumber_data']->id;

        // Form 2B negative: empty tujuan_indikator_ids when Tujuan has IK Tujuans -> 422
        $fail2b = $this->call('operator_a', 'POST', '/api/risiko/konteks-strategis', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'sumber_data_id' => $sumberId,
            'tujuan_penilaian_id' => $this->state['tujuan_a_id'],
            'tujuan_indikator_ids' => [],
            'sasaran_ids' => [$this->state['sasaran_a_id']],
            'indikator_ids' => [$this->state['iku_a_id'], $this->state['biasa_a_id']],
        ], [422]);
        $this->assertTrue(isset($fail2b->json('errors')['tujuan_indikator_ids']), 'S2: Form 2B requires >=1 tujuan_indikator_ids when present');

        // Form 2B happy path (both IKU & Biasa selected)
        $res2b = $this->call('operator_a', 'POST', '/api/risiko/konteks-strategis', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'sumber_data_id' => $sumberId,
            'tujuan_penilaian_id' => $this->state['tujuan_a_id'],
            'tujuan_indikator_ids' => $this->state['ti_ids'],
            'sasaran_ids' => [$this->state['sasaran_a_id']],
            'indikator_ids' => [$this->state['iku_a_id'], $this->state['biasa_a_id']],
            'informasi_lain' => 'Konteks strategis QA Live API',
            'status' => 'final',
        ], [201]);

        $konteks2bId = (string) $res2b->json('data.id');
        $this->state['konteks_2b_id'] = $konteks2bId;
        $this->assertTrue(count($res2b->json('data.tujuan_indikators', [])) === 2, 'S2: Form 2B serializes 2 tujuan_indikators');
        $this->assertTrue(! empty($res2b->json('data.indikators.0.sasaran')), 'S2: Form 2B serializes parent sasaran on indikator');

        // Bottom-up guard: Bapperida cannot delete Indikator Tujuan while linked to Form 2B
        $this->call('bapperida', 'DELETE', "/api/perencanaan/tujuan/{$this->state['tujuan_a_id']}/indikators/{$this->state['ti_ids'][0]}", [], [422]);

        // Direct Form 2B Excel export check
        $this->verifyXlsxExport('operator_a', "/api/risiko/konteks-strategis/{$konteks2bId}/export", [
            'Indikator Tujuan',
            'IKU Renstra OPD',
            'Nilai SAKIP QA Perangkat Daerah (Final)',
            'Persentase rekomendasi tindak pengendalian selesai',
        ]);

        // Form 2B & Form 2C for OPD B (for cross-OPD isolation & 3B risk tests)
        $this->call('operator_b', 'POST', '/api/risiko/konteks-strategis', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdBId,
            'sumber_data_id' => $sumberId,
            'tujuan_penilaian_id' => $this->state['tujuan_b_id'],
            'sasaran_ids' => [$this->state['sasaran_b_id']],
            'indikator_ids' => [$this->state['iku_b_id']],
            'status' => 'final',
        ], [201]);

        $this->call('operator_b', 'POST', '/api/risiko/konteks-operasional', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdBId,
            'sumber_data_id' => $sumberId,
            'status' => 'final',
            'items' => [
                ['jenis' => 'program', 'kode' => 'QAB.01', 'nama' => 'Program Sandbox OPD B'],
                ['jenis' => 'kegiatan', 'kode' => 'QAB.01.01', 'nama' => 'Kegiatan Sandbox OPD B', 'parent_kode' => 'QAB.01'],
                [
                    'jenis' => 'sub_kegiatan',
                    'kode' => 'QAB.01.01.01',
                    'nama' => 'Sub Kegiatan Sandbox OPD B',
                    'parent_kode' => 'QAB.01.01',
                    'indikators' => [['indikator' => 'Indikator Sub Kegiatan B', 'target' => '1', 'satuan' => 'Dok']],
                ],
            ],
        ], [200, 201]);

        // Form 2C Konteks Operasional (Program -> Kegiatan -> Sub Kegiatan)
        $res2c = $this->call('operator_a', 'POST', '/api/risiko/konteks-operasional', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'sumber_data_id' => $sumberId,
            'status' => 'final',
            'items' => [
                [
                    'jenis' => 'program',
                    'kode' => 'QA.01',
                    'nama' => 'Program Dukungan Manajemen QA',
                ],
                [
                    'jenis' => 'kegiatan',
                    'kode' => 'QA.01.01',
                    'nama' => 'Kegiatan Perencanaan QA',
                    'parent_kode' => 'QA.01',
                ],
                [
                    'jenis' => 'sub_kegiatan',
                    'kode' => 'QA.01.01.01',
                    'nama' => 'Sub Kegiatan Evaluasi Kinerja QA',
                    'parent_kode' => 'QA.01.01',
                    'indikators' => [
                        ['indikator' => 'Jumlah laporan evaluasi QA', 'target' => '4', 'satuan' => 'Dokumen'],
                    ],
                ],
            ],
        ], [200, 201]);
        $konteks2cId = (string) $res2c->json('data.id');
        $this->state['konteks_2c_id'] = $konteks2cId;

        $this->verifyXlsxExport('operator_a', "/api/risiko/konteks-operasional/{$konteks2cId}/export", ['Sub Kegiatan Evaluasi Kinerja QA']);

        $this->log('S2', 'Form 2B (Indikator Tujuan + bottom-up guard + Excel) and Form 2C + Excel passed');

        return 9;
    }

    private function runS3IdentifikasiToFra(): int
    {
        $opdAId = (string) $this->sandbox['opd_a']->id;
        $opdBId = (string) $this->sandbox['opd_b']->id;
        $periodeId = (string) $this->sandbox['periode']->id;
        $urusanId = (string) $this->sandbox['master']['urusan']->id;
        $pemilikNama = (string) $this->sandbox['master']['pemilik_risiko']->nama;
        $spipId = (string) $this->sandbox['master']['sub_unsur_spip']->id;
        $fraud = $this->sandbox['master']['jenis_fraud'];
        $penyebabNama = (string) $this->sandbox['master']['penyebab_risiko']->nama;

        // 1. Form 3B header + item (manual uraian_sebab & sumber_risiko)
        $h3b = $this->call('operator_a', 'POST', '/api/risiko/identifikasi-opd/header', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'master_urusan_pemerintahan_id' => $urusanId,
            'singkatan_opd' => 'QAA',
        ]);
        $doc3bId = (string) $h3b->json('data.id');

        $i3bRes = $this->call('operator_a', 'POST', "/api/risiko/identifikasi-opd/{$doc3bId}/items", [
            'sasaran_penilaian_id' => $this->state['sasaran_a_id'],
            'indikator_penilaian_id' => $this->state['iku_a_id'],
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Keterlambatan tindak lanjut evaluasi SPIP QA',
            'pemilik_risiko' => $pemilikNama,
            'sifat_risiko' => 'C',
            'uraian_sebab' => 'Kurangnya monitoring progres mingguan per bidang',
            'sumber_risiko' => $penyebabNama,
            'uraian_dampak' => 'Capaian IKU tindak pengendalian di bawah target 80%',
            'pihak_terkena' => 'Perangkat Daerah',
        ], [201]);
        $item3bId = (string) $i3bRes->json('data.id');
        $this->state['item_3b_id'] = $item3bId;

        // Also seed 1 Form 3B item for OPD B (cross-OPD Laporan IKU 422 test)
        $h3bB = $this->call('operator_b', 'POST', '/api/risiko/identifikasi-opd/header', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdBId,
            'master_urusan_pemerintahan_id' => $urusanId,
            'singkatan_opd' => 'QAB',
        ]);
        $doc3bBId = (string) $h3bB->json('data.id');
        $i3bBRes = $this->call('operator_b', 'POST', "/api/risiko/identifikasi-opd/{$doc3bBId}/items", [
            'sasaran_penilaian_id' => $this->state['sasaran_b_id'],
            'indikator_penilaian_id' => $this->state['iku_b_id'],
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Risiko Eksklusif OPD B',
            'pemilik_risiko' => $pemilikNama,
            'sifat_risiko' => 'C',
            'uraian_sebab' => 'Sebab internal OPD B',
            'sumber_risiko' => $penyebabNama,
        ], [201]);
        $this->state['item_3b_b_id'] = (string) $i3bBRes->json('data.id');

        // 2. Form 3C header + dynamic Program/Kegiatan/Sub Kegiatan + item (manual sebab & sumber)
        $h3c = $this->call('operator_a', 'POST', '/api/risiko/identifikasi-operasional/header', [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'master_urusan_pemerintahan_id' => $urusanId,
            'singkatan_opd' => 'QAA',
        ]);
        $doc3cId = (string) $h3c->json('data.id');

        $dynProg = $this->call('operator_a', 'POST', "/api/risiko/identifikasi-operasional/{$doc3cId}/konteks-items", [
            'jenis' => 'program',
            'kode' => 'QA.02',
            'nama' => 'Program Dinamis 3C QA',
        ], [201]);
        $dynKeg = $this->call('operator_a', 'POST', "/api/risiko/identifikasi-operasional/{$doc3cId}/konteks-items", [
            'parent_id' => $dynProg->json('data.id'),
            'jenis' => 'kegiatan',
            'kode' => 'QA.02.01',
            'nama' => 'Kegiatan Dinamis 3C QA',
        ], [201]);
        $dynSub = $this->call('operator_a', 'POST', "/api/risiko/identifikasi-operasional/{$doc3cId}/konteks-items", [
            'parent_id' => $dynKeg->json('data.id'),
            'jenis' => 'sub_kegiatan',
            'kode' => 'QA.02.01.01',
            'nama' => 'Sub Kegiatan Dinamis 3C QA',
            'indikators' => [['indikator' => 'Dokumen dinamis 3C', 'target' => '2', 'satuan' => 'Dok']],
        ], [201]);

        $i3cRes = $this->call('operator_a', 'POST', "/api/risiko/identifikasi-operasional/{$doc3cId}/items", [
            'operasional_sub_kegiatan_id' => $dynSub->json('data.id'),
            'probis' => 'Pelaporan',
            'kategori_risiko' => 'Risiko Operasional',
            'pernyataan_risiko' => 'Keterlambatan pengumpulan bukti dukung pengendalian QA',
            'pemilik_risiko' => $pemilikNama,
            'sifat_risiko' => 'C',
            'uraian_sebab' => 'Format laporan unit kerja belum seragam',
            'sumber_risiko' => $penyebabNama,
            'uraian_dampak' => 'Rekap triwulanan terlambat',
        ], [201]);
        $item3cId = (string) $i3cRes->json('data.id');
        $this->state['item_3c_id'] = $item3cId;

        // 3. RCA: Complete Why-1..5 & kegiatan_pengendalian for both 3B & 3C items
        $rca3bId = '';
        foreach ([$item3bId, $item3cId] as $itemId) {
            $rcaRes = $this->call('operator_a', 'GET', "/api/risiko/rca/item/{$itemId}");
            $rcaId = (string) $rcaRes->json('data.id');
            if ($rca3bId === '') {
                $rca3bId = $rcaId;
            }
            $this->call('operator_a', 'PUT', "/api/risiko/rca/{$rcaId}", [
                'why_1' => 'Jadwal pemantauan unit kerja tidak konsisten',
                'why_2' => 'Belum ada checklist monitoring baku triwulanan',
                'jenis_penyebab' => $penyebabNama,
                'kegiatan_pengendalian' => 'Rapat evaluasi berkala bulanan dengan checklist baku',
            ]);
        }

        // Cross-OPD IDOR checks with modern 'Operator OPD' role against OPD A's Form 2B, 3B, RCA, Form 4
        $this->call('operator_b', 'PUT', "/api/risiko/konteks-strategis/{$this->state['konteks_2b_id']}", [
            'periode_penilaian_id' => $periodeId,
            'opd_id' => $opdAId,
            'sumber_data_id' => (string) $this->sandbox['master']['sumber_data']->id,
            'tujuan_penilaian_id' => $this->state['tujuan_a_id'],
            'tujuan_indikator_ids' => $this->state['ti_ids'],
            'sasaran_ids' => [$this->state['sasaran_a_id']],
            'indikator_ids' => [$this->state['iku_a_id']],
        ], [403]);
        $this->call('operator_b', 'PUT', "/api/risiko/identifikasi-opd/{$doc3bId}/items/{$item3bId}", [
            'sasaran_penilaian_id' => $this->state['sasaran_a_id'],
            'indikator_penilaian_id' => $this->state['iku_a_id'],
            'kategori_risiko' => 'Risiko Strategis',
            'pernyataan_risiko' => 'Cross OPD Illegal Edit',
            'pemilik_risiko' => $pemilikNama,
            'sifat_risiko' => 'C',
        ], [403]);
        $this->call('operator_b', 'PUT', "/api/risiko/rca/{$rca3bId}", ['why_1' => 'Cross OPD Illegal RCA'], [403]);
        $this->call('operator_b', 'PUT', "/api/risiko/analisis-risiko/3b/{$item3bId}", ['inheren_kemungkinan' => 5], [403]);

        // 4. Form 4: Analisis Risiko (inheren/residual >= 10 -> masuk risiko prioritas Form 5/6/8/9, pengendalian_ada=true syncs from RCA)
        $a3b = $this->call('operator_a', 'PUT', "/api/risiko/analisis-risiko/3b/{$item3bId}", [
            'kriteria_kemungkinan' => 'Persentase Probabilitas (dlm 1 tahun)',
            'inheren_kemungkinan' => 4,
            'kriteria_dampak' => 'Penurunan kinerja',
            'inheren_dampak' => 4,
            'pengendalian_ada' => true,
            'pengendalian_uraian' => '', // should sync from RCA!
            'sub_unsur_spip_id' => $spipId,
            'pengendalian_memadai' => true,
            'residual_kriteria_kemungkinan' => 'Persentase Probabilitas (dlm 1 tahun)',
            'residual_kemungkinan' => 4,
            'residual_kriteria_dampak' => 'Penurunan kinerja',
            'residual_dampak' => 3,
            'rencana_tindak' => 'Pelatihan dashboard pemantauan dan verifikasi bukti triwulanan',
        ]);
        $this->assertTrue(
            $a3b->json('data.pengendalian_uraian') === 'Rapat evaluasi berkala bulanan dengan checklist baku',
            'S3: Form 4 automatically pulled pengendalian_uraian from RCA'
        );

        $this->call('operator_a', 'PUT', "/api/risiko/analisis-risiko/3c/{$item3cId}", [
            'kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'inheren_kemungkinan' => 3,
            'kriteria_dampak' => 'Gangguan terhadap layanan organisasi',
            'inheren_dampak' => 4,
            'pengendalian_ada' => false,
            'residual_kriteria_kemungkinan' => 'Jumlah Frekuensi (dlm 1 tahun)',
            'residual_kemungkinan' => 3,
            'residual_kriteria_dampak' => 'Gangguan terhadap layanan organisasi',
            'residual_dampak' => 4,
            'rencana_tindak' => 'Standardisasi template pelaporan operasional unit',
        ]);

        // 5. Verify Form 5/6 candidates & list + Form 7 Peta Risiko
        $listTindak = $this->call('operator_a', 'GET', "/api/risiko/tindak-pengendalian?opd_id={$opdAId}&periode_penilaian_id={$periodeId}");
        $this->assertTrue(count($listTindak->json('data', [])) >= 2, 'S3: Form 5/6 receives priority risks from Form 4');

        // 6. Save Form 6 (Tindak Pengendalian) for 3B & 3C
        $this->call('operator_a', 'PUT', "/api/risiko/tindak-pengendalian/3b/{$item3bId}", [
            'celah_pengendalian' => 'Belum terintegrasi ke evaluasi kinerja pegawai',
            'rencana_tindak' => 'Pelatihan dashboard pemantauan dan verifikasi bukti triwulanan',
            'penanggung_jawab' => 'Sekretaris Dinas QA',
            'target_waktu' => 'Triwulan II 2026',
            'treated_kemungkinan' => 2,
            'treated_dampak' => 2,
        ]);
        $this->call('operator_a', 'PUT', "/api/risiko/tindak-pengendalian/3c/{$item3cId}", [
            'celah_pengendalian' => 'Belum ada SOP baku penyerahan dokumen',
            'rencana_tindak' => 'Standardisasi template pelaporan operasional unit',
            'penanggung_jawab' => 'Kasubag Program QA',
            'target_waktu' => 'Triwulan II 2026',
            'treated_kemungkinan' => 2,
            'treated_dampak' => 2,
        ]);

        // 7. Verify Form 7 Peta Risiko endpoint responds with matrix data
        $peta = $this->call('operator_a', 'GET', "/api/risiko/peta-risiko?opd_id={$opdAId}&periode_penilaian_id={$periodeId}");
        $this->assertTrue(! empty($peta->json('data')), 'S3: Form 7 Peta Risiko returned data');

        // 8. Save Form 8 (Komunikasi Pengendalian) — Form 8 only allows 3C (3B returns 422)
        $this->call('operator_a', 'PUT', "/api/risiko/komunikasi-pengendalian/3b/{$item3bId}", [
            'media_komunikasi' => 'Rapat Koordinasi Triwulanan',
            'penyedia_informasi' => 'Sekretaris Dinas QA',
            'penerima_informasi' => 'Seluruh Bidang OPD A',
            'rencana_waktu' => 'Triwulan I 2026',
        ], [422]);
        $this->call('operator_a', 'PUT', "/api/risiko/komunikasi-pengendalian/3c/{$item3cId}", [
            'media_komunikasi' => 'Nota Dinas & Sosialisasi Internal',
            'penyedia_informasi' => 'Kasubag Program QA',
            'penerima_informasi' => 'Tim Pelaksana',
            'rencana_waktu' => 'Triwulan I 2026',
            'realisasi_waktu' => 'Maret 2026',
        ]);

        // 9. Verify Form 9 & Form 10 are strictly blocked (403) BEFORE Pengawas final approval
        $this->call('operator_a', 'PUT', "/api/risiko/pemantauan-pengendalian/3b/{$item3bId}", [
            'bentuk_pemantauan' => 'Blokir Pra-Approval',
            'penanggung_jawab_pemantauan' => 'Tim SPIP QA',
            'rencana_waktu_pemantauan' => 'Triwulan II 2026',
        ], [403]);
        $this->call('operator_a', 'POST', '/api/risiko/kejadian-risiko', [
            'opd_id' => $opdAId,
            'periode_penilaian_id' => $periodeId,
            'source_type' => '3b',
            'risk_item_id' => $item3bId,
            'tanggal_kejadian' => '2026-03-15',
            'sebab' => 'Blokir Pra-Approval',
            'dampak' => 'Blokir Pra-Approval',
        ], [403]);

        // 10. FRA item (11th and final workflow form before Pengajuan)
        $this->call('operator_a', 'POST', '/api/risiko/fra', [
            'opd_id' => $opdAId,
            'periode_penilaian_id' => $periodeId,
            'proses_bisnis' => 'Pelaporan Keuangan & Kinerja',
            'identifikasi_risiko_kecurangan' => 'Manipulasi capaian realisasi fiktif',
            'skenario_kecurangan' => 'Melaporkan kegiatan tanpa bukti fisik sah',
            'jenis_fraud_id' => (string) $fraud->id,
            'jenis_risiko_kecurangan' => (string) $fraud->nama,
            'pemilik_risiko' => $pemilikNama,
            'penyebab' => 'Kesempatan (Opportunity)',
            'existing_control' => 'Verifikasi berjenjang oleh atasan langsung',
            'kemungkinan_kriteria' => 'Persentase (dlm 1 tahun)',
            'kemungkinan_skor' => 2,
            'dampak_kriteria' => 'Kerugian negara',
            'dampak_skor' => 3,
            'mitigasi' => 'Audit kepatuhan bukti dukung triwulanan',
        ], [201]);

        $this->log('S3', 'Form 3B, dynamic 3C, RCA, Form 4..8 (3B excluded), pre-approval lock 9/10 & FRA passed');

        return 21;
    }

    private function runS4PengajuanReview4Tier(): int
    {
        $opdAId = (string) $this->sandbox['opd_a']->id;
        $opdBId = (string) $this->sandbox['opd_b']->id;
        $periodeId = (string) $this->sandbox['periode']->id;

        // Check readiness API
        $statusRes = $this->call('operator_a', 'GET', "/api/risiko/pengajuan/status?opd_id={$opdAId}&periode_penilaian_id={$periodeId}");
        $this->assertTrue(
            (bool) $statusRes->json('data.is_ready_to_submit'),
            'S4: Pengajuan readiness shows all forms complete without Form 3A'
        );

        // Tier 1: Operator A submits
        $submitRes = $this->call('operator_a', 'POST', '/api/risiko/pengajuan/submit', [
            'opd_id' => $opdAId,
            'periode_penilaian_id' => $periodeId,
            'catatan' => 'Pengajuan QA Live API',
        ]);
        $submissionId = (string) $submitRes->json('data.id');
        $this->state['submission_id'] = $submissionId;

        // Verify Superadmin pending-counts returns real pending_items
        $saPending = $this->call('superadmin', 'GET', '/api/risiko/pengajuan/pending-counts');
        $this->assertTrue(
            count($saPending->json('data.pending_items', [])) >= 1,
            'S4: Superadmin pending-counts returns populated pending_items'
        );

        $allFormCodes = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', 'fra'];

        // Cross-OPD guard: Operator B cannot submit OPD A or approve review
        $this->call('operator_b', 'POST', "/api/risiko/pengajuan/{$submissionId}/review-kepala", [
            'form_code' => '2b',
            'status' => 'approved',
        ], [403]);

        // Tier 2: Kepala OPD A approves all forms & forwards to Evaluator with manual signature payload
        foreach ($allFormCodes as $code) {
            $this->call('kepala_a', 'POST', "/api/risiko/pengajuan/{$submissionId}/review-kepala", [
                'form_code' => $code,
                'status' => 'approved',
            ]);
        }
        $this->call('kepala_a', 'POST', "/api/risiko/pengajuan/{$submissionId}/forward-auditor", [
            'catatan' => 'Diteruskan Kepala OPD ke Evaluator',
            'ttd_data' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            'ttd_nama' => 'Dr. QA Kepala OPD A',
            'ttd_jabatan' => 'Kepala QA Live API Sandbox OPD A',
            'ttd_tempat' => 'Cianjur',
        ]);

        // Tier 3: Evaluator starts review, inspects form 2b, approves all & forwards to Pengawas
        $this->call('evaluator', 'POST', "/api/pengawasan/review-risiko/{$submissionId}/start");
        $review2b = $this->call('evaluator', 'GET', "/api/pengawasan/review-risiko/{$submissionId}/forms/2b");
        $this->assertTrue(count($review2b->json('data.tujuan_indikators', [])) === 2, 'S4: Review 2B returns tujuan_indikators');

        foreach ($allFormCodes as $code) {
            $this->call('evaluator', 'POST', "/api/pengawasan/review-risiko/{$submissionId}/item", [
                'form_code' => $code,
                'status' => 'approved',
            ]);
        }
        $this->call('evaluator', 'POST', "/api/pengawasan/review-risiko/{$submissionId}/forward-pengawas");

        // Tier 4: Koordinator Pengawas reviews all & finalizes -> status approved
        foreach ($allFormCodes as $code) {
            $this->call('korwas', 'POST', "/api/pengawasan/review-risiko/{$submissionId}/review-pengawas", [
                'form_code' => $code,
                'status' => 'approved',
            ]);
        }
        $finalRes = $this->call('korwas', 'POST', "/api/pengawasan/review-risiko/{$submissionId}/finalize-pengawas");
        $this->assertTrue($finalRes->json('data.status') === 'approved', 'S4: Submission reached final approved status');

        // Confirm OPD B submission blocked (incomplete)
        $this->call('operator_b', 'POST', '/api/risiko/pengajuan/submit', [
            'opd_id' => $opdBId,
            'periode_penilaian_id' => $periodeId,
        ], [422]);

        $this->log('S4', '4-Tier 11-Form Pengajuan & Approval flow (with Kepala OPD signature) passed');

        return 7;
    }

    private function runS4bPostApprovalMonitoring(): int
    {
        $opdAId = (string) $this->sandbox['opd_a']->id;
        $periodeId = (string) $this->sandbox['periode']->id;
        $item3bId = (string) $this->state['item_3b_id'];
        $item3cId = (string) $this->state['item_3c_id'];

        $statusRes = $this->call('operator_a', 'GET', "/api/risiko/pengajuan/status?opd_id={$opdAId}&periode_penilaian_id={$periodeId}");
        $this->assertTrue(
            (bool) $statusRes->json('data.can_access_post_approval_monitoring'),
            'S4B: Post-approval monitoring unlocked after Pengawas final approval'
        );

        // Form 9 (Pemantauan Pengendalian) unlocked post-approval
        $this->call('operator_a', 'PUT', "/api/risiko/pemantauan-pengendalian/3b/{$item3bId}", [
            'bentuk_pemantauan' => 'Supervisi langsung dan reviu berkas berkala',
            'penanggung_jawab_pemantauan' => 'Tim SPIP QA',
            'rencana_waktu_pemantauan' => 'Triwulan II 2026',
        ]);
        $this->call('operator_a', 'PUT', "/api/risiko/pemantauan-pengendalian/3c/{$item3cId}", [
            'bentuk_pemantauan' => 'Monitoring kelengkapan berkas bulanan',
            'penanggung_jawab_pemantauan' => 'Kasubag Program QA',
            'rencana_waktu_pemantauan' => 'Triwulan II 2026',
        ]);

        // Form 10 (Kejadian Risiko) unlocked post-approval
        $this->call('operator_a', 'POST', '/api/risiko/kejadian-risiko', [
            'opd_id' => $opdAId,
            'periode_penilaian_id' => $periodeId,
            'source_type' => '3b',
            'risk_item_id' => $item3bId,
            'tanggal_kejadian' => '2026-03-15',
            'sebab' => 'Keterbatasan jadwal auditor internal',
            'dampak' => 'Penundaan verifikasi laporan',
            'keterangan' => 'Tercatat pada uji API S4B pasca-approval',
        ], [201]);

        $this->log('S4B', 'Post-approval Form 9 & Form 10 unlocked without re-approval');

        return 4;
    }

    private function runS5LaporanRisikoOpd(): int
    {
        $opdAId = (string) $this->sandbox['opd_a']->id;
        $opdBId = (string) $this->sandbox['opd_b']->id;
        $tahun = (int) $this->sandbox['periode']->tahun_penilaian;

        $allForms = ['2b', '2c', '3b', '3c', 'rca', '4', '5', '6', '7', '8', '9', '10', 'fra'];
        $assertions = 0;

        foreach ($allForms as $formCode) {
            $showRes = $this->call('korwas', 'GET', "/api/risiko/laporan/{$formCode}?opd_id={$opdAId}&tahun={$tahun}");
            $this->assertTrue((bool) $showRes->json('data.audit_status.is_approved'), "S5: Laporan {$formCode} marked approved");

            $this->verifyXlsxExport(
                'korwas',
                "/api/risiko/laporan/{$formCode}/export?opd_id={$opdAId}&tahun={$tahun}",
                ['QA Live API Sandbox OPD A']
            );
            $assertions += 2;
        }

        // Verify Laporan 2B specific structure & Laporan 7 matrix tables
        $lap2b = $this->call('operator_a', 'GET', "/api/risiko/laporan/2b?opd_id={$opdAId}&tahun={$tahun}");
        $this->assertTrue(count($lap2b->json('data.content.raw.tujuan_indikators', [])) === 2, 'S5: Laporan 2B contains 2 tujuan_indikators');

        $lap7 = $this->call('korwas', 'GET', "/api/risiko/laporan/7?opd_id={$opdAId}&tahun={$tahun}");
        $this->assertTrue(! empty($lap7->json('data.content')), 'S5: Laporan 7 Peta Risiko tables present');

        // Verify Kepala OPD signature present in report metadata
        $this->assertTrue(
            ! empty($lap2b->json('data.penandatangan.ttd_data')),
            'S5: Laporan includes Kepala OPD manual signature'
        );

        // Role scoping matrix matching Laporan Risiko OPD (including Regional Leader across ALL 13 forms)
        $this->call('operator_a', 'GET', "/api/risiko/laporan/2b?opd_id={$opdBId}&tahun={$tahun}", [], [403]);
        $this->call('kepala_a', 'GET', "/api/risiko/laporan/2b?opd_id={$opdBId}&tahun={$tahun}", [], [403]);
        $this->call('evaluator', 'GET', "/api/risiko/laporan/2b?opd_id={$opdBId}&tahun={$tahun}", [], [403]);
        $this->call('evaluator', 'GET', "/api/risiko/laporan/2b?opd_id={$opdAId}&tahun={$tahun}");
        foreach ($allForms as $formCode) {
            $this->call('bupati', 'GET', "/api/risiko/laporan/{$formCode}?opd_id={$opdAId}&tahun={$tahun}");
            $assertions++;
        }

        $this->log('S5', 'Laporan Risiko OPD (13 forms JSON + valid XLSX streams + Regional Executive scoping) passed');

        return $assertions + 6;
    }

    private function runS6LaporanIku(): int
    {
        $opdAId = (string) $this->sandbox['opd_a']->id;
        $opdBId = (string) $this->sandbox['opd_b']->id;
        $tahun = (int) $this->sandbox['periode']->tahun_penilaian;

        // 1. Operator A GET Triwulan 1 -> auto-linked Form 3B + Form 10 quarter incident + prefill defaults
        $init = $this->call('operator_a', 'GET', "/api/risiko/laporan-iku?tahun={$tahun}&triwulan=1");
        $this->assertTrue($init->json('data.permissions.can_edit') === true, 'S6: Operator A has edit access');
        $this->assertTrue(count($init->json('data.items', [])) === 1, 'S6: Only IKU (not Biasa) appears in Laporan IKU');
        $this->assertTrue(count($init->json('data.risk_options', [])) === 2, 'S6: Both 3B and 3C risks appear in risk_options dropdown');
        $this->assertTrue($init->json('data.items.0.is_auto_linked_risk') === true, 'S6: Form 3B risk auto-linked to matching IKU');
        $this->assertTrue($init->json('data.items.0.keterjadian_risiko') === 'ya', 'S6: Form 10 Q1 event auto-populates keterjadian = ya');
        $this->assertTrue($init->json('data.items.0.source_locks.keterjadian') === true, 'S6: Form 10 Q1 event locks keterjadian source');
        $this->assertTrue($init->json('data.items.0.source_locks.dampak_iku') === true, 'S6: Sourced dampak field is marked read-only locked');

        $risk3bOpt = collect($init->json('data.risk_options', []))->firstWhere('source_type', '3b');
        $this->assertTrue(! empty($risk3bOpt['default_dampak']), 'S6: Risk dropdown exposes prefill default_dampak');
        $this->assertTrue(! empty($risk3bOpt['default_pengendalian']), 'S6: Risk dropdown exposes prefill default_pengendalian');
        $this->assertTrue(! empty($risk3bOpt['default_rencana_tindak_lanjut']), 'S6: Risk dropdown exposes prefill default_rencana_tindak_lanjut');

        // 2. Negative 422: cross-OPD risk injection rejected
        $this->call('operator_a', 'PUT', '/api/risiko/laporan-iku', [
            'opd_id' => $opdAId,
            'tahun' => $tahun,
            'triwulan' => 1,
            'items' => [
                [
                    'indikator_penilaian_id' => $this->state['iku_a_id'],
                    'risk_source_type' => '3b',
                    'risk_item_id' => $this->state['item_3b_b_id'],
                ],
            ],
        ], [422]);

        // 3. Operator A saves only Triwulan 1 core inputs (realisasi & hambatan) -> backend syncs Pengelolaan Risiko fields
        $saveRes = $this->call('operator_a', 'PUT', '/api/risiko/laporan-iku', [
            'opd_id' => $opdAId,
            'tahun' => $tahun,
            'triwulan' => 1,
            'items' => [
                [
                    'indikator_penilaian_id' => $this->state['iku_a_id'],
                    'realisasi' => '88%',
                    'hambatan' => 'Jadwal koordinasi padat',
                    'risk_source_type' => '3b',
                    'risk_item_id' => $this->state['item_3b_id'],
                ],
            ],
        ]);
        $this->assertTrue((float) $saveRes->json('data.items.0.capaian_persen') === 110.0, 'S6: Capaian auto-computed (88/80 = 110%)');
        $this->assertTrue($saveRes->json('data.items.0.status_capaian') === 'Tercapai', 'S6: Status auto-computed Tercapai');
        $this->assertTrue($saveRes->json('data.items.0.dampak_iku') === $risk3bOpt['default_dampak'], 'S6: Synced dampak_iku matches Pengelolaan Risiko');
        $this->assertTrue($saveRes->json('data.items.0.keterjadian_risiko') === 'ya', 'S6: Synced keterjadian from Form 10 preserved on save');
        $this->assertTrue((int) $saveRes->json('data.summary.iku_tercapai') === 1, 'S6: KPI summary updated');
        $this->assertTrue((int) $saveRes->json('data.summary.risiko_terjadi') === 1, 'S6: Risk occurrence KPI updated');

        // 4. Triwulan 2 isolation check (no Form 10 event in TW2)
        $tw2 = $this->call('operator_a', 'GET', "/api/risiko/laporan-iku?tahun={$tahun}&triwulan=2");
        $this->assertTrue($tw2->json('data.items.0.realisasi') === null, 'S6: Triwulan 2 remains separate');
        $this->assertTrue($tw2->json('data.items.0.source_locks.keterjadian') === false, 'S6: Triwulan 2 has no Form 10 quarter event');

        // 5. Excel export streaming validation
        $this->verifyXlsxExport(
            'operator_a',
            "/api/risiko/laporan-iku/export?tahun={$tahun}&triwulan=1",
            [
                'LAPORAN HASIL PEMANTAUAN MANAJEMEN RISIKO',
                'Persentase rekomendasi tindak pengendalian selesai',
                'Triwulan I',
            ]
        );

        // 6. Role read-only & scoping checks
        foreach (['kepala_a', 'evaluator', 'korwas', 'bapperida', 'bupati'] as $viewerRole) {
            $vRes = $this->call($viewerRole, 'GET', "/api/risiko/laporan-iku?opd_id={$opdAId}&tahun={$tahun}&triwulan=1");
            $this->assertTrue($vRes->json('data.permissions.can_edit') === false, "S6: {$viewerRole} is strictly read-only");
            $this->call($viewerRole, 'PUT', '/api/risiko/laporan-iku', [
                'opd_id' => $opdAId,
                'tahun' => $tahun,
                'triwulan' => 1,
                'items' => [['indikator_penilaian_id' => $this->state['iku_a_id']]],
            ], [403]);
        }

        // Cross-OPD blocked
        $this->call('operator_a', 'GET', "/api/risiko/laporan-iku?opd_id={$opdBId}&tahun={$tahun}&triwulan=1", [], [403]);
        $this->call('kepala_a', 'GET', "/api/risiko/laporan-iku?opd_id={$opdBId}&tahun={$tahun}&triwulan=1", [], [403]);
        $this->call('evaluator', 'GET', "/api/risiko/laporan-iku?opd_id={$opdBId}&tahun={$tahun}&triwulan=1", [], [403]);

        $this->log('S6', 'Laporan IKU dynamic Form 2B filtering, risk dropdown prefill, calculation, XLSX export & role guards passed');

        return 19;
    }

    private function runS7DashboardAndPeriodeChecks(): int
    {
        $statsRes = $this->call('superadmin', 'GET', '/api/dashboard/stats');
        $this->assertTrue(
            is_array($statsRes->json('risk_distribution')) && count($statsRes->json('risk_distribution')) === 5,
            'S7: Dashboard stats returns 5 risk_distribution zones'
        );
        $this->assertTrue(
            $statsRes->json('active_periode.id') === (string) $this->sandbox['periode']->id,
            'S7: Dashboard stats returns active_periode metadata'
        );

        $periodeActiveRes = $this->call('superadmin', 'GET', '/api/perencanaan/periode/active');
        $this->assertTrue(
            $periodeActiveRes->json('data.fase_waktu') !== null,
            'S7: Active period returns fase_waktu'
        );

        $this->log('S7', 'Dashboard real stats & active period metadata verified');

        return 3;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, int>  $expectedStatuses
     */
    private function call(
        string $roleKey,
        string $method,
        string $path,
        array $payload = [],
        array $expectedStatuses = [200]
    ): Response {
        $http = $this->http($roleKey);
        $resp = match (strtoupper($method)) {
            'GET' => $http->get($path),
            'POST' => $http->post($path, $payload),
            'PUT' => $http->put($path, $payload),
            'PATCH' => $http->patch($path, $payload),
            'DELETE' => $http->delete($path, $payload),
            default => throw new RuntimeException("Unsupported HTTP method: {$method}"),
        };

        $this->assertStatus($resp, $expectedStatuses, "[{$roleKey}] {$method} {$path}");

        return $resp;
    }

    /**
     * Stream .xlsx over genuine HTTP and verify zip & worksheet content.
     *
     * @param  array<int, string>  $requiredTexts
     */
    private function verifyXlsxExport(string $roleKey, string $path, array $requiredTexts): void
    {
        $resp = $this->http($roleKey)->get($path);
        $this->assertStatus($resp, [200], "[{$roleKey}] EXPORT GET {$path}");

        $contentType = (string) $resp->header('Content-Type');
        $this->assertTrue(
            str_contains($contentType, 'spreadsheetml.sheet'),
            "Export {$path} returned valid XLSX Content-Type (got: {$contentType})"
        );

        $body = $resp->body();
        $tmpFile = tempnam(sys_get_temp_dir(), 'qa_xlsx_').'.xlsx';
        file_put_contents($tmpFile, $body);

        $zip = new ZipArchive;
        $opened = $zip->open($tmpFile);
        if ($opened !== true) {
            @unlink($tmpFile);
            throw new RuntimeException("FAIL-FAST [{$roleKey}] EXPORT {$path}: Invalid XLSX binary stream (body preview: ".substr($body, 0, 400).')');
        }

        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $sharedXml = (string) ($zip->getFromName('xl/sharedStrings.xml') ?: '');
        $zip->close();
        @unlink($tmpFile);

        $combined = $sheetXml."\n".$sharedXml;
        foreach ($requiredTexts as $needle) {
            if (! str_contains($combined, htmlspecialchars($needle, ENT_XML1 | ENT_COMPAT, 'UTF-8')) && ! str_contains($combined, $needle)) {
                throw new RuntimeException("FAIL-FAST [{$roleKey}] EXPORT {$path}: Missing expected text '{$needle}' in exported workbook.");
            }
        }
    }

    private function http(?string $roleKey)
    {
        $client = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->timeout(30);

        if ($roleKey !== null) {
            $token = $this->tokens[$roleKey] ?? '';
            if ($token === '') {
                throw new RuntimeException("Missing token for QA role '{$roleKey}'.");
            }
            $client = $client->withToken($token);
        }

        return $client;
    }

    /**
     * @param  int|array<int, int>  $expected
     */
    private function assertStatus(Response $resp, int|array $expected, string $context): void
    {
        $allowed = is_array($expected) ? $expected : [$expected];
        $actual = $resp->status();

        if (! in_array($actual, $allowed, true)) {
            $snippet = mb_substr($resp->body(), 0, 1200);
            throw new RuntimeException(sprintf(
                "FAIL-FAST %s: Expected HTTP [%s], got HTTP %d.\nResponse:\n%s",
                $context,
                implode(',', $allowed),
                $actual,
                $snippet
            ));
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new RuntimeException("FAIL-FAST ASSERTION: {$message}");
        }
    }

    private function log(string $tag, string $message): void
    {
        if ($this->logger !== null) {
            ($this->logger)($tag, $message);
        }
    }
}
