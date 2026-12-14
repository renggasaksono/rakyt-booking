<?php

namespace Tests\Feature\Auth;

use App\Models\AuditEvent;
use App\Models\User;
use App\Notifications\Auth\EmailChangedNotification;
use App\Notifications\Auth\ResetPasswordNotification;
use App\Payments\PaymentInstructionLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BuildsAdmins;
use Tests\Support\BuildsOnboarding;
use Tests\Support\InteractsWithTenants;
use Tests\TestCase;

/**
 * F-009 B11c (ADR-0018): `php artisan account:recover` — the only way Rakyt
 * staff move a seller who lost their email to a new one.
 */
class StaffAccountRecoveryTest extends TestCase
{
    use BuildsAdmins, BuildsOnboarding, InteractsWithTenants, RefreshDatabase;

    public function test_ac_b11c_moves_the_seller_signs_out_everything_audits_and_sends_a_reset_link(): void
    {
        Notification::fake();
        $seller = $this->createTenant();
        $owner = $seller->owner;
        $oldEmail = $owner->email;
        $oldHash = $owner->password;
        $oldRemember = $owner->getRememberToken();

        $this->artisan('account:recover', ['email' => $oldEmail, 'new-email' => 'Baru@Example.com', '--staff' => 'Rengga', '--force' => true])
            ->expectsOutputToContain('Every session is signed out')
            ->assertSuccessful();

        $owner->refresh();
        $this->assertSame('baru@example.com', $owner->email);
        $this->assertNotNull($owner->email_verified_at);
        // A new password hash ends every session (AuthenticateSession) — nobody knows the new password.
        $this->assertNotSame($oldHash, $owner->password);
        $this->assertNotSame($oldRemember, $owner->getRememberToken());

        $event = AuditEvent::acrossOrganizations()->where('action', 'auth.account_recovered')->sole();
        $this->assertSame($seller->organization->getKey(), $event->organization_id);
        $this->assertSame('rakyt_staff', $event->actor_type);
        $this->assertSame('Rengga', $event->actor_id);
        $this->assertEquals(['email' => $oldEmail], $event->before);
        $this->assertEquals(['email' => 'baru@example.com'], $event->after);

        Notification::assertSentTo($owner, ResetPasswordNotification::class);
        Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === $oldEmail);
    }

    public function test_ac_b11c_payment_instruction_changes_are_blocked_for_24_hours(): void
    {
        Notification::fake();
        $seller = $this->createTenant();

        $this->artisan('account:recover', ['email' => $seller->owner->email, 'new-email' => 'baru@example.com', '--staff' => 'Rengga', '--force' => true])
            ->assertSuccessful();

        $locked = $this->asTenant($seller, fn () => app(PaymentInstructionLock::class)->isLocked());
        $this->assertTrue($locked);

        $this->travel(PaymentInstructionLock::hours() + 1)->hours();
        $this->assertFalse($this->asTenant($seller, fn () => app(PaymentInstructionLock::class)->isLocked()));
    }

    public function test_ac_b11c_the_old_session_is_signed_out(): void
    {
        Notification::fake();
        $seller = $this->createTenant();
        $oldHash = $seller->owner->password;

        $this->artisan('account:recover', ['email' => $seller->owner->email, 'new-email' => 'baru@example.com', '--staff' => 'Rengga', '--force' => true])
            ->assertSuccessful();

        // A device still holding the old password hash is signed out (AuthenticateSession).
        Auth::logout();
        $this->actingAs($seller->owner->refresh())->withSession(['password_hash_web' => $oldHash])
            ->get(route('trips.index'))
            ->assertRedirect(route('login'));
    }

    public function test_ac_b11c_refuses_without_a_staff_name_and_changes_nothing(): void
    {
        $seller = $this->createTenant();
        $email = $seller->owner->email;

        $this->artisan('account:recover', ['email' => $email, 'new-email' => 'baru@example.com', '--force' => true])
            ->expectsOutputToContain('--staff')
            ->assertFailed();

        $this->assertSame($email, $seller->owner->refresh()->email);
        $this->assertSame(0, AuditEvent::acrossOrganizations()->where('action', 'auth.account_recovered')->count());
    }

    public function test_ac_b11c_refuses_a_taken_or_invalid_new_email(): void
    {
        $seller = $this->createTenant();
        $other = $this->createTenant();

        $this->artisan('account:recover', ['email' => $seller->owner->email, 'new-email' => $other->owner->email, '--staff' => 'Rengga', '--force' => true])
            ->assertFailed();
        $this->artisan('account:recover', ['email' => $seller->owner->email, 'new-email' => 'bukan-email', '--staff' => 'Rengga', '--force' => true])
            ->assertFailed();

        $this->assertSame(0, AuditEvent::acrossOrganizations()->where('action', 'auth.account_recovered')->count());
    }

    public function test_ac_b11c_refuses_the_platform_admin_and_users_without_an_organization(): void
    {
        $admin = $this->platformAdmin();
        $newcomer = $this->signedUpUser();

        $this->artisan('account:recover', ['email' => $admin->email, 'new-email' => 'a@example.com', '--staff' => 'Rengga', '--force' => true])->assertFailed();
        $this->artisan('account:recover', ['email' => $newcomer->email, 'new-email' => 'b@example.com', '--staff' => 'Rengga', '--force' => true])->assertFailed();

        $this->assertFalse(User::query()->whereIn('email', ['a@example.com', 'b@example.com'])->exists());
    }

    public function test_ac_b11c_asks_for_confirmation_and_a_no_changes_nothing(): void
    {
        $seller = $this->createTenant();
        $email = $seller->owner->email;

        $this->artisan('account:recover', ['email' => $email, 'new-email' => 'baru@example.com', '--staff' => 'Rengga'])
            ->expectsConfirmation("Move {$email} to baru@example.com, sign out every session and send a reset link?", 'no')
            ->assertFailed();

        $this->assertSame($email, $seller->owner->refresh()->email);
    }
}
