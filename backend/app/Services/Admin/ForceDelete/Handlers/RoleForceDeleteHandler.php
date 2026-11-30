<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\Role;
use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RoleForceDeleteHandler implements ForceDeleteHandler
{
    public function supports(): array
    {
        return ['role'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        $role = Role::findOrFail($id);
        $canForce = ! $role->is_system;
        $blockedReason = $role->is_system
            ? "Peran sistem bawaan ('{$role->name}') diproteksi mutlak dan tidak dapat dihapus."
            : null;

        $counts = [
            'Pegawai yang Memiliki Peran Ini (Akan Dicabut)' => $role->users()->count(),
        ];

        return ForceDeleteImpactBuilder::build(
            'role',
            $id,
            "Peran (Role): {$role->name}",
            $counts,
            ['Peran ini akan dicabut dari seluruh pegawai terkait sebelum dihapus.'],
            $canForce,
            $blockedReason
        );
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        $role = Role::findOrFail($id);
        DB::table('model_has_roles')->where('role_id', $role->id)->delete();
        DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
        $role->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
