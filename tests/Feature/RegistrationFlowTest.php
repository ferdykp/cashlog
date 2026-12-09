<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DefaultCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_spa_registration_signs_in_with_a_session_and_seeds_default_categories(): void
    {
        Notification::fake();

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/session/register', [
                'name' => 'Dewi', 'email' => 'Dewi@Example.test',
                'password' => 'Password123', 'password_confirmation' => 'Password123',
            ])
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'dewi@example.test')
            ->assertJsonMissingPath('data.token');

        $user = User::where('email', 'dewi@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(count(DefaultCategories::EXPENSE), $user->categories()->where('type', 'expense')->count());
        $this->assertSame(count(DefaultCategories::INCOME), $user->categories()->where('type', 'income')->count());
    }

    public function test_email_uniqueness_ignores_letter_case(): void
    {
        User::factory()->create(['email' => 'Sama@Example.test']);

        $this->postJson('/api/session/register', [
            'name' => 'Lain', 'email' => 'sama@example.test',
            'password' => 'Password123', 'password_confirmation' => 'Password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $other = User::factory()->create(['email' => 'lain@example.test']);
        $this->actingAs($other)->postJson('/api/user/profile', ['name' => 'Lain', 'email' => 'SAMA@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_validation_messages_are_in_indonesian_and_security_headers_are_sent(): void
    {
        $this->postJson('/api/session/register', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Email wajib diisi.')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
