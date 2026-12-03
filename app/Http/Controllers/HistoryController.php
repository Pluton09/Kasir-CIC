<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\View\View;

class HistoryController extends Controller
{
    /**
     * Riwayat hari ini (WIB) beserta total penjualan per tenant.
     */
    public function index(): View
    {
        $now = now('Asia/Jakarta');
        $today = $now->toDateString();

        $transactions = Transaction::query()
            ->with(['items' => fn ($query) => $query->orderBy('id')])
            ->whereDate('created_at', $today)
            ->orderByDesc('id')
            ->get();

        $tenantTotals = TransactionItem::query()
            ->whereDate('created_at', $today)
            ->selectRaw('tenant_id, MAX(tenant_name) as tenant_name, SUM(qty) as qty, SUM(subtotal) as total, SUM(COALESCE(tenant_price, price) * qty) as tenant_total')
            ->groupBy('tenant_id')
            ->get();

        // Label dan urutan memakai data tenant saat ini. Snapshot nama pada
        // item tetap dipakai untuk menampilkan nama lama.
        $tenants = Tenant::query()
            ->whereIn('id', $tenantTotals->pluck('tenant_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $tenantTotals = $tenantTotals
            ->each(function ($row) use ($tenants) {
                $tenant = $row->tenant_id !== null ? $tenants->get($row->tenant_id) : null;

                $row->is_own_business = (bool) ($tenant?->is_own_business ?? false);
                $row->sort_order = (int) ($tenant?->sort_order ?? PHP_INT_MAX);
                $row->tenant_total = (int) $row->tenant_total;
                $row->margin = (int) $row->total - $row->tenant_total;
            })
            ->sort(function ($a, $b) {
                if ($a->is_own_business !== $b->is_own_business) {
                    return $a->is_own_business ? -1 : 1;
                }

                if ($a->sort_order !== $b->sort_order) {
                    return $a->sort_order <=> $b->sort_order;
                }

                return $b->total <=> $a->total;
            })
            ->values();

        return view('history.index', [
            'transactions' => $transactions,
            'tenantTotals' => $tenantTotals,
            'grandTotal' => $transactions->sum('total'),
            'grandTenantTotal' => $tenantTotals->sum('tenant_total'),
            'grandMargin' => $tenantTotals->sum('margin'),
            'today' => $now,
        ]);
    }
}
