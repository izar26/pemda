<?php

declare(strict_types=1);

namespace App\Services\Master;

use App\Models\Master\MasterJenisFraud;
use App\Models\Master\MasterKategoriRisiko;
use App\Models\Master\MasterKriteriaDampak;
use App\Models\Master\MasterPemilikRisiko;
use App\Models\Master\MasterPenyebabRisiko;
use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterSumberData;
use App\Models\Master\MasterTingkatRisiko;
use App\Models\Master\MasterUnsurSpip;
use App\Models\Master\MasterUrusanPemerintahan;
use App\Models\Opd;
use App\Models\User;
use Illuminate\Support\Str;

class MasterEntityRegistry
{
    /**
     * Whitelist configuration for all 11 Master Data entities.
     *
     * @var array<string, array{model: class-string, label: string, table: string, has_code?: bool, unique_code?: bool, desc_field?: string, with?: string[]}>
     */
    public const ENTITY_CONFIG = [
        'pemilik-risiko' => [
            'model' => MasterPemilikRisiko::class,
            'label' => 'Pemilik Risiko',
            'table' => 'master_pemilik_risikos',
        ],
        'kategori-risiko' => [
            'model' => MasterKategoriRisiko::class,
            'label' => 'Kategori Risiko',
            'table' => 'master_kategori_risikos',
            'has_code' => true,
            'unique_code' => true,
            'desc_field' => 'definisi',
        ],
        'penyebab-risiko' => [
            'model' => MasterPenyebabRisiko::class,
            'label' => 'Sumber / Penyebab Risiko',
            'table' => 'master_penyebab_risikos',
        ],
        'tingkat-risiko' => [
            'model' => MasterTingkatRisiko::class,
            'label' => 'Tingkat Risiko',
            'table' => 'master_tingkat_risikos',
            'has_code' => true,
            'unique_code' => true,
            'desc_field' => 'deskripsi',
        ],
        'jenis-fraud' => [
            'model' => MasterJenisFraud::class,
            'label' => 'Jenis Fraud',
            'table' => 'master_jenis_frauds',
            'desc_field' => 'deskripsi',
        ],
        'kriteria-dampak' => [
            'model' => MasterKriteriaDampak::class,
            'label' => 'Kriteria Dampak',
            'table' => 'master_kriteria_dampaks',
            'desc_field' => 'deskripsi',
        ],
        'urusan-pemerintahan' => [
            'model' => MasterUrusanPemerintahan::class,
            'label' => 'Urusan Pemerintahan',
            'table' => 'master_urusan_pemerintahans',
            'has_code' => true,
        ],
        'opd' => [
            'model' => Opd::class,
            'label' => 'Perangkat Daerah (OPD)',
            'table' => 'opds',
            'has_code' => true,
            'unique_code' => true,
        ],
        'sumber-data' => [
            'model' => MasterSumberData::class,
            'label' => 'Sumber Data',
            'table' => 'master_sumber_datas',
            'desc_field' => 'deskripsi',
        ],
        'unsur-spip' => [
            'model' => MasterUnsurSpip::class,
            'label' => 'Unsur SPIP',
            'table' => 'master_unsur_spips',
            'with' => ['subUnsurs'],
        ],
        'sub-unsur-spip' => [
            'model' => MasterSubUnsurSpip::class,
            'label' => 'Sub-Unsur SPIP',
            'table' => 'master_sub_unsur_spips',
            'with' => ['unsur'],
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public function getConfig(string $entity): array
    {
        if (! isset(self::ENTITY_CONFIG[$entity])) {
            abort(404, "Master data entity '{$entity}' tidak ditemukan atau tidak diizinkan.");
        }

        return self::ENTITY_CONFIG[$entity];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function assertValidUuid(array $config, string $id): void
    {
        if (! Str::isUuid($id)) {
            abort(404, "Data {$config['label']} tidak ditemukan.");
        }
    }

    public function canRead(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->can('master.view')) {
            return true;
        }

        return $user->hasAnyPermission([
            'konteks_risiko.view',
            'konteks_risiko.create',
            'konteks_risiko.edit',
            'konteks_operasional.view',
            'konteks_operasional.create',
            'konteks_operasional.edit',
            'tujuan.view',
            'tujuan.create',
            'tujuan.edit',
            'survei_1a.view',
            'survei_1b.view',
            'survei_1b.create',
            'survei_1b.edit',
            'survei_1c.view',
        ]);
    }
}
