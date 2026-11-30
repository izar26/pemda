<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_penilaian_risikos', function (Blueprint $table) {
            $table->longText('kepala_opd_ttd_data')->nullable()->after('kepala_opd_approved_at');
            $table->string('kepala_opd_ttd_nama', 255)->nullable()->after('kepala_opd_ttd_data');
            $table->string('kepala_opd_ttd_nip', 100)->nullable()->after('kepala_opd_ttd_nama');
            $table->string('kepala_opd_ttd_jabatan', 255)->nullable()->after('kepala_opd_ttd_nip');
            $table->string('kepala_opd_ttd_tempat', 150)->nullable()->after('kepala_opd_ttd_jabatan');
            $table->date('kepala_opd_ttd_tanggal')->nullable()->after('kepala_opd_ttd_tempat');
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_penilaian_risikos', function (Blueprint $table) {
            $table->dropColumn([
                'kepala_opd_ttd_data',
                'kepala_opd_ttd_nama',
                'kepala_opd_ttd_nip',
                'kepala_opd_ttd_jabatan',
                'kepala_opd_ttd_tempat',
                'kepala_opd_ttd_tanggal',
            ]);
        });
    }
};
