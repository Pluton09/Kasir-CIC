<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Kasir Kantin')</title>
    @vite(['resources/css/app.css'])
</head>
<body class="@yield('body_class')">
    @auth
        <header class="topbar">
            <a href="{{ route('kasir') }}" class="brand">
                <span class="brand-emblem">
                    <img src="{{ asset('images/logo-cic.png') }}" alt="Logo Wisata Ciwangun Parkland">
                </span>
                <span class="brand-text">
                    <strong>Kasir Kantin</strong>
                    <small>Ciwangun · Makan di tempat</small>
                </span>
            </a>

            <nav class="topbar-nav" aria-label="Navigasi utama">
                <a href="{{ route('kasir') }}" class="{{ request()->routeIs('kasir') ? 'on' : '' }}">Kasir</a>
                <a href="{{ route('riwayat') }}" class="{{ request()->routeIs('riwayat') ? 'on' : '' }}">Riwayat</a>
                <a href="{{ route('menus.index') }}" class="{{ request()->routeIs('menus.*') ? 'on' : '' }}">Harga Menu</a>
                <a href="{{ route('stocks.index') }}" class="{{ request()->routeIs('stocks.*') ? 'on' : '' }}">Stok</a>
                <a href="{{ route('tenants.index') }}" class="{{ request()->routeIs('tenants.*') ? 'on' : '' }}">Kelola</a>
            </nav>

            <div class="topbar-actions">
                <span class="user-chip" title="{{ auth()->user()->name }}">
                    <span class="user-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="user-chip-name">{{ auth()->user()->name }}</span>
                </span>
                <form method="POST" action="{{ route('logout') }}" class="logout-form">
                    @csrf
                    <button type="submit" class="btn-topbar-logout">Keluar</button>
                </form>
            </div>
        </header>
    @endauth

    @if (session('success'))
        <div class="flash">
            <div class="success">{{ session('success') }}</div>
        </div>
    @endif

    @hasSection('fullpage')
        @yield('fullpage')
    @else
        <main class="app-main">
            @yield('content')
        </main>
    @endif
</body>
</html>
