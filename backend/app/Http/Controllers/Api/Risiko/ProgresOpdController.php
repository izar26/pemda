<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Risiko;

use App\Http\Controllers\Controller;
use App\Http\Requests\Risiko\ProgresOpdRequest;
use App\Http\Resources\Risiko\ProgresOpdResource;
use App\Services\Risiko\ProgresOpdService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProgresOpdController extends Controller
{
    public function __construct(
        protected ProgresOpdService $service
    ) {}

    public function show(ProgresOpdRequest $request): JsonResponse
    {
        $report = $this->service->getReport($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'data' => (new ProgresOpdResource($report))->resolve(),
        ]);
    }

    public function exportExcel(ProgresOpdRequest $request): StreamedResponse
    {
        return $this->service->exportExcel($request->validated(), $request->user());
    }
}
