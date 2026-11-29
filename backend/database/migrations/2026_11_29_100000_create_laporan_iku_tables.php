<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_iku_monitors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('periode_penilaian_id')
                ->constrained('periode_penilaians')
                ->cascadeOnDelete();
            $table->foreignUuid('opd_id')
                ->constrained('opds')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('triwulan');
            $table->string('penanggung_jawab', 150)->nullable();
            $table->foreignUuid('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignUuid('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['periode_penilaian_id', 'opd_id', 'triwulan'], 'uq_laporan_iku_monitor_scope');
        });

        Schema::create('laporan_iku_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('laporan_iku_monitor_id')
                ->constrained('laporan_iku_monitors')
                ->cascadeOnDelete();
            $table->foreignUuid('indikator_penilaian_id')
                ->constrained('indikator_penilaians')
                ->cascadeOnDelete();
            $table->unsignedInteger('urutan')->default(1);
            $table->string('realisasi', 100)->nullable();
            $table->decimal('capaian_persen', 8, 2)->nullable();
            $table->string('status_capaian', 50)->nullable();
            $table->text('hambatan')->nullable();
            $table->string('risk_source_type', 10)->nullable();
            $table->foreignUuid('risiko_opd_item_id')
                ->nullable()
                ->constrained('identifikasi_risiko_opd_items')
                ->nullOnDelete();
            $table->foreignUuid('risiko_operasional_item_id')
                ->nullable()
                ->constrained('identifikasi_risiko_opd_operasional_items')
                ->nullOnDelete();
            $table->text('risiko_teridentifikasi')->nullable();
            $table->string('keterjadian_risiko', 10)->nullable();
            $table->text('uraian_keterjadian')->nullable();
            $table->text('dampak_iku')->nullable();
            $table->text('pengendalian_dilaksanakan')->nullable();
            $table->text('rencana_tindak_lanjut')->nullable();
            $table->text('pic_batas_waktu')->nullable();
            $table->timestamps();

            $table->unique(['laporan_iku_monitor_id', 'indikator_penilaian_id'], 'uq_laporan_iku_item_indikator');
            $table->index(['laporan_iku_monitor_id', 'urutan'], 'idx_laporan_iku_item_urutan');
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            ['name' => 'laporan_iku.view', 'description' => 'Melihat laporan pemantauan IKU & risiko perangkat daerah'],
            ['name' => 'laporan_iku.edit', 'description' => 'Mengisi dan memperbarui realisasi serta pemantauan risiko pada Laporan IKU'],
            ['name' => 'laporan_iku.export', 'description' => 'Mengekspor Laporan IKU ke berkas Excel (.xlsx) dan cetak dokumen'],
        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(
                ['name' => $perm['name'], 'guard_name' => 'web'],
                [
                    'group' => 'Laporan IKU',
                    'category' => 'Pelaporan & Dokumen',
                    'sort_order' => 17,
                    'description' => $perm['description'],
                ]
            );
        }

        $roleGrantMap = [
            'Superadmin' => ['laporan_iku.view', 'laporan_iku.edit', 'laporan_iku.export'],
            'Admin Office' => ['laporan_iku.view', 'laporan_iku.edit', 'laporan_iku.export'],
            'Operator OPD' => ['laporan_iku.view', 'laporan_iku.edit', 'laporan_iku.export'],
            'OPD' => ['laporan_iku.view', 'laporan_iku.edit', 'laporan_iku.export'],
            'Evaluator / Reviewer' => ['laporan_iku.view', 'laporan_iku.export'],
            'Auditor' => ['laporan_iku.view', 'laporan_iku.export'],
            'Koordinator Pengawas' => ['laporan_iku.view', 'laporan_iku.export'],
            'Inspektorat' => ['laporan_iku.view', 'laporan_iku.export'],
            'Bapperida' => ['laporan_iku.view', 'laporan_iku.export'],
            'Executive' => ['laporan_iku.view', 'laporan_iku.export'],
            'Kepala OPD' => ['laporan_iku.view', 'laporan_iku.export'],
        ];

        foreach ($roleGrantMap as $roleName => $perms) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if (! $role) {
                continue;
            }

            foreach ($perms as $permName) {
                if (! $role->hasPermissionTo($permName)) {
                    $role->givePermissionTo($permName);
                }
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_iku_items');
        Schema::dropIfExists('laporan_iku_monitors');
    }
};
