<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;

class MenuController extends Controller
{
    /**
     * Tenant aktif beserta kategori aktif dan menu aktif miliknya.
     */
    public function index(): JsonResponse
    {
        $tenants = Tenant::query()
            ->active()
            ->with([
                'categories' => fn ($category) => $category
                    ->where('is_active', true)
                    ->orderBy('id'),
                'categories.menus' => fn ($menu) => $menu
                    ->where('is_active', true)
                    // Menu yang sudah berharga tampil lebih dulu; menu yang
                    // belum diisi harga diletakkan di bawah.
                    ->orderByRaw('CASE WHEN price IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('name'),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'tenants' => $tenants->map(fn (Tenant $tenant) => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'categories' => $tenant->categories->map(fn ($category) => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'menus' => $category->menus->map(fn ($menu) => [
                        'id' => $menu->id,
                        'category_id' => $menu->category_id,
                        'name' => $menu->name,
                        'price' => $menu->price,
                        'tenant_price' => $menu->tenant_price,
                        'track_stock' => $menu->track_stock,
                        'stock' => $menu->stock,
                    ])->values(),
                ])->values(),
            ])->values(),
        ]);
    }
}
