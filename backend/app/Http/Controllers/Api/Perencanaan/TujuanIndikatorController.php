<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Perencanaan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Perencanaan\ReorderTujuanIndikatorRequest;
use App\Http\Requests\Perencanaan\SaveTujuanIndikatorRequest;
use App\Http\Resources\Perencanaan\TujuanIndikatorResource;
use App\Models\Perencanaan\TujuanIndikator;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\User;
use App\Services\Perencanaan\TujuanIndikatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TujuanIndikatorController extends Controller
{
    public function __construct(
        protected TujuanIndikatorService $indikatorService
    ) {}

    public function index(Request $request, TujuanPenilaian $tujuan): JsonResponse
    {
        $user = $request->user() ?? auth('sanctum')->user();
        if (! $user?->can('tujuan.view')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat Indikator Tujuan.');
        }

        $this->ensureOpdScope($user, $tujuan, 'melihat');

        return response()->json([
            'data' => TujuanIndikatorResource::collection($tujuan->indikatorTujuans()->get()),
        ]);
    }

    public function store(SaveTujuanIndikatorRequest $request, TujuanPenilaian $tujuan): JsonResponse
    {
        $this->ensureOpdScope($request->user(), $tujuan, 'menambahkan');

        $indikator = $this->indikatorService->create(
            $tujuan,
            $request->validated(),
            $request->user()
        );

        return response()->json([
            'message' => 'Indikator Tujuan berhasil ditambahkan.',
            'data' => new TujuanIndikatorResource($indikator),
        ], 201);
    }

    public function update(SaveTujuanIndikatorRequest $request, TujuanPenilaian $tujuan, TujuanIndikator $indikator): JsonResponse
    {
        $this->ensureOpdScope($request->user(), $tujuan, 'mengubah');

        if ($indikator->tujuan_penilaian_id !== $tujuan->id) {
            abort(404, 'Indikator Tujuan tidak ditemukan pada Tujuan ini.');
        }

        $updated = $this->indikatorService->update($indikator, $request->validated());

        return response()->json([
            'message' => 'Indikator Tujuan berhasil diperbarui.',
            'data' => new TujuanIndikatorResource($updated),
        ]);
    }

    public function destroy(Request $request, TujuanPenilaian $tujuan, TujuanIndikator $indikator): JsonResponse
    {
        $user = $request->user() ?? auth('sanctum')->user();
        if (! $user?->can('tujuan.delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus Indikator Tujuan.');
        }

        $this->ensureOpdScope($user, $tujuan, 'menghapus');

        if ($indikator->tujuan_penilaian_id !== $tujuan->id) {
            abort(404, 'Indikator Tujuan tidak ditemukan pada Tujuan ini.');
        }

        $this->indikatorService->delete($indikator);

        return response()->json([
            'message' => 'Indikator Tujuan berhasil dihapus.',
        ]);
    }

    public function reorder(ReorderTujuanIndikatorRequest $request, TujuanPenilaian $tujuan): JsonResponse
    {
        $this->ensureOpdScope($request->user(), $tujuan, 'mengubah urutan');

        $validated = $request->validated();
        $this->indikatorService->reorder($tujuan, $validated['ids']);

        return response()->json([
            'message' => 'Urutan Indikator Tujuan berhasil diperbarui.',
        ]);
    }

    private function ensureOpdScope(?User $user, TujuanPenilaian $tujuan, string $action): void
    {
        if ($user && $user->isRestrictedToOpd() && $tujuan->opd_id !== $user->opd_id) {
            abort(403, "Anda tidak memiliki hak akses untuk {$action} Indikator Tujuan Renstra OPD lain.");
        }
    }
}
