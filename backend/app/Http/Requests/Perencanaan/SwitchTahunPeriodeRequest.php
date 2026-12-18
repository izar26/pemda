<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SwitchTahunPeriodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? auth('sanctum')->user();

        return $user?->can('periode.edit') && (! $this->boolean('override') || $user->can('periode.override_tahun'));
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Anda tidak memiliki hak akses untuk mengubah tahun penilaian aktif.',
        ], 403));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'override' => ['sometimes', 'boolean'],
            'expected_active_periode_id' => ['required_if:override,true', 'nullable', 'uuid'],
            'alasan' => ['required_if:override,true', 'nullable', 'string', 'max:500'],
            'tahun_penilaian' => [$this->routeIs('periode.activate') ? 'prohibited' : 'required', 'integer', 'min:2000', 'max:2100'],
        ];
    }
}
