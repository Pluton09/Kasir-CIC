@extends('layouts.app')

@section('title', 'Kelola Tenant')

@section('content')
    <div class="page">
        <div class="page-head">
            <h1>Kelola Tenant</h1>
            <p>Tenant nonaktif tidak tampil di layar kasir. Riwayat lama tetap utuh. Ubah nama atau urutan lalu klik Simpan.</p>
        </div>

        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <section class="panel">
            <h2>Tambah tenant</h2>
            <form method="POST" action="{{ route('tenants.store') }}" class="inline-form">
                @csrf
                <input
                    type="text"
                    name="name"
                    value="{{ old('name') }}"
                    maxlength="100"
                    placeholder="Nama tenant baru"
                    aria-label="Nama tenant baru"
                    required
                >
                <input
                    type="number"
                    name="sort_order"
                    value="{{ old('sort_order') }}"
                    min="0"
                    max="9999"
                    step="1"
                    placeholder="Urutan"
                    aria-label="Urutan tenant baru"
                    class="order-input"
                >
                <input
                    type="number"
                    name="margin_percent"
                    value="{{ old('margin_percent', 25) }}"
                    min="0"
                    max="100"
                    step="1"
                    placeholder="Margin %"
                    aria-label="Margin tenant baru dalam persen"
                    class="order-input"
                >
                <button type="submit" class="pri" style="width: auto;">Tambah tenant</button>
            </form>
        </section>

        <section class="panel">
            <h2>Daftar tenant</h2>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Tenant</th>
                            <th class="num">Urutan</th>
                            <th class="num">Margin</th>
                            <th>Status</th>
                            <th class="num">Kategori</th>
                            <th class="num">Menu</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tenants as $tenant)
                            <tr>
                                <td>
                                    <form
                                        id="tenant-form-{{ $tenant->id }}"
                                        method="POST"
                                        action="{{ route('tenants.update', $tenant) }}"
                                        class="inline-form"
                                    >
                                        @csrf
                                        @method('PATCH')
                                        <input
                                            type="text"
                                            name="name"
                                            value="{{ $tenant->name }}"
                                            maxlength="100"
                                            aria-label="Nama tenant {{ $tenant->name }}"
                                            required
                                        >
                                        <button type="submit">Simpan</button>
                                    </form>
                                </td>
                                <td class="num">
                                    <input
                                        type="number"
                                        name="sort_order"
                                        form="tenant-form-{{ $tenant->id }}"
                                        value="{{ $tenant->sort_order }}"
                                        min="0"
                                        max="9999"
                                        step="1"
                                        class="order-input"
                                        aria-label="Urutan tenant {{ $tenant->name }}"
                                    >
                                </td>
                                <td class="num">
                                    <input
                                        type="number"
                                        name="margin_percent"
                                        form="tenant-form-{{ $tenant->id }}"
                                        value="{{ $tenant->margin_percent }}"
                                        min="0"
                                        max="100"
                                        step="1"
                                        class="order-input"
                                        aria-label="Margin tenant {{ $tenant->name }} dalam persen"
                                    >
                                </td>
                                <td>
                                    <span class="badge {{ $tenant->is_active ? 'on' : 'off' }}">
                                        {{ $tenant->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="num">{{ $tenant->categories_count }}</td>
                                <td class="num">{{ $tenant->menus_count }}</td>
                                <td>
                                    <div class="row-actions">
                                        <form method="POST" action="{{ route('tenants.toggle', $tenant) }}">
                                            @csrf
                                            <button type="submit">
                                                {{ $tenant->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="mut">Belum ada tenant.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
