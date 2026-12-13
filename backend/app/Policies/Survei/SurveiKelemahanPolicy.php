<?php

declare(strict_types=1);

namespace App\Policies\Survei;

use App\Models\Opd;
use App\Models\User;
use App\Policies\Survei\Concerns\ScopesSurveiByOpd;

class SurveiKelemahanPolicy
{
    use ScopesSurveiByOpd;

    private const MODULE = 'survei_1b';

    public function viewAny(User $user): bool
    {
        return $this->hasModulePermission($user, self::MODULE, 'view');
    }

    public function view(User $user, ?Opd $opd = null): bool
    {
        return $this->hasModulePermission($user, self::MODULE, 'view') && $this->hasOpdAccess($user, $opd);
    }

    public function create(User $user, ?Opd $opd = null): bool
    {
        return $this->hasModulePermission($user, self::MODULE, 'create') && $this->hasOpdAccess($user, $opd);
    }

    public function update(User $user, ?Opd $opd = null): bool
    {
        return $this->hasModulePermission($user, self::MODULE, 'edit') && $this->hasOpdAccess($user, $opd);
    }

    public function delete(User $user, ?Opd $opd = null): bool
    {
        return $this->hasModulePermission($user, self::MODULE, 'delete') && $this->hasOpdAccess($user, $opd);
    }
}
