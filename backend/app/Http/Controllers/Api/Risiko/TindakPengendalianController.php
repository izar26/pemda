<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Risiko;

use App\Http\Controllers\Controller;
use App\Http\Requests\Risiko\CurrentAnalisisRisikoRequest;
use App\Http\Requests\Risiko\SaveTindakPengendalianRequest;
use App\Http\Requests\Risiko\SetPrioritasManualRequest;
use App\Http\Resources\Risiko\TindakPengendalianResource;
use App\Services\Risiko\TindakPengendalianService;
use Illuminate\Http\JsonResponse;

class TindakPengendalianController extends Controller
{
    public function __construct(private readonly TindakPengendalianService $service) {}

    public function index(CurrentAnalisisRisikoRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->service->list($data['opd_id'], $data['periode_penilaian_id'], $request->user(), $data);

        return response()->json([
            'data' => TindakPengendalianResource::collection($result['items']),
            'meta' => array_merge($result['pagination'], [
                'pemilik_risiko_options' => $this->service->pemilikRisikoOptions(),
            ]),
        ]);
    }

    public function candidates(CurrentAnalisisRisikoRequest $request): JsonResponse
    {
        $data = $request->validated();
        $result = $this->service->listCandidates($data['opd_id'], $data['periode_penilaian_id'], $request->user(), $data);

        return response()->json(['data' => TindakPengendalianResource::collection($result['items'])]);
    }

    public function setPrioritasManual(SetPrioritasManualRequest $request, string $source, string $item): JsonResponse
    {
        $result = $this->service->setPrioritasManual($source, $item, (bool) $request->validated('is_prioritas_manual'), $request->user());

        return response()->json(['message' => 'Status risiko prioritas manual diperbarui.', 'data' => $result]);
    }

    public function save(SaveTindakPengendalianRequest $request, string $source, string $item): JsonResponse
    {
        $row = $this->service->save($source, $item, $request->validated(), $request->user());

        return response()->json(['message' => 'Rencana tindak pengendalian tersimpan.', 'data' => new TindakPengendalianResource($row)]);
    }
}
