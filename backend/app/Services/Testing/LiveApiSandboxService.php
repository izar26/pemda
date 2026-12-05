<?php

declare(strict_types=1);

namespace App\Services\Testing;

use App\Models\AuditLog;
use App\Models\Master\MasterJenisFraud;
use App\Models\Master\MasterPemilikRisiko;
use App\Models\Master\MasterPenyebabRisiko;
use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanIndikator;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\AnalisisRisiko;
use App\Models\Risiko\FraudRiskAssessment;
use App\Models\Risiko\IdentifikasiRisikoOpd;
use App\Models\Risiko\IdentifikasiRisikoOpdItem;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KomunikasiPengendalianRisiko;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalIndikator;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\Risiko\LaporanIkuItem;
use App\Models\Risiko\LaporanIkuMonitor;
use App\Models\Risiko\PemantauanPengendalianRisiko;
use App\Models\Risiko\PencatatanKejadianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\Risiko\PengajuanPenilaianRisikoItem;
use App\Models\Risiko\RootCauseAnalysis;
use App\Models\Risiko\StatusFraudRiskAssessmentOpd;
use App\Models\Risiko\StatusKejadianRisikoOpd;
use App\Models\Risiko\TindakPengendalianRisiko;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class LiveApiSandboxService
{
    public const OPD_A_KODE = '__QA_LIVE_OPD_A__';

    public const OPD_B_KODE = '__QA_LIVE_OPD_B__';

    public const EMAIL_PREFIX = '__qa_live_';

    /**
     * Provision isolated QA OPDs, multi-role users, evaluator assignment, and Sanctum tokens.
     *
     * @return array<string, mixed>
     */
    public function create(): array
    {
        $this->cleanup();

        $periode = PeriodePenilaian::where('status', 'aktif')->first();
        if (! $periode) {
            throw new RuntimeException('Tidak ada Periode Penilaian aktif di database.');
        }

        $sumberData = MasterSumberData::where('is_active', true)
            ->orderByRaw("CASE WHEN LOWER(nama) LIKE '%renstra%' THEN 0 ELSE 1 END")
            ->orderBy('urutan')
            ->first();
        $urusan = MasterUrusanPemerintahan::where('is_active', true)->orderBy('urutan')->first();
        $pemilik = MasterPemilikRisiko::where('is_active', true)->orderBy('urutan')->first();
        $spip = MasterSubUnsurSpip::where('is_active', true)->orderBy('urutan')->first();
        $fraud = MasterJenisFraud::where('is_active', true)->orderBy('urutan')->first();
        $penyebab = MasterPenyebabRisiko::where('is_active', true)->orderBy('urutan')->first();

        if (! $sumberData || ! $urusan || ! $pemilik || ! $spip || ! $fraud || ! $penyebab) {
            throw new RuntimeException('Data master aktif (Sumber Data / Urusan / Pemilik Risiko / SPIP / Jenis Fraud / Penyebab Risiko) belum lengkap di database.');
        }

        $opdA = Opd::create([
            'nama' => 'QA Live API Sandbox OPD A',
            'kode' => self::OPD_A_KODE,
            'kategori' => 'Dinas',
            'kepala' => 'Dr. QA Kepala OPD A',
            'urutan' => 9901,
            'is_active' => true,
        ]);

        $opdB = Opd::create([
            'nama' => 'QA Live API Sandbox OPD B',
            'kode' => self::OPD_B_KODE,
            'kategori' => 'Dinas',
            'kepala' => 'Drs. QA Kepala OPD B',
            'urutan' => 9902,
            'is_active' => true,
        ]);

        $password = 'QaLiveApi@2026!';
        $users = [
            'superadmin' => $this->makeQaUser('superadmin', 'QA Superadmin', 'Superadmin', null, 'Super Administrator', $password),
            'bapperida' => $this->makeQaUser('bapperida', 'QA Bapperida', 'Bapperida', null, 'Perencana Ahli Madya', $password),
            'operator_a' => $this->makeQaUser('operator_a', 'QA Operator OPD A', 'Operator OPD', $opdA->id, 'Staf Perencana', $password),
            'operator_b' => $this->makeQaUser('operator_b', 'QA Operator OPD B', 'Operator OPD', $opdB->id, 'Staf Perencana', $password),
            'kepala_a' => $this->makeQaUser('kepala_a', 'Dr. QA Kepala OPD A', 'Executive', $opdA->id, 'Kepala OPD', $password),
            'evaluator' => $this->makeQaUser('evaluator', 'QA Evaluator APIP', 'Evaluator / Reviewer', null, 'Auditor Muda', $password),
            'evaluator_b' => $this->makeQaUser('evaluator_b', 'QA Evaluator OPD B', 'Evaluator / Reviewer', null, 'Auditor Muda', $password),
            'korwas' => $this->makeQaUser('korwas', 'QA Koordinator Pengawas', 'Koordinator Pengawas', null, 'Inspektur Pembantu', $password),
            'bupati' => $this->makeQaUser('bupati', 'QA Pimpinan Daerah', 'Executive', null, 'Bupati', $password),
        ];

        AuditorOpdAssignment::create([
            'auditor_id' => $users['evaluator']->id,
            'opd_id' => $opdA->id,
            'periode_penilaian_id' => $periode->id,
            'assigned_by' => $users['korwas']->id,
            'tahun' => (int) $periode->tahun_penilaian,
            'is_active' => true,
        ]);

        AuditorOpdAssignment::create([
            'auditor_id' => $users['evaluator_b']->id,
            'opd_id' => $opdB->id,
            'periode_penilaian_id' => $periode->id,
            'assigned_by' => $users['korwas']->id,
            'tahun' => (int) $periode->tahun_penilaian,
            'is_active' => true,
        ]);

        $tokens = [];
        $credentials = [];
        foreach ($users as $key => $user) {
            $tokens[$key] = $user->createToken('live-api-qa')->plainTextToken;
            $credentials[$key] = [
                'identifier' => $user->email,
                'password' => $password,
            ];
        }

        return [
            'periode' => $periode,
            'opd_a' => $opdA,
            'opd_b' => $opdB,
            'master' => [
                'sumber_data' => $sumberData,
                'urusan' => $urusan,
                'pemilik_risiko' => $pemilik,
                'sub_unsur_spip' => $spip,
                'jenis_fraud' => $fraud,
                'penyebab_risiko' => $penyebab,
            ],
            'users' => $users,
            'tokens' => $tokens,
            'credentials' => $credentials,
        ];
    }

    /**
     * Reverse-dependency cleanup of all sandbox OPDs, users, and derived documents.
     */
    public function cleanup(): void
    {
        $opdIds = Opd::whereIn('kode', [self::OPD_A_KODE, self::OPD_B_KODE])->pluck('id')->all();
        $qaUsers = User::where('email', 'like', self::EMAIL_PREFIX.'%')->get();
        $userIds = $qaUsers->pluck('id')->all();

        DB::transaction(function () use ($opdIds, $qaUsers, $userIds) {
            if ($opdIds !== []) {
                $monitorIds = LaporanIkuMonitor::whereIn('opd_id', $opdIds)->pluck('id')->all();
                if ($monitorIds !== []) {
                    LaporanIkuItem::whereIn('laporan_iku_monitor_id', $monitorIds)->delete();
                    LaporanIkuMonitor::whereIn('id', $monitorIds)->delete();
                }

                $pengajuanIds = PengajuanPenilaianRisiko::whereIn('opd_id', $opdIds)->pluck('id')->all();
                if ($pengajuanIds !== []) {
                    PengajuanPenilaianRisikoItem::whereIn('pengajuan_id', $pengajuanIds)->delete();
                    PengajuanPenilaianRisiko::whereIn('id', $pengajuanIds)->delete();
                }

                FraudRiskAssessment::whereIn('opd_id', $opdIds)->delete();
                StatusFraudRiskAssessmentOpd::whereIn('opd_id', $opdIds)->delete();
                PencatatanKejadianRisiko::whereIn('opd_id', $opdIds)->delete();
                StatusKejadianRisikoOpd::whereIn('opd_id', $opdIds)->delete();

                $doc3bIds = IdentifikasiRisikoOpd::whereIn('opd_id', $opdIds)->pluck('id')->all();
                $item3bIds = $doc3bIds ? IdentifikasiRisikoOpdItem::whereIn('identifikasi_risiko_opd_id', $doc3bIds)->pluck('id')->all() : [];

                $doc3cIds = IdentifikasiRisikoOpdOperasional::whereIn('opd_id', $opdIds)->pluck('id')->all();
                $item3cIds = $doc3cIds ? IdentifikasiRisikoOpdOperasionalItem::whereIn('identifikasi_risiko_opd_operasional_id', $doc3cIds)->pluck('id')->all() : [];

                $analisisIds = AnalisisRisiko::query()
                    ->when($item3bIds !== [], fn ($q) => $q->orWhereIn('risiko_opd_item_id', $item3bIds))
                    ->when($item3cIds !== [], fn ($q) => $q->orWhereIn('risiko_operasional_item_id', $item3cIds))
                    ->pluck('id')
                    ->all();

                if ($analisisIds !== []) {
                    PemantauanPengendalianRisiko::whereIn('analisis_risiko_id', $analisisIds)->delete();
                    KomunikasiPengendalianRisiko::whereIn('analisis_risiko_id', $analisisIds)->delete();
                    TindakPengendalianRisiko::whereIn('analisis_risiko_id', $analisisIds)->delete();
                    AnalisisRisiko::whereIn('id', $analisisIds)->delete();
                }

                if ($item3bIds !== []) {
                    RootCauseAnalysis::whereIn('identifikasi_risiko_opd_item_id', $item3bIds)->delete();
                    IdentifikasiRisikoOpdItem::whereIn('id', $item3bIds)->delete();
                }
                if ($doc3bIds !== []) {
                    IdentifikasiRisikoOpd::whereIn('id', $doc3bIds)->delete();
                }

                if ($item3cIds !== []) {
                    RootCauseAnalysis::whereIn('identifikasi_risiko_opd_operasional_item_id', $item3cIds)->delete();
                    IdentifikasiRisikoOpdOperasionalItem::whereIn('id', $item3cIds)->delete();
                }
                if ($doc3cIds !== []) {
                    IdentifikasiRisikoOpdOperasional::whereIn('id', $doc3cIds)->delete();
                }

                $konteks2cIds = KonteksOperasional::whereIn('opd_id', $opdIds)->pluck('id')->all();
                if ($konteks2cIds !== []) {
                    $k2cItemIds = KonteksOperasionalItem::whereIn('konteks_operasional_id', $konteks2cIds)->pluck('id')->all();
                    if ($k2cItemIds !== []) {
                        KonteksOperasionalIndikator::whereIn('item_id', $k2cItemIds)->delete();
                    }
                    KonteksOperasionalItem::whereIn('konteks_operasional_id', $konteks2cIds)
                        ->where('jenis', 'sub_kegiatan')->delete();
                    KonteksOperasionalItem::whereIn('konteks_operasional_id', $konteks2cIds)
                        ->where('jenis', 'kegiatan')->delete();
                    KonteksOperasionalItem::whereIn('konteks_operasional_id', $konteks2cIds)
                        ->where('jenis', 'program')->delete();
                    KonteksOperasional::whereIn('id', $konteks2cIds)->delete();
                }

                $konteks2bIds = KonteksPenilaian::whereIn('opd_id', $opdIds)->pluck('id')->all();
                if ($konteks2bIds !== []) {
                    DB::table('konteks_penilaian_tujuan_indikators')->whereIn('konteks_penilaian_id', $konteks2bIds)->delete();
                    DB::table('konteks_penilaian_indikators')->whereIn('konteks_penilaian_id', $konteks2bIds)->delete();
                    DB::table('konteks_penilaian_sasarans')->whereIn('konteks_penilaian_id', $konteks2bIds)->delete();
                    KonteksPenilaian::whereIn('id', $konteks2bIds)->delete();
                }

                IndikatorPenilaian::whereIn('opd_id', $opdIds)->delete();
                SasaranPenilaian::whereIn('opd_id', $opdIds)->delete();
                TujuanIndikator::whereIn('opd_id', $opdIds)->delete();
                TujuanPenilaian::whereIn('opd_id', $opdIds)->delete();
                AuditorOpdAssignment::whereIn('opd_id', $opdIds)->delete();
                Opd::whereIn('id', $opdIds)->delete();
            }

            if ($userIds !== []) {
                AuditLog::whereIn('user_id', $userIds)->delete();
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->whereIn('tokenable_id', $userIds)
                    ->delete();
            }

            foreach ($qaUsers as $user) {
                $user->syncRoles([]);
                $user->delete();
            }
        });
    }

    private function makeQaUser(
        string $key,
        string $name,
        string $roleName,
        ?string $opdId,
        string $jabatan,
        string $password
    ): User {
        $user = User::create([
            'name' => $name,
            'email' => self::EMAIL_PREFIX.$key.'@pemda.test',
            'opd_id' => $opdId,
            'jabatan' => $jabatan,
            'role' => $roleName,
            'status' => 'active',
            'password' => Hash::make($password),
        ]);
        $user->assignRole($roleName);

        return $user;
    }
}
