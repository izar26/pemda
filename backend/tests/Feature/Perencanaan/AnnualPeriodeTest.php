<?php

declare(strict_types=1);

namespace Tests\Feature\Perencanaan;

use App\Models\AuditLog;
use App\Models\Opd;
use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\PengajuanPenilaianRisiko;
use App\Models\User;
use App\Services\Perencanaan\PeriodeContextResolver;
use App\Services\Rbac\RoleService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AnnualPeriodeTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    private User $admin;

    private PeriodePenilaian $source;

    private PeriodePenilaian $target;

    private Opd $opd;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-01');
        $this->seed(RbacSeeder::class);
        $this->super = User::factory()->create()->assignRole('Superadmin');
        $this->admin = User::factory()->create()->assignRole('Administrator');
        $this->opd = Opd::create(['nama' => 'Dinas Kesehatan', 'kode' => '1.02', 'singkatan' => 'DINKES', 'kategori' => 'Dinas', 'is_active' => true]);
        $this->actingAs($this->super)->postJson('/api/perencanaan/periode', [
            'tahun_mulai' => 2025, 'tahun_akhir' => 2029, 'tahun_penilaian' => 2026,
            'tanggal_mulai' => '2026-01-02', 'tanggal_akhir' => '2026-12-30', 'status' => 'aktif',
        ])->assertCreated();
        $this->source = PeriodeContextResolver::resolve();
        $this->target = PeriodeContextResolver::resolve(2027);
        $this->url = "/api/perencanaan/periode/{$this->source->id}/switch-tahun";
    }

    public function test_activation_is_idempotent_and_preserves_approval_and_dates(): void
    {
        $this->assertDatabaseCount('periode_penilaians', 5);
        $submission = $this->source->pengajuanPenilaians()->create(['opd_id' => $this->opd->id, 'status' => 'approved']);
        $this->actingAs($this->admin);
        $payload = ['tahun_penilaian' => 2027, 'expected_active_periode_id' => $this->source->id];
        $this->patchJson($this->url, $payload)->assertOk()->assertJsonPath('data.id', $this->target->id);
        $this->patchJson($this->url, $payload)->assertOk();
        $this->assertSame(1, PeriodePenilaian::where('status', 'aktif')->count());
        $this->assertSame('arsip', $this->source->fresh()->status);
        $this->assertSame(2026, $this->source->fresh()->tahun_penilaian);
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertSame(0, $this->target->pengajuanPenilaians()->count());
        $this->patchJson($this->url, ['tahun_penilaian' => 2028, 'expected_active_periode_id' => $this->source->id])->assertConflict();
        $this->patchJson("/api/perencanaan/periode/{$this->source->id}/activate", ['expected_active_periode_id' => $this->target->id])->assertOk();
        $this->assertSame($this->source->id, PeriodeContextResolver::resolve()->id);
    }

    public function test_pending_review_requires_authorized_override_and_a_reason(): void
    {
        $this->source->pengajuanPenilaians()->create(['opd_id' => $this->opd->id, 'status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR]);
        $normal = ['tahun_penilaian' => 2027, 'expected_active_periode_id' => $this->source->id];
        $forced = $normal + ['override' => true, 'alasan' => 'Penyiapan tahun berikutnya'];
        $this->actingAs($this->admin)->patchJson($this->url, $normal)->assertUnprocessable();
        $this->patchJson($this->url, $forced)->assertForbidden();
        $this->patchJson("/api/perencanaan/periode/{$this->target->id}/activate")->assertUnprocessable();
        $this->actingAs($this->super)->patchJson($this->url, $normal + ['override' => true])->assertJsonValidationErrors('alasan');
        $this->patchJson($this->url, $forced)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'periode.override_tahun', 'user_id' => $this->super->id, 'auditable_id' => $this->target->id]);
        $this->assertSame(1, $this->source->pendingSubmissions()->count());
        $this->assertSame(0, $this->target->pendingSubmissions()->count());
    }

    public function test_stale_browser_and_archived_writes_are_rejected_even_for_superadmin(): void
    {
        $this->withHeader('X-Periode-Id', $this->target->id)->postJson('/api/perencanaan/tujuan', [])->assertConflict();
        $this->withHeader('X-Periode-Id', $this->source->id)->putJson('/api/risiko/laporan-iku', ['tahun' => 2027])->assertConflict();
        $this->postJson('/api/perencanaan/tujuan', ['periode_penilaian_id' => $this->target->id])->assertConflict();
        $this->assertDatabaseCount('tujuan_penilaians', 0);
    }

    public function test_auditor_assignment_and_access_are_independent_by_year(): void
    {
        foreach ([[$this->source, $this->admin], [$this->target, $this->super]] as [$year,$user]) {
            AuditorOpdAssignment::create(['opd_id' => $this->opd->id, 'periode_penilaian_id' => $year->id, 'auditor_id' => $user->id, 'assigned_by' => $this->super->id, 'is_active' => true]);
        }
        $this->assertSame([$this->opd->id], $this->admin->strictlyAssignedAuditorOpdIds());
        $this->patchJson($this->url, ['tahun_penilaian' => 2027])->assertOk();
        $this->assertSame([], $this->admin->strictlyAssignedAuditorOpdIds());
        $this->assertSame([$this->opd->id], $this->super->strictlyAssignedAuditorOpdIds());
    }

    public function test_missing_report_year_never_falls_back_to_active(): void
    {
        $this->expectException(NotFoundHttpException::class);
        PeriodeContextResolver::resolve(2035);
    }

    public function test_delegated_override_cannot_be_granted_by_regular_administrator(): void
    {
        $service = app(RoleService::class);
        $permissions = ['periode.edit', 'periode.override_tahun'];
        $this->actingAs($this->admin);
        try {
            $service->createRole('Operator Tahun', null, $permissions, $this->admin);
            $this->fail('Administrator tidak boleh mendelegasikan aktivasi paksa.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('permissions', $exception->errors());
        }
        $this->actingAs($this->super);
        $role = $service->createRole('Operator Tahun', null, $permissions, $this->super);
        $operator = User::factory()->create()->assignRole($role);
        $this->source->pengajuanPenilaians()->create(['opd_id' => $this->opd->id, 'status' => PengajuanPenilaianRisiko::STATUS_IN_REVIEW_AUDITOR]);
        $this->actingAs($operator)->patchJson($this->url, [
            'tahun_penilaian' => 2027, 'expected_active_periode_id' => $this->source->id, 'override' => true, 'alasan' => 'Pergantian terjadwal',
        ])->assertOk()->assertJsonPath('data.id', $this->target->id);
    }

    public function test_activation_rolls_back_when_audit_write_fails(): void
    {
        AuditLog::creating(static function ($log) {
            if ($log->action === 'periode.override_tahun') {
                throw new \RuntimeException('Gagal menyimpan audit');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->patchJson($this->url, [
                'tahun_penilaian' => 2027, 'expected_active_periode_id' => $this->source->id, 'override' => true, 'alasan' => 'Pengujian kegagalan',
            ]);
            $this->fail('Aktivasi harus dibatalkan jika audit gagal.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Gagal menyimpan audit', $exception->getMessage());
        }
        $this->assertSame('aktif', $this->source->fresh()->status);
        $this->assertSame('tidak_aktif', $this->target->fresh()->status);
    }

    public function test_annual_identity_cannot_be_changed_from_edit_form(): void
    {
        $payload = $this->source->only(['nama_periode', 'tahun_mulai', 'tahun_akhir', 'status']) + [
            'tahun_penilaian' => 2028, 'tanggal_mulai' => '2028-01-02', 'tanggal_akhir' => '2028-12-30',
        ];
        $this->putJson('/api/perencanaan/periode/'.$this->source->id, $payload)->assertJsonValidationErrors('tahun_penilaian');
        $this->assertSame(2026, $this->source->fresh()->tahun_penilaian);
    }
}
