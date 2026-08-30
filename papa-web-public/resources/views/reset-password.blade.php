@extends('layouts.app-login')

@section('title', 'Reset Password')

@section('main')
    <section class="body-forgotpass">
        <div class="forgot-pass">
            <div class="logo-mcit">
                <img src="{{ asset('images/logo-mascitra.svg') }}" alt="Mascitra Logo">
            </div>

            <div class="card-forgotpass">
                <h2 class="title-forgotpass">Reset Password</h2>
                <p class="subtitle-forgotpass">Masukkan password baru Anda.</p>

                <form method="POST" action="{{ route('password.update') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email', $email) }}" placeholder="Masukkan email Anda" required>

                    <label for="password" class="mt-3">Password Baru</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" placeholder="Min. 8 karakter, huruf besar-kecil, angka, simbol" minlength="8" required>
                        <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Tampilkan password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>

                    <label for="password_confirmation" class="mt-3">Konfirmasi Password Baru</label>
                    <div class="password-field">
                        <input type="password" id="password_confirmation" name="password_confirmation" placeholder="Ulangi password baru" minlength="8" required>
                        <button type="button" class="password-toggle" data-toggle-password="password_confirmation" aria-label="Tampilkan password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                    
                    <div class="password-rules-card" id="password-rules-card">
                        <p class="password-rules-title">Ketentuan Password</p>
                        <ul class="password-rules-list">
                            <li class="password-rule-item" data-rule="length">
                                <span class="rule-icon">✖</span> Minimal 8 karakter
                            </li>
                            <li class="password-rule-item" data-rule="mixed">
                                <span class="rule-icon">✖</span> Mengandung huruf besar dan huruf kecil
                            </li>
                            <li class="password-rule-item" data-rule="number">
                                <span class="rule-icon">✖</span> Mengandung minimal 1 angka
                            </li>
                            <li class="password-rule-item" data-rule="symbol">
                                <span class="rule-icon">✖</span> Mengandung minimal 1 simbol
                            </li>
                        </ul>
                    </div>

                    @if ($errors->any())
                        <div class="alert alert-danger mt-3 mb-0">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <div class="mt-3">
                        <button type="submit" class="btn-forgotpass">Simpan Password Baru</button>
                    </div>
                </form>
            </div>

            <div class="footer-forgotpass">
                <footer>
                    <p>Copyright &copy; Mascitra.com</p>
                </footer>
            </div>
        </div>
    </section>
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

        var passwordInput = document.getElementById('password');
        var confirmInput = document.getElementById('password_confirmation');

        function setRuleStatus(ruleName, valid) {
            var item = document.querySelector('.password-rule-item[data-rule="' + ruleName + '"]');
            if (!item) return;

            var icon = item.querySelector('.rule-icon');
            if (valid) {
                item.classList.add('is-valid');
                icon.textContent = '✔';
            } else {
                item.classList.remove('is-valid');
                icon.textContent = '✖';
            }
        }

        function validatePasswordRules() {
            var password = passwordInput ? passwordInput.value : '';
            var confirmation = confirmInput ? confirmInput.value : '';

            setRuleStatus('length', password.length >= 8);
            setRuleStatus('mixed', /[a-z]/.test(password) && /[A-Z]/.test(password));
            setRuleStatus('number', /\d/.test(password));
            setRuleStatus('symbol', /[^A-Za-z0-9]/.test(password));
        }

        if (passwordInput && confirmInput) {
            passwordInput.addEventListener('input', validatePasswordRules);
            confirmInput.addEventListener('input', validatePasswordRules);
            validatePasswordRules();
        }
    </script>
@endpush
