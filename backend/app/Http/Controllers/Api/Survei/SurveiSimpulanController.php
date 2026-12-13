<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Survei;

use App\Http\Controllers\Controller;
use App\Http\Requests\Survei\SaveSurveiSimpulanRequest;
use App\Http\Requests\Survei\SurveiContextRequest;
use App\Http\Resources\Survei\SurveiSimpulanResource;
use App\Services\Survei\SurveiSimpulanService;
use Illuminate\Http\JsonResponse;

class SurveiSimpulanController extends Controller
{
    public function __construct(
        protected SurveiSimpulanService $service
    ) {}

    public function show(SurveiContextRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $data = $this->service->get(
            $validated['periode_penilaian_id'] ?? null,
            $validated['opd_id'] ?? null,
            $request->user()
        );

        return response()->json([
            'success' => true,
            'data' => new SurveiSimpulanResource($data),
        ]);
    }

    public function update(SaveSurveiSimpulanRequest $request): JsonResponse
    {
        $data = $this->service->save($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Simpulan survei persepsi (Form 1C) berhasil disimpan.',
            'data' => new SurveiSimpulanResource($data),
        ]);
    }

    public function synchronize(SaveSurveiSimpulanRequest $request): JsonResponse
    {
        $data = $this->service->save($request->validated(), $request->user(), synchronizeOnly: true);

        return response()->json([
            'success' => true,
            'message' => 'Simpulan survei persepsi (Form 1C) berhasil disinkronkan dari Form 1A dan 1B.',
            'data' => new SurveiSimpulanResource($data),
        ]);
    }

    public function destroy(SurveiContextRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $data = $this->service->delete(
            $validated['periode_penilaian_id'] ?? null,
            $validated['opd_id'] ?? null,
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Simpulan survei persepsi (Form 1C) berhasil dihapus.',
            'data' => $data,
        ]);
    }
}
