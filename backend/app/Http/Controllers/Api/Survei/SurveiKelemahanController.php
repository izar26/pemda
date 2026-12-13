<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Survei;

use App\Http\Controllers\Controller;
use App\Http\Requests\Survei\SaveSurveiKelemahanRequest;
use App\Http\Requests\Survei\SurveiContextRequest;
use App\Http\Resources\Survei\SurveiKelemahanResource;
use App\Services\Survei\SurveiKelemahanService;
use Illuminate\Http\JsonResponse;

class SurveiKelemahanController extends Controller
{
    public function __construct(
        protected SurveiKelemahanService $service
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
            'data' => new SurveiKelemahanResource($data),
        ]);
    }

    public function update(SaveSurveiKelemahanRequest $request): JsonResponse
    {
        $data = $this->service->save($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Kelemahan berdasarkan dokumen (Form 1B) berhasil disimpan.',
            'data' => new SurveiKelemahanResource($data),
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
            'message' => 'Kelemahan berdasarkan dokumen (Form 1B) berhasil dihapus.',
            'data' => $data,
        ]);
    }
}
