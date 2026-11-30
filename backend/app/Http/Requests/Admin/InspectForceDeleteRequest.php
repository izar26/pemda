<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\Admin\ForceDeleteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class InspectForceDeleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole('Superadmin');
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Hanya Superadmin yang memiliki akses penghapusan paksa.',
        ], 403));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(ForceDeleteService::SUPPORTED_TYPES)],
            'id' => ['required', 'uuid'],
        ];
    }
}
