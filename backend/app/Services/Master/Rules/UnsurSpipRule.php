<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Models\Master\MasterUnsurSpip;

class UnsurSpipRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return ['unsur-spip'];
    }

    public function customizeValidationRules(array &$rules, array $config, ?string $ignoreId = null): void
    {
        $rules['nomor'] = ['required', 'string', 'max:10'];
    }

    public function getDeactivationBlocker(object $item): ?string
    {
        if (! $item instanceof MasterUnsurSpip) {
            return null;
        }

        $activeSubCount = $item->subUnsurs()->where('is_active', true)->count();
        if ($activeSubCount > 0) {
            return "Tidak dapat menonaktifkan Unsur SPIP '{$item->nama}' karena masih memiliki {$activeSubCount} Sub-Unsur SPIP yang berstatus aktif. Nonaktifkan Sub-Unsur terkait terlebih dahulu.";
        }

        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        if (! $item instanceof MasterUnsurSpip) {
            return null;
        }

        $subCount = $item->subUnsurs()->count();
        if ($subCount > 0) {
            return "Tidak dapat menghapus Unsur SPIP '{$item->nama}' karena masih memiliki {$subCount} Sub-Unsur terkait. Bersihkan data Sub-Unsur terlebih dahulu dari bawah.";
        }

        return null;
    }
}
