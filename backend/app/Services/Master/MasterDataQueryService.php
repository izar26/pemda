<?php

declare(strict_types=1);

namespace App\Services\Master;

use App\Models\User;
use App\Services\Export\ExcelExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterDataQueryService
{
    /**
     * Build ordered master entity query applying role safeguard and search/filter params.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $filters
     * @return Builder<Model>
     */
    public function buildFilteredQuery(
        array $config,
        string $entity,
        array $filters,
        ?User $user,
        bool $restrictToMasterView = true,
    ): Builder {
        /** @var Builder<Model> $query */
        $query = $config['model']::query();

        if (isset($config['with'])) {
            $query->with($config['with']);
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function ($q) use ($term, $config, $entity) {
                $q->where('nama', 'like', "%{$term}%");
                if (! empty($config['has_code'])) {
                    $q->orWhere('kode', 'like', "%{$term}%");
                }
                if ($entity === 'opd') {
                    $q->orWhere('kepala', 'like', "%{$term}%")
                        ->orWhere('kategori', 'like', "%{$term}%");
                }
            });
        }

        $hasMasterView = $user?->can('master.view');
        if ($restrictToMasterView && ! $hasMasterView) {
            $query->where('is_active', true);
        } elseif (array_key_exists('is_active', $filters) && $filters['is_active'] !== 'all' && $filters['is_active'] !== null) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if ($entity === 'opd' && ! empty($filters['kategori']) && $filters['kategori'] !== 'all') {
            $query->where('kategori', $filters['kategori']);
        }

        if ($entity === 'sub-unsur-spip' && array_key_exists('unsur_spip_id', $filters) && $filters['unsur_spip_id'] !== null) {
            $query->where('unsur_spip_id', $filters['unsur_spip_id']);
        }

        return $query->orderBy('urutan', 'asc')->orderBy('id', 'asc');
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Model>
     */
    public function list(array $config, string $entity, array $filters, ?User $user): Collection
    {
        return $this->buildFilteredQuery($config, $entity, $filters, $user)->get();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function findVisibleRecord(array $config, string $id, ?User $user): Model
    {
        /** @var Builder<Model> $query */
        $query = $config['model']::query();

        if (isset($config['with'])) {
            $query->with($config['with']);
        }

        if (! $user?->can('master.view')) {
            $query->where('is_active', true);
        }

        return $query->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $filters
     */
    public function streamExport(
        array $config,
        string $entity,
        array $filters,
        ?User $user,
        ExcelExportService $exportService,
    ): StreamedResponse {
        $query = $this->buildFilteredQuery($config, $entity, $filters, $user, restrictToMasterView: false);

        $headers = ['No'];
        $hasCode = ! empty($config['has_code']);
        $descField = $config['desc_field'] ?? null;

        if ($hasCode) {
            $headers[] = 'Kode';
        }
        if ($entity === 'unsur-spip') {
            $headers[] = 'Nomor SPIP';
        }
        $headers[] = 'Nama '.$config['label'];

        if ($descField) {
            $headers[] = 'Deskripsi / Detail';
        }
        if ($entity === 'sub-unsur-spip') {
            $headers[] = 'Unsur Induk SPIP';
        }
        if ($entity === 'opd') {
            $headers[] = 'Kategori';
            $headers[] = 'Kepala Instansi';
        }
        $headers[] = 'Urutan';
        $headers[] = 'Status Keaktifan';
        $headers[] = 'Tanggal Dibuat';

        $generator = function () use ($query, $entity, $hasCode, $descField) {
            $no = 1;
            foreach ($query->lazy(500) as $item) {
                $row = [$no++];
                if ($hasCode) {
                    $row[] = $item->kode ?? '-';
                }
                if ($entity === 'unsur-spip') {
                    $row[] = $item->nomor ?? '-';
                }
                $row[] = $item->nama ?? '-';

                if ($descField) {
                    $row[] = $item->{$descField} ?? '-';
                }
                if ($entity === 'sub-unsur-spip') {
                    $row[] = $item->unsur?->nama ?? '-';
                }
                if ($entity === 'opd') {
                    $row[] = $item->kategori ?? '-';
                    $row[] = $item->kepala ?? '-';
                }
                $row[] = $item->urutan ?? 0;
                $row[] = $item->is_active ? 'Aktif' : 'Nonaktif';
                $row[] = $item->created_at ? $item->created_at->format('d/m/Y H:i') : '-';

                yield $row;
            }
        };

        $metadata = ['Jenis Data Master' => $config['label']];
        if (! empty($filters['search'])) {
            $metadata['Kata Kunci Pencarian'] = $filters['search'];
        }

        return $exportService->streamExport(
            filename: 'Master_Data_'.Str::slug($config['label'], '_'),
            title: 'LAPORAN MASTER DATA: '.mb_strtoupper($config['label']),
            headers: $headers,
            rows: $generator(),
            metadata: $metadata
        );
    }
}
