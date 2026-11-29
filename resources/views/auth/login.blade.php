@extends('layouts.app')

@section('title', 'Masuk Kasir')
@section('body_class', 'is-login')

@section('fullpage')
    <div class="login-scene">
        <div
            class="login-backdrop"
            style="background-image: url('{{ asset('images/login-bg.svg') }}')"
            aria-hidden="true"
        ></div>
        <div class="login-scrim" aria-hidden="true"></div>

        <main class="login-stack">
            <div class="login-emblem">
                <img src="{{ asset('images/logo-cic.png') }}" alt="Logo Wisata Ciwangun Parkland">
            </div>

            <form method="POST" action="{{ route('login') }}" class="login-card">
                @csrf

                <div class="login-head">
                    <span class="login-pill">
                        <span class="login-pill-dot" aria-hidden="true"></span>
                        Masuk Kasir
                    </span>
                    <h1>Selamat Datang</h1>
                    <p>Silahkan masukkan akun kasir Anda</p>
                </div>

                @if ($errors->any())
                    <div class="login-error" role="alert">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <div class="login-field">
                    <label for="email">Email</label>
                    <div class="login-input-wrap">
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            placeholder="nama@kasir.test"
                            required
                            autofocus
                            autocomplete="username"
                        >
                        <span class="login-input-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                        </span>
                    </div>
                </div>

                <div class="login-field">
                    <label for="password">Kata Sandi</label>
                    <div class="login-input-wrap">
                        <input
                            id="password"
                            type="password"
                            name="password"
                            placeholder="••••••••"
                            required
                            autocomplete="current-password"
                        >
                        <button
                            type="button"
                            class="login-pwd-toggle"
                            aria-label="Tampilkan kata sandi"
                            aria-pressed="false"
                            onclick="(function(btn){var input=document.getElementById('password');var show=input.type==='password';input.type=show?'text':'password';btn.setAttribute('aria-pressed',String(show));btn.setAttribute('aria-label',show?'Sembunyikan kata sandi':'Tampilkan kata sandi');btn.querySelector('.eye-open').style.display=show?'none':'block';btn.querySelector('.eye-closed').style.display=show?'block':'none';})(this)"
                        >
                            <svg class="eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg class="eye-closed" style="display:none" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                                <line x1="1" y1="1" x2="23" y2="23"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="login-submit">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
                        <polyline points="10 17 15 12 10 7"/>
                        <line x1="15" y1="12" x2="3" y2="12"/>
                    </svg>
                    <span>Masuk Sekarang</span>
                </button>
            </form>

            <p class="login-foot">Kasir Kantin · Ciwangun Parkland</p>
        </main>
    </div>
@endsection
