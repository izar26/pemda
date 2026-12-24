<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\UserAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SuperadminEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $code;

    private const URL = '/api/auth/profile/email';

    private const INPUT = ['email' => 'new@example.org', 'current_password' => 'password'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->admin = User::factory()->create(['role' => 'Superadmin', 'status' => 'active', 'email' => 'superadmin@pemda.go.id'])->assignRole('Superadmin');
        $this->actingAs($this->admin);
        config(['mail.default' => 'smtp']);
        Mail::mailer('smtp')->setSymfonyTransport(new ArrayTransport);
        Event::listen(MessageSent::class, function ($event) {
            $this->assertSame('new@example.org', $event->message->getTo()[0]->getAddress());
            preg_match('/[0-9]{8}/', $event->message->getTextBody(), $matches);
            $this->code = $matches[0];

        });
    }

    public function test_verified_change_preserves_identity_and_reseeding_preserves_accounts(): void
    {
        $other = User::factory()->create();
        $this->admin->forceFill(['two_factor_secret' => 'test-secret', 'two_factor_confirmed_at' => now()])->save();
        $password = $this->admin->password;
        foreach ([$this->admin->email, self::INPUT['email']] as $address) {
            DB::table('password_reset_tokens')->insert(['email' => $address, 'token' => 'old']);
        }
        $this->postJson(self::URL, self::INPUT)->assertOk();
        $this->assertSame('superadmin@pemda.go.id', $this->admin->fresh()->email);
        $this->putJson(self::URL, ['email' => 'other@example.org', 'code' => $this->code])->assertUnprocessable();
        $this->putJson(self::URL, ['email' => self::INPUT['email'], 'code' => '00000000'])->assertUnprocessable();
        $this->putJson(self::URL, ['email' => self::INPUT['email'], 'code' => $this->code])->assertOk()->assertJsonPath('user.email', self::INPUT['email']);
        $this->putJson(self::URL, ['email' => self::INPUT['email'], 'code' => $this->code])->assertUnprocessable();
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
        $this->putJson('/api/user-accounts/'.$this->admin->id, ['email' => 'other@example.org', 'role' => 'Superadmin', 'status' => 'active'])->assertUnprocessable()->assertJsonValidationErrors('email');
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

    public function test_password_unique_address_and_expiry_are_enforced(): void
    {
        $this->postJson(self::URL, ['current_password' => 'wrong'] + self::INPUT)->assertUnprocessable();
        $this->postJson(self::URL, ['email' => $this->admin->email] + self::INPUT)->assertUnprocessable();
        $this->postJson(self::URL, self::INPUT)->assertOk();
        $this->travel(11)->minutes();
        $this->putJson(self::URL, ['email' => self::INPUT['email'], 'code' => $this->code])->assertUnprocessable();
        $this->assertSame($this->admin->email, $this->admin->fresh()->email);
    }

    public function test_no_log_delivery_or_unprivileged_change(): void
    {
        config(['mail.default' => 'log']);
        $this->postJson(self::URL, self::INPUT)->assertUnprocessable();
        $this->actingAs(User::factory()->create(['status' => 'active']), 'sanctum');
        $this->postJson(self::URL, self::INPUT)->assertForbidden();
        $this->putJson(self::URL, self::INPUT)->assertForbidden();
    }
}
