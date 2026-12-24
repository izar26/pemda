<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Auth\EmailChangeService;
use App\Services\Rbac\RoleService;
use App\Services\User\Concerns\GuardsUserDeletion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserService
{
    use GuardsUserDeletion;

    protected UserAccountLifecycleService $accountLifecycleService;

    protected UserInvitationService $invitationService;

    protected UserProfileSecurityService $profileSecurityService;

    public function __construct(
        protected AuditLogService $auditLogService,
        ?UserAccountLifecycleService $accountLifecycleService = null,
        ?UserInvitationService $invitationService = null,
        ?UserProfileSecurityService $profileSecurityService = null,
    ) {
        $this->accountLifecycleService = $accountLifecycleService ?? app(UserAccountLifecycleService::class);
        $this->invitationService = $invitationService ?? app(UserInvitationService::class);
        $this->profileSecurityService = $profileSecurityService ?? app(UserProfileSecurityService::class);
    }

    /**
     * Get paginated and filtered list of users.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getUsers(array $filters = [], int $perPage = 10, ?User $currentUser = null): LengthAwarePaginator
    {
        $user = $currentUser ?? auth('sanctum')->user() ?? auth()->user();
        $query = User::with(['roles', 'roles.permissions', 'opd'])
            ->whereNotNull('password');

        if (! $user?->hasRole('Superadmin')) {
            $query->whereDoesntHave('roles', function ($q) {
                $q->where('name', 'Superadmin');
            })->where(function ($q) {
                $q->whereNull('role')->orWhere('role', '!=', 'Superadmin');
            });
        }

        if (! empty($filters['search'])) {
            $term = trim((string) $filters['search']);
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('nip', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('jabatan', 'like', "%{$term}%")
                    ->orWhere('pangkat_gol', 'like', "%{$term}%");
            });
        }

        if (! empty($filters['opd_id'])) {
            $query->where('opd_id', $filters['opd_id']);
        }

        if (! empty($filters['role'])) {
            $roleName = (string) $filters['role'];
            $query->whereHas('roles', function ($q) use ($roleName) {
                $q->where('name', $roleName);
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = strtolower($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $allowedSortColumns = ['name', 'email', 'nip', 'jabatan', 'status', 'created_at', 'last_login_at'];
        if (! in_array($sortBy, $allowedSortColumns, true)) {
            $sortBy = 'created_at';
        }

        $query->orderBy($sortBy, $sortDirection);

        return $query->paginate($perPage);
    }

    /**
     * Get a single user with relations.
     */
    public function getUserById(string|int $id, ?User $currentUser = null): User
    {
        $user = $currentUser ?? auth('sanctum')->user() ?? auth()->user();
        $targetUser = User::with(['roles', 'roles.permissions', 'opd'])->findOrFail($id);

        if ($targetUser->hasRole('Superadmin') && ! $user?->hasRole('Superadmin')) {
            abort(404, 'Data pengguna tidak ditemukan.');
        }

        return $targetUser;
    }

    /**
     * Create a new user and assign role.
     *
     * @param  array<string, mixed>  $data
     */
    public function createUser(array $data, ?User $currentUser = null): User
    {
        $user = $currentUser ?? auth('sanctum')->user() ?? auth()->user();
        if (($data['role'] ?? '') === 'Superadmin' && ! $user?->hasRole('Superadmin')) {
            throw ValidationException::withMessages([
                'role' => ['Peran yang dipilih tidak valid.'],
            ]);
        }

        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'nip' => $data['nip'] ?? null,
                'phone' => $data['phone'] ?? null,
                'opd_id' => $data['opd_id'] ?? null,
                'pangkat_gol' => $data['pangkat_gol'] ?? null,
                'jabatan' => $data['jabatan'] ?? null,
                'role' => $data['role'],
                'status' => $data['status'] ?? 'active',
                'password' => Hash::make($data['password']),
                'email_verified_at' => ($data['status'] ?? 'active') === 'active' ? now() : null,
            ]);

            RoleService::assertAssignable($data['role']);
            $user->syncRoles([$data['role']]);

            return $user->load(['roles', 'roles.permissions', 'opd']);
        });
    }

    /**
     * Update an existing user.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateUser(User $user, array $data, User $currentUser): User
    {
        if ($user->hasRole('Superadmin') && ! $currentUser->hasRole('Superadmin')) {
            abort(404, 'Data pengguna tidak ditemukan.');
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
                    'role' => 'Tidak dapat mengubah peran ini. Sistem harus memiliki setidaknya satu Superadmin aktif.',
                ]);
            }
        }

        EmailChangeService::guardAdminEdit($user, $data['email'] ?? null);

        if ($user->id === $currentUser->id && isset($data['status']) && $data['status'] !== 'active') {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak dapat menonaktifkan akun Anda sendiri demi alasan keamanan.',
            ]);
        }

        return DB::transaction(function () use ($user, $data) {
            $updatePayload = [
                'name' => $data['name'],
                'email' => $data['email'],
                'nip' => $data['nip'] ?? null,
                'phone' => $data['phone'] ?? null,
                'opd_id' => array_key_exists('opd_id', $data) ? $data['opd_id'] : $user->opd_id,
                'pangkat_gol' => array_key_exists('pangkat_gol', $data) ? $data['pangkat_gol'] : $user->pangkat_gol,
                'jabatan' => array_key_exists('jabatan', $data) ? $data['jabatan'] : $user->jabatan,
                'role' => $data['role'],
                'status' => $data['status'],
            ];

            if (! empty($data['password'])) {
                $updatePayload['password'] = Hash::make($data['password']);
            }

            $user->update($updatePayload);
            RoleService::assertAssignable($data['role']);
            $user->syncRoles([$data['role']]);

            return $user->load(['roles', 'roles.permissions', 'opd']);
        });
    }

    /**
     * Delete a user with security safeguards.
     */
    public function deleteUser(User $user, User $currentUser): void
    {
        $this->assertCanPermanentlyDeleteUser($user, $currentUser, 'user');

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->delete();
        });
    }

    /**
     * @param  array{pegawai_id: string, role: string, password: string, status: string}  $data
     */
    public function assignUserAccount(array $data, ?User $currentUser = null): User
    {
        return $this->accountLifecycleService->assignUserAccount($data, $currentUser);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDirectUserAccount(array $data, ?User $currentUser = null): User
    {
        return $this->accountLifecycleService->createDirectUserAccount($data, $currentUser);
    }

    /**
     * @param  array{role: string, status: string, password?: string|null}  $data
     */
    public function updateUserAccount(User $user, array $data, User $currentUser): User
    {
        return $this->accountLifecycleService->updateUserAccount($user, $data, $currentUser);
    }

    public function revokeUserAccount(User $user, User $currentUser): void
    {
        $this->accountLifecycleService->revokeUserAccount($user, $currentUser);
    }

    public function resetTwoFactor(User $user, ?User $admin = null): void
    {
        $this->profileSecurityService->resetTwoFactor($user, $admin);
    }

    /**
     * @param  array{name: string, email: string, role: string, notes?: string|null}  $data
     * @return array{user: User, activation_url: string}
     */
    public function inviteUser(array $data, User $admin): array
    {
        return $this->invitationService->inviteUser($data, $admin);
    }

    /**
     * @return array{user: User, activation_url: string}
     */
    public function resendInvitation(User $user, User $admin): array
    {
        return $this->invitationService->resendInvitation($user, $admin);
    }

    public function validateActivationToken(string $token): User
    {
        return $this->invitationService->validateActivationToken($token);
    }

    /**
     * @param  array{password: string, nip?: string|null, phone?: string|null, name?: string|null, pangkat_gol?: string|null, jabatan?: string|null, opd_id?: int|null}  $data
     */
    public function activateUser(string $token, array $data): User
    {
        return $this->invitationService->activateUser($token, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data): User
    {
        return $this->profileSecurityService->updateProfile($user, $data);
    }
}
