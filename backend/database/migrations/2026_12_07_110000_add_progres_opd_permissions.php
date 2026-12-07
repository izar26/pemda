<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $shiftedGroups = [
            'Pengaturan Sistem' => 24,
            'Banner Login & Publik' => 23,
            'Log Audit Keamanan' => 22,
        ];
        foreach ($shiftedGroups as $group => $sortOrder) {
            Permission::where('group', $group)->update(['sort_order' => $sortOrder]);
        }

        $newPermissions = [
            [
                'name' => 'progres_opd.view',
                'group' => 'Progres Pengerjaan OPD',
                'category' => 'Pelaporan & Dokumen',
                'sort_order' => 21,
                'description' => 'Melihat persentase progres pengerjaan 11 form SPIP dan tahapan approval seluruh OPD',
            ],
            [
                'name' => 'progres_opd.export',
                'group' => 'Progres Pengerjaan OPD',
                'category' => 'Pelaporan & Dokumen',
                'sort_order' => 21,
                'description' => 'Mengekspor rekap persentase progres pengerjaan seluruh OPD ke berkas Excel (.xlsx)',
            ],
        ];

        foreach ($newPermissions as $perm) {
            Permission::updateOrCreate(
                ['name' => $perm['name'], 'guard_name' => 'web'],
                [
                    'group' => $perm['group'],
                    'category' => $perm['category'],
                    'sort_order' => $perm['sort_order'],
                    'description' => $perm['description'],
                ]
            );
        }

        $permNames = array_column($newPermissions, 'name');
        foreach (['Superadmin', 'Administrator'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }

            foreach ($permNames as $permName) {
                if (! $role->hasPermissionTo($permName)) {
                    $role->givePermissionTo($permName);
                }
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::whereIn('name', [
            'progres_opd.view',
            'progres_opd.export',
        ])->delete();

        $restoredGroups = [
            'Log Audit Keamanan' => 21,
            'Banner Login & Publik' => 22,
            'Pengaturan Sistem' => 23,
        ];
        foreach ($restoredGroups as $group => $sortOrder) {
            Permission::where('group', $group)->update(['sort_order' => $sortOrder]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
