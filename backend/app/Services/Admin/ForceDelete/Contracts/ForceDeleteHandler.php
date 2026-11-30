<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Contracts;

use App\Models\User;

interface ForceDeleteHandler
{
    /**
     * Supported entity type keys handled by this strategy.
     *
     * @return list<string>
     */
    public function supports(): array;

    /**
     * Preview downstream impact and guardrails before execution.
     *
     * @return array<string, mixed>
     */
    public function inspectImpact(string $type, string $id, User $actor): array;

    /**
     * Execute cascading deletion for the target entity inside an active transaction.
     */
    public function deleteCascade(string $type, string $id, User $actor): void;
}
