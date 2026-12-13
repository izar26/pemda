<?php

declare(strict_types=1);

namespace App\Policies\Survei\Concerns;

use App\Models\Opd;
use App\Models\User;

trait ScopesSurveiByOpd
{
    protected function hasModulePermission(User $user, string $module, string $action): bool
    {
        return $user->hasRole('Superadmin') || $user->can("{$module}.{$action}");
    }

    protected function hasOpdAccess(User $user, ?Opd $opd): bool
    {
        if ($user->hasRole('Superadmin')) {
            return true;
        }

        if ($opd === null) {
            return false;
        }

        return $user->opd_id !== null && (string) $user->opd_id === (string) $opd->id;
    }
}
