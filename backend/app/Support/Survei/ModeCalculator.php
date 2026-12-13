<?php

declare(strict_types=1);

namespace App\Support\Survei;

/**
 * Meniru perilaku fungsi MODE() pada Excel untuk Form 1A.
 *
 * MODE() memilih nilai yang paling sering muncul; ketika terjadi seri, nilai yang
 * muncul lebih dulu pada urutan kolom R1-R6 yang dipakai, bukan nilai terkecil.
 */
final class ModeCalculator
{
    /**
     * @param  list<int|null>  $values
     */
    public static function calculate(array $values): ?int
    {
        $counts = [];
        $firstSeen = [];

        foreach ($values as $value) {
            if ($value === null) {
                continue;
            }

            $counts[$value] = ($counts[$value] ?? 0) + 1;

            if (! array_key_exists($value, $firstSeen)) {
                $firstSeen[$value] = count($firstSeen);
            }
        }

        if ($counts === []) {
            return null;
        }

        $bestValue = null;
        $bestCount = 0;
        $bestOrder = PHP_INT_MAX;

        foreach ($counts as $value => $count) {
            $order = $firstSeen[$value];

            if ($count > $bestCount || ($count === $bestCount && $order < $bestOrder)) {
                $bestValue = $value;
                $bestCount = $count;
                $bestOrder = $order;
            }
        }

        return $bestValue;
    }

    /**
     * Modus dihitung hanya jika seluruh kolom responden terisi, sesuai prasyarat Form 1A.
     *
     * @param  list<int|null>  $values
     */
    public static function calculateComplete(array $values): ?int
    {
        foreach ($values as $value) {
            if ($value === null) {
                return null;
            }
        }

        return self::calculate($values);
    }
}
