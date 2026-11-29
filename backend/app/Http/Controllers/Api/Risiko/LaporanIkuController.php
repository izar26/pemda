<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Risiko;

use App\Http\Controllers\Controller;
use App\Http\Requests\Risiko\GetLaporanIkuRequest;
use App\Http\Requests\Risiko\SaveLaporanIkuRequest;
use App\Services\Risiko\LaporanIkuService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanIkuController extends Controller
{
    public function __construct(
        protected LaporanIkuService $service
    ) {}

    public function show(GetLaporanIkuRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $data = $this->service->getLaporan(
            isset($validated['opd_id']) ? (string) $validated['opd_id'] : null,
            isset($validated['tahun']) ? (int) $validated['tahun'] : null,
            (int) ($validated['triwulan'] ?? 1),
            $request->user()
        );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function save(SaveLaporanIkuRequest $request): JsonResponse
    {
        $data = $this->service->save($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Laporan IKU berhasil disimpan.',
            'data' => $data,
        ]);
    }

    public function exportExcel(GetLaporanIkuRequest $request): StreamedResponse
    {
        $validated = $request->validated();

        return $this->service->exportExcel(
            isset($validated['opd_id']) ? (string) $validated['opd_id'] : null,
            isset($validated['tahun']) ? (int) $validated['tahun'] : null,
            (int) ($validated['triwulan'] ?? 1),
            $request->user()
        );
    }
}
