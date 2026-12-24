<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\UserAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuperadminEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private const URL = '/api/auth/profile/email';

    private const INPUT = ['email' => 'new@example.org', 'current_password' => 'password'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->admin = User::factory()->create([
            'role' => 'Superadmin',
            'status' => 'active',
            'email' => 'superadmin@pemda.go.id',
        ])->assignRole('Superadmin');
        $this->actingAs($this->admin, 'sanctum');
    }

    public function test_password_verified_change_preserves_identity_and_reseeding_preserves_accounts(): void
    {
        $other = User::factory()->create();
        $this->admin->forceFill(['two_factor_secret' => 'test-secret', 'two_factor_confirmed_at' => now()])->save();
        $password = $this->admin->password;

        foreach ([$this->admin->email, self::INPUT['email']] as $address) {
            DB::table('password_reset_tokens')->insert(['email' => $address, 'token' => 'old']);
        }

        $this->putJson(self::URL, self::INPUT)
            ->assertOk()
            ->assertJsonPath('user.email', self::INPUT['email']);

        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'USER_EMAIL_CHANGED', 'user_id' => $this->admin->id]);

        $this->seed(UserAccountSeeder::class);
        $fresh = $this->admin->fresh();
        $this->assertSame(self::INPUT['email'], $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertSame($password, $fresh->password);
        $this->assertSame('test-secret', $fresh->two_factor_secret);
        $this->assertTrue($fresh->hasRole('Superadmin'));
        $this->assertNotNull($other->fresh());
        $this->assertDatabaseCount('users', 2);

        $this->postJson('/api/auth/login', ['identifier' => 'superadmin@pemda.go.id', 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['identifier' => $fresh->email, 'password' => 'password'])->assertOk()->assertJsonPath('requires_2fa', true);
    }

    public function test_account_editor_cannot_change_superadmin_email(): void
    {
        $this->putJson('/api/user-accounts/'.$this->admin->id, [
            'email' => 'other@example.org',
            'role' => 'Superadmin',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertSame($this->admin->email, $this->admin->fresh()->email);
    }

    public function test_legacy_email_does_not_grant_admin_role(): void
    {
        $this->admin->update(['email' => 'moved@example.org']);
        $other = User::factory()->create(['email' => 'superadmin@pemda.go.id', 'role' => null]);
        $this->seed(RbacSeeder::class);
        $this->seed(UserAccountSeeder::class);

        $this->assertFalse($other->fresh()->hasRole('Superadmin'));
        $this->assertTrue($this->admin->fresh()->hasRole('Superadmin'));
    }

    public function test_password_and_unique_address_are_enforced(): void
    {
        $this->putJson(self::URL, ['current_password' => 'wrong'] + self::INPUT)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->putJson(self::URL, ['email' => $this->admin->email] + self::INPUT)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame($this->admin->email, $this->admin->fresh()->email);
    }

    public function test_unprivileged_or_inactive_user_cannot_change_email(): void
    {
        $regularUser = User::factory()->create(['status' => 'active']);
        $this->actingAs($regularUser, 'sanctum');
        $this->putJson(self::URL, self::INPUT)->assertForbidden();

        $inactiveAdmin = User::factory()->create(['role' => 'Superadmin', 'status' => 'inactive'])->assignRole('Superadmin');
        $this->actingAs($inactiveAdmin, 'sanctum');
        $this->putJson(self::URL, self::INPUT)->assertForbidden();
    }
}
