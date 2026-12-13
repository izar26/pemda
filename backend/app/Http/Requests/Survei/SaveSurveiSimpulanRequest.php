<?php

declare(strict_types=1);

namespace App\Http\Requests\Survei;

use App\Enums\Survei\SubUnsurCee;
use Illuminate\Validation\Rule;

class SaveSurveiSimpulanRequest extends SurveiContextRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('survei_1c.view');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'items' => ['nullable', 'array', 'max:8'],
            'items.*.sub_unsur' => ['required', 'string', 'distinct', Rule::in(SubUnsurCee::values())],
            'items.*.uraian_survei_persepsi' => ['nullable', 'string', 'max:5000'],
            'items.*.penjelasan' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
