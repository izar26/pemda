<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Risiko;

use App\Http\Controllers\Controller;
use App\Http\Requests\Risiko\LaporanRisikoPemdaRequest;
use App\Http\Resources\Risiko\LaporanRisikoPemdaResource;
use App\Services\Risiko\LaporanRisikoPemdaService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanRisikoPemdaController extends Controller
{
    public function __construct(
        protected LaporanRisikoPemdaService $service
    ) {}

    public function show(LaporanRisikoPemdaRequest $request): JsonResponse
    {
        $report = $this->service->getReport($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'data' => (new LaporanRisikoPemdaResource($report))->resolve(),
        ]);
    }

    public function exportExcel(LaporanRisikoPemdaRequest $request): StreamedResponse
    {
        return $this->service->exportExcel($request->validated(), $request->user());
    }
}
