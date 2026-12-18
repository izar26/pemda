<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'periode.override_tahun', 'guard_name' => 'web'], [
            'category' => 'Perencanaan Kinerja', 'group' => 'Periode Penilaian', 'sort_order' => 6,
            'description' => 'Mengaktifkan tahun meski pengajuan masih berjalan',
        ]);
        Role::where('name', 'Superadmin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'periode.override_tahun')->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
