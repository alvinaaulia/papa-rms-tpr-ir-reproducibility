@extends('layouts.app-login')

@section('title', 'Lupa Password')

@section('main')
    <section class="body-forgotpass">
        <div class="forgot-pass">
            <div class="logo-mcit">
                <img src="{{ asset('images/logo-mascitra.svg') }}" alt="Mascitra Logo">
            </div>

            <div class="card-forgotpass">
                <h2 class="title-forgotpass">Lupa Password</h2>
                <p class="subtitle-forgotpass">Masukkan email Anda untuk menerima tautan reset password.</p>

                <form method="POST" action="{{ route('password.email') }}">
                    @csrf
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" placeholder="Masukkan email Anda" required>

                    @if (session('status'))
                        <div class="success mt-3">
                            {{ session('status') }}
                        </div>
                    @endif

                    @error('email')
                        <div class="alert alert-danger mt-3 mb-0">
                            {{ $message }}
                        </div>
                    @enderror

                    <div class="mt-3">
                        <button type="submit" class="btn-forgotpass">Kirim Link Reset</button>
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
