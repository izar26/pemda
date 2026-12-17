<?php

declare(strict_types=1);

namespace App\Services\Risiko\ProgresOpd;

use App\Contracts\Risiko\RiskFormCompleteness;

final class FormCompletenessEvaluator
{
    /**
     * Reuse prerequisite results in registry order. Fall back to the handler
     * when a prerequisite has not been evaluated yet.
     *
     * @param  iterable<int|string, RiskFormCompleteness>  $handlers
     * @return array<int|string, bool>
     */
    public function evaluate(iterable $handlers, string $opdId, string $periodeId): array
    {
        $results = [];

        foreach ($handlers as $code => $handler) {
            $stringCode = (string) $code;

            if ($stringCode === '5' && array_key_exists('4', $results)) {
                $results['5'] = $results['4'];

                continue;
            }

            if ($stringCode === '6' && array_key_exists('4', $results) && ! $results['4']) {
                $results['6'] = false;

                continue;
            }

            if ($stringCode === '7' && array_key_exists('4', $results) && array_key_exists('6', $results)) {
                $results['7'] = $results['4'] && $results['6'];

                continue;
            }

            if ($stringCode === '8' && array_key_exists('6', $results) && ! $results['6']) {
                $results['8'] = false;

                continue;
            }

            $results[$stringCode] = $handler->isComplete($opdId, $periodeId);
        }

        return $results;
    }
}
