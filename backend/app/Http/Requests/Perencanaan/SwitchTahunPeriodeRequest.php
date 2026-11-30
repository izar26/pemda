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

        return (bool) $user?->can('periode.edit');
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
            'tahun_penilaian' => ['required', 'integer', 'min:2000', 'max:2100'],
        ];
    }
}
