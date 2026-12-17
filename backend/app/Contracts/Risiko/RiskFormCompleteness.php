<?php

declare(strict_types=1);

namespace App\Contracts\Risiko;

interface RiskFormCompleteness
{
    /**
     * Check whether this form's data is complete and ready for submission.
     */
    public function isComplete(string $opdId, string $periodeId): bool;
}
