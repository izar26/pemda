<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveTujuanIndikatorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $this->isMethod('POST')
            ? $user->can('tujuan.create')
            : $user->can('tujuan.edit');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'indikator' => ['required', 'string', 'min:3', 'max:1000'],
            'target' => ['nullable', 'string', 'max:100'],
            'satuan' => ['nullable', 'string', 'max:100'],
            'urutan' => ['nullable', 'integer', 'min:1', 'max:999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'indikator.required' => 'Nama Indikator Tujuan wajib diisi.',
            'indikator.min' => 'Nama Indikator Tujuan minimal 3 karakter.',
            'indikator.max' => 'Nama Indikator Tujuan maksimal 1000 karakter.',
            'target.max' => 'Target maksimal 100 karakter.',
            'satuan.max' => 'Satuan maksimal 100 karakter.',
        ];
    }
}
