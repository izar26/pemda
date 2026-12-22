<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const RIGHTS = ['periode.monitoring_schedule' => 'Mengatur jadwal pemantauan', 'periode.monitoring_extend' => 'Memperpanjang jadwal pemantauan'];

    public function up(): void
    {
        Schema::table('periode_penilaians', function (Blueprint $table) {
            $table->date('monitoring_tanggal_mulai')->nullable();
            $table->date('monitoring_tanggal_akhir')->nullable();
            $table->date('monitoring_tanggal_perpanjangan')->nullable();
            $table->text('monitoring_alasan_perpanjangan')->nullable();
        });
        foreach (self::RIGHTS as $name => $description) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['category' => 'Perencanaan Kinerja', 'group' => 'Periode Penilaian', 'sort_order' => 7, 'description' => $description]);
            Role::where('name', 'Superadmin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('periode_penilaians', fn (Blueprint $table) => $table->dropColumn(['monitoring_tanggal_mulai', 'monitoring_tanggal_akhir', 'monitoring_tanggal_perpanjangan', 'monitoring_alasan_perpanjangan']));
        Permission::whereIn('name', array_keys(self::RIGHTS))->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
