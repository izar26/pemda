<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\User;
use App\Services\Admin\ForceDelete\ForceDeleteHandlerRegistry;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ForceDeleteService
{
    public const CONFIRM_PHRASE = ForceDeleteImpactBuilder::CONFIRM_PHRASE;

    /**
     * Supported entity types for Superadmin Force Delete.
     *
     * @var list<string>
     */
    public const SUPPORTED_TYPES = [
        'periode',
        'opd',
        'tujuan',
        'tujuan-indikator',
        'sasaran',
        'indikator',
        'konteks-strategis',
        'konteks-operasional',
        'konteks-operasional-item',
        'identifikasi-pemda-item',
        'identifikasi-opd-item',
        'identifikasi-operasional-item',
        'unsur-spip',
        'sub-unsur-spip',
        'jenis-fraud',
        'sumber-data',
        'pegawai',
        'user',
        'role',
    ];

    public function __construct(
        protected ForceDeleteHandlerRegistry $handlerRegistry,
        protected AuditLogService $auditLogService,
    ) {}

    /**
     * Inspect downstream impact before executing Superadmin Force Delete.
     *
     * @return array<string, mixed>
     */
    public function inspectImpact(string $type, string $id, User $actor): array
    {
        return $this->handlerRegistry->resolve($type)->inspectImpact($type, $id, $actor);
    }

    /**
     * Execute Superadmin Force Delete atomically inside a transaction.
     *
     * @return array<string, mixed>
     */
    public function execute(string $type, string $id, User $actor): array
    {
        $handler = $this->handlerRegistry->resolve($type);
        $impact = $handler->inspectImpact($type, $id, $actor);

        if (! ($impact['can_force_delete'] ?? false)) {
            throw ValidationException::withMessages([
                'force_delete' => [(string) ($impact['blocked_reason'] ?? 'Penghapusan paksa tidak diizinkan untuk entitas ini.')],
            ]);
        }

        DB::transaction(function () use ($handler, $type, $id, $actor, $impact) {
            $handler->deleteCascade($type, $id, $actor);

            $this->auditLogService->log(
                action: 'SUPERADMIN_FORCE_DELETE',
                module: 'Force Delete',
                description: "Superadmin Force Delete [{$type}]: {$impact['target_label']}",
                user: $actor,
                context: [
                    'action_type' => 'FORCE_DELETE',
                    'entity_type' => $type,
                    'target_id' => $id,
                    'target_label' => $impact['target_label'],
                    'impacts' => $impact['impacts'],
                    'total_affected' => $impact['total_affected'],
                ],
                auditableType: $type,
                auditableId: $id,
            );
        });

        return [
            'message' => "Berhasil menghapus paksa {$impact['target_label']} beserta seluruh data turunannya.",
            'deleted_label' => $impact['target_label'],
            'total_affected' => $impact['total_affected'],
        ];
    }

    /**
     * List registered handler type keys.
     *
     * @return list<string>
     */
    public function supportedTypes(): array
    {
        return $this->handlerRegistry->supportedTypes();
    }
}
