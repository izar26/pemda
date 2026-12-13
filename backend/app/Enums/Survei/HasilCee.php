<?php

declare(strict_types=1);

namespace App\Enums\Survei;

enum HasilCee: string
{
    case MEMADAI = 'Memadai';
    case TIDAK_MEMADAI = 'Tidak Memadai';

    public static function fromModus(int $modus): self
    {
        return $modus > 2 ? self::MEMADAI : self::TIDAK_MEMADAI;
    }
}
