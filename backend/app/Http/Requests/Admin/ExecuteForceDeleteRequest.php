<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\Admin\ForceDeleteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExecuteForceDeleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Superadmin');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(ForceDeleteService::SUPPORTED_TYPES)],
            'id' => ['required', 'string'],
            'confirmation_text' => ['required', 'string', 'in:'.ForceDeleteService::CONFIRM_PHRASE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirmation_text.in' => 'Teks konfirmasi harus berisi "'.ForceDeleteService::CONFIRM_PHRASE.'" persis dengan huruf kapital.',
        ];
    }
}
