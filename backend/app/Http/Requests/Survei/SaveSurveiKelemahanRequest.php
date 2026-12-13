<?php

declare(strict_types=1);

namespace App\Http\Requests\Survei;

use App\Enums\Survei\SubUnsurCee;
use Illuminate\Validation\Rule;

class SaveSurveiKelemahanRequest extends SurveiContextRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->can('survei_1b.view');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'master_urusan_pemerintahan_id' => [
                'nullable',
                'uuid',
                Rule::exists('master_urusan_pemerintahans', 'id')->where('is_active', true),
            ],
            'sumbers' => ['nullable', 'array', 'max:100'],
            'sumbers.*.master_sumber_data_id' => [
                'required',
                'uuid',
                Rule::exists('master_sumber_datas', 'id')->where('is_active', true),
            ],
            'sumbers.*.items' => ['nullable', 'array', 'max:200'],
            'sumbers.*.items.*.uraian_kelemahan' => ['required', 'string', 'max:5000'],
            'sumbers.*.items.*.klasifikasi_sub_unsur' => ['nullable', 'array'],
            'sumbers.*.items.*.klasifikasi_sub_unsur.*' => ['string', 'distinct', Rule::in(SubUnsurCee::values())],
        ]);
    }
}
