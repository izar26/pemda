<?php

declare(strict_types=1);

namespace App\Support\Survei;

use App\Enums\Survei\HasilCee;
use App\Enums\Survei\SubUnsurCee;

final class CeeHasilCalculator
{
    public const STATUS_BELUM_LENGKAP = 'Belum Lengkap';

    /**
     * @param  array<int, string|null>  $hasilByNomor
     * @param  array<string, string>  $labels
     * @return list<array{kode: string, label: string, hasil: string|null}>
     */
    public static function summary(array $hasilByNomor, array $labels = []): array
    {
        $result = [];

        foreach (SubUnsurCee::cases() as $subUnsur) {
            $hasil = self::subUnsurHasil($subUnsur, $hasilByNomor);

            $result[] = [
                'kode' => $subUnsur->value,
                'label' => $labels[$subUnsur->value] ?? $subUnsur->label(),
                'hasil' => $hasil,
            ];
        }

        return $result;
    }

    /**
     * @param  array<int, string|null>  $hasilByNomor
     */
    public static function subUnsurHasil(SubUnsurCee $subUnsur, array $hasilByNomor): ?string
    {
        $nomorList = CeeKuesioner::subUnsurQuestionNumbers()[$subUnsur->value] ?? [];

        if ($nomorList === []) {
            return null;
        }

        $allAnswered = true;
        $allMemadai = true;

        foreach ($nomorList as $nomor) {
            $hasil = $hasilByNomor[$nomor] ?? null;

            if ($hasil === null) {
                $allAnswered = false;
                $allMemadai = false;

                continue;
            }

            if ($hasil !== HasilCee::MEMADAI->value) {
                $allMemadai = false;
            }
        }

        if (! $allAnswered) {
            return self::STATUS_BELUM_LENGKAP;
        }

        return $allMemadai ? HasilCee::MEMADAI->value : HasilCee::TIDAK_MEMADAI->value;
    }
}
