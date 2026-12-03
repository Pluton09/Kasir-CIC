@extends('layouts.app')

@section('title', 'Kelola Harga Menu')

@section('content')
    <div class="page">
        <div class="page-head">
            <h1>Kelola Harga Menu</h1>
            <p>Isi harga tenant (modal), lalu harga kasir dihitung dari margin tenant. Menu tanpa harga tetap tampil di kasir, tetapi belum bisa dijual.</p>
        </div>

        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <div class="summary-grid">
            <div class="card summary">
                <span>Total menu</span>
                <strong>{{ $totalMenus }}</strong>
                <small>Semua tenant</small>
            </div>

            <div class="card summary {{ $unpricedCount > 0 ? '' : 'grand' }}">
                <span>Belum berharga</span>
                <strong>{{ $unpricedCount }}</strong>
                <small>{{ $unpricedCount > 0 ? 'Perlu diisi' : 'Semua sudah diisi' }}</small>
            </div>
        </div>

        <div class="chips">
            <a
                href="{{ route('menus.index') }}"
                class="chip {{ $onlyUnpriced ? '' : 'on' }}"
                @if (! $onlyUnpriced) aria-current="page" @endif
            >Semua menu</a>

            <a
                href="{{ route('menus.index', ['kosong' => 1]) }}"
                class="chip {{ $onlyUnpriced ? 'on' : '' }}"
                @if ($onlyUnpriced) aria-current="page" @endif
            >Hanya yang belum berharga</a>
        </div>

        @forelse ($tenants as $tenant)
            <section class="panel">
                <div class="tx-head">
                    <h2 style="margin: 0;">{{ $tenant->name }}</h2>
                    <span class="badge {{ $tenant->is_active ? 'on' : 'off' }}">
                        {{ $tenant->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                    <span class="badge">Margin {{ $tenant->margin_percent }}%</span>
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Kategori</th>
                                <th>Menu</th>
                                <th>Harga tenant</th>
                                <th>Harga kasir</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tenant->categories as $category)
                                @foreach ($category->menus as $menu)
                                    @php($formId = 'harga-'.$menu->id)
                                    <tr>
                                        <td class="mut">{{ $category->name }}</td>
                                        <td>
                                            {{ $menu->name }}
                                            @if ($menu->price === null)
                                                <span class="badge off">Belum diisi</span>
                                            @endif
                                        </td>
                                        <td>
                                            <form
                                                id="{{ $formId }}"
                                                method="POST"
                                                action="{{ route('menus.price', $menu) }}"
                                                class="price-form"
                                            >
                                                @csrf
                                                @method('PATCH')
                                                <input
                                                    type="number"
                                                    name="tenant_price"
                                                    value="{{ $menu->tenant_price }}"
                                                    min="0"
                                                    step="1"
                                                    inputmode="numeric"
                                                    placeholder="Harga tenant"
                                                    aria-label="Harga tenant {{ $menu->name }}"
                                                >
                                            </form>
                                        </td>
                                        <td>
                                            <input
                                                type="number"
                                                name="price"
                                                form="{{ $formId }}"
                                                value="{{ $menu->price }}"
                                                min="0"
                                                step="1"
                                                inputmode="numeric"
                                                placeholder="Otomatis +{{ $tenant->margin_percent }}%"
                                                aria-label="Harga kasir {{ $menu->name }}"
                                            >
                                            <small class="mut">Kosongkan untuk hitung otomatis.</small>
                                        </td>
                                        <td>
                                            <button type="submit" form="{{ $formId }}">Simpan</button>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @empty
            <p class="empty">
                {{ $onlyUnpriced ? 'Semua menu sudah punya harga.' : 'Belum ada menu.' }}
            </p>
        @endforelse
    </div>
@endsection
