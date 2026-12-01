<?php

declare(strict_types=1);

namespace App\Services\Master\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

interface MasterEntityRuleContract
{
    /**
     * @return list<string>
     */
    public function supports(): array;

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, mixed>  $config
     */
    public function customizeValidationRules(array &$rules, array $config, ?string $ignoreId = null): void;

    public function getDeactivationBlocker(object $item): ?string;

    public function getDeletionBlocker(object $item): ?string;

    /**
     * @param  array<string, mixed>|null  $validated
     */
    public function assertCanActivate(object $item, ?array $validated = null): void;

    /**
     * @param  list<string>  $ids
     * @param  array<string, mixed>  $config
     */
    public function assertCanReorder(array $ids, array $config): void;

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $validated
     */
    public function scopeMaxUrutanQuery(Builder $query, array $validated): void;

    /**
     * @param  array<string, mixed>  $oldData
     * @param  array<string, mixed>  $validated
     */
    public function afterUpdate(object $item, array $oldData, array $validated): void;
}
