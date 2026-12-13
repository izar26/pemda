<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei_kelemahans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('periode_penilaian_id')
                ->constrained('periode_penilaians')
                ->cascadeOnDelete();
            $table->foreignUuid('opd_id')
                ->constrained('opds')
                ->cascadeOnDelete();
            $table->string('nama_pemda', 255)->nullable();
            $table->string('urusan_pemerintahan', 255)->nullable();
            $table->foreignUuid('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignUuid('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['periode_penilaian_id', 'opd_id'], 'uq_survei_kelemahan_scope');
        });

        Schema::create('survei_kelemahan_sumbers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survei_kelemahan_id')
                ->constrained('survei_kelemahans')
                ->cascadeOnDelete();
            $table->string('nama_sumber', 500);
            $table->unsignedInteger('urutan')->default(1);
            $table->timestamps();

            $table->index(['survei_kelemahan_id', 'urutan'], 'idx_survei_kelemahan_sumber_urutan');
        });

        Schema::create('survei_kelemahan_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survei_kelemahan_sumber_id')
                ->constrained('survei_kelemahan_sumbers')
                ->cascadeOnDelete();
            $table->text('uraian_kelemahan');
            $table->json('klasifikasi_sub_unsur')->nullable();
            $table->unsignedInteger('urutan')->default(1);
            $table->timestamps();

            $table->index(['survei_kelemahan_sumber_id', 'urutan'], 'idx_survei_kelemahan_item_urutan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_kelemahan_items');
        Schema::dropIfExists('survei_kelemahan_sumbers');
        Schema::dropIfExists('survei_kelemahans');
    }
};
