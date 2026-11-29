<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tujuan_indikators', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('periode_penilaian_id')
                ->constrained('periode_penilaians')
                ->cascadeOnDelete();
            $table->foreignUuid('opd_id')
                ->constrained('opds')
                ->cascadeOnDelete();
            $table->foreignUuid('tujuan_penilaian_id')
                ->constrained('tujuan_penilaians')
                ->cascadeOnDelete();

            $table->text('indikator');
            $table->string('target', 100)->nullable();
            $table->string('satuan', 100)->nullable();
            $table->unsignedInteger('urutan')->default(1);

            $table->foreignUuid('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['tujuan_penilaian_id', 'urutan'], 'idx_tujuan_indikator_urutan');
            $table->index(['periode_penilaian_id', 'opd_id'], 'idx_tujuan_indikator_periode_opd');
        });

        Schema::create('konteks_penilaian_tujuan_indikators', function (Blueprint $table) {
            $table->uuid('konteks_penilaian_id');
            $table->uuid('tujuan_indikator_id');
            $table->unsignedInteger('urutan')->default(1);
            $table->timestamps();

            $table->primary(['konteks_penilaian_id', 'tujuan_indikator_id'], 'pk_konteks_tujuan_indikator');

            $table->foreign('konteks_penilaian_id')
                ->references('id')
                ->on('konteks_penilaians')
                ->cascadeOnDelete();

            $table->foreign('tujuan_indikator_id')
                ->references('id')
                ->on('tujuan_indikators')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('konteks_penilaian_tujuan_indikators');
        Schema::dropIfExists('tujuan_indikators');
    }
};
