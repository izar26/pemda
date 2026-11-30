<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

class ReorderTujuanRequest extends AbstractReorderPerencanaanRequest
{
    protected function targetTable(): string
    {
        return 'tujuan_penilaians';
    }

    protected function forbiddenMessage(): string
    {
        return 'Anda tidak memiliki hak akses untuk mengubah urutan tujuan perencanaan.';
    }
}
