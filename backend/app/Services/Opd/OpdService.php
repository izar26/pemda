<?php

declare(strict_types=1);

namespace App\Services\Opd;

use App\Models\Opd;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Export\ExcelExportService;
use App\Services\Master\MasterDataService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OpdService
{
    public function __construct(
        protected MasterDataService $masterDataService,
        protected AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Opd>
     */
    public function getPublicDropdown(array $filters, ?User $user): Collection
    {
        $query = Opd::query()->where('is_active', true);

        $assignedOnly = ! empty($filters['assigned_only']);

        if ($user && $user->isScopedPengawas() && $assignedOnly) {
            $query->whereIn('id', $user->pengawasAssignedOpdIds());
        } elseif ($user && $user->isScopedAuditor()) {
            $assignedIds = $assignedOnly
                ? $user->strictlyAssignedAuditorOpdIds()
                : $user->activeAssignedOpdIds();
            $query->whereIn('id', $assignedIds);
        }

        if (! empty($filters['kategori']) && $filters['kategori'] !== 'all') {
            $query->where('kategori', $filters['kategori']);
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            if ($term !== '') {
                $query->where(function ($q) use ($term) {
                    $q->where('nama', 'like', "%{$term}%")
                        ->orWhere('kode', 'like', "%{$term}%");
                });
            }
        }

        return $query->orderBy('urutan', 'asc')->orderBy('nama', 'asc')->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function getPaginatedOpds(
        array $filters,
        string $sortBy = 'urutan',
        string $sortDirection = 'asc',
        int $perPage = 10
    ): LengthAwarePaginator {
        $query = $this->buildManagementQuery($filters);

        $allowedSorts = ['id', 'urutan', 'nama', 'kode', 'kategori', 'kepala', 'is_active', 'created_at', 'users_count'];
        $safeSortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'urutan';
        $safeDirection = strtolower($sortDirection) === 'desc' ? 'desc' : 'asc';
        $safePerPage = ($perPage >= 1 && $perPage <= 100) ? $perPage : 10;

        return $query->orderBy($safeSortBy, $safeDirection)->paginate($safePerPage);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function streamExport(array $filters, ExcelExportService $exportService): StreamedResponse
    {
        $query = $this->buildManagementQuery($filters)
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc');

        $headers = [
            'No',
            'Kode Instansi',
            'Nama Perangkat Daerah (OPD)',
            'Kategori / Jenis',
            'Kepala / Pimpinan OPD',
            'Jumlah Pegawai ASN',
            'Urutan Display',
            'Status Keaktifan',
            'Tanggal Dibuat',
        ];

        $generator = function () use ($query) {
            $no = 1;
            foreach ($query->lazy(500) as $opd) {
                yield [
                    $no++,
                    $opd->kode,
                    $opd->nama,
                    $opd->kategori,
                    $opd->kepala ?? '-',
                    $opd->users_count ?? 0,
                    $opd->urutan,
                    $opd->is_active ? 'Aktif' : 'Nonaktif',
                    $opd->created_at ? $opd->created_at->format('d/m/Y H:i') : '-',
                ];
            }
        };

        $metadata = [];
        if (! empty($filters['search'])) {
            $metadata['Kata Kunci Pencarian'] = $filters['search'];
        }
        if (! empty($filters['kategori']) && $filters['kategori'] !== 'all') {
            $metadata['Kategori OPD'] = $filters['kategori'];
        }

        return $exportService->streamExport(
            filename: 'Data_Perangkat_Daerah_OPD',
            title: 'LAPORAN REKAPITULASI PERANGKAT DAERAH (OPD)',
            headers: $headers,
            rows: $generator(),
            metadata: $metadata
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getStats(): array
    {
        $byKategori = Opd::query()
            ->selectRaw('kategori, count(*) as count')
            ->groupBy('kategori')
            ->pluck('count', 'kategori');

        return [
            'total' => Opd::count(),
            'active' => Opd::where('is_active', true)->count(),
            'inactive' => Opd::where('is_active', false)->count(),
            'by_kategori' => $byKategori,
            'total_pegawai' => User::whereNotNull('opd_id')->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function createOpd(array $validated): Opd
    {
        if (! isset($validated['urutan']) || $validated['urutan'] === null) {
            $validated['urutan'] = ((int) Opd::max('urutan')) + 1;
        }

        $validated['is_active'] = $validated['is_active'] ?? true;

        $opd = Opd::create($validated);
        $opd->loadCount('users');

        return $opd;
    }

    /**
     * @param  list<string>  $ids
     */
    public function reorder(array $ids, ?User $actor): void
    {
        DB::transaction(function () use ($ids, $actor) {
            foreach ($ids as $index => $id) {
                Opd::where('id', $id)->update(['urutan' => $index + 1]);
            }

            $this->auditLogService->log(
                action: 'OPD_REORDER',
                module: 'Perangkat Daerah',
                description: 'Memperbarui urutan tampilan perangkat daerah',
                user: $actor,
                context: [
                    'action_type' => 'REORDER',
                    'count' => count($ids),
                    'ids' => $ids,
                ],
                auditableType: Opd::class,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function updateOpd(Opd $opd, array $validated): Opd
    {
        if (array_key_exists('is_active', $validated) && $opd->is_active && ! $validated['is_active']) {
            $blocker = $this->masterDataService->getDeactivationBlockerMessage('opd', $opd);
            if ($blocker !== null) {
                throw new HttpResponseException(response()->json(['message' => $blocker], 422));
            }
        }

        if (! array_key_exists('urutan', $validated) || $validated['urutan'] === null) {
            unset($validated['urutan']);
        }

        $opd->update($validated);
        $opd->loadCount('users');

        return $opd;
    }

    public function toggleActive(Opd $opd): Opd
    {
        if ($opd->is_active) {
            $blocker = $this->masterDataService->getDeactivationBlockerMessage('opd', $opd);
            if ($blocker !== null) {
                throw new HttpResponseException(response()->json(['message' => $blocker], 422));
            }
        }

        $opd->update(['is_active' => ! $opd->is_active]);
        $opd->loadCount('users');

        return $opd;
    }

    public function deleteOpd(Opd $opd): void
    {
        $blocker = $this->masterDataService->getDeletionBlockerMessage('opd', $opd);
        if ($blocker !== null) {
            throw new HttpResponseException(response()->json(['message' => $blocker], 422));
        }

        $opd->delete();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Opd>
     */
    private function buildManagementQuery(array $filters): Builder
    {
        $query = Opd::query()->withCount('users');

        if (! empty($filters['kategori']) && $filters['kategori'] !== 'all') {
            $query->where('kategori', $filters['kategori']);
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'active') {
                $query->where('is_active', true);
            } elseif ($filters['status'] === 'inactive') {
                $query->where('is_active', false);
            }
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            if ($term !== '') {
                $query->where(function ($q) use ($term) {
                    $q->where('nama', 'like', "%{$term}%")
                        ->orWhere('kode', 'like', "%{$term}%")
                        ->orWhere('kepala', 'like', "%{$term}%");
                });
            }
        }

        return $query;
    }
}
