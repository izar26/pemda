<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmailChangeService
{
    public function __construct(private AuditLogService $audit) {}

    public static function guardAdminEdit(User $user, ?string $email): void
    {
        if ($email !== null && $email !== $user->email && $user->hasRole('Superadmin')) {
            throw ValidationException::withMessages(['email' => 'Superadmin hanya dapat mengubah email sendiri melalui Profil Pengguna.']);
        }
    }

    public function changeEmail(User $actor, string $email): User
    {
        try {
            return DB::transaction(function () use ($actor, $email) {
                $user = User::lockForUpdate()->findOrFail($actor->id);
                abort_unless($user->hasRole('Superadmin') && $user->status === 'active', 403);

                $old = $user->email;
                User::withoutAuditing(fn () => $user->forceFill([
                    'email' => $email,
                    'email_verified_at' => now(),
                ])->saveOrFail());

                DB::table('password_reset_tokens')->whereIn('email', [$old, $email])->delete();

                $this->audit->log(
                    action: 'USER_EMAIL_CHANGED',
                    module: 'Profil',
                    description: 'Superadmin mengubah email login.',
                    user: $user,
                    context: ['old_email' => $old, 'new_email' => $email]
                );

                return $user;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['email' => 'Alamat email sudah digunakan.']);
        }
    }
}
