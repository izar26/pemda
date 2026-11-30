<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class AbstractReorderPerencanaanRequest extends FormRequest
{
    abstract protected function targetTable(): string;

    abstract protected function forbiddenMessage(): string;

    public function authorize(): bool
    {
        $user = $this->user() ?? auth('sanctum')->user();

        return (bool) $user?->can('tujuan.edit');
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $this->forbiddenMessage(),
        ], 403));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'uuid', 'exists:'.$this->targetTable().',id'],
        ];
    }
}
