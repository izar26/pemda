<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserAccountSeeder extends Seeder
{
    /**
     * Run the database seeds for provisioned user accounts.
     */
    public function run(): void
    {
        if (User::query()->exists()) {
            return;
        }
        $password = config('auth.initial_admin_password');
        if (! $password && app()->environment('local') && $this->command && defined('STDIN') && stream_isatty(STDIN)) {
            $password = $this->command->secret('Kata sandi awal Superadmin (minimal 16 karakter)');
        }
        if (! app()->runningUnitTests() && (! is_string($password) || strlen($password) < 16)) {
            throw new \RuntimeException('Isi INITIAL_ADMIN_PASSWORD minimal 16 karakter untuk inisialisasi pertama.');
        }
        DB::transaction(function () use ($password) {
            $superadmin = User::create([
                'email' => 'superadmin@pemda.go.id',
                'name' => 'Superadmin',
                'nip' => '198001012005011001',
                'phone' => '081234567890',
                'jabatan' => 'Super Administrator',
                'pangkat_gol' => 'Pembina Utama (IV/e)',
                'opd_id' => null,
                'role' => 'Superadmin',
                'status' => 'active',
                'password' => Hash::make($password ?: Str::random(32)),
            ]);
            $superadmin->syncRoles(['Superadmin']);
        });
    }
}
