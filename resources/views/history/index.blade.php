@extends('layouts.app')

@section('title', 'Riwayat Hari Ini')

@section('content')
    <div class="page">
        <div class="page-head">
            <h1>Riwayat Hari Ini</h1>
            <p>{{ $today->locale('id')->translatedFormat('l, d F Y') }} · WIB</p>
        </div>

        <div class="summary-grid">
            @forelse ($tenantTotals as $row)
                <div class="card summary">
                    <span class="summary-tenant">
                        {{ $row->tenant_name ?: 'Tanpa tenant' }}
                        @if ($row->tenant_id)
                            <span class="badge {{ $row->is_own_business ? 'on' : '' }}">
                                {{ $row->is_own_business ? 'milik pengelola' : 'mitra' }}
                            </span>
                        @endif
                    </span>
                    <strong><x-rupiah :value="$row->total" /></strong>
                    <small>{{ (int) $row->qty }} item terjual</small>
                    <small>Modal tenant <x-rupiah :value="$row->tenant_total" /> · Margin <x-rupiah :value="$row->margin" /></small>
                </div>
            @empty
                <div class="card summary">
                    <span>Belum ada penjualan</span>
                    <strong>Rp 0</strong>
                    <small>Hari ini</small>
                </div>
            @endforelse

            <div class="card summary grand">
                <span>Total hari ini</span>
                <strong><x-rupiah :value="$grandTotal" /></strong>
                <small>{{ $transactions->count() }} transaksi</small>
                <small>Modal tenant <x-rupiah :value="$grandTenantTotal" /> · Margin <x-rupiah :value="$grandMargin" /></small>
            </div>
        </div>

        @forelse ($transactions as $transaction)
            <section class="panel">
                <div class="tx-head">
                    <strong>{{ $transaction->code }}</strong>
                    <span>{{ $transaction->created_at->format('H:i') }} WIB</span>
                </div>

                <div class="tx-meta">
                    <span>{{ $transaction->payment_method }}</span>
                    @if ($transaction->table_no)
                        <span>Meja {{ $transaction->table_no }}</span>
                    @endif
                    @if ($transaction->customer_name)
                        <span>{{ $transaction->customer_name }}</span>
                    @endif
                    @if ($transaction->note)
                        <span>Catatan: {{ $transaction->note }}</span>
                    @endif
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Tenant</th>
                                <th>Menu</th>
                                <th class="num">Harga tenant</th>
                                <th class="num">Harga kasir</th>
                                <th class="num">Qty</th>
                                <th class="num">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($transaction->items as $item)
                                <tr>
                                    <td class="tenant-name">{{ $item->tenant_name ?: 'Tanpa tenant' }}</td>
                                    <td>{{ $item->menu_name }}</td>
                                    <td class="num">
                                        @if ($item->tenant_price !== null)
                                            <x-rupiah :value="$item->tenant_price" />
                                        @else
                                            <span class="mut">—</span>
                                        @endif
                                    </td>
                                    <td class="num"><x-rupiah :value="$item->price" /></td>
                                    <td class="num">{{ $item->qty }}</td>
                                    <td class="num"><x-rupiah :value="$item->subtotal" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @php
                    $tenantCost = $transaction->items->sum(
                        fn ($item) => ($item->tenant_price ?? $item->price) * $item->qty
                    );
                    $margin = $transaction->total - $tenantCost;
                @endphp

                <div class="tx-foot">
                    <span>Diterima <x-rupiah :value="$transaction->paid_amount" /></span>
                    <span>Kembalian <x-rupiah :value="$transaction->change_amount" /></span>
                    <span>Modal tenant <x-rupiah :value="$tenantCost" /></span>
                    <span>Margin <x-rupiah :value="$margin" /></span>
                    <strong>Total <x-rupiah :value="$transaction->total" /></strong>
                </div>
            </section>
        @empty
            <p class="empty">Belum ada transaksi hari ini.</p>
        @endforelse
    </div>
@endsection
