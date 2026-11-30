<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Opd;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Models\Risiko\KonteksPenilaian;
use App\Models\User;
use App\Services\Risiko\Concerns\GuardsRiskItemDeletion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KonteksOperasionalService
{
    use GuardsRiskItemDeletion;

    /**
     * Standard relations to load for Form 2C.
     *
     * @var list<string>
     */
    protected array $relations = [
        'opd',
        'periode',
        'sumberData',
        'konteksStrategis.tujuan',
        'items.indikators',
        'programs.indikators',
        'programs.children.indikators',
        'programs.children.children.indikators',
        'creator',
        'updater',
    ];

    protected KonteksOperasionalItemService $itemService;

    protected KonteksOperasionalExcelExporter $excelExporter;

    public function __construct(
        ?KonteksOperasionalItemService $itemService = null,
        ?KonteksOperasionalExcelExporter $excelExporter = null,
    ) {
        $this->itemService = $itemService ?? app(KonteksOperasionalItemService::class);
        $this->excelExporter = $excelExporter ?? app(KonteksOperasionalExcelExporter::class);
    }

    public function resolvePeriodeId(?string $periodeId = null): string
    {
        if (! empty($periodeId)) {
            return $periodeId;
        }

        $active = PeriodePenilaian::where('status', 'aktif')->first();
        if (! $active) {
            throw ValidationException::withMessages([
                'periode' => 'Tidak ada periode penilaian yang aktif saat ini. Silakan aktifkan periode penilaian terlebih dahulu.',
            ]);
        }

        return (string) $active->id;
    }

    public function resolveOptionalPeriodeId(?string $periodeId = null): ?string
    {
        if (! empty($periodeId)) {
            return $periodeId;
        }

        $active = PeriodePenilaian::where('status', 'aktif')->first();

        return $active ? (string) $active->id : null;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function getPaginatedKonteks(
        array $filters = [],
        int $perPage = 10,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc'
    ): LengthAwarePaginator {
        $periodeId = $this->resolveOptionalPeriodeId($filters['periode_penilaian_id'] ?? null);
        if (! $periodeId) {
            return KonteksOperasional::query()->whereRaw('1 = 0')->paginate($perPage);
        }
        $filters['periode_penilaian_id'] = $periodeId;

        $query = KonteksOperasional::query()
            ->with($this->relations)
            ->filter($filters);

        if (isset($filters['opd_ids']) && is_array($filters['opd_ids'])) {
            $query->whereIn('opd_id', $filters['opd_ids']);
        }

        $direction = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $direction)->paginate($perPage);
    }

    public function getKonteksByOpd(string $opdId, ?string $periodeId = null): ?KonteksOperasional
    {
        $resolvedPeriodeId = $this->resolveOptionalPeriodeId($periodeId);
        if (! $resolvedPeriodeId) {
            return null;
        }

        $konteksStrategis = KonteksPenilaian::where('periode_penilaian_id', $resolvedPeriodeId)
            ->where('opd_id', $opdId)
            ->first();

        if (! $konteksStrategis) {
            return null;
        }

        $operasional = KonteksOperasional::where('periode_penilaian_id', $resolvedPeriodeId)
            ->where('opd_id', $opdId)
            ->first();

        if (! $operasional) {
            $operasional = KonteksOperasional::create([
                'periode_penilaian_id' => $resolvedPeriodeId,
                'opd_id' => $opdId,
                'sumber_data_id' => $konteksStrategis->sumber_data_id,
                'konteks_penilaian_id' => $konteksStrategis->id,
                'nama_pemda' => $konteksStrategis->nama_pemda ?? 'Pemerintah Kabupaten Cianjur',
                'informasi_lain' => null,
                'nama_kepala' => $konteksStrategis->nama_kepala,
                'nip_kepala' => $konteksStrategis->nip_kepala,
                'jabatan_kepala' => $konteksStrategis->jabatan_kepala,
                'tanggal_penetapan' => $konteksStrategis->tanggal_penetapan ?? now()->toDateString(),
                'status' => 'draft',
                'created_by' => $konteksStrategis->created_by,
                'updated_by' => $konteksStrategis->updated_by,
            ]);
        } elseif (
            $operasional->konteks_penilaian_id !== $konteksStrategis->id ||
            $operasional->sumber_data_id !== $konteksStrategis->sumber_data_id ||
            $operasional->nama_kepala !== $konteksStrategis->nama_kepala ||
            $operasional->nip_kepala !== $konteksStrategis->nip_kepala ||
            $operasional->jabatan_kepala !== $konteksStrategis->jabatan_kepala ||
            $operasional->tanggal_penetapan?->toDateString() !== $konteksStrategis->tanggal_penetapan?->toDateString() ||
            $operasional->nama_pemda !== ($konteksStrategis->nama_pemda ?? $operasional->nama_pemda)
        ) {
            $operasional->update([
                'konteks_penilaian_id' => $konteksStrategis->id,
                'sumber_data_id' => $konteksStrategis->sumber_data_id,
                'nama_pemda' => $konteksStrategis->nama_pemda ?? $operasional->nama_pemda,
                'nama_kepala' => $konteksStrategis->nama_kepala,
                'nip_kepala' => $konteksStrategis->nip_kepala,
                'jabatan_kepala' => $konteksStrategis->jabatan_kepala,
                'tanggal_penetapan' => $konteksStrategis->tanggal_penetapan,
            ]);
        }

        return $operasional->load($this->relations);
    }

    public function getKonteksById(string $id): KonteksOperasional
    {
        return KonteksOperasional::with($this->relations)
            ->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveKonteks(array $data, ?User $user = null): KonteksOperasional
    {
        $periodeId = $this->resolvePeriodeId($data['periode_penilaian_id'] ?? null);
        $opdId = $data['opd_id'];
        $userId = $user?->id ?? auth('sanctum')->id();

        return DB::transaction(function () use ($data, $periodeId, $opdId, $userId) {
            $konteksStrategis = KonteksPenilaian::where('periode_penilaian_id', $periodeId)
                ->where('opd_id', $opdId)
                ->first();

            if (! $konteksStrategis) {
                throw ValidationException::withMessages([
                    'opd_id' => 'Langkah 1: Penetapan Konteks Risiko Strategis (Form 2B) belum diisi untuk perangkat daerah ini.',
                ]);
            }

            $opd = Opd::find($opdId);

            $attributes = [
                'periode_penilaian_id' => $periodeId,
                'opd_id' => $opdId,
            ];

            $konteks = KonteksOperasional::where($attributes)->first();

            $informasiLain = array_key_exists('informasi_lain', $data)
                ? (trim((string) $data['informasi_lain']) !== '' ? trim((string) $data['informasi_lain']) : null)
                : ($konteks?->informasi_lain);

            $values = [
                'sumber_data_id' => $konteksStrategis->sumber_data_id,
                'konteks_penilaian_id' => $konteksStrategis->id,
                'nama_pemda' => $konteksStrategis->nama_pemda ?? 'Pemerintah Kabupaten Cianjur',
                'informasi_lain' => $informasiLain,
                'nama_kepala' => $konteksStrategis->nama_kepala ?? $opd?->kepala,
                'nip_kepala' => $konteksStrategis->nip_kepala ?? null,
                'jabatan_kepala' => $konteksStrategis->jabatan_kepala ?? ($opd ? "Kepala {$opd->nama}" : null),
                'tanggal_penetapan' => $data['tanggal_penetapan'] ?? $konteksStrategis->tanggal_penetapan ?? now()->toDateString(),
                'status' => $data['status'] ?? 'final',
                'updated_by' => $userId,
            ];

            if ($konteks) {
                $konteks->update($values);
            } else {
                $values['created_by'] = $userId;
                $konteks = KonteksOperasional::create(array_merge($attributes, $values));
            }

            if (isset($data['items']) && is_array($data['items'])) {
                $this->itemService->syncBatchItems($konteks, $data['items']);
            } else {
                $this->itemService->recalculateTreeCodes($konteks);
            }

            return $konteks->load($this->relations);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $itemsData
     */
    public function syncBatchItems(KonteksOperasional $konteks, array $itemsData): void
    {
        $this->itemService->syncBatchItems($konteks, $itemsData);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveItem(
        KonteksOperasional $konteks,
        array $data,
        ?string $itemId = null
    ): KonteksOperasionalItem {
        return $this->itemService->saveItem($konteks, $data, $itemId);
    }

    public function deleteItem(KonteksOperasional $konteks, string $itemId): void
    {
        $this->itemService->deleteItem($konteks, $itemId);
    }

    /**
     * @param  array<int, string>  $orderedIds
     */
    public function reorderItems(KonteksOperasional $konteks, array $orderedIds): void
    {
        $this->itemService->reorderItems($konteks, $orderedIds);
    }

    public function recalculateTreeCodes(KonteksOperasional $konteks): void
    {
        $this->itemService->recalculateTreeCodes($konteks);
    }

    /**
     * @throws ValidationException
     */
    public function deleteKonteks(KonteksOperasional $konteks): void
    {
        $opdId = (string) $konteks->opd_id;
        $periodeId = (string) $konteks->periode_penilaian_id;

        $usages = [];
        $itemCount = $konteks->items()->count();
        if ($itemCount > 0) {
            $usages[] = "{$itemCount} rincian Program/Kegiatan/Sub-Kegiatan";
        }

        $usages = array_merge($usages, $this->collectDownstreamScopeUsages($opdId, $periodeId));

        if ($usages !== []) {
            $usageText = implode(', ', $usages);
            throw ValidationException::withMessages([
                'konteks' => "Tidak dapat menghapus dokumen Konteks Operasional (Form 2C) ini karena masih memiliki data terkait ({$usageText}). Bersihkan data turunan terlebih dahulu dari bawah.",
            ]);
        }

        $konteks->delete();
    }

    public function exportExcel(KonteksOperasional $konteks): StreamedResponse
    {
        return $this->excelExporter->exportExcel($konteks, $this->relations);
    }
}
