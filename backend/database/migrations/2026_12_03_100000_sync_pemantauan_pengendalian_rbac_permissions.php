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

        // Update label & deskripsi Identifikasi OPD agar tidak lagi mencantumkan Form 9 & 10
        Permission::where('group', 'Identifikasi OPD (3B - 10 & FRA)')
            ->update(['group' => 'Identifikasi OPD (3B - 8 & FRA)']);

        $updatedDescriptions = [
            'identifikasi_risiko_opd.view' => 'Melihat identifikasi risiko strategis OPD Form 3B & rangkaian Form 4-8 serta FRA',
            'identifikasi_risiko_opd.create' => 'Menambahkan data risiko OPD baru pada rangkaian Form 3B-8',
            'identifikasi_risiko_opd.export' => 'Mengekspor atau mencetak berkas Form 3B-8 dan FRA',
        ];
        foreach ($updatedDescriptions as $name => $description) {
            Permission::where('name', $name)->update(['description' => $description]);
        }

        $newPermissions = [
            [
                'name' => 'pemantauan_pengendalian.view',
                'group' => 'Pemantauan Pengendalian',
                'category' => 'Pemantauan & Pengendalian',
                'sort_order' => 16,
                'description' => 'Melihat rancangan pemantauan pengendalian intern (Form 9) pasca-persetujuan Pengawas',
            ],
            [
                'name' => 'pemantauan_pengendalian.edit',
                'group' => 'Pemantauan Pengendalian',
                'category' => 'Pemantauan & Pengendalian',
                'sort_order' => 16,
                'description' => 'Mengisi dan memperbarui pemantauan pengendalian intern (Form 9) pasca-persetujuan Pengawas',
            ],
            [
                'name' => 'kejadian_risiko.view',
                'group' => 'Kejadian Risiko',
                'category' => 'Pemantauan & Pengendalian',
                'sort_order' => 17,
                'description' => 'Melihat pencatatan kejadian risiko nyata (Form 10) pasca-persetujuan Pengawas',
            ],
            [
                'name' => 'kejadian_risiko.create',
                'group' => 'Kejadian Risiko',
                'category' => 'Pemantauan & Pengendalian',
                'sort_order' => 17,
                'description' => 'Menambahkan catatan kejadian risiko baru (Form 10) pasca-persetujuan Pengawas',
            ],
            [
                'name' => 'kejadian_risiko.edit',
                'group' => 'Kejadian Risiko',
                'category' => 'Pemantauan & Pengendalian',
                'sort_order' => 17,
                'description' => 'Mengubah catatan kejadian risiko & konfirmasi nihil (Form 10) pasca-persetujuan Pengawas',
            ],
            [
                'name' => 'kejadian_risiko.delete',
                'group' => 'Kejadian Risiko',
                'category' => 'Pemantauan & Pengendalian',
                'sort_order' => 17,
                'description' => 'Menghapus catatan kejadian risiko (Form 10) pasca-persetujuan Pengawas',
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

        $allNewPermNames = array_column($newPermissions, 'name');

        foreach (['Superadmin', 'Admin Office', 'Operator OPD', 'OPD'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }

            foreach ($allNewPermNames as $permName) {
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
            'pemantauan_pengendalian.view',
            'pemantauan_pengendalian.edit',
            'kejadian_risiko.view',
            'kejadian_risiko.create',
            'kejadian_risiko.edit',
            'kejadian_risiko.delete',
        ])->delete();

        Permission::where('group', 'Identifikasi OPD (3B - 8 & FRA)')
            ->update(['group' => 'Identifikasi OPD (3B - 10 & FRA)']);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
