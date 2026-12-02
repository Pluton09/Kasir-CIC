@extends('layouts.app')

@section('title', 'Kelola Stok')

@section('content')
    <div class="page">
        <div class="page-head">
            <h1>Kelola Stok</h1>
            <p>Stok hanya dilacak untuk menu milik pengelola. Menu mitra selalu tersedia.</p>
        </div>

        @if ($errors->any())
            <div class="error">{{ $errors->first() }}</div>
        @endif

        <div class="summary-grid">
            <div class="card summary">
                <span>Menu dilacak</span>
                <strong>{{ $trackedCount }}</strong>
                <small>Pelacakan aktif</small>
            </div>

            <div class="card summary {{ $outOfStockCount > 0 ? '' : 'grand' }}">
                <span>Habis</span>
                <strong>{{ $outOfStockCount }}</strong>
                <small>Stok 0</small>
            </div>

            <div class="card summary">
                <span>Menipis</span>
                <strong>{{ $lowStockCount }}</strong>
                <small>Stok 1–{{ $lowStockThreshold }}</small>
            </div>
        </div>

        <section class="panel">
            <h2>Filter</h2>

            <form method="GET" action="{{ route('stocks.index') }}" class="stock-filter">
                <label>
                    Tenant
                    <select name="tenant">
                        <option value="">Semua tenant</option>
                        @foreach ($tenants as $tenant)
                            <option value="{{ $tenant->id }}" @selected($tenantId === $tenant->id)>
                                {{ $tenant->name }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Kategori
                    <select name="kategori">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Cari menu
                    <input type="search" name="q" value="{{ $search }}" placeholder="Nama menu">
                </label>

                <label class="stock-check">
                    <input type="checkbox" name="habis" value="1" @checked($onlyOut)>
                    Habis
                </label>

                <label class="stock-check">
                    <input type="checkbox" name="menipis" value="1" @checked($onlyLow)>
                    Menipis (≤ {{ $lowStockThreshold }})
                </label>

                <label class="stock-check">
                    <input type="checkbox" name="semua" value="1" @checked(! $onlyTracked)>
                    Tampilkan menu tidak dilacak
                </label>

                <div class="stock-filter-actions">
                    <button type="submit" class="pri" style="width: auto;">Terapkan</button>
                    <a href="{{ route('stocks.index') }}" class="chip">Reset</a>
                </div>
            </form>
        </section>

        <section class="panel">
            <div class="tx-head">
                <h2 style="margin: 0;">Daftar stok</h2>
                <span>{{ $menus->count() }} menu</span>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Tenant</th>
                            <th>Kategori</th>
                            <th>Menu</th>
                            <th class="num">Stok</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($menus as $menu)
                            @php($restockId = 'restock-'.$menu->id)
                            @php($opnameId = 'opname-'.$menu->id)
                            <tr>
                                <td>{{ $menu->category->tenant?->name ?? '-' }}</td>
                                <td class="mut">{{ $menu->category->name }}</td>
                                <td>
                                    {{ $menu->name }}
                                    @if ($menu->track_stock && $menu->stock <= 0)
                                        <span class="badge off">Habis</span>
                                    @elseif ($menu->track_stock && $menu->stock <= $lowStockThreshold)
                                        <span class="badge warn">Menipis</span>
                                    @endif
                                </td>
                                <td class="num">{{ $menu->track_stock ? $menu->stock : '—' }}</td>
                                <td>
                                    <span class="badge {{ $menu->track_stock ? 'on' : 'off' }}">
                                        {{ $menu->track_stock ? 'Dilacak' : 'Tidak dilacak' }}
                                    </span>
                                </td>
                                <td>
                                    @if ($menu->track_stock)
                                        <div class="stock-actions">
                                            <form method="POST" action="{{ route('stocks.restock', $menu) }}" class="stock-inline-form">
                                                @csrf
                                                <input
                                                    type="number"
                                                    name="quantity"
                                                    min="1"
                                                    step="1"
                                                    inputmode="numeric"
                                                    placeholder="+ Jumlah"
                                                    aria-label="Jumlah stok masuk {{ $menu->name }}"
                                                    required
                                                >
                                                <input
                                                    type="text"
                                                    name="note"
                                                    maxlength="255"
                                                    placeholder="Catatan (opsional)"
                                                    aria-label="Catatan stok masuk {{ $menu->name }}"
                                                >
                                                <button type="submit">Stok masuk</button>
                                            </form>

                                            <form method="POST" action="{{ route('stocks.opname', $menu) }}" class="stock-inline-form">
                                                @csrf
                                                <input
                                                    type="number"
                                                    name="stock"
                                                    min="0"
                                                    step="1"
                                                    inputmode="numeric"
                                                    value="{{ $menu->stock }}"
                                                    aria-label="Stok baru {{ $menu->name }}"
                                                    required
                                                >
                                                <input
                                                    type="text"
                                                    name="note"
                                                    maxlength="255"
                                                    placeholder="Catatan opname (wajib)"
                                                    aria-label="Catatan opname {{ $menu->name }}"
                                                    required
                                                >
                                                <button type="submit">Opname</button>
                                            </form>

                                            <form method="POST" action="{{ route('stocks.toggle', $menu) }}">
                                                @csrf
                                                <button type="submit">Nonaktifkan</button>
                                            </form>
                                        </div>
                                    @else
                                        <form method="POST" action="{{ route('stocks.toggle', $menu) }}">
                                            @csrf
                                            <button type="submit">Aktifkan pelacakan</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="mut">
                                    Belum ada menu yang cocok dengan filter ini.
                                    @if ($onlyTracked)
                                        Centang “Tampilkan menu tidak dilacak” untuk mengaktifkan pelacakan menu lain.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="tx-head">
                <h2 style="margin: 0;">Laporan stok harian</h2>

                <form method="GET" action="{{ route('stocks.index') }}" class="inline-form report-date-form">
                    @foreach (['tenant' => $tenantId, 'kategori' => $categoryId, 'q' => $search, 'habis' => $onlyOut ? 1 : null, 'menipis' => $onlyLow ? 1 : null, 'semua' => $onlyTracked ? null : 1] as $key => $value)
                        @if ($value !== null && $value !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <input
                        type="date"
                        name="tanggal"
                        value="{{ $date->toDateString() }}"
                        aria-label="Tanggal laporan stok"
                    >
                    <button type="submit">Lihat laporan</button>
                </form>
            </div>

            <p class="mut">
                {{ $date->locale('id')->translatedFormat('l, d F Y') }} · WIB.
                Qty Pagi adalah stok awal, Qty Sore adalah stok akhir. Keluar = barang terjual.
            </p>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Tenant</th>
                            <th>Barang</th>
                            <th class="num">Qty Pagi</th>
                            <th class="num">Masuk</th>
                            <th class="num">Keluar</th>
                            <th class="num">Penyesuaian</th>
                            <th class="num">Qty Sore</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($dailyReport as $row)
                            <tr>
                                <td class="mut">{{ $row['tenant_name'] }}</td>
                                <td>{{ $row['menu']->name }}</td>
                                <td class="num">{{ $row['opening'] }}</td>
                                <td class="num">{{ $row['in'] }}</td>
                                <td class="num">{{ $row['sold'] }}</td>
                                <td class="num">
                                    {{ $row['adjustment'] > 0 ? '+' : '' }}{{ $row['adjustment'] }}
                                </td>
                                <td class="num"><strong>{{ $row['closing'] }}</strong></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="mut">Belum ada menu untuk dilaporkan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <h2>Ringkasan mingguan</h2>
            <p class="mut">
                {{ $weeklyReport['start']->locale('id')->translatedFormat('d F') }}
                – {{ $weeklyReport['end']->locale('id')->translatedFormat('d F Y') }} · WIB
            </p>

            <div class="summary-grid">
                <div class="card summary">
                    <span>Masuk</span>
                    <strong>{{ $weeklyReport['in'] }}</strong>
                    <small>Initial + stok masuk</small>
                </div>
                <div class="card summary">
                    <span>Keluar</span>
                    <strong>{{ $weeklyReport['sold'] }}</strong>
                    <small>Barang terjual</small>
                </div>
                <div class="card summary">
                    <span>Penyesuaian</span>
                    <strong>{{ $weeklyReport['adjustment'] > 0 ? '+' : '' }}{{ $weeklyReport['adjustment'] }}</strong>
                    <small>Selisih opname</small>
                </div>
            </div>
        </section>
    </div>
@endsection
