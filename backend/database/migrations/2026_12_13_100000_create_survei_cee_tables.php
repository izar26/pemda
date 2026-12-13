<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei_cees', function (Blueprint $table) {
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

            $table->unique(['periode_penilaian_id', 'opd_id'], 'uq_survei_cee_scope');
        });

        Schema::create('survei_cee_jawabans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survei_cee_id')
                ->constrained('survei_cees')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('nomor');
            $table->unsignedTinyInteger('r1')->nullable();
            $table->unsignedTinyInteger('r2')->nullable();
            $table->unsignedTinyInteger('r3')->nullable();
            $table->unsignedTinyInteger('r4')->nullable();
            $table->unsignedTinyInteger('r5')->nullable();
            $table->unsignedTinyInteger('r6')->nullable();
            $table->unsignedTinyInteger('modus')->nullable();
            $table->string('hasil', 20)->nullable();
            $table->timestamps();

            $table->unique(['survei_cee_id', 'nomor'], 'uq_survei_cee_jawaban_nomor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_cee_jawabans');
        Schema::dropIfExists('survei_cees');
    }
};
