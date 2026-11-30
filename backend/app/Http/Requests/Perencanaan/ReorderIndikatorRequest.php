<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

class ReorderIndikatorRequest extends AbstractReorderPerencanaanRequest
{
    protected function targetTable(): string
    {
        return 'indikator_penilaians';
    }

    protected function forbiddenMessage(): string
    {
        return 'Anda tidak memiliki hak akses untuk mengubah urutan indikator kinerja.';
    }
}
