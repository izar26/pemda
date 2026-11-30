<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\ForceDeleteHandlerRegistry;
use App\Services\Admin\ForceDeleteService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ForceDeleteHandlerRegistryTest extends TestCase
{
    public function test_registry_covers_every_supported_force_delete_type(): void
    {
        $registry = $this->app->make(ForceDeleteHandlerRegistry::class);

        $registered = $registry->supportedTypes();
        sort($registered);

        $expected = ForceDeleteService::SUPPORTED_TYPES;
        sort($expected);

        $this->assertSame($expected, $registered);

        foreach ($expected as $type) {
            $handler = $registry->resolve($type);
            $this->assertInstanceOf(ForceDeleteHandler::class, $handler);
            $this->assertContains($type, $handler->supports());
        }
    }

    public function test_registry_throws_404_for_unknown_entity_type(): void
    {
        $registry = $this->app->make(ForceDeleteHandlerRegistry::class);

        $this->expectException(NotFoundHttpException::class);
        $registry->resolve('entitas-fiktif');
    }
}
