<?php

declare(strict_types=1);

namespace App\Http\Requests\Risiko;

use App\Models\Perencanaan\IndikatorPenilaian;
use App\Models\Perencanaan\PeriodePenilaian;
use App\Models\Perencanaan\SasaranPenilaian;
use App\Models\Perencanaan\TujuanIndikator;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\Risiko\KonteksPenilaian;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveKonteksPenilaianRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $canEdit = $user->can('konteks_risiko.create') || $user->can('konteks_risiko.edit');
        if (! $canEdit && ! $user->hasRole(['Superadmin', 'Admin Office'])) {
            return false;
        }

        // Cross-tenant protection: OPD user cannot modify another OPD's context
        $konteksId = $this->route('konteks');
        if ($konteksId && $user->hasRole('OPD') && ! $user->hasRole(['Superadmin', 'Admin Office'])) {
            $konteks = is_string($konteksId) ? KonteksPenilaian::find($konteksId) : $konteksId;
            if ($konteks && (string) $konteks->opd_id !== (string) $user->opd_id) {
                return false;
            }
        }

        return true;
    }

    /**
     * Prepare data before validation.
     */
    protected function prepareForValidation(): void
    {
        $user = $this->user();
        if ($user && $user->hasRole('OPD') && ! $user->hasRole(['Superadmin', 'Admin Office'])) {
            $this->merge(['opd_id' => $user->opd_id]);
        }

        if (empty($this->periode_penilaian_id)) {
            $active = PeriodePenilaian::where('status', 'aktif')->first();
            if ($active) {
                $this->merge(['periode_penilaian_id' => (string) $active->id]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'periode_penilaian_id' => [
                'required',
                'uuid',
                Rule::exists('periode_penilaians', 'id')->where('status', 'aktif'),
            ],
            'opd_id' => [
                'required',
                'uuid',
                Rule::exists('opds', 'id')->where('is_active', true),
            ],
            'sumber_data_id' => [
                'required',
                'uuid',
                Rule::exists('master_sumber_datas', 'id')->where('is_active', true),
            ],
            'tujuan_penilaian_id' => ['required', 'uuid', 'exists:tujuan_penilaians,id'],
            'tujuan_indikator_ids' => ['nullable', 'array'],
            'tujuan_indikator_ids.*' => ['uuid', 'exists:tujuan_indikators,id'],
            'sasaran_ids' => ['required', 'array', 'min:1'],
            'sasaran_ids.*' => ['uuid', 'exists:sasaran_penilaians,id'],
            'indikator_ids' => ['required', 'array', 'min:1'],
            'indikator_ids.*' => ['uuid', 'exists:indikator_penilaians,id'],
            'informasi_lain' => ['nullable', 'string', 'max:5000'],
            'nama_pemda' => ['nullable', 'string', 'max:150'],
            'nama_kepala' => ['nullable', 'string', 'max:150'],
            'nip_kepala' => ['nullable', 'string', 'max:50'],
            'jabatan_kepala' => ['nullable', 'string', 'max:150'],
            'tanggal_penetapan' => ['nullable', 'date'],
            'status' => ['nullable', 'in:draft,final'],
            'reset_operasional_items' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Custom after validation hook for cascading integrity.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // 1. Verify Tujuan matches OPD, Periode, and Sumber Data
            $tujuan = TujuanPenilaian::find($this->tujuan_penilaian_id);
            if (! $tujuan || $tujuan->opd_id !== $this->opd_id || $tujuan->periode_penilaian_id !== $this->periode_penilaian_id) {
                $validator->errors()->add('tujuan_penilaian_id', 'Tujuan strategis yang dipilih tidak sesuai dengan OPD atau periode penilaian aktif.');

                return;
            }

            if ($tujuan->sumber_data_id !== null && $tujuan->sumber_data_id !== $this->sumber_data_id) {
                $validator->errors()->add('sumber_data_id', 'Sumber data yang dipilih tidak sesuai dengan sumber data pada Tujuan strategis terpilih.');

                return;
            }

            // 1b. Verify Indikator Tujuan when selected Tujuan has Indikator Tujuans
            $hasTujuanIndikators = TujuanIndikator::where('tujuan_penilaian_id', $this->tujuan_penilaian_id)->exists();
            $selectedTujuanIndikators = is_array($this->tujuan_indikator_ids)
                ? array_values(array_unique($this->tujuan_indikator_ids))
                : [];

            if ($hasTujuanIndikators && count($selectedTujuanIndikators) === 0) {
                $validator->errors()->add('tujuan_indikator_ids', 'Minimal 1 Indikator Tujuan wajib dipilih karena Tujuan Strategis ini memiliki Indikator Tujuan.');
            } elseif (count($selectedTujuanIndikators) > 0) {
                $tiCount = TujuanIndikator::whereIn('id', $selectedTujuanIndikators)
                    ->where('tujuan_penilaian_id', $this->tujuan_penilaian_id)
                    ->where('opd_id', $this->opd_id)
                    ->count();

                if ($tiCount !== count($selectedTujuanIndikators)) {
                    $validator->errors()->add('tujuan_indikator_ids', 'Sebagian Indikator Tujuan yang dipilih tidak terhubung dengan tujuan strategis terpilih.');
                }
            }

            // 2. Verify all selected Sasarans belong to selected Tujuan
            $sasaranCount = SasaranPenilaian::whereIn('id', $this->sasaran_ids)
                ->where('tujuan_penilaian_id', $this->tujuan_penilaian_id)
                ->where('opd_id', $this->opd_id)
                ->count();

            if ($sasaranCount !== count(array_unique($this->sasaran_ids))) {
                $validator->errors()->add('sasaran_ids', 'Sebagian sasaran strategis yang dipilih tidak terhubung dengan tujuan strategis terpilih.');
            }

            // 3. Verify all selected Indikators belong to selected Sasarans
            $indikatorCount = IndikatorPenilaian::whereIn('id', $this->indikator_ids)
                ->whereIn('sasaran_penilaian_id', $this->sasaran_ids)
                ->where('opd_id', $this->opd_id)
                ->count();

            if ($indikatorCount !== count(array_unique($this->indikator_ids))) {
                $validator->errors()->add('indikator_ids', 'Sebagian IKU / indikator yang dipilih tidak terhubung dengan sasaran strategis yang Anda pilih.');
            }
        });
    }

    /**
     * Custom validation attribute names.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'periode_penilaian_id' => 'Periode Penilaian',
            'opd_id' => 'Perangkat Daerah',
            'sumber_data_id' => 'Sumber Data',
            'tujuan_penilaian_id' => 'Tujuan Strategis',
            'tujuan_indikator_ids' => 'Indikator Tujuan',
            'sasaran_ids' => 'Sasaran Strategis',
            'indikator_ids' => 'IKU / Indikator Renstra',
            'informasi_lain' => 'Informasi Lain',
            'nama_kepala' => 'Nama Kepala Dinas',
            'nip_kepala' => 'NIP Kepala Dinas',
            'tanggal_penetapan' => 'Tanggal Penetapan Form 2B',
        ];
    }
}
