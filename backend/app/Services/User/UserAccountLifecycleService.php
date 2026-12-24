<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Models\Pengawasan\AuditorOpdAssignment;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Auth\EmailChangeService;
use App\Services\Rbac\RoleService;
use App\Services\User\Concerns\GuardsUserDeletion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserAccountLifecycleService
{
    use GuardsUserDeletion;

    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * @param  array{pegawai_id: string, role: string, password: string, status: string}  $data
     */
    public function assignUserAccount(array $data, ?User $currentUser = null): User
    {
        $actor = $currentUser ?? auth('sanctum')->user() ?? auth()->user();

        if (($data['role'] ?? '') === 'Superadmin' && ! $actor?->hasRole('Superadmin')) {
            throw ValidationException::withMessages([
                'role' => ['Peran yang dipilih tidak valid.'],
            ]);
        }

        $pegawai = User::findOrFail($data['pegawai_id']);

        if ($pegawai->hasAccount()) {
            throw ValidationException::withMessages([
                'pegawai_id' => ['Pegawai yang dipilih sudah memiliki akun pengguna aktif/nonaktif.'],
            ]);
        }

        return DB::transaction(function () use ($pegawai, $data, $actor) {
            $pegawai->update([
                'role' => $data['role'],
                'status' => $data['status'] ?? 'active',
                'password' => Hash::make($data['password']),
                'email_verified_at' => now(),
                'failed_login_attempts' => 0,
                'lockout_until' => null,
            ]);

            RoleService::assertAssignable($data['role']);
            $pegawai->syncRoles([$data['role']]);

            $this->auditLogService->log(
                action: 'USER_ACCOUNT_CREATED',
                module: 'Manajemen Users',
                description: "Memberikan akun login kepada pegawai {$pegawai->name} ({$pegawai->email}) dengan peran {$data['role']}",
                user: $actor,
                context: [
                    'pegawai_id' => $pegawai->id,
                    'pegawai_name' => $pegawai->name,
                    'role' => $data['role'],
                    'status' => $data['status'] ?? 'active',
                ],
                auditableType: User::class,
                auditableId: $pegawai->id
            );

            return $pegawai->load(['roles', 'roles.permissions', 'opd']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDirectUserAccount(array $data, ?User $currentUser = null): User
    {
        $actor = $currentUser ?? auth('sanctum')->user() ?? auth()->user();

        if (($data['role'] ?? '') === 'Superadmin' && ! $actor?->hasRole('Superadmin')) {
            throw ValidationException::withMessages([
                'role' => ['Peran yang dipilih tidak valid.'],
            ]);
        }

        return DB::transaction(function () use ($data, $actor) {
            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'nip' => ! empty($data['nip']) ? preg_replace('/\s+/', '', trim((string) $data['nip'])) : null,
                'phone' => ! empty($data['phone']) ? trim((string) $data['phone']) : null,
                'opd_id' => ! empty($data['opd_id']) ? $data['opd_id'] : null,
                'pangkat_gol' => ! empty($data['pangkat_gol']) ? trim((string) $data['pangkat_gol']) : null,
                'jabatan' => ! empty($data['jabatan']) ? trim((string) $data['jabatan']) : 'Pimpinan Daerah',
                'role' => $data['role'],
                'status' => $data['status'] ?? 'active',
                'password' => Hash::make($data['password']),
                'email_verified_at' => now(),
                'failed_login_attempts' => 0,
                'lockout_until' => null,
            ]);

            RoleService::assertAssignable($data['role']);
            $user->syncRoles([$data['role']]);

            $this->auditLogService->log(
                action: 'USER_ACCOUNT_CREATED',
                module: 'Manajemen Users',
                description: "Membuat akun pengguna langsung ({$user->jabatan}) {$user->name} ({$user->email}) dengan peran {$data['role']}",
                user: $actor,
                context: [
                    'account_type' => 'direct',
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'jabatan' => $user->jabatan,
                    'role' => $data['role'],
                    'status' => $data['status'] ?? 'active',
                ],
                auditableType: User::class,
                auditableId: $user->id
            );

            return $user->load(['roles', 'roles.permissions', 'opd']);
        });
    }

    /**
     * @param  array{role: string, status: string, password?: string|null}  $data
     */
    public function updateUserAccount(User $user, array $data, User $currentUser): User
    {
        if ($user->hasRole('Superadmin') && ! $currentUser->hasRole('Superadmin')) {
            abort(404, 'Data akun pengguna tidak ditemukan.');
        }

        if (($data['role'] ?? '') === 'Superadmin' && ! $currentUser->hasRole('Superadmin')) {
            throw ValidationException::withMessages([
                'role' => ['Peran yang dipilih tidak valid.'],
            ]);
        }

        if ($user->hasRole('Superadmin') && $data['role'] !== 'Superadmin') {
            $superadminCount = User::role('Superadmin')->count();
            if ($superadminCount <= 1) {
                throw ValidationException::withMessages([
                    'role' => ['Tidak dapat mengubah peran ini. Sistem harus memiliki setidaknya satu Superadmin aktif.'],
                ]);
            }
        }

        if ($user->id === $currentUser->id && isset($data['status']) && $data['status'] !== 'active') {
            throw ValidationException::withMessages([
                'status' => ['Anda tidak dapat menonaktifkan akun Anda sendiri demi alasan keamanan.'],
            ]);
        }

        EmailChangeService::guardAdminEdit($user, $data['email'] ?? null);

        $isDeactivating = isset($data['status']) && $data['status'] !== 'active';
        $isLeavingEvaluatorRole = ! in_array($data['role'], ['Evaluator / Reviewer', 'Auditor'], true);
        if ($isDeactivating || $isLeavingEvaluatorRole) {
            $activeAssignments = AuditorOpdAssignment::where('auditor_id', $user->id)
                ->where('is_active', true)
                ->count();
            if ($activeAssignments > 0) {
                $errorKey = $isDeactivating ? 'status' : 'role';
                throw ValidationException::withMessages([
                    $errorKey => [
                        "Pengguna masih ditugaskan sebagai Evaluator/Auditor aktif pada {$activeAssignments} OPD binaan. Cabut atau alihkan penugasan evaluator terlebih dahulu.",
                    ],
                ]);
            }
        }

        return DB::transaction(function () use ($user, $data) {
            $updatePayload = [
                'role' => $data['role'],
                'status' => $data['status'],
            ];

            if (isset($data['name']) && ! empty($data['name'])) {
                $updatePayload['name'] = trim((string) $data['name']);
            }
            if (isset($data['email']) && ! empty($data['email'])) {
                $updatePayload['email'] = strtolower(trim((string) $data['email']));
            }
            if (isset($data['jabatan']) && ! empty($data['jabatan'])) {
                $updatePayload['jabatan'] = trim((string) $data['jabatan']);
            }
            if (array_key_exists('phone', $data)) {
                $updatePayload['phone'] = ! empty($data['phone']) ? trim((string) $data['phone']) : null;
            }

            if (! empty($data['password'])) {
                $updatePayload['password'] = Hash::make($data['password']);
            }

            $user->update($updatePayload);
            RoleService::assertAssignable($data['role']);
            $user->syncRoles([$data['role']]);

            if ($data['status'] === 'inactive') {
                $user->tokens()->delete();
            }

            return $user->load(['roles', 'roles.permissions', 'opd']);
        });
    }

    public function revokeUserAccount(User $user, User $currentUser): void
    {
        if ($user->hasRole('Superadmin') && ! $currentUser->hasRole('Superadmin')) {
            abort(404, 'Data akun pengguna tidak ditemukan.');
        }

        if ($user->id === $currentUser->id) {
            throw ValidationException::withMessages([
                'user' => ['Anda tidak dapat mencabut akun login Anda sendiri.'],
            ]);
        }

        if ($user->hasRole('Superadmin')) {
            $superadminCount = User::role('Superadmin')->count();
            if ($superadminCount <= 1) {
                throw ValidationException::withMessages([
                    'user' => ['Tidak dapat mencabut satu-satunya akun Superadmin yang ada di sistem.'],
                ]);
            }
        }

        $this->assertUserSafeToDeactivateOrRevoke($user, 'user');

        DB::transaction(function () use ($user, $currentUser) {
            $oldRole = $user->roles->first()?->name ?? $user->role;

            $user->tokens()->delete();
            $user->syncRoles([]);

            User::withoutAuditing(function () use ($user) {
                $user->update([
                    'password' => null,
                    'role' => null,
                    'status' => null,
                    'two_factor_secret' => null,
                    'two_factor_recovery_codes' => null,
                    'two_factor_confirmed_at' => null,
                    'failed_login_attempts' => 0,
                    'lockout_until' => null,
                    'activation_token' => null,
                    'activation_token_expires_at' => null,
                ]);
            });

            $this->auditLogService->log(
                action: 'USER_ACCOUNT_REVOKED',
                module: 'Manajemen Users',
                description: "Mencabut akun login pengguna untuk pegawai {$user->name} ({$user->email})",
                user: $currentUser,
                context: [
                    'pegawai_id' => $user->id,
                    'pegawai_name' => $user->name,
                    'revoked_role' => $oldRole,
                ],
                auditableType: User::class,
                auditableId: $user->id
            );
        });
    }
}
