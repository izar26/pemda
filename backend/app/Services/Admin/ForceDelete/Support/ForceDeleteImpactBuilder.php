<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Support;

final class ForceDeleteImpactBuilder
{
    public const CONFIRM_PHRASE = 'HAPUS';

    /**
     * Format standard Superadmin Force Delete impact response payload.
     *
     * @param  array<string, int>  $counts
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    public static function build(
        string $type,
        string $id,
        string $targetLabel,
        array $counts,
        array $warnings = [],
        bool $canForceDelete = true,
        ?string $blockedReason = null,
    ): array {
        $impacts = [];
        $total = 0;

        foreach ($counts as $label => $count) {
            if ($count > 0) {
                $impacts[] = ['label' => $label, 'count' => $count];
                $total += $count;
            }
        }

        return [
            'type' => $type,
            'id' => $id,
            'target_label' => $targetLabel,
            'can_force_delete' => $canForceDelete,
            'blocked_reason' => $blockedReason,
            'confirm_phrase' => self::CONFIRM_PHRASE,
            'impacts' => $impacts,
            'total_affected' => $total,
            'warning_notes' => $warnings,
        ];
    }

    /**
     * Accumulate associative impact counters into a bucket by label.
     *
     * @param  array<string, int>  $bucket
     * @param  array<string, int>  $addition
     */
    public static function mergeBuckets(array &$bucket, array $addition): void
    {
        foreach ($addition as $label => $count) {
            $bucket[$label] = ($bucket[$label] ?? 0) + $count;
        }
    }
}
