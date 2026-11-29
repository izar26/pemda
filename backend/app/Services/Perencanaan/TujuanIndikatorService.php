<?php

declare(strict_types=1);

namespace App\Services\Perencanaan;

use App\Models\Perencanaan\TujuanIndikator;
use App\Models\Perencanaan\TujuanPenilaian;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TujuanIndikatorService
{
    /**
     * Create a new Tujuan Indikator under a parent Tujuan.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(TujuanPenilaian $tujuan, array $data, ?User $creator = null): TujuanIndikator
    {
        return DB::transaction(function () use ($tujuan, $data, $creator) {
            if (empty($data['urutan'])) {
                $maxUrutan = TujuanIndikator::where('tujuan_penilaian_id', $tujuan->id)->max('urutan');
                $data['urutan'] = ((int) $maxUrutan) + 1;
            }

            return TujuanIndikator::create([
                'periode_penilaian_id' => $tujuan->periode_penilaian_id,
                'opd_id' => $tujuan->opd_id,
                'tujuan_penilaian_id' => $tujuan->id,
                'indikator' => $data['indikator'],
                'target' => $data['target'] ?? null,
                'satuan' => $data['satuan'] ?? null,
                'urutan' => (int) $data['urutan'],
                'created_by' => $creator?->id ?? auth('sanctum')->id(),
            ]);
        });
    }

    /**
     * Update an existing Tujuan Indikator.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(TujuanIndikator $indikator, array $data): TujuanIndikator
    {
        return DB::transaction(function () use ($indikator, $data) {
            $indikator->update([
                'indikator' => $data['indikator'],
                'target' => $data['target'] ?? null,
                'satuan' => $data['satuan'] ?? null,
                'urutan' => $data['urutan'] ?? $indikator->urutan,
            ]);

            return $indikator->fresh();
        });
    }

    /**
     * Delete a Tujuan Indikator with bottom-up guard against active Form 2B usage.
     *
     * @throws ValidationException
     */
    public function delete(TujuanIndikator $indikator): void
    {
        $konteksCount = $indikator->konteksPenilaians()->count();
        if ($konteksCount > 0) {
            throw ValidationException::withMessages([
                'indikator' => "Tidak dapat menghapus Indikator Tujuan ini karena masih digunakan pada {$konteksCount} Konteks Penilaian Strategis (Form 2B).",
            ]);
        }

        $indikator->delete();
    }

    /**
     * Reorder Tujuan Indikators inside a Tujuan scope.
     *
     * @param  array<int, string>  $orderedIds
     *
     * @throws ValidationException
     */
    public function reorder(TujuanPenilaian $tujuan, array $orderedIds): void
    {
        $validCount = $tujuan->indikatorTujuans()->whereIn('id', $orderedIds)->count();
        if ($validCount !== count($orderedIds)) {
            throw ValidationException::withMessages([
                'ids' => 'Sebagian Indikator Tujuan tidak sesuai dengan Tujuan induknya.',
            ]);
        }

        DB::transaction(function () use ($tujuan, $orderedIds) {
            foreach (array_values($orderedIds) as $index => $id) {
                TujuanIndikator::where('id', $id)
                    ->where('tujuan_penilaian_id', $tujuan->id)
                    ->update(['urutan' => $index + 1]);
            }
        });
    }
}
