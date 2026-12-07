<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Foundation\Http\FormRequest;

class ProgresOpdRequest extends FormRequest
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

        if ($this->routeIs('risiko.progres-opd.export')) {
            return $user->can('progres_opd.export');
        }

        return $user->can('progres_opd.view');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2099'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'progress_stage' => ['nullable', 'string', 'in:all,not_started,in_progress,in_review,revision,approved'],
            'sort_by' => ['nullable', 'string', 'in:opd_order,progress_desc,progress_asc,nama_asc'],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }
}
