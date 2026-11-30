<?php

declare(strict_types=1);

namespace App\Http\Requests\Perencanaan;

class ReorderSasaranRequest extends AbstractReorderPerencanaanRequest
{
    protected function targetTable(): string
    {
        return 'sasaran_penilaians';
    }

    protected function forbiddenMessage(): string
    {
        return 'Anda tidak memiliki hak akses untuk mengubah urutan sasaran perencanaan.';
    }
}
