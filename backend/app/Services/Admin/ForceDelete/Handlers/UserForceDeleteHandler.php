<?php

declare(strict_types=1);

namespace App\Services\Admin\ForceDelete\Handlers;

use App\Models\User;
use App\Services\Admin\ForceDelete\Contracts\ForceDeleteHandler;
use App\Services\Admin\ForceDelete\Support\ForceDeleteImpactBuilder;
use App\Services\Admin\ForceDelete\Support\UserReferenceCleaner;
use Illuminate\Support\Facades\DB;

class UserForceDeleteHandler implements ForceDeleteHandler
{
    public function __construct(
        protected UserReferenceCleaner $userReferenceCleaner,
    ) {}

    public function supports(): array
    {
        return ['pegawai', 'user'];
    }

    public function inspectImpact(string $type, string $id, User $actor): array
    {
        $user = User::findOrFail($id);

        $canForce = true;
        $blockedReason = null;
        if ((string) $user->id === (string) $actor->id) {
            $canForce = false;
            $blockedReason = 'Anda tidak dapat menghapus paksa akun Anda sendiri yang sedang login.';
        } elseif ($user->hasRole('Superadmin') && User::role('Superadmin')->count() <= 1) {
            $canForce = false;
            $blockedReason = 'Tidak dapat menghapus satu-satunya akun Superadmin yang ada di sistem.';
        }

        $counts = [
            'Penugasan Evaluator / Auditor' => DB::table('auditor_opd_assignments')->where('auditor_id', $id)->count(),
            'Token Login Aktif' => DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->where('tokenable_id', $id)
                ->count(),
        ];

        $warnings = [
            'Riwayat pembuat/pengubah dokumen perencanaan & risiko (created_by / updated_by) akan dilepas (SET NULL) sehingga dokumen OPD tetap utuh.',
        ];
        if ($user->jabatan === 'Kepala OPD') {
            $warnings[] = 'Pegawai ini sedang menjabat Kepala OPD; data kepala OPD terkait akan disinkronkan ulang.';
        }

        return ForceDeleteImpactBuilder::build(
            $type,
            $id,
            "Pegawai: {$user->name}",
            $counts,
            $warnings,
            $canForce,
            $blockedReason
        );
    }

    public function deleteCascade(string $type, string $id, User $actor): void
    {
        $this->userReferenceCleaner->cleanupAndDelete($id);
    }
}
