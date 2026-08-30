<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

class PasswordResetNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $passwordBroker = (string) config('auth.defaults.passwords', 'users');
        $expiresIn = (int) config("auth.passwords.{$passwordBroker}.expire", 60);
        $applicationName = (string) config('app.name', 'PAPA');
        $recipientName = trim((string) ($notifiable->name ?? ''));
        $logo = $this->mascitraLogo();
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $viewData = [
            'applicationName' => $applicationName,
            'expiresIn' => $expiresIn,
            'logoUrl' => $logo !== null ? 'cid:mascitra-logo' : asset('images/logo-mascitra.svg'),
            'recipientName' => $recipientName !== '' ? $recipientName : 'Pengguna PAPA',
            'resetUrl' => $resetUrl,
            'year' => now()->year,
        ];

        $message = (new MailMessage)
            ->subject("Reset Password Akun {$applicationName} | Mascitra")
            ->view([
                'html' => 'emails.password-reset',
                'text' => 'emails.password-reset-text',
            ], $viewData);

        if ($logo !== null) {
            $message->withSymfonyMessage(
                static fn (Email $email) => $email->embed($logo, 'mascitra-logo', 'image/png')
            );
        }

        return $message;
    }

    private function mascitraLogo(): ?string
    {
        $logoPath = public_path('images/logo-mascitra.svg');

        if (! is_readable($logoPath)) {
            return null;
        }

        $svg = file_get_contents($logoPath);

        if ($svg === false || preg_match('/data:image\/png;base64,([^"]+)/', $svg, $matches) !== 1) {
            return null;
        }

        $logo = base64_decode($matches[1], true);

        return $logo !== false ? $logo : null;
    }
}
