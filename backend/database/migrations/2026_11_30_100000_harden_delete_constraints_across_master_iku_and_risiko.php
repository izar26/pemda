<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Foreign key constraints to harden to restrictOnDelete and their previous onDelete action.
     *
     * @var array<string, list<array{column: string, target: string, rollback: string}>>
     */
    private const CONSTRAINTS = [
        'fraud_risk_assessments' => [
            ['column' => 'jenis_fraud_id', 'target' => 'master_jenis_frauds', 'rollback' => 'null'],
        ],
        'laporan_iku_items' => [
            ['column' => 'indikator_penilaian_id', 'target' => 'indikator_penilaians', 'rollback' => 'cascade'],
            ['column' => 'risiko_opd_item_id', 'target' => 'identifikasi_risiko_opd_items', 'rollback' => 'null'],
            ['column' => 'risiko_operasional_item_id', 'target' => 'identifikasi_risiko_opd_operasional_items', 'rollback' => 'null'],
        ],
        'pencatatan_kejadian_risikos' => [
            ['column' => 'identifikasi_risiko_pemda_item_id', 'target' => 'identifikasi_risiko_pemda_items', 'rollback' => 'cascade'],
            ['column' => 'identifikasi_risiko_opd_item_id', 'target' => 'identifikasi_risiko_opd_items', 'rollback' => 'cascade'],
            ['column' => 'identifikasi_risiko_opd_operasional_item_id', 'target' => 'identifikasi_risiko_opd_operasional_items', 'rollback' => 'cascade'],
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::CONSTRAINTS as $tableName => $specs) {
            Schema::table($tableName, function (Blueprint $table) use ($specs) {
                foreach ($specs as $spec) {
                    $table->dropForeign([$spec['column']]);
                    $table->foreign($spec['column'])
                        ->references('id')
                        ->on($spec['target'])
                        ->restrictOnDelete();
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::CONSTRAINTS as $tableName => $specs) {
            Schema::table($tableName, function (Blueprint $table) use ($specs) {
                foreach ($specs as $spec) {
                    $table->dropForeign([$spec['column']]);
                    $fk = $table->foreign($spec['column'])
                        ->references('id')
                        ->on($spec['target']);

                    if ($spec['rollback'] === 'null') {
                        $fk->nullOnDelete();
                    } else {
                        $fk->cascadeOnDelete();
                    }
                }
            });
        }
    }
};
