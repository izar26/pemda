<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Models\Master\MasterSubUnsurSpip;
use App\Models\Master\MasterUnsurSpip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SubUnsurSpipRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return ['sub-unsur-spip'];
    }

    public function customizeValidationRules(array &$rules, array $config, ?string $ignoreId = null): void
    {
        $rules['unsur_spip_id'] = [
            'required',
            'string',
            'uuid',
            Rule::exists('master_unsur_spips', 'id')->where('is_active', true),
        ];
    }

    public function assertCanActivate(object $item, ?array $validated = null): void
    {
        if (! $item instanceof MasterSubUnsurSpip) {
            return;
        }

        if ($validated !== null) {
            $unsurId = $validated['unsur_spip_id'] ?? $item->unsur_spip_id;
            $unsur = MasterUnsurSpip::find($unsurId);
            if ($unsur && ! $unsur->is_active) {
                throw new HttpResponseException(response()->json([
                    'message' => "Tidak dapat mengaktifkan Sub-Unsur SPIP '{$item->nama}' karena Unsur SPIP induknya sedang berstatus nonaktif.",
                ], 422));
            }

            return;
        }

        $unsur = $item->unsur;
        if ($unsur && ! $unsur->is_active) {
            throw new HttpResponseException(response()->json([
                'message' => "Tidak dapat mengaktifkan Sub-Unsur SPIP '{$item->nama}' karena Unsur SPIP induknya ('{$unsur->nama}') sedang berstatus nonaktif.",
            ], 422));
        }
    }

    public function assertCanReorder(array $ids, array $config): void
    {
        $distinctUnsurCount = $config['model']::whereIn('id', $ids)
            ->distinct('unsur_spip_id')
            ->count('unsur_spip_id');

        if ($distinctUnsurCount > 1) {
            throw new HttpResponseException(response()->json([
                'message' => 'Semua Sub-Unsur yang diurutkan harus berada di bawah Unsur SPIP yang sama.',
            ], 422));
        }
    }

    public function scopeMaxUrutanQuery(Builder $query, array $validated): void
    {
        if (! empty($validated['unsur_spip_id'])) {
            $query->where('unsur_spip_id', $validated['unsur_spip_id']);
        }
    }

    public function getDeactivationBlocker(object $item): ?string
    {
        if (! $item instanceof MasterSubUnsurSpip) {
            return null;
        }

        $activeAnalisisCount = $item->analisisRisikos()
            ->where(function ($query) {
                $query->whereHas('risikoOpdItem.dokumen.periode', fn ($q) => $q->where('status', 'aktif'))
                    ->orWhereHas('risikoOperasionalItem.dokumen.periode', fn ($q) => $q->where('status', 'aktif'));
            })
            ->count();

        if ($activeAnalisisCount > 0) {
            return "Tidak dapat menonaktifkan Sub-Unsur SPIP '{$item->nama}' karena sedang digunakan pada {$activeAnalisisCount} Analisis Risiko (Form 5) di periode penilaian aktif.";
        }

        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        if (! $item instanceof MasterSubUnsurSpip) {
            return null;
        }

        $analisisCount = $item->analisisRisikos()->count();
        if ($analisisCount > 0) {
            return "Tidak dapat menghapus Sub-Unsur SPIP '{$item->nama}' karena sudah digunakan pada {$analisisCount} Analisis Risiko (Form 5). Bersihkan penggunaannya terlebih dahulu atau nonaktifkan data ini.";
        }

        return null;
    }
}
