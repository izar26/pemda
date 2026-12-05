<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExecutiveRegionalLeaderRestrictionTest extends TestCase
{
    use RefreshDatabase;

    protected Opd $opdA;

    protected Opd $opdB;

    protected PeriodePenilaian $periode;

    protected User $bupati;

    protected User $sekda;

    protected User $kepalaOpd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);

        $this->periode = PeriodePenilaian::create([
            'nama_periode' => 'RPJMD 2026 - 2030',
            'tahun_mulai' => 2026,
            'tahun_akhir' => 2030,
            'tahun_penilaian' => 2026,
            'tanggal_mulai' => '2026-01-01',
            'tanggal_akhir' => '2026-12-31',
            'status' => 'aktif',
        ]);

        $this->opdA = Opd::create([
            'nama' => 'Dinas Pekerjaan Umum',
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

        $this->bupati = User::factory()->create([
            'name' => 'Bupati Uji',
            'email' => 'bupati.uji@pemda.go.id',
            'jabatan' => 'Bupati',
            'opd_id' => null,
            'role' => 'Executive',
            'status' => 'active',
        ]);
        $this->bupati->assignRole('Executive');

        $this->sekda = User::factory()->create([
            'name' => 'Sekda Uji',
            'email' => 'sekda.uji@pemda.go.id',
            'jabatan' => 'Sekda',
            'opd_id' => null,
            'role' => 'Executive',
            'status' => 'active',
        ]);
        $this->sekda->assignRole('Executive');

        $this->kepalaOpd = User::factory()->create([
            'name' => 'Kepala DPUTR',
            'email' => 'kadis.dputr@pemda.go.id',
            'jabatan' => 'Kepala OPD',
            'opd_id' => $this->opdA->id,
            'role' => 'Executive',
            'status' => 'active',
        ]);
        $this->kepalaOpd->assignRole('Executive');
    }

    public function test_bupati_and_sekda_can_access_dashboard_and_all_opd_reports_only(): void
    {
        foreach ([$this->bupati, $this->sekda] as $leader) {
            Sanctum::actingAs($leader);

            $this->getJson('/api/auth/me')
                ->assertOk()
                ->assertJsonPath('user.is_pimpinan_daerah', true);

            $this->getJson('/api/dashboard/stats')->assertOk();
            $this->getJson('/api/dashboard/recent-activities')->assertOk();
            $this->getJson('/api/risiko/pengajuan/pending-counts')->assertOk();
            $this->getJson('/api/perencanaan/periode/active')->assertOk();
            $this->getJson('/api/opds?all=true')->assertOk();

            foreach ([$this->opdA->id, $this->opdB->id] as $targetOpdId) {
                foreach (['2b', '4', '9', '10', 'fra'] as $formCode) {
                    $this->getJson("/api/risiko/laporan/{$formCode}?opd_id={$targetOpdId}&tahun=2026")
                        ->assertOk();
                }

                $this->getJson("/api/risiko/laporan-iku?opd_id={$targetOpdId}&tahun=2026&triwulan=1")
                    ->assertOk();
            }

            // Operational, Audit Log, Review, and Account Settings endpoints must return 403
            $this->getJson('/api/audit-logs')->assertForbidden();
            $this->get('/api/audit-logs/export')->assertForbidden();
            $this->getJson('/api/pengawasan/review-risiko')->assertForbidden();
            $this->getJson("/api/risiko/identifikasi-opd/current?opd_id={$this->opdA->id}")->assertForbidden();
            $this->getJson("/api/risiko/pemantauan-pengendalian?opd_id={$this->opdA->id}&periode_penilaian_id={$this->periode->id}")->assertForbidden();
            $this->getJson("/api/risiko/kejadian-risiko?opd_id={$this->opdA->id}&periode_penilaian_id={$this->periode->id}")->assertForbidden();
            $this->getJson('/api/perencanaan/tujuan')->assertForbidden();
            $this->putJson('/api/risiko/laporan-iku', ['triwulan' => 1, 'items' => []])->assertForbidden();
            $this->putJson('/api/auth/profile', ['name' => 'Diubah'])->assertForbidden();
            $this->putJson('/api/auth/password', [
                'current_password' => 'Password@123',
                'password' => 'NewPassword@123',
                'password_confirmation' => 'NewPassword@123',
            ])->assertForbidden();
            $this->postJson('/api/auth/2fa/setup')->assertForbidden();
        }
    }

    public function test_kepala_opd_retains_review_audit_and_profile_access(): void
    {
        Sanctum::actingAs($this->kepalaOpd);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.is_pimpinan_daerah', false);

        $this->getJson('/api/audit-logs')->assertOk();
        $this->getJson('/api/pengawasan/review-risiko')->assertOk();
        $this->postJson('/api/auth/2fa/setup')->assertOk();
    }
}
