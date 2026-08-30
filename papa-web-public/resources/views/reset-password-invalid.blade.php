@extends('layouts.app-login')

@section('title', 'Token Reset Tidak Valid')

@section('main')
    <section class="body-forgotpass">
        <div class="forgot-pass">
            <div class="logo-mcit">
                <img src="{{ asset('images/logo-mascitra.svg') }}" alt="Mascitra Logo">
            </div>

            <div class="card-forgotpass">
                <h2 class="title-forgotpass">Link Reset Tidak Valid</h2>
                <p class="subtitle-forgotpass">Token reset password tidak valid atau sudah digunakan.</p>

                <div class="alert alert-danger mt-3 mb-0">
                    Silakan ajukan link reset password baru untuk melanjutkan.
                </div>

                <div class="mt-3">
                    <a href="{{ route('password.request') }}" class="btn-forgotpass" style="display:inline-block; text-decoration:none; text-align:center;">
                        Minta Link Reset Baru
                    </a>
                </div>
            </div>

            <div class="footer-forgotpass">
                <footer>
                    <p>Copyright &copy; Mascitra.com</p>
                </footer>
            </div>
        </div>
    </section>
@endsection
