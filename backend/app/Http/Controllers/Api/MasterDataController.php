<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\ReorderMasterDataRequest;
use App\Http\Requests\MasterData\StoreMasterDataRequest;
use App\Http\Requests\MasterData\UpdateMasterDataRequest;
use App\Services\Export\ExcelExportService;
use App\Services\Master\MasterDataQueryService;
use App\Services\Master\MasterDataService;
use App\Services\Master\MasterEntityRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterDataController extends Controller
{
    public const ENTITY_CONFIG = MasterEntityRegistry::ENTITY_CONFIG;

    public function __construct(
        protected MasterDataService $masterDataService,
        protected MasterDataQueryService $queryService,
        protected MasterEntityRegistry $registry,
    ) {}

    public function index(Request $request, string $entity): JsonResponse
    {
        $user = $request->user();
        if (! $this->registry->canRead($user)) {
            return response()->json(['message' => 'Anda tidak memiliki izin untuk melihat master data.'], 403);
        }

        $config = $this->registry->getConfig($entity);
        $items = $this->queryService->list(
            $config,
            $entity,
            $request->only(['search', 'is_active', 'kategori', 'unsur_spip_id']),
            $user
        );

        return response()->json([
            'entity' => [
                'key' => $entity,
                'label' => $config['label'],
            ],
            'data' => $items,
        ]);
    }

    public function export(Request $request, string $entity, ExcelExportService $exportService): StreamedResponse
    {
        $user = $request->user();
        if (! $user?->can('master.view')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengekspor data master.');
        }

        $config = $this->registry->getConfig($entity);

        return $this->queryService->streamExport(
            $config,
            $entity,
            $request->only(['search', 'is_active', 'kategori', 'unsur_spip_id']),
            $user,
            $exportService
        );
    }

    public function show(Request $request, string $entity, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $this->registry->canRead($user)) {
            return response()->json(['message' => 'Anda tidak memiliki izin untuk melihat master data.'], 403);
        }

        $config = $this->registry->getConfig($entity);
        $this->registry->assertValidUuid($config, $id);

        return response()->json([
            'data' => $this->queryService->findVisibleRecord($config, $id, $user),
        ]);
    }

    public function reorder(ReorderMasterDataRequest $request, string $entity): JsonResponse
    {
        $user = $request->user() ?? auth('sanctum')->user();
        $config = $this->registry->getConfig($entity);

        $this->masterDataService->reorder($config, $entity, $request->validated('ids'), $user);

        return response()->json([
            'message' => "Urutan data {$config['label']} berhasil diperbarui.",
        ]);
    }

    public function store(StoreMasterDataRequest $request, string $entity): JsonResponse
    {
        $config = $this->registry->getConfig($entity);
        $item = $this->masterDataService->create($config, $entity, $request->validated(), $request->user());

        return response()->json([
            'message' => "Data {$config['label']} berhasil ditambahkan.",
            'data' => $item,
        ], 201);
    }

    public function update(UpdateMasterDataRequest $request, string $entity, string $id): JsonResponse
    {
        $config = $this->registry->getConfig($entity);
        $this->registry->assertValidUuid($config, $id);
        $item = $config['model']::findOrFail($id);

        $item = $this->masterDataService->update($config, $entity, $item, $request->validated(), $request->user());

        return response()->json([
            'message' => "Data {$config['label']} berhasil diperbarui.",
            'data' => $item,
        ]);
    }

    public function toggleActive(Request $request, string $entity, string $id): JsonResponse
    {
        if (! $request->user()->can('master.edit')) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses untuk mengubah status master data.'], 403);
        }

        $config = $this->registry->getConfig($entity);
        $this->registry->assertValidUuid($config, $id);
        $item = $config['model']::findOrFail($id);

        $item = $this->masterDataService->toggleActive($config, $entity, $item, $request->user());
        $statusStr = $item->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return response()->json([
            'message' => "Data {$config['label']} berhasil {$statusStr}.",
            'data' => $item,
        ]);
    }

    public function destroy(Request $request, string $entity, string $id): JsonResponse
    {
        if (! $request->user()->can('master.delete')) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses untuk menghapus master data.'], 403);
        }

        $config = $this->registry->getConfig($entity);
        $this->registry->assertValidUuid($config, $id);
        $item = $config['model']::findOrFail($id);
        $name = (string) $item->nama;

        $this->masterDataService->delete($config, $entity, $item, $request->user());

        return response()->json([
            'message' => "Data {$config['label']} '{$name}' berhasil dihapus.",
        ]);
    }
}
