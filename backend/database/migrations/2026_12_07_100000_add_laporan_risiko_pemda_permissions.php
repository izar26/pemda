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

        // Geser sort_order grup setelah Pelaporan & Dokumen agar Laporan Risiko Seluruh OPD menempati urutan 20.
        $shiftedGroups = [
            'Pengaturan Sistem' => 23,
            'Banner Login & Publik' => 22,
            'Log Audit Keamanan' => 21,
        ];
        foreach ($shiftedGroups as $group => $sortOrder) {
            Permission::where('group', $group)->update(['sort_order' => $sortOrder]);
        }

        $newPermissions = [
            [
                'name' => 'laporan_risiko_pemda.view',
                'group' => 'Laporan Risiko Seluruh OPD',
                'category' => 'Pelaporan & Dokumen',
                'sort_order' => 20,
                'description' => 'Melihat Laporan Risiko Seluruh OPD hasil konsolidasi Risiko Strategis OPD (3B) & Analisis Risiko (Form 4)',
            ],
            [
                'name' => 'laporan_risiko_pemda.export',
                'group' => 'Laporan Risiko Seluruh OPD',
                'category' => 'Pelaporan & Dokumen',
                'sort_order' => 20,
                'description' => 'Mengekspor Laporan Risiko Seluruh OPD ke berkas Excel (.xlsx) dan cetak dokumen',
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
        foreach (['Superadmin', 'Bapperida'] as $roleName) {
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
            'laporan_risiko_pemda.view',
            'laporan_risiko_pemda.export',
        ])->delete();

        $restoredGroups = [
            'Log Audit Keamanan' => 20,
            'Banner Login & Publik' => 21,
            'Pengaturan Sistem' => 22,
        ];
        foreach ($restoredGroups as $group => $sortOrder) {
            Permission::where('group', $group)->update(['sort_order' => $sortOrder]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
