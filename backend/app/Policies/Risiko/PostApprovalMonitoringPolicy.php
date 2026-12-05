<?php

declare(strict_types=1);

namespace App\Policies\Risiko;

use App\Models\User;

class PostApprovalMonitoringPolicy
{
    public function viewPemantauan(User $user, string $opdId): bool
    {
        return $user->can('pemantauan_pengendalian.view') && $this->canReadOpd($user, $opdId);
    }

    public function editPemantauan(User $user, string $opdId): bool
    {
        return $user->can('pemantauan_pengendalian.edit') && $this->canWriteOpd($user, $opdId);
    }

    public function viewKejadian(User $user, string $opdId): bool
    {
        return $user->can('kejadian_risiko.view') && $this->canReadOpd($user, $opdId);
    }

    public function createKejadian(User $user, string $opdId): bool
    {
        return $user->can('kejadian_risiko.create') && $this->canWriteOpd($user, $opdId);
    }

    public function editKejadian(User $user, string $opdId): bool
    {
        return $user->can('kejadian_risiko.edit') && $this->canWriteOpd($user, $opdId);
    }

    public function deleteKejadian(User $user, string $opdId): bool
    {
        return $user->can('kejadian_risiko.delete') && $this->canWriteOpd($user, $opdId);
    }

    public function confirmNihilKejadian(User $user, string $opdId): bool
    {
        return ($user->can('kejadian_risiko.edit') || $user->can('kejadian_risiko.create'))
            && $this->canWriteOpd($user, $opdId);
    }

    public function viewLaporan(User $user, string $opdId, string $formCode = '9'): bool
    {
        $menuPerm = $formCode === '10' ? 'kejadian_risiko.view' : 'pemantauan_pengendalian.view';

        return ($user->can('laporan.view') || $user->can($menuPerm) || $user->can('review_risiko.view'))
            && $this->canReadOpd($user, $opdId);
    }

    private function canReadOpd(User $user, string $opdId): bool
    {
        if ($user->hasRole(['Superadmin', 'Admin Office']) || $user->isRegionalAdmin() || $user->isRegionalLeader()) {
            return true;
        }
        if ($user->isScopedPengawas()) {
            return in_array($opdId, $user->pengawasAssignedOpdIds(), true);
        }
        if ($user->isScopedAuditor() || $user->hasRole('Auditor')) {
            return $user->canReadOpdData($opdId);
        }

        return $user->opd_id && (string) $user->opd_id === $opdId;
    }

    private function canWriteOpd(User $user, string $opdId): bool
    {
        return $this->canReadOpd($user, $opdId)
            && ($user->hasRole(['Superadmin', 'Admin Office']) || (string) $user->opd_id === $opdId);
    }
}
