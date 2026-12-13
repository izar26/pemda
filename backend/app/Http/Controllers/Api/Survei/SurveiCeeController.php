<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Survei;

use App\Http\Controllers\Controller;
use App\Http\Requests\Survei\SaveSurveiCeeRequest;
use App\Http\Requests\Survei\SurveiContextRequest;
use App\Http\Resources\Survei\SurveiCeeResource;
use App\Services\Survei\SurveiCeeService;
use Illuminate\Http\JsonResponse;

class SurveiCeeController extends Controller
{
    public function __construct(
        protected SurveiCeeService $service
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
            'data' => new SurveiCeeResource($data),
        ]);
    }

    public function update(SaveSurveiCeeRequest $request): JsonResponse
    {
        $data = $this->service->save($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Penilaian CEE (Form 1A) berhasil disimpan.',
            'data' => new SurveiCeeResource($data),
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
            'message' => 'Penilaian CEE (Form 1A) berhasil dihapus.',
            'data' => $data,
        ]);
    }
}
