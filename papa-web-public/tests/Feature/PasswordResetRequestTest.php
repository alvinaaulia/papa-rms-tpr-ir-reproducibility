<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\GuardsMySqlTestingDatabase;
use Tests\TestCase;

class PasswordResetRequestTest extends TestCase
{
    use RefreshDatabase;
    use GuardsMySqlTestingDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardMySqlTestingDatabase([
            'users',
            'password_reset_tokens',
            'personal_access_tokens',
        ]);
    }

    public function test_authenticated_user_can_request_password_reset_link(): void
    {
        Notification::fake();

        $targetUser = $this->createUser('alvinaaulians@gmail.com', 'password123', 'karyawan');
        $loggedInUser = $this->createUser('hrd.test@mascitra.com', 'password123', 'hrd');

        $response = $this->actingAs($loggedInUser)
            ->from(route('password.request'))
            ->post(route('password.email'), [
                'email' => $targetUser->email,
        ]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('status', 'Jika email terdaftar, link reset password akan dikirim. Periksa inbox dan folder spam.');

        Notification::assertSentTo(
            $targetUser,
            PasswordResetNotification::class
        );
    }

    public function test_guest_user_can_request_password_reset_link(): void
    {
        Notification::fake();

        $targetUser = $this->createUser('alvinaaulians@gmail.com', 'password123', 'karyawan');

        $response = $this->from(route('password.request'))
            ->post(route('password.email'), [
                'email' => $targetUser->email,
        ]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('status', 'Jika email terdaftar, link reset password akan dikirim. Periksa inbox dan folder spam.');

        Notification::assertSentTo(
            $targetUser,
            PasswordResetNotification::class
        );
    }

    public function test_unknown_email_receives_generic_reset_response_without_notification(): void
    {
        Notification::fake();

        $response = $this->from(route('password.request'))
            ->post(route('password.email'), [
                'email' => 'unknown@example.test',
            ]);

        $response->assertRedirect(route('password.request'));
        $response->assertSessionHas('status', 'Jika email terdaftar, link reset password akan dikirim. Periksa inbox dan folder spam.');

        Notification::assertNothingSent();
    }

    public function test_successful_password_reset_revokes_existing_api_tokens(): void
    {
        $targetUser = $this->createUser('reset-token-user@example.test', 'password123', 'karyawan');
        $targetUser->createToken('old-session-token');
        $token = Password::createToken($targetUser);

        $response = $this->from(route('password.reset', [
                'token' => $token,
                'email' => $targetUser->email,
            ]))
            ->post(route('password.update'), [
                'token' => $token,
                'email' => $targetUser->email,
                'password' => 'NewStrong#123',
                'password_confirmation' => 'NewStrong#123',
            ]);

        $response->assertRedirect(route('login'));

        $targetUser->refresh();
        $this->assertTrue(Hash::check('NewStrong#123', $targetUser->password));
        $this->assertSame(0, $targetUser->tokens()->count());
    }

    private function createUser(string $email, string $plainPassword, string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' User',
            'email' => $email,
            'password' => Hash::make($plainPassword),
            'role' => $role,
        ]);
    }
}
