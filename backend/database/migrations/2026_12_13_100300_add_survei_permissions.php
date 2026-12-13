<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * @var list<array{name: string, group: string, sort_order: int, description: string}>
     */
    private array $permissions = [
        ['name' => 'survei_1a.view', 'group' => 'Survei CEE (1A)', 'sort_order' => 22, 'description' => 'Melihat rekap hasil kuesioner Control Environment Evaluation (Form 1A)'],
        ['name' => 'survei_1a.create', 'group' => 'Survei CEE (1A)', 'sort_order' => 22, 'description' => 'Membuat penilaian CEE perangkat daerah (Form 1A)'],
        ['name' => 'survei_1a.edit', 'group' => 'Survei CEE (1A)', 'sort_order' => 22, 'description' => 'Mengubah jawaban responden dan hasil CEE (Form 1A)'],
        ['name' => 'survei_1a.delete', 'group' => 'Survei CEE (1A)', 'sort_order' => 22, 'description' => 'Menghapus penilaian CEE perangkat daerah (Form 1A)'],
        ['name' => 'survei_1b.view', 'group' => 'Survei Kelemahan (1B)', 'sort_order' => 23, 'description' => 'Melihat simpulan kelemahan lingkungan pengendalian dari dokumen (Form 1B)'],
        ['name' => 'survei_1b.create', 'group' => 'Survei Kelemahan (1B)', 'sort_order' => 23, 'description' => 'Membuat daftar kelemahan berdasarkan dokumen (Form 1B)'],
        ['name' => 'survei_1b.edit', 'group' => 'Survei Kelemahan (1B)', 'sort_order' => 23, 'description' => 'Mengubah sumber data, uraian kelemahan, dan klasifikasi sub-unsur (Form 1B)'],
        ['name' => 'survei_1b.delete', 'group' => 'Survei Kelemahan (1B)', 'sort_order' => 23, 'description' => 'Menghapus simpulan kelemahan berdasarkan dokumen (Form 1B)'],
        ['name' => 'survei_1c.view', 'group' => 'Survei Simpulan (1C)', 'sort_order' => 24, 'description' => 'Melihat simpulan survei persepsi lingkungan pengendalian (Form 1C)'],
        ['name' => 'survei_1c.create', 'group' => 'Survei Simpulan (1C)', 'sort_order' => 24, 'description' => 'Membuat simpulan survei persepsi perangkat daerah (Form 1C)'],
        ['name' => 'survei_1c.edit', 'group' => 'Survei Simpulan (1C)', 'sort_order' => 24, 'description' => 'Menyinkronkan dan mengubah catatan simpulan survei persepsi (Form 1C)'],
        ['name' => 'survei_1c.delete', 'group' => 'Survei Simpulan (1C)', 'sort_order' => 24, 'description' => 'Menghapus simpulan survei persepsi perangkat daerah (Form 1C)'],
    ];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ([
            'Log Audit Keamanan' => 25,
            'Banner Login & Publik' => 26,
            'Pengaturan Sistem' => 27,
        ] as $group => $sortOrder) {
            Permission::where('group', $group)->update(['sort_order' => $sortOrder]);
        }

        foreach ($this->permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                [
                    'group' => $permission['group'],
                    'category' => 'Survei',
                    'sort_order' => $permission['sort_order'],
                    'description' => $permission['description'],
                ]
            );
        }

        $allNames = array_column($this->permissions, 'name');
        $editorPermissions = array_values(array_filter(
            $allNames,
            static fn (string $name): bool => ! str_ends_with($name, '.delete')
        ));

        $roleGrantMap = [
            'Superadmin' => $allNames,
            'Operator OPD' => $allNames,
            'OPD' => $allNames,
            'Executive' => $editorPermissions,
            'Kepala OPD' => $editorPermissions,
        ];

        foreach ($roleGrantMap as $roleName => $permissionNames) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }

            foreach ($permissionNames as $permissionName) {
                if (! $role->hasPermissionTo($permissionName)) {
                    $role->givePermissionTo($permissionName);
                }
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::whereIn('name', array_column($this->permissions, 'name'))->delete();

        foreach ([
            'Log Audit Keamanan' => 22,
            'Banner Login & Publik' => 23,
            'Pengaturan Sistem' => 24,
        ] as $group => $sortOrder) {
            Permission::where('group', $group)->update(['sort_order' => $sortOrder]);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
