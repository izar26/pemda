<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Foundation\Http\FormRequest;

class MonitoringScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->has('extended_until') ? 'periode.monitoring_extend' : 'periode.monitoring_schedule');
    }

    public function rules(): array
    {
        if ($this->has('extended_until')) {
            return [
                'extended_until' => ['required', 'date_format:Y-m-d'],
                'reason' => ['required', 'string', 'max:500'],
            ];
        }

        return [
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ];
    }
}
