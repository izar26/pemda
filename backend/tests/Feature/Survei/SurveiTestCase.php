<?php

declare(strict_types=1);

namespace Tests\Feature\Survei;

use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class SurveiTestCase extends TestCase
{
    use RefreshDatabase;

    protected Opd $opd;

    protected Opd $otherOpd;

    protected User $superadmin;

    protected User $operator;

    protected User $otherOperator;

    protected User $kepalaOpd;

    protected User $regionalLeader;

    protected PeriodePenilaian $periode;

    protected MasterUrusanPemerintahan $urusan;

    protected MasterSumberData $sumberLhp;

    protected MasterSumberData $sumberMedia;

    protected MasterSumberData $sumberInspektur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->opd = Opd::create([
            'nama' => 'Dinas Pekerjaan Umum dan Tata Ruang',
            'kode' => 'DPUTR',
            'kategori' => 'Dinas',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->otherOpd = Opd::create([
            'nama' => 'Dinas Komunikasi dan Informatika',
            'kode' => 'Diskominfo',
            'kategori' => 'Dinas',
            'urutan' => 2,
            'is_active' => true,
        ]);

        $this->superadmin = User::factory()->create([
            'email' => 'superadmin_survei@pemda.go.id',
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $this->superadmin->assignRole('Superadmin');

        $this->operator = User::factory()->create([
            'email' => 'operator_survei@pemda.go.id',
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $this->operator->assignRole('Operator OPD');

        $this->otherOperator = User::factory()->create([
            'email' => 'operator_lain@pemda.go.id',
            'opd_id' => $this->otherOpd->id,
            'status' => 'active',
        ]);
        $this->otherOperator->assignRole('Operator OPD');

        $this->kepalaOpd = User::factory()->create([
            'email' => 'kepala_survei@pemda.go.id',
            'opd_id' => $this->opd->id,
            'status' => 'active',
        ]);
        $this->kepalaOpd->assignRole('Executive');

        $this->regionalLeader = User::factory()->create([
            'email' => 'sekda_survei@pemda.go.id',
            'opd_id' => null,
            'jabatan' => 'Sekda',
            'status' => 'active',
        ]);
        $this->regionalLeader->assignRole('Executive');

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026 - 2030',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2027,
            'tanggal_mulai' => '2027-01-02',
            'tanggal_akhir' => '2027-12-30',
            'status' => 'aktif',
        ]);

        $this->urusan = MasterUrusanPemerintahan::create([
            'kode' => '1.03',
            'nama' => 'Pekerjaan Umum dan Penataan Ruang',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->sumberLhp = MasterSumberData::create([
            'nama' => 'LHP BPK',
            'urutan' => 1,
            'is_active' => true,
        ]);

        $this->sumberMedia = MasterSumberData::create([
            'nama' => 'Media massa',
            'urutan' => 2,
            'is_active' => true,
        ]);

        $this->sumberInspektur = MasterSumberData::create([
            'nama' => 'SK Inspektur Daerah',
            'urutan' => 3,
            'is_active' => true,
        ]);
    }

    /**
     * @return list<array{nomor: int, r1: int, r2: int, r3: int, r4: int, r5: int, r6: int}>
     */
    protected function ceeJawabans(int $score = 3): array
    {
        $rows = [];

        for ($nomor = 1; $nomor <= 37; $nomor++) {
            $rows[] = [
                'nomor' => $nomor,
                'r1' => $score,
                'r2' => $score,
                'r3' => $score,
                'r4' => $score,
                'r5' => $score,
                'r6' => $score,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    protected function contextPayload(): array
    {
        return [
            'periode_penilaian_id' => $this->periode->id,
            'opd_id' => $this->opd->id,
        ];
    }
}
