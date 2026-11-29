<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReorderTujuanIndikatorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('tujuan.edit') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'uuid', 'exists:tujuan_indikators,id'],
        ];
    }
}
