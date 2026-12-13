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
        if ($opd === null) {
            return false;
        }

        if ($user->hasRole(['Superadmin', 'Administrator', 'Admin Office', 'Bapperida']) || $user->isRegionalAdmin()) {
            return true;
        }

        if ($user->isScopedPengawas()) {
            return in_array((string) $opd->id, $user->pengawasAssignedOpdIds(), true);
        }

        if ($user->isScopedAuditor()) {
            return $user->canReadOpdData((string) $opd->id);
        }

        return $user->opd_id !== null && (string) $user->opd_id === (string) $opd->id;
    }
}
