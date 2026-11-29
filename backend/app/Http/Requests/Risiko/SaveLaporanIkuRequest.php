<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveLaporanIkuRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole(['Superadmin', 'Admin Office', 'Operator OPD', 'OPD'])) {
            return true;
        }

        return $user->can('laporan_iku.edit');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'opd_id' => ['nullable', 'string', 'uuid'],
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2099'],
            'triwulan' => ['required', 'integer', 'in:1,2,3,4'],
            'penanggung_jawab' => ['nullable', 'string', 'max:150'],
            'items' => ['required', 'array'],
            'items.*.indikator_penilaian_id' => ['required', 'uuid', 'exists:indikator_penilaians,id'],
            'items.*.realisasi' => ['nullable', 'string', 'max:100'],
            'items.*.capaian_persen' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'items.*.status_capaian' => ['nullable', 'string', 'in:Tercapai,Belum Tercapai'],
            'items.*.hambatan' => ['nullable', 'string', 'max:5000'],
            'items.*.risk_source_type' => ['nullable', 'string', 'in:3b,3c'],
            'items.*.risk_item_id' => ['nullable', 'uuid'],
            'items.*.risiko_teridentifikasi' => ['nullable', 'string', 'max:2000'],
            'items.*.keterjadian_risiko' => ['nullable', 'string', 'in:ya,tidak'],
            'items.*.uraian_keterjadian' => ['nullable', 'string', 'max:5000'],
            'items.*.dampak_iku' => ['nullable', 'string', 'max:5000'],
            'items.*.pengendalian_dilaksanakan' => ['nullable', 'string', 'max:5000'],
            'items.*.rencana_tindak_lanjut' => ['nullable', 'string', 'max:5000'],
            'items.*.pic_batas_waktu' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'triwulan' => 'Triwulan',
            'penanggung_jawab' => 'Penanggung Jawab',
            'items.*.indikator_penilaian_id' => 'Indikator Kinerja Utama (IKU)',
            'items.*.realisasi' => 'Realisasi',
            'items.*.capaian_persen' => 'Capaian IKU (%)',
            'items.*.status_capaian' => 'Status Capaian',
            'items.*.keterjadian_risiko' => 'Keterjadian Risiko',
        ];
    }
}
