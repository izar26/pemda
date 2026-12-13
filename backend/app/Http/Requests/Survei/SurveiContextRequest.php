<?php

declare(strict_types=1);

namespace App\Http\Requests\Survei;

use Illuminate\Foundation\Http\FormRequest;

class SurveiContextRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'periode_penilaian_id' => ['nullable', 'uuid', 'exists:periode_penilaians,id'],
            'opd_id' => ['nullable', 'uuid', 'exists:opds,id'],
        ];
    }
}
