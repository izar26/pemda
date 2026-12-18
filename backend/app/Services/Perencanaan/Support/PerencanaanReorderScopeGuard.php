<?php

declare(strict_types=1);

namespace App\Services\Perencanaan\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class PerencanaanReorderScopeGuard
{
    /**
     * Load planning records by ordered IDs, verify completeness, OPD ownership, and single-OPD scope.
     *
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $ids
     * @return Collection<int, Model>
     */
    public function validateScope(
        string $modelClass,
        array $ids,
        User $user,
        string $missingMessage,
        string $crossOpdForbiddenMessage,
        string $mixedOpdMessage,
    ): Collection {
        $items = $modelClass::whereIn('id', $ids)->get();
        if ($items->count() !== count($ids)) {
            abort(422, $missingMessage);
        }

        if ($user->isRestrictedToOpd()) {
            foreach ($items as $item) {
                if ($item->opd_id !== $user->opd_id) {
                    abort(403, $crossOpdForbiddenMessage);
                }
            }
        }

        if ($items->pluck('opd_id')->unique()->count() > 1) {
            abort(422, $mixedOpdMessage);
        }

        foreach ($items as $item) {
            PeriodeWriteGuard::checkModel($item);
        }

        return $items;
    }
}
