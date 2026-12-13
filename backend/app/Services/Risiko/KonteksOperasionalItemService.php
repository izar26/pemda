<?php

declare(strict_types=1);

namespace App\Services\Risiko;

use App\Models\Risiko\IdentifikasiRisikoOpdOperasionalItem;
use App\Models\Risiko\KonteksOperasional;
use App\Models\Risiko\KonteksOperasionalIndikator;
use App\Models\Risiko\KonteksOperasionalItem;
use App\Services\Risiko\Concerns\GuardsRiskItemDeletion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KonteksOperasionalItemService
{
    use GuardsRiskItemDeletion;

    /**
     * @param  array<int, array<string, mixed>>  $itemsData
     */
    public function syncBatchItems(KonteksOperasional $konteks, array $itemsData): void
    {
        $usages = $this->collectDownstreamScopeUsages((string) $konteks->opd_id, (string) $konteks->periode_penilaian_id);
        if ($usages !== []) {
            $usageText = implode(', ', $usages);
            throw ValidationException::withMessages([
                'items' => "Tidak dapat mengganti seluruh rincian Program/Kegiatan/Sub-Kegiatan Form 2C secara massal karena masih terdapat data lanjutan ({$usageText}). Bersihkan data turunan terlebih dahulu dari bawah.",
            ]);
        }

        KonteksOperasionalIndikator::whereIn(
            'item_id',
            KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)->select('id')
        )->delete();
        KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
            ->where('jenis', 'sub_kegiatan')
            ->delete();
        KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
            ->where('jenis', 'kegiatan')
            ->delete();
        KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
            ->where('jenis', 'program')
            ->delete();

        $codeMap = [];

        foreach ($itemsData as $item) {
            if ($item['jenis'] === 'program') {
                $created = $this->createItemWithIndikators($konteks, null, $item);
                $codeMap[$item['kode']] = $created->id;
            }
        }

        foreach ($itemsData as $item) {
            if ($item['jenis'] === 'kegiatan') {
                $parentKode = $item['parent_kode'] ?? explode('.', $item['kode'])[0] ?? null;
                $parentId = $parentKode && isset($codeMap[$parentKode]) ? $codeMap[$parentKode] : null;
                if (! $parentId) {
                    throw ValidationException::withMessages([
                        'items' => "Kegiatan '{$item['nama']}' ({$item['kode']}) tidak memiliki Program induk yang valid dalam payload.",
                    ]);
                }
                $created = $this->createItemWithIndikators($konteks, $parentId, $item);
                $codeMap[$item['kode']] = $created->id;
            }
        }

        foreach ($itemsData as $item) {
            if ($item['jenis'] === 'sub_kegiatan') {
                $parts = explode('.', $item['kode']);
                $parentKode = $item['parent_kode'] ?? (count($parts) >= 2 ? "{$parts[0]}.{$parts[1]}" : null);
                $parentId = $parentKode && isset($codeMap[$parentKode]) ? $codeMap[$parentKode] : null;
                if (! $parentId) {
                    throw ValidationException::withMessages([
                        'items' => "Sub-Kegiatan '{$item['nama']}' ({$item['kode']}) tidak memiliki Kegiatan induk yang valid dalam payload.",
                    ]);
                }
                $this->createItemWithIndikators($konteks, $parentId, $item);
            }
        }

        $this->recalculateTreeCodes($konteks);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveItem(
        KonteksOperasional $konteks,
        array $data,
        ?string $itemId = null
    ): KonteksOperasionalItem {
        return DB::transaction(function () use ($konteks, $data, $itemId) {
            $targetJenis = $data['jenis'] ?? null;
            $parentId = $targetJenis === 'program' ? null : ($data['parent_id'] ?? null);

            if ($itemId) {
                $item = KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
                    ->findOrFail($itemId);

                $newJenis = $targetJenis ?? $item->jenis;
                $resolvedParentId = $newJenis === 'program'
                    ? null
                    : (array_key_exists('parent_id', $data) ? $data['parent_id'] : $item->parent_id);

                $item->update([
                    'parent_id' => $resolvedParentId,
                    'jenis' => $newJenis,
                    'nama' => $data['nama'] ?? $item->nama,
                    'urutan' => $data['urutan'] ?? $item->urutan,
                ]);
            } else {
                $maxUrutan = (int) KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
                    ->where('jenis', $data['jenis'])
                    ->where('parent_id', $parentId)
                    ->max('urutan');

                $item = KonteksOperasionalItem::create([
                    'konteks_operasional_id' => $konteks->id,
                    'parent_id' => $parentId,
                    'jenis' => $data['jenis'],
                    'kode' => ! empty($data['kode']) ? $data['kode'] : 'TEMP',
                    'nama' => $data['nama'],
                    'urutan' => $data['urutan'] ?? ($maxUrutan + 1),
                ]);
            }

            if (isset($data['indikators']) && is_array($data['indikators'])) {
                $existingIndikators = $item->indikators()->get()->keyBy('id');
                $keptIds = [];
                $u = 1;

                foreach ($data['indikators'] as $ind) {
                    $indId = isset($ind['id']) && is_string($ind['id']) ? $ind['id'] : null;
                    $urutan = $ind['urutan'] ?? $u;
                    $u++;

                    if ($indId && $existingIndikators->has($indId)) {
                        $existingIndikators->get($indId)->update([
                            'indikator' => $ind['indikator'],
                            'target' => (string) $ind['target'],
                            'satuan' => $ind['satuan'] ?? null,
                            'urutan' => $urutan,
                        ]);
                        $keptIds[] = $indId;
                    } else {
                        $created = KonteksOperasionalIndikator::create([
                            'item_id' => $item->id,
                            'indikator' => $ind['indikator'],
                            'target' => (string) $ind['target'],
                            'satuan' => $ind['satuan'] ?? null,
                            'urutan' => $urutan,
                        ]);
                        $keptIds[] = (string) $created->id;
                    }
                }

                $toRemove = $existingIndikators->keys()->diff($keptIds);
                if ($toRemove->isNotEmpty()) {
                    $referencedIndikator = KonteksOperasionalIndikator::whereIn('id', $toRemove)
                        ->whereIn('id', IdentifikasiRisikoOpdOperasionalItem::whereNotNull('konteks_operasional_indikator_id')
                            ->select('konteks_operasional_indikator_id'))
                        ->first();

                    if ($referencedIndikator) {
                        throw ValidationException::withMessages([
                            'indikators' => "Indikator '{$referencedIndikator->indikator}' tidak dapat dihapus karena masih digunakan pada Form 3C.",
                        ]);
                    }

                    KonteksOperasionalIndikator::whereIn('id', $toRemove)->delete();
                }
            }

            $this->recalculateTreeCodes($konteks);

            return $item->fresh(['indikators', 'children.indikators']) ?? $item;
        });
    }

    /**
     * @throws ValidationException
     */
    public function deleteItem(KonteksOperasional $konteks, string $itemId): void
    {
        DB::transaction(function () use ($konteks, $itemId) {
            $item = KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
                ->findOrFail($itemId);

            $childCount = KonteksOperasionalItem::where('parent_id', $item->id)->count();
            if ($childCount > 0) {
                $childLabel = $item->jenis === 'program' ? 'Kegiatan' : 'Sub-Kegiatan';
                $selfLabel = $item->jenis === 'program' ? 'Program' : 'Kegiatan';

                throw ValidationException::withMessages([
                    'item' => "Tidak dapat menghapus {$selfLabel} '{$item->nama}' karena masih memiliki {$childCount} {$childLabel} di bawahnya. Bersihkan data {$childLabel} terlebih dahulu dari bawah.",
                ]);
            }

            if (IdentifikasiRisikoOpdOperasionalItem::where('operasional_sub_kegiatan_id', $item->id)->exists()) {
                throw ValidationException::withMessages([
                    'item' => "Tidak dapat menghapus '{$item->nama}' karena masih dirujuk oleh butir risiko pada Form 3C.",
                ]);
            }

            $item->delete();

            $this->recalculateTreeCodes($konteks);
        });
    }

    /**
     * @param  array<int, string>  $orderedIds
     */
    public function reorderItems(KonteksOperasional $konteks, array $orderedIds): void
    {
        DB::transaction(function () use ($konteks, $orderedIds) {
            foreach ($orderedIds as $index => $id) {
                $item = KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
                    ->where('id', $id)
                    ->first();
                if ($item && (int) $item->urutan !== ($index + 1)) {
                    $item->update(['urutan' => $index + 1]);
                }
            }

            $this->recalculateTreeCodes($konteks);
        });
    }

    public function recalculateTreeCodes(KonteksOperasional $konteks): void
    {
        $programs = KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
            ->where('jenis', 'program')
            ->orderBy('urutan', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($programs->values() as $pIdx => $prog) {
            $pUrutan = $pIdx + 1;
            $progKode = $this->indexToAlpha($pUrutan);

            if ($prog->kode !== $progKode || (int) $prog->urutan !== $pUrutan) {
                $prog->update([
                    'kode' => $progKode,
                    'urutan' => $pUrutan,
                ]);
            }

            $kegiatans = KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
                ->where('jenis', 'kegiatan')
                ->where('parent_id', $prog->id)
                ->orderBy('urutan', 'asc')
                ->orderBy('created_at', 'asc')
                ->get();

            foreach ($kegiatans->values() as $kIdx => $keg) {
                $kUrutan = $kIdx + 1;
                $kegKode = "{$progKode}.{$kUrutan}";

                if ($keg->kode !== $kegKode || (int) $keg->urutan !== $kUrutan) {
                    $keg->update([
                        'kode' => $kegKode,
                        'urutan' => $kUrutan,
                    ]);
                }

                $subKegiatans = KonteksOperasionalItem::where('konteks_operasional_id', $konteks->id)
                    ->where('jenis', 'sub_kegiatan')
                    ->where('parent_id', $keg->id)
                    ->orderBy('urutan', 'asc')
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($subKegiatans->values() as $sIdx => $sub) {
                    $sUrutan = $sIdx + 1;
                    $subKode = "{$kegKode}.{$sUrutan}";

                    if ($sub->kode !== $subKode || (int) $sub->urutan !== $sUrutan) {
                        $sub->update([
                            'kode' => $subKode,
                            'urutan' => $sUrutan,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $itemData
     */
    protected function createItemWithIndikators(
        KonteksOperasional $konteks,
        ?string $parentId,
        array $itemData
    ): KonteksOperasionalItem {
        $item = KonteksOperasionalItem::create([
            'konteks_operasional_id' => $konteks->id,
            'parent_id' => $parentId,
            'jenis' => $itemData['jenis'],
            'kode' => $itemData['kode'] ?? 'A',
            'nama' => $itemData['nama'],
            'urutan' => $itemData['urutan'] ?? 1,
        ]);

        if (! empty($itemData['indikators']) && is_array($itemData['indikators'])) {
            $u = 1;
            foreach ($itemData['indikators'] as $ind) {
                KonteksOperasionalIndikator::create([
                    'item_id' => $item->id,
                    'indikator' => $ind['indikator'],
                    'target' => (string) $ind['target'],
                    'satuan' => $ind['satuan'] ?? null,
                    'urutan' => $ind['urutan'] ?? $u++,
                ]);
            }
        }

        return $item;
    }

    protected function indexToAlpha(int $num): string
    {
        $alpha = '';
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $alpha = chr(65 + $mod).$alpha;
            $num = intdiv($num - $mod, 26);
        }

        return $alpha ?: 'A';
    }
}
