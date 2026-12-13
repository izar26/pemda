<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identifikasi_risiko_opd_operasional_items', function (Blueprint $table) {
            $table->uuid('konteks_operasional_indikator_id')
                ->nullable()
                ->after('operasional_sub_kegiatan_id');

            $table->foreign('konteks_operasional_indikator_id', 'fk_iroo_items_konteks_indikator')
                ->references('id')
                ->on('konteks_operasional_indikators')
                ->nullOnDelete();

            $table->index('konteks_operasional_indikator_id', 'idx_iroo_items_konteks_indikator');
        });
    }

    public function down(): void
    {
        Schema::table('identifikasi_risiko_opd_operasional_items', function (Blueprint $table) {
            $table->dropForeign('fk_iroo_items_konteks_indikator');
            $table->dropIndex('idx_iroo_items_konteks_indikator');
            $table->dropColumn('konteks_operasional_indikator_id');
        });
    }
};
