<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ExecuteForceDeleteRequest;
use App\Http\Requests\Admin\InspectForceDeleteRequest;
use App\Services\Admin\ForceDeleteService;
use Illuminate\Http\JsonResponse;

class ForceDeleteController extends Controller
{
    public function __construct(
        protected ForceDeleteService $forceDeleteService
    ) {}

    /**
     * Preview cascading impact before Superadmin Force Delete.
     */
    public function impact(InspectForceDeleteRequest $request): JsonResponse
    {
        return response()->json([
            'data' => $this->forceDeleteService->inspectImpact(
                (string) $request->validated('type'),
                (string) $request->validated('id'),
                $request->user()
            ),
        ]);
    }

    /**
     * Execute Superadmin Force Delete across downstream dependencies.
     */
    public function execute(ExecuteForceDeleteRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->hasRole('Superadmin'), 403, 'Hanya Superadmin yang memiliki akses penghapusan paksa.');

        $result = $this->forceDeleteService->execute(
            (string) $request->validated('type'),
            (string) $request->validated('id'),
            $user
        );

        return response()->json($result);
    }
}
