<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;

class UserProfileSecurityService
{
    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    public function resetTwoFactor(User $user, ?User $admin = null): void
    {
        $adminUser = $admin ?? auth('sanctum')->user() ?? auth()->user();

        if ($user->hasRole('Superadmin') && ! $adminUser?->hasRole('Superadmin')) {
            abort(404, 'Data pengguna tidak ditemukan.');
        }

        DB::transaction(function () use ($user, $adminUser) {
            User::withoutAuditing(function () use ($user) {
                $user->update([
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                ]);
            });

            $user->tokens()->delete();

            $this->auditLogService->log(
                action: 'USER_RESET_2FA',
                module: 'Pegawai',
                description: "Mereset autentikasi dua faktor (2FA) untuk pegawai {$user->name} ({$user->email})",
                user: $adminUser,
                context: [
                    'target_user_id' => $user->id,
                    'target_email' => $user->email,
                    'target_name' => $user->name,
                ],
                auditableType: User::class,
                auditableId: $user->id
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data) {
            $updatePayload = [
                'name' => trim($data['name']),
                'nip' => ! empty($data['nip']) ? trim($data['nip']) : null,
                'phone' => ! empty($data['phone']) ? trim($data['phone']) : null,
                'pangkat_gol' => ! empty($data['pangkat_gol']) ? trim($data['pangkat_gol']) : null,
                'jabatan' => ! empty($data['jabatan']) ? trim($data['jabatan']) : null,
            ];

            if (array_key_exists('opd_id', $data) && ! empty($data['opd_id'])) {
                $updatePayload['opd_id'] = $data['opd_id'];
            }

            $changes = [];
            foreach ($updatePayload as $key => $newVal) {
                $oldVal = $user->getOriginal($key);
                if ($oldVal != $newVal) {
                    $changes[$key] = [
                        'old' => $oldVal,
                        'new' => $newVal,
                    ];
                }
            }

            User::withoutAuditing(function () use ($user, $updatePayload) {
                $user->update($updatePayload);
            });

            $this->auditLogService->log(
                action: 'USER_PROFILE_UPDATE',
                module: 'Profil',
                description: "Pegawai {$user->name} memperbarui data profil akun kedinasan",
                user: $user,
                context: [
                    'action_type' => 'UPDATE',
                    'entity_name' => 'Pegawai',
                    'record_title' => $user->name,
                    'user_id' => $user->id,
                    'changes' => $changes,
                ],
                auditableType: User::class,
                auditableId: $user->id
            );

            return $user->load(['roles', 'roles.permissions', 'opd']);
        });
    }
}
