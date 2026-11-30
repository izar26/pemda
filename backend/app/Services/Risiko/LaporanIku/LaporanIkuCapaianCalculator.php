<?php

declare(strict_types=1);

namespace App\Services\Risiko\LaporanIku;

final class LaporanIkuCapaianCalculator
{
    /**
     * Compute achievement percentage & status uniformly on numeric targets and realizations.
     *
     * @return array{0: ?float, 1: ?string}
     */
    public function computeCapaianAndStatus(
        ?string $targetRaw,
        ?string $realisasiRaw,
        ?float $manualCapaian,
        ?string $manualStatus,
    ): array {
        $targetNum = $this->parseNumeric($targetRaw);
        $realisasiNum = $this->parseNumeric($realisasiRaw);

        if ($targetNum !== null && $realisasiNum !== null) {
            $capaian = $targetNum > 0.0
                ? round(($realisasiNum / $targetNum) * 100, 2)
                : 0.0;
            $status = $capaian >= 100.0 ? 'Tercapai' : 'Belum Tercapai';

            return [$capaian, $status];
        }

        if ($manualCapaian !== null) {
            $status = $manualStatus ?: ($manualCapaian >= 100.0 ? 'Tercapai' : 'Belum Tercapai');

            return [round($manualCapaian, 2), $status];
        }

        return [null, $manualStatus];
    }

    public function parseNumeric(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $clean = trim(str_replace(['%', ' '], '', $value));
        if ($clean === '') {
            return null;
        }

        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $lastComma = strrpos($clean, ',');
            $lastDot = strrpos($clean, '.');
            if ($lastComma > $lastDot) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif (str_contains($clean, ',')) {
            $clean = preg_match('/^-?\d+,\d{1,2}$/', $clean)
                ? str_replace(',', '.', $clean)
                : str_replace(',', '', $clean);
        }

        if (! is_numeric($clean)) {
            return null;
        }

        return (float) $clean;
    }

    /**
     * @param  array<int, mixed>  $values
     */
    public function firstNonEmpty(array $values): ?string
    {
        foreach ($values as $value) {
            $cleaned = $this->cleanText($value !== null ? (string) $value : null);
            if ($cleaned !== null) {
                return $cleaned;
            }
        }

        return null;
    }

    public function cleanText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
