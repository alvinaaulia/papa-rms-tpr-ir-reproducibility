<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Reset Password {{ $applicationName }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .email-shell {
                padding: 16px 8px !important;
            }

            .email-card {
                width: 100% !important;
            }

            .email-content {
                padding: 28px 22px !important;
            }

            .email-header {
                padding: 24px 22px !important;
            }

            .reset-button {
                display: block !important;
                text-align: center !important;
            }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #f7f9fc; color: #1f2937; font-family: Arial, Helvetica, sans-serif;">
    <div style="display: none; max-height: 0; overflow: hidden; opacity: 0;">
        Gunakan tautan aman ini untuk mengatur ulang password akun {{ $applicationName }} Anda.
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f7f9fc;">
        <tr>
            <td class="email-shell" align="center" style="padding: 36px 16px;">
                <table role="presentation" class="email-card" width="600" cellspacing="0" cellpadding="0" border="0" style="width: 600px; max-width: 600px; background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden;">
                    <tr>
                        <td class="email-header" align="center" style="padding: 28px 40px 24px; border-top: 4px solid #d61c4e; border-bottom: 1px solid #f0f1f3;">
                            <img src="{{ $logoUrl }}" width="190" alt="Mascitra" style="display: block; width: 190px; max-width: 100%; height: auto; border: 0;">
                            <p style="margin: 10px 0 0; color: #6b7280; font-size: 12px; font-weight: 700; letter-spacing: 1.4px; text-transform: uppercase;">
                                Sistem {{ $applicationName }}
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td class="email-content" style="padding: 36px 44px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td>
                                        <p style="margin: 0 0 12px; color: #d61c4e; font-size: 13px; font-weight: 700; letter-spacing: 0.8px; text-transform: uppercase;">
                                            Keamanan Akun
                                        </p>
                                        <h1 style="margin: 0 0 20px; color: #111827; font-size: 28px; line-height: 1.25;">
                                            Atur ulang password Anda
                                        </h1>
                                        <p style="margin: 0 0 16px; color: #374151; font-size: 16px; line-height: 1.7;">
                                            Halo <strong>{{ $recipientName }}</strong>,
                                        </p>
                                        <p style="margin: 0 0 24px; color: #4b5563; font-size: 15px; line-height: 1.7;">
                                            Kami menerima permintaan untuk mengatur ulang password akun {{ $applicationName }} Anda. Klik tombol berikut untuk membuat password baru.
                                        </p>
                                    </td>
                                </tr>

                                <tr>
                                    <td align="center" style="padding: 4px 0 28px;">
                                        <a href="{{ $resetUrl }}" class="reset-button" style="display: inline-block; padding: 14px 28px; border-radius: 8px; background-color: #d61c4e; color: #ffffff; font-size: 15px; font-weight: 700; line-height: 1.2; text-decoration: none;">
                                            Reset Password
                                        </a>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding: 16px 18px; border-left: 4px solid #d61c4e; border-radius: 6px; background-color: #fff5f7;">
                                        <p style="margin: 0; color: #7f1d3f; font-size: 14px; line-height: 1.6;">
                                            Tautan ini berlaku selama <strong>{{ $expiresIn }} menit</strong> dan hanya dapat digunakan untuk akun Anda.
                                        </p>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding-top: 24px;">
                                        <p style="margin: 0 0 8px; color: #4b5563; font-size: 14px; line-height: 1.6;">
                                            Jika Anda tidak meminta reset password, abaikan email ini. Password akun Anda tidak akan berubah.
                                        </p>
                                        <p style="margin: 0; color: #6b7280; font-size: 13px; line-height: 1.6;">
                                            Demi keamanan, jangan bagikan email atau tautan reset ini kepada siapa pun.
                                        </p>
                                    </td>
                                </tr>

                                <tr>
                                    <td style="padding-top: 28px;">
                                        <p style="margin: 0 0 8px; color: #6b7280; font-size: 12px; line-height: 1.5;">
                                            Tombol tidak berfungsi? Salin dan buka tautan berikut:
                                        </p>
                                        <p style="margin: 0; padding: 12px; border-radius: 6px; background-color: #f3f4f6; color: #4b5563; font-size: 12px; line-height: 1.6; overflow-wrap: anywhere; word-break: break-all;">
                                            <a href="{{ $resetUrl }}" style="color: #b1143d; text-decoration: underline;">{{ $resetUrl }}</a>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding: 22px 30px; background-color: #111827;">
                            <p style="margin: 0 0 5px; color: #ffffff; font-size: 13px; font-weight: 700;">
                                {{ $applicationName }} - Mascitra
                            </p>
                            <p style="margin: 0; color: #9ca3af; font-size: 11px; line-height: 1.5;">
                                Email otomatis, mohon tidak membalas. &copy; {{ $year }} Mascitra.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
