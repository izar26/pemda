<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survei_cees', function (Blueprint $table) {
            $table->dropColumn('nama_pemda');
        });

        Schema::table('survei_kelemahans', function (Blueprint $table) {
            $table->dropColumn(['nama_pemda', 'urusan_pemerintahan']);
            $table->foreignUuid('master_urusan_pemerintahan_id')
                ->nullable()
                ->after('opd_id')
                ->constrained('master_urusan_pemerintahans')
                ->nullOnDelete();
        });

        Schema::table('survei_kelemahan_sumbers', function (Blueprint $table) {
            $table->foreignUuid('master_sumber_data_id')
                ->nullable()
                ->after('survei_kelemahan_id')
                ->constrained('master_sumber_datas')
                ->nullOnDelete();
        });

        Schema::table('survei_simpulans', function (Blueprint $table) {
            $table->dropColumn('nama_pemda');
        });
    }

    public function down(): void
    {
        Schema::table('survei_simpulans', function (Blueprint $table) {
            $table->string('nama_pemda', 255)->nullable()->after('opd_id');
        });

        Schema::table('survei_kelemahan_sumbers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('master_sumber_data_id');
        });

        Schema::table('survei_kelemahans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('master_urusan_pemerintahan_id');
            $table->string('nama_pemda', 255)->nullable()->after('opd_id');
            $table->string('urusan_pemerintahan', 255)->nullable()->after('nama_pemda');
        });

        Schema::table('survei_cees', function (Blueprint $table) {
            $table->string('nama_pemda', 255)->nullable()->after('opd_id');
        });
    }
};
