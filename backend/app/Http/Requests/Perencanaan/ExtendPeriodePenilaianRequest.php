<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

use App\Models\Perencanaan\PeriodePenilaian;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ExtendPeriodePenilaianRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user() ?? auth('sanctum')->user();

        return $user?->can('periode.edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tanggal_perpanjangan' => ['nullable', 'date_format:Y-m-d'],
            'catatan_perpanjangan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            /** @var PeriodePenilaian|null $periode */
            $periode = $this->route('periode');
            $tanggalPerpanjangan = $this->input('tanggal_perpanjangan');

            if (! $periode instanceof PeriodePenilaian || empty($tanggalPerpanjangan)) {
                return;
            }

            try {
                $ext = Carbon::parse((string) $tanggalPerpanjangan)->startOfDay();
                $end = Carbon::parse($periode->tanggal_akhir)->startOfDay();

                if ($ext->lte($end)) {
                    $v->errors()->add(
                        'tanggal_perpanjangan',
                        'Tanggal perpanjangan harus lebih besar dari tanggal batas akhir resmi ('.$end->format('d/m/Y').').'
                    );
                }
            } catch (\Throwable) {
                // Ditangani oleh aturan validasi date_format.
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tanggal_perpanjangan.date_format' => 'Format tanggal perpanjangan harus berupa YYYY-MM-DD.',
            'catatan_perpanjangan.max' => 'Catatan perpanjangan maksimal 500 karakter.',
        ];
    }
}
