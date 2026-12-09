<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function verificationUrl(User $user, ?string $email = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($email ?? $user->getEmailForVerification()),
        ]);
    }

    public function test_password_registration_sends_a_verification_email_and_starts_unverified(): void
    {
        Notification::fake();

        $this->postJson('/api/register', [
            'name' => 'Rani', 'email' => 'Rani@Example.com',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertCreated();

        $user = User::where('email', 'rani@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_signed_link_verifies_email_and_tampered_links_do_not(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->verificationUrl($user, 'someone-else@example.com'))->assertRedirectContains('email_verified=invalid');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->get(str_replace('signature=', 'signature=x', $this->verificationUrl($user)))->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->get($this->verificationUrl($user))->assertRedirectContains('email_verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_email_can_be_resent_until_verified(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/email/verification-notification')->assertOk()->assertJsonPath('data.verified', false);
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);

        $verified = User::factory()->create();
        $this->actingAs($verified)->postJson('/api/email/verification-notification')->assertOk()->assertJsonPath('data.verified', true);
        Notification::assertNotSentTo($verified, VerifyEmailNotification::class);
    }

    public function test_changing_email_requires_verifying_the_new_address(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'lama@example.com']);

        $this->actingAs($user)->postJson('/api/user/profile', ['name' => $user->name, 'email' => 'baru@example.com'])->assertOk();

        $this->assertSame('baru@example.com', $user->fresh()->email);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_shared_workspace_invitation_requires_a_verified_email(): void
    {
        $owner = User::factory()->create();
        // Someone registered the invitee's address first but never proved they own it.
        $squatter = User::factory()->unverified()->create(['email' => 'partner@example.com']);

        $this->actingAs($owner);
        $workspace = $this->postJson('/api/shared-workspaces', ['name' => 'Dapur Bersama'])->assertCreated()->json('data');
        $invitation = $this->postJson("/api/shared-workspaces/{$workspace['id']}/invitations", ['email' => 'partner@example.com'])
            ->assertCreated()->json('data');

        $this->actingAs($squatter);
        $this->getJson('/api/shared-workspaces/invitations/pending')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/shared-workspaces/invitations/accept', ['token' => $invitation['invite_token']])->assertForbidden();
        $this->postJson("/api/shared-workspaces/invitations/{$invitation['id']}/accept")->assertForbidden();
        $this->getJson("/api/shared-workspaces/{$workspace['id']}")->assertNotFound();

        $squatter->markEmailAsVerified();
        $this->getJson('/api/shared-workspaces/invitations/pending')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/shared-workspaces/invitations/accept', ['token' => $invitation['invite_token']])->assertOk();
    }
}
