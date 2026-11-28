<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use App\Models\Risiko\IdentifikasiRisikoOpdOperasional;
use App\Models\Risiko\KonteksOperasional;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReorderKonteksOperasionalItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $dokumenParam = $this->route('dokumen');
        if ($dokumenParam !== null) {
            if (! $user?->can('identifikasi_risiko_opd_operasional.edit') && ! $user?->hasRole(['Superadmin', 'Admin Office'])) {
                return false;
            }
            $dokumen = $dokumenParam instanceof IdentifikasiRisikoOpdOperasional
                ? $dokumenParam
                : IdentifikasiRisikoOpdOperasional::find($dokumenParam);
            if ($dokumen && $user->hasRole('OPD') && ! $user->hasRole(['Superadmin', 'Admin Office'])) {
                return (string) $user->opd_id === (string) $dokumen->opd_id;
            }

            return true;
        }

        if (! $user?->can('konteks_operasional.edit')) {
            return false;
        }

        $konteks = $this->route('konteks');
        if (is_string($konteks)) {
            $konteks = KonteksOperasional::find($konteks);
        }

        if ($konteks && $user->hasRole('OPD') && ! $user->hasRole(['Superadmin', 'Admin Office'])) {
            return (string) $user->opd_id === (string) $konteks->opd_id;
        }

        return true;
    }

    public function rules(): array
    {
        $konteks = $this->route('konteks');
        if ($konteks === null && ($dokumenParam = $this->route('dokumen')) !== null) {
            $dokumen = $dokumenParam instanceof IdentifikasiRisikoOpdOperasional
                ? $dokumenParam
                : IdentifikasiRisikoOpdOperasional::find($dokumenParam);
            $konteksId = $dokumen
                ? KonteksOperasional::where('opd_id', $dokumen->opd_id)
                    ->where('periode_penilaian_id', $dokumen->periode_penilaian_id)
                    ->value('id')
                : null;
        } else {
            $konteksId = $konteks instanceof KonteksOperasional ? $konteks->id : $konteks;
        }

        $existsRule = Rule::exists('konteks_operasional_items', 'id')->where('konteks_operasional_id', $konteksId);

        if ($this->has('ids')) {
            return [
                'ids' => ['required', 'array', 'min:1'],
                'ids.*' => ['required', 'uuid', $existsRule],
            ];
        }

        return [
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['required', 'uuid', $existsRule],
        ];
    }

    public function attributes(): array
    {
        return [
            'item_ids' => 'Daftar ID butir operasional',
            'item_ids.*' => 'ID butir operasional',
        ];
    }
}
