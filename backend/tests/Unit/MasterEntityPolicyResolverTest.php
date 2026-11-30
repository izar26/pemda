<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Master\Contracts\MasterEntityRuleContract;
use App\Services\Master\MasterEntityPolicyResolver;
use App\Services\Master\MasterEntityRegistry;
use App\Services\Master\Rules\DefaultMasterEntityRule;
use App\Services\Master\Rules\JenisFraudRule;
use App\Services\Master\Rules\OpdMasterRule;
use App\Services\Master\Rules\SubUnsurSpipRule;
use App\Services\Master\Rules\SumberDataRule;
use App\Services\Master\Rules\UnsurSpipRule;
use App\Services\Master\Rules\UrusanPemerintahanRule;
use Tests\TestCase;

class MasterEntityPolicyResolverTest extends TestCase
{
    public function test_resolver_maps_specialized_entities_and_falls_back_cleanly(): void
    {
        $resolver = $this->app->make(MasterEntityPolicyResolver::class);

        $this->assertInstanceOf(OpdMasterRule::class, $resolver->resolve('opd'));
        $this->assertInstanceOf(UnsurSpipRule::class, $resolver->resolve('unsur-spip'));
        $this->assertInstanceOf(SubUnsurSpipRule::class, $resolver->resolve('sub-unsur-spip'));
        $this->assertInstanceOf(JenisFraudRule::class, $resolver->resolve('jenis-fraud'));
        $this->assertInstanceOf(UrusanPemerintahanRule::class, $resolver->resolve('urusan-pemerintahan'));
        $this->assertInstanceOf(SumberDataRule::class, $resolver->resolve('sumber-data'));

        $fallback = $resolver->resolve('kategori-risiko');
        $this->assertInstanceOf(DefaultMasterEntityRule::class, $fallback);
        $this->assertInstanceOf(MasterEntityRuleContract::class, $fallback);
    }

    public function test_registry_exposes_all_configured_entities(): void
    {
        $registry = $this->app->make(MasterEntityRegistry::class);
        $this->assertArrayHasKey('unsur-spip', MasterEntityRegistry::ENTITY_CONFIG);
        $this->assertArrayHasKey('kategori-risiko', MasterEntityRegistry::ENTITY_CONFIG);
        $this->assertSame('Unsur SPIP', $registry->getConfig('unsur-spip')['label']);
        $this->assertArrayNotHasKey('unknown-master-entity', MasterEntityRegistry::ENTITY_CONFIG);
    }
}
