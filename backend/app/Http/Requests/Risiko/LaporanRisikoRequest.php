<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Foundation\Http\FormRequest;

class LaporanRisikoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('Superadmin')
            || $user->can('laporan.view')
            || $user->can('review_risiko.view')
            || $user->can('konteks_risiko.view')
            || $user->can('konteks_operasional.view')
            || $user->can('identifikasi_risiko_opd.view')
            || $user->can('identifikasi_risiko_opd_operasional.view');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'opd_id' => ['nullable', 'string', 'uuid'],
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2099'],
        ];
    }
}
