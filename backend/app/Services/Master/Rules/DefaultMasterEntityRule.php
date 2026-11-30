<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

class DefaultMasterEntityRule extends AbstractMasterEntityRule
{
    public function supports(): array
    {
        return [
            'pemilik-risiko',
            'kategori-risiko',
            'penyebab-risiko',
            'tingkat-risiko',
            'kriteria-dampak',
        ];
    }
}
