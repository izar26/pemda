<?php

declare(strict_types=1);

namespace App\Services\Master\Rules;

use App\Services\Master\Contracts\MasterEntityRuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class AbstractMasterEntityRule implements MasterEntityRuleContract
{
    public function customizeValidationRules(array &$rules, array $config, ?string $ignoreId = null): void {}

    public function getDeactivationBlocker(object $item): ?string
    {
        return null;
    }

    public function getDeletionBlocker(object $item): ?string
    {
        return null;
    }

    public function assertCanActivate(object $item, ?array $validated = null): void {}

    public function assertCanReorder(array $ids, array $config): void {}

    /**
     * @param  Builder<Model>  $query
     */
    public function scopeMaxUrutanQuery(Builder $query, array $validated): void {}

    public function afterUpdate(object $item, array $oldData, array $validated): void {}
}
