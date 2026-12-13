<?php

declare(strict_types=1);

namespace App\Enums\Survei;

enum HasilSimpulan: string
{
    case MEMADAI = 'Memadai';
    case KURANG_MEMADAI = 'Kurang Memadai';

    public static function fromCee(HasilCee $hasil): self
    {
        return $hasil === HasilCee::MEMADAI ? self::MEMADAI : self::KURANG_MEMADAI;
    }

    public static function combine(?self $reviuDokumen, ?self $surveiPersepsi): ?self
    {
        if ($reviuDokumen === null || $surveiPersepsi === null) {
            return null;
        }

        return $reviuDokumen === self::MEMADAI && $surveiPersepsi === self::MEMADAI
            ? self::MEMADAI
            : self::KURANG_MEMADAI;
    }
}
