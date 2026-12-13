<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei_simpulans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('periode_penilaian_id')
                ->constrained('periode_penilaians')
                ->cascadeOnDelete();
            $table->foreignUuid('opd_id')
                ->constrained('opds')
                ->cascadeOnDelete();
            $table->string('nama_pemda', 255)->nullable();
            $table->foreignUuid('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignUuid('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['periode_penilaian_id', 'opd_id'], 'uq_survei_simpulan_scope');
        });

        Schema::create('survei_simpulan_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survei_simpulan_id')
                ->constrained('survei_simpulans')
                ->cascadeOnDelete();
            $table->char('sub_unsur', 1);
            $table->unsignedInteger('urutan')->default(1);
            $table->string('hasil_reviu_dokumen', 30)->nullable();
            $table->text('uraian_reviu_dokumen')->nullable();
            $table->string('hasil_survei_persepsi', 30)->nullable();
            $table->text('uraian_survei_persepsi')->nullable();
            $table->string('simpulan', 30)->nullable();
            $table->text('penjelasan')->nullable();
            $table->timestamps();

            $table->unique(['survei_simpulan_id', 'sub_unsur'], 'uq_survei_simpulan_sub_unsur');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_simpulan_items');
        Schema::dropIfExists('survei_simpulans');
    }
};
