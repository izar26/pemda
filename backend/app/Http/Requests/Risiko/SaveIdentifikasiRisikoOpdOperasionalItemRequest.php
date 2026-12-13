<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use App\Models\Master\MasterPenyebabRisiko;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveIdentifikasiRisikoOpdOperasionalItemRequest extends FormRequest
{
    public const VALID_KATEGORI = [
        'Risiko Operasional',
        'Risiko Fraud',
        'Risiko Belanja',
        'Risiko Pendapatan',
        'Risiko Pembiayaan',
        'Risiko Kepatuhan',
        'Risiko Strategis',
        'Risiko Reputasi',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $canEdit = $user->can('identifikasi_risiko_opd_operasional.create')
            || $user->can('identifikasi_risiko_opd_operasional.edit');

        if (! $canEdit && ! $user->hasRole(['Superadmin', 'Admin Office'])) {
            return false;
        }

        $dokumen = $this->route('dokumen');
        if (is_string($dokumen)) {
            $dokumen = IdentifikasiRisikoOpdOperasional::find($dokumen);
        }

        if ($dokumen && $user->hasRole('OPD') && ! $user->hasRole(['Superadmin', 'Admin Office'])) {
            return (string) $user->opd_id === (string) $dokumen->opd_id;
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $routeItem = $this->route('item');
        $existingSumberRisiko = $routeItem instanceof IdentifikasiRisikoOpdOperasionalItem
            ? $routeItem->sumber_risiko
            : (is_string($routeItem) ? IdentifikasiRisikoOpdOperasionalItem::find($routeItem)?->sumber_risiko : null);

        return [
            'operasional_sub_kegiatan_id' => ['required', 'uuid', 'exists:konteks_operasional_items,id'],
            'konteks_operasional_indikator_id' => ['nullable', 'uuid', 'exists:konteks_operasional_indikators,id'],
            'sub_kegiatan_kustom' => ['prohibited'],
            'indikator_keluaran_kustom' => ['prohibited'],
            'probis' => ['nullable', 'string', 'max:150'],
            'kategori_risiko' => ['required', 'string', 'in:'.implode(',', self::VALID_KATEGORI)],
            'pernyataan_risiko' => ['required', 'string', 'min:3', 'max:2000'],
            'pemilik_risiko' => ['required', 'string', 'max:150', Rule::exists('master_pemilik_risikos', 'nama')->where('is_active', true)],
            'sifat_risiko' => ['required', 'string', 'in:C,UC'],
            'uraian_sebab' => ['nullable', 'string', 'max:2000'],
            'sumber_risiko' => MasterPenyebabRisiko::validationRule($existingSumberRisiko),
            'uraian_dampak' => ['nullable', 'string', 'max:2000'],
            'pihak_terkena' => ['nullable', 'string', 'max:255'],
            'urutan' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Custom validation attribute names.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'operasional_sub_kegiatan_id' => 'Sub-Kegiatan Form 2C',
            'konteks_operasional_indikator_id' => 'Indikator Kinerja Form 2C',
            'sub_kegiatan_kustom' => 'Sub-Kegiatan Kustom',
            'indikator_keluaran_kustom' => 'Indikator Keluaran Kustom',
            'probis' => 'Proses Bisnis (PROBIS)',
            'kategori_risiko' => 'Kategori Risiko',
            'pernyataan_risiko' => 'Pernyataan Risiko Operasional',
            'pemilik_risiko' => 'Pemilik Risiko',
            'sifat_risiko' => 'Sifat Risiko (C/UC)',
            'uraian_dampak' => 'Uraian Dampak',
            'pihak_terkena' => 'Pihak yang Terkena',
            'urutan' => 'Urutan Tampilan',
        ];
    }
}
