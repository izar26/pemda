<?php

declare(strict_types=1);

namespace App\Services\Master;

use App\Services\Audit\AuditLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MasterDataService
{
    public function __construct(
        protected AuditLogService $auditLogService,
        protected MasterEntityPolicyResolver $policyResolver,
    ) {}

    /**
     * Reorder master data records.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $ids
     */
    public function reorder(array $config, string $entity, array $ids, object $user): void
    {
        $this->policyResolver->resolve($entity)->assertCanReorder($ids, $config);

        DB::transaction(function () use ($config, $ids, $entity, $user) {
            foreach ($ids as $index => $id) {
                $config['model']::where('id', $id)->update(['urutan' => $index + 1]);
            }

            $this->auditLogService->log(
                action: 'MASTER_DATA_REORDER',
                module: 'Master Data',
                description: "Memperbarui urutan pada {$config['label']}",
                user: $user,
                context: [
                    'action_type' => 'REORDER',
                    'entity' => $entity,
                    'entity_name' => $config['label'],
                    'count' => count($ids),
                    'ids' => $ids,
                ],
                auditableType: $config['model'],
            );
        });
    }

    /**
     * Store new master data record.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $validated
     */
    public function create(array $config, string $entity, array $validated, object $user): Model
    {
        if (! isset($validated['urutan']) || $validated['urutan'] === null) {
            $maxQuery = $config['model']::query();
            $this->policyResolver->resolve($entity)->scopeMaxUrutanQuery($maxQuery, $validated);
            $validated['urutan'] = ((int) $maxQuery->max('urutan')) + 1;
        }

        return DB::transaction(function () use ($config, $entity, $validated, $user) {
            /** @var Model $item */
            $item = $config['model']::create($validated);

            $this->auditLogService->log(
                action: 'MASTER_DATA_CREATE',
                module: 'Master Data',
                description: "Menambahkan entri baru pada {$config['label']}: {$item->nama}",
                user: $user,
                context: [
                    'action_type' => 'CREATE',
                    'entity' => $entity,
                    'entity_name' => $config['label'],
                    'record_title' => $item->nama,
                    'item_id' => $item->id,
                    'payload' => $validated,
                    'attributes' => $validated,
                ],
                auditableType: get_class($item),
                auditableId: $item->id,
            );

            if (isset($config['with'])) {
                $item->load($config['with']);
            }

            return $item;
        });
    }

    /**
     * Update existing master data record.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $validated
     */
    public function update(array $config, string $entity, Model $item, array $validated, object $user): Model
    {
        $rule = $this->policyResolver->resolve($entity);

        if (array_key_exists('is_active', $validated)) {
            $newActive = (bool) $validated['is_active'];
            if ($item->is_active && ! $newActive) {
                $blocker = $rule->getDeactivationBlocker($item);
                if ($blocker !== null) {
                    throw new HttpResponseException(response()->json(['message' => $blocker], 422));
                }
            } elseif (! $item->is_active && $newActive) {
                $rule->assertCanActivate($item, $validated);
            }
        }

        if (! array_key_exists('urutan', $validated) || $validated['urutan'] === null) {
            unset($validated['urutan']);
        }

        return DB::transaction(function () use ($config, $entity, $item, $validated, $user, $rule) {
            $oldData = $item->toArray();

            $changes = [];
            foreach ($validated as $key => $newVal) {
                $oldVal = $item->getOriginal($key);
                if ($oldVal != $newVal) {
                    $changes[$key] = [
                        'old' => $oldVal,
                        'new' => $newVal,
                    ];
                }
            }

            $item->update($validated);
            $rule->afterUpdate($item, $oldData, $validated);

            $this->auditLogService->log(
                action: 'MASTER_DATA_UPDATE',
                module: 'Master Data',
                description: "Memperbarui entri pada {$config['label']}: {$item->nama}",
                user: $user,
                context: [
                    'action_type' => 'UPDATE',
                    'entity' => $entity,
                    'entity_name' => $config['label'],
                    'record_title' => $item->nama,
                    'item_id' => $item->id,
                    'old' => $oldData,
                    'new' => $validated,
                    'changes' => $changes,
                ],
                auditableType: get_class($item),
                auditableId: $item->id,
            );

            if (isset($config['with'])) {
                $item->load($config['with']);
            }

            return $item;
        });
    }

    /**
     * Toggle active status.
     *
     * @param  array<string, mixed>  $config
     */
    public function toggleActive(array $config, string $entity, Model $item, object $user): Model
    {
        $rule = $this->policyResolver->resolve($entity);

        if ($item->is_active) {
            $blocker = $rule->getDeactivationBlocker($item);
            if ($blocker !== null) {
                throw new HttpResponseException(response()->json(['message' => $blocker], 422));
            }
        } else {
            $rule->assertCanActivate($item);
        }

        $oldStatus = $item->is_active;
        $item->is_active = ! $item->is_active;
        $item->save();

        $statusStr = $item->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $this->auditLogService->log(
            action: 'MASTER_DATA_TOGGLE',
            module: 'Master Data',
            description: "Status entri {$config['label']} '{$item->nama}' berhasil {$statusStr}",
            user: $user,
            context: [
                'action_type' => 'UPDATE',
                'entity' => $entity,
                'entity_name' => $config['label'],
                'record_title' => $item->nama,
                'item_id' => $item->id,
                'is_active' => $item->is_active,
                'changes' => [
                    'is_active' => [
                        'old' => $oldStatus,
                        'new' => $item->is_active,
                    ],
                ],
            ],
            auditableType: get_class($item),
            auditableId: $item->id,
        );

        return $item;
    }

    /**
     * Delete master data record.
     *
     * @param  array<string, mixed>  $config
     */
    public function delete(array $config, string $entity, Model $item, object $user): void
    {
        $blocker = $this->getDeletionBlockerMessage($entity, $item);
        if ($blocker !== null) {
            throw new HttpResponseException(response()->json(['message' => $blocker], 422));
        }

        $name = (string) $item->nama;
        $id = (string) $item->id;

        DB::transaction(function () use ($config, $entity, $item, $name, $id, $user) {
            $snapshot = $item->toArray();
            $item->delete();

            $this->auditLogService->log(
                action: 'MASTER_DATA_DELETE',
                module: 'Master Data',
                description: "Menghapus entri pada {$config['label']}: {$name}",
                user: $user,
                context: [
                    'action_type' => 'DELETE',
                    'entity' => $entity,
                    'entity_name' => $config['label'],
                    'record_title' => $name,
                    'deleted_id' => $id,
                    'deleted_name' => $name,
                    'snapshot' => $snapshot,
                ],
                auditableType: get_class($item),
                auditableId: $id,
            );
        });
    }

    /**
     * Build validation rules cleanly via config and registered entity policy.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function buildValidationRules(array $config, string $entity, ?string $ignoreId = null): array
    {
        $rules = [
            'nama' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:0'],
        ];

        if (! empty($config['has_code'])) {
            $codeRule = ['required', 'string', 'max:50'];
            if (! empty($config['unique_code'])) {
                $codeRule[] = Rule::unique($config['table'], 'kode')->ignore($ignoreId);
            }
            $rules['kode'] = $codeRule;
        }

        if (! empty($config['desc_field'])) {
            $rules[$config['desc_field']] = ['nullable', 'string'];
        }

        $this->policyResolver->resolve($entity)->customizeValidationRules($rules, $config, $ignoreId);

        return $rules;
    }

    public function getDeactivationBlockerMessage(string $entity, object $item): ?string
    {
        return $this->policyResolver->resolve($entity)->getDeactivationBlocker($item);
    }

    public function getDeletionBlockerMessage(string $entity, object $item): ?string
    {
        return $this->policyResolver->resolve($entity)->getDeletionBlocker($item);
    }
}
