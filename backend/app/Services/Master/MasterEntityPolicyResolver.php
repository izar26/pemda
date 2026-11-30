<?php

declare(strict_types=1);

namespace App\Services\Master;

use App\Services\Master\Contracts\MasterEntityRuleContract;
use App\Services\Master\Rules\DefaultMasterEntityRule;

class MasterEntityPolicyResolver
{
    /**
     * @var array<string, MasterEntityRuleContract>
     */
    private array $rulesByEntity = [];

    /**
     * @param  iterable<MasterEntityRuleContract>  $rules
     */
    public function __construct(
        iterable $rules,
        protected DefaultMasterEntityRule $fallbackRule,
    ) {
        foreach ($rules as $rule) {
            foreach ($rule->supports() as $entity) {
                $this->rulesByEntity[$entity] = $rule;
            }
        }
    }

    public function resolve(string $entity): MasterEntityRuleContract
    {
        return $this->rulesByEntity[$entity] ?? $this->fallbackRule;
    }
}
