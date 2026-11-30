<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete;

use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;

class ForceDeleteHandlerRegistry
{
    /**
     * @var array<string, ForceDeleteHandler>
     */
    private array $handlersByType = [];

    /**
     * @param  iterable<ForceDeleteHandler>  $handlers
     */
    public function __construct(iterable $handlers)
    {
        foreach ($handlers as $handler) {
            foreach ($handler->supports() as $type) {
                $this->handlersByType[$type] = $handler;
            }
        }
    }

    public function resolve(string $type): ForceDeleteHandler
    {
        if (! isset($this->handlersByType[$type])) {
            abort(404, "Tipe entitas force delete '{$type}' tidak dikenali.");
        }

        return $this->handlersByType[$type];
    }

    /**
     * @return list<string>
     */
    public function supportedTypes(): array
    {
        return array_keys($this->handlersByType);
    }
}
