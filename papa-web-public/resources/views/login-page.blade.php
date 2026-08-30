@extends('layouts.app-login')

@section('title', 'Login')

@section('main')
    <div class="login-container">
        <div class="login-left">
            <div class="brand">
                <img src="{{ asset('images/logo-mascitra.svg') }}" alt="Mascitra Logo" class="brand-logo">
            </div>

            <div class="title-login">
                <h2 class="welcome">Selamat datang di <strong>PAPA</strong></h2>
                <p class="subtitle">
                    (Manajemen Pegawai) / Manajemen Informasi Kepegawaian Mascitra.com
                </p>
            </div>

            <form method="POST" class="login-form">
                @csrf
                <label for="email">Email</label>
                <input id="email" type="email" name="email" required autofocus>

                <label for="password">Password</label>
                <div class="password-field">
                    <input id="password" type="password" name="password" required>
                    <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Tampilkan password">
                        <i class="fa-regular fa-eye"></i>
                    </button>
                </div>

                <div class="remember">
                    <input type="checkbox" id="remember" name="remember">
                    <label for="remember">Ingat Saya</label>
                </div>

                <div class="form-actions">
                    <a href="{{ route('password.request') }}" class="forgot-password">Lupa Password?</a>
                    <button class="btn-login" type="submit" id="login-button">Login</button>
                </div>
            </form>
        </div>

        <div class="login-right">
            <div class="overlay-text">
                <h2>Have A Nice Day!</h2>
                <p>Mascitra.com</p>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-toggle-password]').forEach(function(toggle) {
            toggle.addEventListener('click', function() {
                var inputId = toggle.getAttribute('data-toggle-password');
                var input = document.getElementById(inputId);
                var icon = toggle.querySelector('i');

                if (!input) return;

                if (input.type === 'password') {
                    input.type = 'text';
                    toggle.setAttribute('aria-label', 'Sembunyikan password');
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                } else {
                    input.type = 'password';
                    toggle.setAttribute('aria-label', 'Tampilkan password');
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }
            });
        });
    </script>
    <script src="{{ asset('js/page/auth-login.js') }}"></script>
@endpush
