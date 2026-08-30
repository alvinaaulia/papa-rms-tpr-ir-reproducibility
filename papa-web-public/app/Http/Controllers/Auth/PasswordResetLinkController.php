<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class PasswordResetLinkController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = Str::lower(trim((string) $request->input('email')));
        $signature = sha1($email . '|' . $request->ip());
        $minuteKey = 'password-reset:minute:' . $signature;
        $hourLockKey = 'password-reset:hour-lock:' . $signature;

        if (RateLimiter::tooManyAttempts($hourLockKey, 1)) {
            return back()->withErrors([
                'email' => 'Terlalu banyak permintaan reset password. ' . $this->waitMessage($hourLockKey),
            ]);
        }

        if (RateLimiter::tooManyAttempts($minuteKey, 5)) {
            RateLimiter::hit($hourLockKey, 3600);

            return back()->withErrors([
                'email' => 'Terlalu banyak permintaan reset password dalam waktu singkat. ' . $this->waitMessage($hourLockKey),
            ]);
        }

        RateLimiter::hit($minuteKey, 60);

        try {
            $status = $this->sendResetLinkWithRetry($email);
        } catch (TransportExceptionInterface $exception) {
            Log::error('Password reset email transport failed.', [
                'email' => $email,
                'message' => $exception->getMessage(),
            ]);

            return back()
                ->withInput(['email' => $email])
                ->withErrors([
                    'email' => 'Gagal mengirim email reset password. Periksa koneksi internet/server mail, lalu coba lagi.',
                ]);
        } catch (Throwable $exception) {
            Log::error('Password reset email failed.', [
                'email' => $email,
                'message' => $exception->getMessage(),
            ]);

            return back()
                ->withInput(['email' => $email])
                ->withErrors([
                    'email' => 'Terjadi kesalahan saat mengirim email reset password. Silakan coba lagi.',
                ]);
        }

        if (in_array($status, [Password::RESET_LINK_SENT, Password::INVALID_USER], true)) {
            return back()->with([
                'status' => 'Jika email terdaftar, link reset password akan dikirim. Periksa inbox dan folder spam.',
            ]);
        }

        return back()
            ->withInput(['email' => $email])
            ->withErrors(['email' => $this->translateResetStatus($status)]);
    }

    private function sendResetLinkWithRetry(string $email): string
    {
        $lastException = null;

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                return Password::sendResetLink(['email' => $email]);
            } catch (TransportExceptionInterface $exception) {
                $lastException = $exception;

                Log::warning('Password reset email attempt failed.', [
                    'email' => $email,
                    'attempt' => $attempt,
                    'message' => $exception->getMessage(),
                ]);

                Mail::purge(config('mail.default', 'smtp'));

                if ($attempt < 2) {
                    usleep(500000);
                }
            }
        }

        throw $lastException;
    }

    private function waitMessage(string $key): string
    {
        $seconds = RateLimiter::availableIn($key);
        $minutes = (int) floor($seconds / 60);
        $remainingSeconds = $seconds % 60;
        $waitText = $minutes > 0
            ? "{$minutes} menit {$remainingSeconds} detik"
            : "{$remainingSeconds} detik";

        return "Silakan coba lagi dalam {$waitText}.";
    }

    private function translateResetStatus(string $status): string
    {
        return match ($status) {
            Password::RESET_THROTTLED => 'Permintaan reset password terlalu sering. Silakan tunggu beberapa menit lalu coba lagi.',
            default => __($status),
        };
    }
}
