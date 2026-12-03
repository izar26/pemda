<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Opd\ReorderOpdRequest;
use App\Http\Requests\Opd\StoreOpdRequest;
use App\Http\Requests\Opd\UpdateOpdRequest;
use App\Http\Resources\OpdResource;
use App\Models\Opd;
use App\Services\Export\ExcelExportService;
use App\Services\Opd\OpdService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OpdController extends Controller
{
    public function __construct(
        protected OpdService $opdService
    ) {}

    /**
     * Export OPD data to Excel (.xlsx).
     */
    public function export(Request $request, ExcelExportService $exportService): StreamedResponse
    {
        $user = $request->user() ?? auth('sanctum')->user();
        if (! $user?->can('opd.view')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengekspor data perangkat daerah.');
        }

        return $this->opdService->streamExport(
            $request->only(['kategori', 'status', 'search']),
            $exportService
        );
    }

    /**
     * Get list of OPDs.
     * Supports public/dropdown view (all active) or paginated management view with RBAC.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user() ?? auth('sanctum')->user();
        $isAll = $request->boolean('all') || $request->input('paginate') === 'false';
        $isPublic = is_null($user);

        if ($isAll || ($isPublic && ! $request->has('per_page') && ! $request->has('page'))) {
            $opds = $this->opdService->getPublicDropdown(
                array_merge(
                    $request->only(['kategori', 'search']),
                    ['assigned_only' => $request->boolean('assigned_only')]
                ),
                $user
            );

            return response()->json([
                'data' => OpdResource::collection($opds),
            ]);
        }

        if (! $user?->can('opd.view')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat data perangkat daerah.');
        }

        $paginated = $this->opdService->getPaginatedOpds(
            filters: $request->only(['kategori', 'status', 'search']),
            sortBy: (string) $request->input('sort_by', 'urutan'),
            sortDirection: (string) $request->input('sort_direction', 'asc'),
            perPage: (int) $request->input('per_page', 10)
        );

        return response()->json([
            'data' => OpdResource::collection($paginated->items()),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    /**
     * Get summary statistics for OPD.
     */
    public function stats(Request $request): JsonResponse
    {
        if (! $request->user()?->can('opd.view')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat data perangkat daerah.');
        }

        return response()->json($this->opdService->getStats());
    }

    /**
     * Get a single OPD.
     */
    public function show(Opd $opd): JsonResponse
    {
        $opd->loadCount('users');

        return response()->json([
            'data' => new OpdResource($opd),
        ]);
    }

    /**
     * Store a new OPD.
     */
    public function store(StoreOpdRequest $request): JsonResponse
    {
        $opd = $this->opdService->createOpd($request->validated());

        return response()->json([
            'message' => 'Perangkat daerah berhasil ditambahkan.',
            'data' => new OpdResource($opd),
        ], 201);
    }

    /**
     * Reorder OPD display sequence.
     */
    public function reorder(ReorderOpdRequest $request): JsonResponse
    {
        $user = $request->user() ?? auth('sanctum')->user();
        $validated = $request->validated();

        $this->opdService->reorder($validated['ids'], $user);

        return response()->json([
            'message' => 'Urutan perangkat daerah berhasil diperbarui.',
        ]);
    }

    /**
     * Update an existing OPD.
     */
    public function update(UpdateOpdRequest $request, Opd $opd): JsonResponse
    {
        $updated = $this->opdService->updateOpd($opd, $request->validated());

        return response()->json([
            'message' => 'Perangkat daerah berhasil diperbarui.',
            'data' => new OpdResource($updated),
        ]);
    }

    /**
     * Toggle active status of an OPD.
     */
    public function toggleActive(Request $request, Opd $opd): JsonResponse
    {
        if (! $request->user()?->can('opd.edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah status perangkat daerah.');
        }

        $updated = $this->opdService->toggleActive($opd);

        return response()->json([
            'message' => 'Status keaktifan perangkat daerah berhasil diubah.',
            'data' => new OpdResource($updated),
        ]);
    }

    /**
     * Delete an OPD.
     */
    public function destroy(Request $request, Opd $opd): JsonResponse
    {
        if (! $request->user()?->can('opd.delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus perangkat daerah.');
        }

        $this->opdService->deleteOpd($opd);

        return response()->json([
            'message' => 'Perangkat daerah berhasil dihapus.',
        ]);
    }
}
