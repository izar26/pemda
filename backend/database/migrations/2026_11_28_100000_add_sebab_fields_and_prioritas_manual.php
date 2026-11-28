<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identifikasi_risiko_opd_items', function (Blueprint $table) {
            $table->text('uraian_sebab')->nullable()->after('pemilik_risiko');
            $table->string('sumber_risiko', 50)->nullable()->after('uraian_sebab');
        });

        Schema::table('identifikasi_risiko_opd_operasional_items', function (Blueprint $table) {
            $table->text('uraian_sebab')->nullable()->after('pemilik_risiko');
            $table->string('sumber_risiko', 50)->nullable()->after('uraian_sebab');
        });

        Schema::table('analisis_risikos', function (Blueprint $table) {
            $table->boolean('is_prioritas_manual')->default(false)->after('rencana_tindak');
        });
    }

    public function down(): void
    {
        Schema::table('analisis_risikos', function (Blueprint $table) {
            $table->dropColumn('is_prioritas_manual');
        });

        Schema::table('identifikasi_risiko_opd_operasional_items', function (Blueprint $table) {
            $table->dropColumn(['uraian_sebab', 'sumber_risiko']);
        });

        Schema::table('identifikasi_risiko_opd_items', function (Blueprint $table) {
            $table->dropColumn(['uraian_sebab', 'sumber_risiko']);
        });
    }
};
