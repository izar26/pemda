<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('periode_penilaians', function (Blueprint $table) {
            $table->date('tanggal_perpanjangan')->nullable()->after('tanggal_akhir');
            $table->text('catatan_perpanjangan')->nullable()->after('tanggal_perpanjangan');
        });
    }

    public function down(): void
    {
        Schema::table('periode_penilaians', function (Blueprint $table) {
            $table->dropColumn(['tanggal_perpanjangan', 'catatan_perpanjangan']);
        });
    }
};
