@extends('layouts.app')

@section('title', 'Log Audit')

@section('content')
    @php
        $fieldLabels = [
            'price' => 'Harga jual',
            'tenant_price' => 'Harga tenant',
            'stock' => 'Stok',
            'quantity' => 'Jumlah',
            'track_stock' => 'Pelacakan stok',
            'is_active' => 'Status aktif',
            'name' => 'Nama',
            'sort_order' => 'Urutan',
            'margin_percent' => 'Margin',
        ];

        $formatValue = function (string $field, mixed $value): string {
            if ($value === null) {
                return '—';
            }

            if (in_array($field, ['price', 'tenant_price'], true)) {
                return 'Rp '.number_format((int) $value, 0, ',', '.');
            }

            if ($field === 'margin_percent') {
                return $value.'%';
            }

            if (is_bool($value)) {
                return $value ? 'Ya' : 'Tidak';
            }

            return (string) $value;
        };
    @endphp

    <div class="page">
        <div class="page-head">
            <h1>Log Audit</h1>
            <p>Catatan perubahan harga, stok, dan tenant. Data lama tidak bisa diubah dari halaman ini.</p>
        </div>

        <section class="panel">
            <h2>Filter</h2>

            <form method="GET" action="{{ route('audit.index') }}" class="stock-filter">
                <label>
                    Jenis
                    <select name="aksi">
                        <option value="">Semua jenis</option>
                        @foreach ($actions as $value => $label)
                            <option value="{{ $value }}" @selected($action === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Cari keterangan
                    <input type="search" name="q" value="{{ $search }}" placeholder="Nama menu, tenant, atau keterangan">
                </label>

                <label>
                    Dari tanggal
                    <input type="date" name="dari" value="{{ $from }}">
                </label>

                <label>
                    Sampai tanggal
                    <input type="date" name="sampai" value="{{ $to }}">
                </label>

                <div class="stock-filter-actions">
                    <button type="submit" class="pri" style="width: auto;">Terapkan</button>
                    <a href="{{ route('audit.index') }}" class="chip">Reset</a>
                </div>
            </form>
        </section>

        <section class="panel">
            <div class="tx-head">
                <h2 style="margin: 0;">Riwayat perubahan</h2>
                <span>{{ $logs->total() }} catatan</span>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Jenis</th>
                            <th>Keterangan</th>
                            <th>Perubahan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td class="nowrap">
                                    {{ $log->created_at?->locale('id')->translatedFormat('d M Y, H:i') ?? '-' }}
                                    <small class="mut">WIB</small>
                                </td>
                                <td>{{ $log->user?->name ?? 'Sistem' }}</td>
                                <td>
                                    <span class="badge {{ $log->badgeClass() }}">{{ $log->actionLabel() }}</span>
                                </td>
                                <td>{{ $log->description }}</td>
                                <td>
                                    @if (! empty($log->changes))
                                        <ul class="audit-changes">
                                            @foreach ($log->changes as $field => $change)
                                                <li>
                                                    <span>{{ $fieldLabels[$field] ?? $field }}</span>
                                                    <s>{{ $formatValue($field, $change['old'] ?? null) }}</s>
                                                    <b>{{ $formatValue($field, $change['new'] ?? null) }}</b>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <span class="mut">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="mut">Belum ada catatan audit yang cocok dengan filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $logs->links('pagination.simple') }}
        </section>
    </div>
@endsection
