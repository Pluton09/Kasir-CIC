@extends('layouts.app')

@section('title', 'Ganti Password')

@section('content')
    <div class="page page-narrow">
        <div class="page-head">
            <h1>Ganti Password</h1>
            <p>Minimal 8 karakter. Setelah diganti, gunakan kata sandi baru saat login berikutnya.</p>
        </div>

        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <section class="panel">
            <h2>Akun {{ auth()->user()->email }}</h2>

            <form method="POST" action="{{ route('password.update') }}" class="stack-form">
                @csrf
                @method('PUT')

                <label>
                    Kata sandi saat ini
                    <input
                        type="password"
                        name="current_password"
                        autocomplete="current-password"
                        required
                    >
                </label>

                <label>
                    Kata sandi baru
                    <input
                        type="password"
                        name="password"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >
                </label>

                <label>
                    Ulangi kata sandi baru
                    <input
                        type="password"
                        name="password_confirmation"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >
                </label>

                <div class="form-actions">
                    <button type="submit" class="pri">Simpan kata sandi</button>
                    <a href="{{ route('kasir') }}" class="chip">Batal</a>
                </div>
            </form>
        </section>
    </div>
@endsection
