<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Foundation\Http\FormRequest;

class LaporanRisikoPemdaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole('Superadmin')) {
            return true;
        }

        if ($this->routeIs('risiko.laporan-pemda.export')) {
            return $user->can('laporan_risiko_pemda.export');
        }

        return $user->can('laporan_risiko_pemda.view');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2099'],
            'opd_id' => ['nullable', 'string', 'uuid'],
            'audit_status' => ['nullable', 'string', 'in:all,approved'],
            'kategori_risiko' => ['nullable', 'string', 'max:150'],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
