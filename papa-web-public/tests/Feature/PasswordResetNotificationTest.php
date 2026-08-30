<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetNotification;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class PasswordResetNotificationTest extends TestCase
{
    public function test_user_sends_the_mascitra_password_reset_notification(): void
    {
        Notification::fake();

        $user = new User([
            'name' => 'Budi Santoso',
            'email' => 'budi@mascitra.com',
        ]);

        $user->sendPasswordResetNotification('reset-token');

        Notification::assertSentTo(
            $user,
            PasswordResetNotification::class,
            fn (PasswordResetNotification $notification): bool => $notification->token === 'reset-token'
        );
    }

    public function test_password_reset_email_contains_the_mascitra_context_and_secure_reset_link(): void
    {
        config()->set('app.name', 'PAPA');
        config()->set('auth.passwords.users.expire', 60);

        $user = new User([
            'name' => 'Budi Santoso',
            'email' => 'budi@mascitra.com',
        ]);

        $mail = (new PasswordResetNotification('reset-token'))->toMail($user);
        $html = (string) $mail->render();
        $symfonyMessage = new Email;

        foreach ($mail->callbacks as $callback) {
            $callback($symfonyMessage);
        }

        $expectedResetUrl = url(route('password.reset', [
            'token' => 'reset-token',
            'email' => 'budi@mascitra.com',
        ], false));

        $this->assertSame('Reset Password Akun PAPA | Mascitra', $mail->subject);
        $this->assertSame([
            'html' => 'emails.password-reset',
            'text' => 'emails.password-reset-text',
        ], $mail->view);
        $this->assertStringContainsString('src="cid:mascitra-logo"', $html);
        $this->assertStringContainsString('Budi Santoso', $html);
        $this->assertStringContainsString('berlaku selama <strong>60 menit</strong>', $html);
        $this->assertSame($expectedResetUrl, $mail->viewData['resetUrl']);
        $this->assertStringContainsString($expectedResetUrl, $html);
        $this->assertCount(1, $symfonyMessage->getAttachments());
        $this->assertSame('image', $symfonyMessage->getAttachments()[0]->getMediaType());
        $this->assertSame('png', $symfonyMessage->getAttachments()[0]->getMediaSubtype());
    }
}
