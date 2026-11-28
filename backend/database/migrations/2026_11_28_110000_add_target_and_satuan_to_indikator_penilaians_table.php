<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('indikator_penilaians', function (Blueprint $table) {
            if (! Schema::hasColumn('indikator_penilaians', 'target')) {
                $table->string('target', 100)->nullable()->after('indikator');
            }
            if (! Schema::hasColumn('indikator_penilaians', 'satuan')) {
                $table->string('satuan', 100)->nullable()->after('target');
            }
        });
    }

    public function down(): void
    {
        Schema::table('indikator_penilaians', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['target', 'satuan'],
                fn (string $column): bool => Schema::hasColumn('indikator_penilaians', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
