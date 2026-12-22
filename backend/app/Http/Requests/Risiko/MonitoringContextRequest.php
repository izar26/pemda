<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Foundation\Http\FormRequest;

class MonitoringContextRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->canAny(['pemantauan_pengendalian.view', 'kejadian_risiko.view']);
    }

    public function rules(): array
    {
        return ['opd_id' => ['sometimes', 'uuid', 'exists:opds,id']];
    }
}
