<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class ForwardToAuditorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        return $user->isRegionalAdmin()
            || ($user->isKepalaOpd() && $user->can('review_risiko.review_kepala'));
    }

    /**
     * @return array<string, array<int, Closure|string>>
     */
    public function rules(): array
    {
        return [
            'catatan' => ['nullable', 'string', 'max:2000'],
            'ttd_data' => [
                'required',
                'string',
                'max:350000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! preg_match('/^data:image\/(?:png|jpeg|jpg);base64,([A-Za-z0-9+\/=]+)$/', $value, $matches)) {
                        $fail('Tanda tangan manual wajib berupa gambar PNG/JPG yang valid.');

                        return;
                    }

                    $decoded = base64_decode($matches[1], true);
                    if ($decoded === false || strlen($decoded) === 0) {
                        $fail('Data gambar tanda tangan tidak valid.');

                        return;
                    }

                    if (strlen($decoded) > 250 * 1024) {
                        $fail('Ukuran gambar tanda tangan maksimal 250 KB.');

                        return;
                    }

                    $imageInfo = @getimagesizefromstring($decoded);
                    if ($imageInfo === false || ! in_array($imageInfo[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                        $fail('Isi berkas tanda tangan bukan gambar PNG atau JPEG yang sah.');
                    }
                },
            ],
            'ttd_nama' => ['required', 'string', 'max:255'],
            'ttd_nip' => ['nullable', 'string', 'max:100'],
            'ttd_jabatan' => ['required', 'string', 'max:255'],
            'ttd_tempat' => ['nullable', 'string', 'max:150'],
            'ttd_tanggal' => ['nullable', 'date'],
        ];
    }
}
