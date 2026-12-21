<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Risiko;

use App\Http\Requests\Risiko\MonitoringContextRequest;
use App\Http\Requests\Risiko\MonitoringScheduleRequest;
use App\Http\Resources\Perencanaan\PeriodePenilaianResource;
use App\Services\Risiko\Monitoring\MonitoringContextResolver;
use App\Services\Risiko\Monitoring\MonitoringScheduleService;
use Illuminate\Http\Resources\Json\JsonResource;

class MonitoringController
{
    public function context(MonitoringContextRequest $request, MonitoringContextResolver $resolver): JsonResource
    {
        return new JsonResource($resolver->resolve($request->user(), $request->validated('opd_id')));
    }

    public function schedule(MonitoringScheduleRequest $request, string $id, MonitoringScheduleService $service): PeriodePenilaianResource
    {
        return new PeriodePenilaianResource($service->save($id, $request->validated()));
    }
}
