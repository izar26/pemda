<?php

declare(strict_types=1);

namespace Tests\Feature\Survei;

use App\Models\Permission;
use App\Models\Role;

class SurveiRbacTest extends SurveiTestCase
{
    public function test_dua_belas_permission_survei_tersedia(): void
    {
        $expected = [
            'survei_1a.view', 'survei_1a.create', 'survei_1a.edit', 'survei_1a.delete',
            'survei_1b.view', 'survei_1b.create', 'survei_1b.edit', 'survei_1b.delete',
            'survei_1c.view', 'survei_1c.create', 'survei_1c.edit', 'survei_1c.delete',
        ];

        $this->assertSame(12, Permission::whereIn('name', $expected)->count());
        $this->assertSame(['Survei'], Permission::whereIn('name', $expected)->pluck('category')->unique()->values()->all());
    }

    public function test_permission_diberikan_ke_role_sesuai_kebijakan(): void
    {
        $superadmin = Role::where('name', 'Superadmin')->firstOrFail();
        $operator = Role::where('name', 'Operator OPD')->firstOrFail();
        $executive = Role::where('name', 'Executive')->firstOrFail();

        foreach (['survei_1a', 'survei_1b', 'survei_1c'] as $module) {
            $this->assertTrue($superadmin->hasPermissionTo("{$module}.delete"));
            $this->assertTrue($operator->hasPermissionTo("{$module}.delete"));
            $this->assertTrue($executive->hasPermissionTo("{$module}.edit"));
            $this->assertFalse($executive->hasPermissionTo("{$module}.delete"));
        }
    }

    public function test_operator_hanya_dapat_mengakses_opd_sendiri(): void
    {
        $this->actingAs($this->operator)
            ->getJson('/api/survei/cee?'.http_build_query([
                'periode_penilaian_id' => $this->periode->id,
                'opd_id' => $this->otherOpd->id,
            ]))
            ->assertForbidden();

        $this->actingAs($this->operator)
            ->getJson('/api/survei/cee?'.http_build_query([
                'periode_penilaian_id' => $this->periode->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.opd.id', $this->opd->id);
    }

    public function test_pimpinan_daerah_tanpa_opd_ditolak_sedangkan_kepala_opd_diizinkan(): void
    {
        $this->actingAs($this->regionalLeader)
            ->getJson('/api/survei/kelemahan?'.http_build_query([
                'periode_penilaian_id' => $this->periode->id,
            ]))
            ->assertForbidden();

        $this->actingAs($this->kepalaOpd)
            ->getJson('/api/survei/kelemahan?'.http_build_query([
                'periode_penilaian_id' => $this->periode->id,
            ]))
            ->assertOk();
    }

    public function test_kepala_opd_tidak_memiliki_akses_hapus_pada_semua_form_survei(): void
    {
        foreach (['cee', 'kelemahan', 'simpulan'] as $form) {
            $this->actingAs($this->kepalaOpd)
                ->deleteJson("/api/survei/{$form}", $this->contextPayload())
                ->assertForbidden();
        }
    }
}
