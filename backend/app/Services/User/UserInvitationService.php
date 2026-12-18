<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Rbac\RoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserInvitationService
{
    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * @param  array{name: string, email: string, role: string, notes?: string|null}  $data
     * @return array{user: User, activation_url: string}
     */
    public function inviteUser(array $data, User $admin): array
    {
        if (($data['role'] ?? '') === 'Superadmin' && ! $admin->hasRole('Superadmin')) {
            throw ValidationException::withMessages([
                'role' => ['Peran yang dipilih tidak valid.'],
            ]);
        }

        return DB::transaction(function () use ($data, $admin) {
            $token = Str::random(64);
            $expiresAt = now()->addHours(48);

            $user = User::create([
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'opd_id' => $data['opd_id'] ?? null,
                'jabatan' => ! empty($data['jabatan']) ? trim($data['jabatan']) : null,
                'role' => $data['role'],
                'status' => 'pending_activation',
                'password' => Hash::make(Str::random(32)),
                'activation_token' => $token,
                'activation_token_expires_at' => $expiresAt,
                'invitation_sent_at' => now(),
                'invitation_notes' => ! empty($data['notes']) ? trim($data['notes']) : null,
            ]);

            RoleService::assertAssignable($data['role']);
            $user->syncRoles([$data['role']]);

            $activationUrl = $this->buildActivationUrl($token);
            $this->sendInvitationEmail($user, $activationUrl);

            $this->auditLogService->log(
                action: 'USER_INVITE',
                module: 'Pegawai',
                description: "Mengirim undangan aktivasi akun ke {$user->email} ({$user->name}) sebagai {$data['role']}",
                user: $admin,
                context: [
                    'invited_user_id' => $user->id,
                    'invited_email' => $user->email,
                    'role' => $data['role'],
                    'opd_id' => $user->opd_id,
                ]
            );

            return [
                'user' => $user->load(['roles', 'roles.permissions', 'opd']),
                'activation_url' => $activationUrl,
            ];
        });
    }

    /**
     * @return array{user: User, activation_url: string}
     */
    public function resendInvitation(User $user, User $admin): array
    {
        if ($user->hasRole('Superadmin') && ! $admin->hasRole('Superadmin')) {
            abort(404, 'Data pengguna tidak ditemukan.');
        }

        if (! $user->isPendingActivation()) {
            throw ValidationException::withMessages([
                'user' => 'Pengguna ini sudah aktif atau tidak dalam status menunggu aktivasi.',
            ]);
        }

        return DB::transaction(function () use ($user, $admin) {
            $token = Str::random(64);
            $expiresAt = now()->addHours(48);

            $user->update([
                'activation_token' => $token,
                'activation_token_expires_at' => $expiresAt,
                'invitation_sent_at' => now(),
            ]);

            $activationUrl = $this->buildActivationUrl($token);
            $this->sendInvitationEmail($user, $activationUrl);

            $this->auditLogService->log(
                action: 'USER_INVITE_RESEND',
                module: 'Pegawai',
                description: "Mengirim ulang undangan aktivasi akun ke {$user->email} ({$user->name})",
                user: $admin,
                context: ['target_user_id' => $user->id]
            );

            return [
                'user' => $user->load(['roles', 'roles.permissions', 'opd']),
                'activation_url' => $activationUrl,
            ];
        });
    }

    public function validateActivationToken(string $token): User
    {
        if (empty($token) || strlen($token) < 32) {
            throw ValidationException::withMessages([
                'token' => 'Tautan aktivasi tidak valid atau telah rusak.',
            ]);
        }

        $user = User::where('activation_token', $token)->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'token' => 'Tautan aktivasi tidak ditemukan atau sudah pernah digunakan.',
            ]);
        }

        if (! $user->isPendingActivation()) {
            throw ValidationException::withMessages([
                'token' => 'Akun ini sudah aktif. Silakan langsung masuk ke portal.',
            ]);
        }

        if (! $user->hasValidActivationToken()) {
            throw ValidationException::withMessages([
                'token' => 'Tautan aktivasi telah kadaluwarsa (melebihi 48 jam). Harap hubungi Administrator untuk mengirim ulang undangan.',
            ]);
        }

        return $user->load(['roles', 'opd']);
    }

    /**
     * @param  array{password: string, nip?: string|null, phone?: string|null, name?: string|null, pangkat_gol?: string|null, jabatan?: string|null, opd_id?: int|null}  $data
     */
    public function activateUser(string $token, array $data): User
    {
        $user = $this->validateActivationToken($token);

        return DB::transaction(function () use ($user, $data) {
            $updatePayload = [
                'name' => ! empty($data['name']) ? trim($data['name']) : $user->name,
                'nip' => ! empty($data['nip']) ? trim($data['nip']) : $user->nip,
                'phone' => ! empty($data['phone']) ? trim($data['phone']) : $user->phone,
                'pangkat_gol' => ! empty($data['pangkat_gol']) ? trim($data['pangkat_gol']) : $user->pangkat_gol,
                'jabatan' => ! empty($data['jabatan']) ? trim($data['jabatan']) : $user->jabatan,
                'password' => Hash::make($data['password']),
                'status' => 'active',
                'email_verified_at' => now(),
                'activation_token' => null,
                'activation_token_expires_at' => null,
            ];

            if (! empty($data['opd_id'])) {
                $updatePayload['opd_id'] = $data['opd_id'];
            }

            $user->update($updatePayload);

            $this->auditLogService->log(
                action: 'USER_ACTIVATED',
                module: 'Autentikasi',
                description: "Pegawai {$user->name} ({$user->email}) berhasil mengaktifkan akun dan melengkapi profil mandiri.",
                user: $user,
                context: ['activated_user_id' => $user->id]
            );

            return $user->load(['roles', 'opd']);
        });
    }

    private function buildActivationUrl(string $token): string
    {
        $frontendUrl = env('FRONTEND_URL', 'http://localhost:5173');

        return rtrim((string) $frontendUrl, '/').'/activate?token='.$token;
    }

    private function sendInvitationEmail(User $user, string $activationUrl): void
    {
        try {
            Mail::to($user->email)->send(
                new UserInvitationMail($user, $activationUrl, $user->invitation_notes)
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
