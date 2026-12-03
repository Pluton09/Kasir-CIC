<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMenuPriceRequest;
use App\Models\AuditLog;
use App\Models\Menu;
use App\Models\Tenant;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MenuManagementController extends Controller
{
    /**
     * Daftar menu per tenant dengan isian harga inline.
     */
    public function index(Request $request): View
    {
        $onlyUnpriced = $request->boolean('kosong');

        $tenants = Tenant::query()
            ->with([
                'categories' => fn ($query) => $query->orderBy('id'),
                'categories.menus' => function ($query) use ($onlyUnpriced) {
                    $query->orderByRaw('CASE WHEN price IS NULL THEN 1 ELSE 0 END')
                        ->orderBy('name');

                    if ($onlyUnpriced) {
                        $query->whereNull('price');
                    }
                },
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->each(function (Tenant $tenant) {
                $tenant->categories = $tenant->categories
                    ->filter(fn ($category) => $category->menus->isNotEmpty())
                    ->values();
            })
            ->filter(fn (Tenant $tenant) => $tenant->categories->isNotEmpty())
            ->values();

        return view('menus.index', [
            'tenants' => $tenants,
            'onlyUnpriced' => $onlyUnpriced,
            'totalMenus' => Menu::count(),
            'unpricedCount' => Menu::whereNull('price')->count(),
        ]);
    }

    public function updatePrice(UpdateMenuPriceRequest $request, Menu $menu): RedirectResponse
    {
        $oldTenantPrice = $menu->tenant_price;
        $oldPrice = $menu->price;

        $tenantPrice = $request->filled('tenant_price')
            ? $request->integer('tenant_price')
            : null;

        $price = $request->filled('price')
            ? $request->integer('price')
            : null;

        // Harga kasir boleh dikosongkan. Server lalu menghitungnya dari harga
        // tenant + margin tenant, dibulatkan ke atas ke kelipatan Rp 500.
        if ($price === null && $tenantPrice !== null) {
            $menu->loadMissing('category.tenant');
            $margin = (int) ($menu->category?->tenant?->margin_percent ?? 25);

            $price = Menu::priceFromTenantPrice($tenantPrice, $margin);
        }

        DB::transaction(function () use ($menu, $tenantPrice, $price, $oldTenantPrice, $oldPrice) {
            $menu->update([
                'tenant_price' => $tenantPrice,
                'price' => $price,
            ]);

            $changes = [];

            if ($oldTenantPrice !== $tenantPrice) {
                $changes['tenant_price'] = ['old' => $oldTenantPrice, 'new' => $tenantPrice];
            }

            if ($oldPrice !== $price) {
                $changes['price'] = ['old' => $oldPrice, 'new' => $price];
            }

            if ($changes !== []) {
                AuditLogger::log(
                    AuditLog::ACTION_MENU_PRICE,
                    'Harga "'.$menu->name.'" diperbarui.',
                    $menu,
                    $changes,
                );
            }
        });

        return back()->with('success', 'Harga "'.$menu->name.'" disimpan.');
    }
}
