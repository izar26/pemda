<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailChangeService
{
    public function __construct(private AuditLogService $audit) {}

    public static function guardAdminEdit(User $user, ?string $email): void
    {
        if ($email !== null && $email !== $user->email && $user->hasRole('Superadmin')) {
            throw ValidationException::withMessages(['email' => 'Superadmin hanya dapat mengubah email sendiri melalui Profil Pengguna.']);
        }
    }

    private function key(User $user): string
    {
        return 'email-change:'.$user->id.':'.hash('sha256', $user->email.'|'.$user->getAuthPassword());
    }

    public function send(User $user, string $email): void
    {
        $mailer = config('mail.default');
        if (! in_array(config("mail.mailers.$mailer.transport"), ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)) {
            throw ValidationException::withMessages(['email' => 'Layanan pengiriman email belum dikonfigurasi. Hubungi pengelola server.']);
        }

        $code = (string) random_int(10000000, 99999999);
        $key = $this->key($user);
        Cache::put($key, ['email' => $email, 'hash' => Hash::make($code)], now()->addMinutes(10));
        try {
            $sent = Mail::raw("Kode perubahan email akun Anda: $code. Berlaku 10 menit. Jangan bagikan kode ini.", function ($message) use ($email) {
                $message->to($email)->subject('Verifikasi perubahan email '.config('app.name'));
            });
            if (! $sent) {
                Cache::forget($key);
                throw ValidationException::withMessages(['email' => 'Pengiriman kode dibatalkan.']);
            }
        } catch (TransportExceptionInterface $e) {
            Cache::forget($key);
            throw ValidationException::withMessages(['email' => 'Kode gagal dikirim. Periksa alamat email atau hubungi pengelola server.']);
        }
    }

    public function confirm(User $actor, string $email, string $code): User
    {
        try {
            return DB::transaction(function () use ($actor, $email, $code) {
                $user = User::lockForUpdate()->findOrFail($actor->id);
                abort_unless($user->hasRole('Superadmin') && $user->status === 'active', 403);
                $key = $this->key($user);
                $pending = Cache::get($key);
                if (! $pending || $pending['email'] !== $email || ! Hash::check($code, $pending['hash'])) {
                    throw ValidationException::withMessages(['code' => 'Kode tidak sesuai atau sudah kedaluwarsa.']);
                }
                $old = $user->email;
                User::withoutAuditing(fn () => $user->forceFill(['email' => $email, 'email_verified_at' => now()])->saveOrFail());
                DB::table('password_reset_tokens')->whereIn('email', [$old, $email])->delete();
                $this->audit->log(action: 'USER_EMAIL_CHANGED', module: 'Profil', description: 'Superadmin mengubah email login melalui verifikasi.', user: $user, context: ['old_email' => $old, 'new_email' => $email]);
                Cache::forget($key);

                return $user;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['email' => 'Alamat email sudah digunakan.']);
        }
    }
}
