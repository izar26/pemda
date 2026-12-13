<?php

declare(strict_types=1);

namespace App\Http\Requests\Survei;

use App\Support\Survei\CeeKuesioner;
use Illuminate\Validation\Rule;

class SaveSurveiCeeRequest extends SurveiContextRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('survei_1a.view');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'jawabans' => ['nullable', 'array', 'max:37'],
            'jawabans.*.nomor' => [
                'required',
                'integer',
                'distinct',
                Rule::in(array_map(static fn (array $item): int => $item['nomor'], CeeKuesioner::items())),
            ],
            'jawabans.*.r1' => ['nullable', 'integer', 'between:1,4'],
            'jawabans.*.r2' => ['nullable', 'integer', 'between:1,4'],
            'jawabans.*.r3' => ['nullable', 'integer', 'between:1,4'],
            'jawabans.*.r4' => ['nullable', 'integer', 'between:1,4'],
            'jawabans.*.r5' => ['nullable', 'integer', 'between:1,4'],
            'jawabans.*.r6' => ['nullable', 'integer', 'between:1,4'],
        ]);
    }
}
