<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Foundation\Http\FormRequest;

class SetPrioritasManualRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->can('identifikasi_risiko_opd.edit') || $this->user()?->can('identifikasi_risiko_opd_operasional.edit'));
    }

    public function rules(): array
    {
        return [
            'is_prioritas_manual' => ['required', 'boolean'],
        ];
    }
}
