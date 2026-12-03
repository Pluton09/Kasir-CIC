<?php

namespace App\Http\Controllers;

use App\Http\Requests\OpnameStockRequest;
use App\Http\Requests\RestockStockRequest;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Menu;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockController extends Controller
{
    /**
     * Ambang "menipis" dalam satuan unit. Ubah di sini bila batas berubah.
     */
    public const LOW_STOCK_THRESHOLD = 5;

    public function index(Request $request): View
    {
        $onlyTracked = ! $request->boolean('semua');
        $menus = $this->filteredMenus($request, $onlyTracked);
        $date = $this->resolveDate($request->query('tanggal'));

        $tenantId = $request->integer('tenant') ?: null;

        return view('stocks.index', [
            'menus' => $menus,
            'tenants' => Tenant::query()->orderBy('sort_order')->orderBy('id')->get(),
            'categories' => Category::query()
                ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))
                ->orderBy('name')
                ->get(),
            'onlyTracked' => $onlyTracked,
            'tenantId' => $tenantId,
            'categoryId' => $request->integer('kategori') ?: null,
            'search' => trim((string) $request->query('q', '')),
            'onlyOut' => $request->boolean('habis'),
            'onlyLow' => $request->boolean('menipis'),
            'lowStockThreshold' => self::LOW_STOCK_THRESHOLD,
            'trackedCount' => Menu::query()->where('track_stock', true)->count(),
            'outOfStockCount' => Menu::query()->where('track_stock', true)->where('stock', '<=', 0)->count(),
            'lowStockCount' => Menu::query()
                ->where('track_stock', true)
                ->where('stock', '>', 0)
                ->where('stock', '<=', self::LOW_STOCK_THRESHOLD)
                ->count(),
            'date' => $date,
            'dailyReport' => $this->dailyReport($menus, $date),
            'weeklyReport' => $this->weeklyReport($menus, $date),
        ]);
    }

    public function restock(RestockStockRequest $request, Menu $menu): RedirectResponse
    {
        $quantity = $request->integer('quantity');
        $note = $request->filled('note') ? (string) $request->input('note') : null;

        $newStock = DB::transaction(function () use ($menu, $request, $quantity, $note) {
            $locked = $this->lockTrackedMenu($menu);

            $oldStock = $locked->stock;
            $newStock = $oldStock + $quantity;

            $locked->update(['stock' => $newStock]);

            StockMovement::create([
                'menu_id' => $locked->id,
                'type' => StockMovement::TYPE_RESTOCK,
                'quantity' => $quantity,
                'balance_after' => $newStock,
                'user_id' => $request->user()->id,
                'note' => $note,
            ]);

            AuditLogger::log(
                AuditLog::ACTION_STOCK_RESTOCK,
                'Stok "'.$locked->name.'" ditambah '.$quantity.' ('.$oldStock.' → '.$newStock.').',
                $locked,
                ['stock' => ['old' => $oldStock, 'new' => $newStock]],
            );

            return $newStock;
        });

        return back()->with(
            'success',
            'Stok "'.$menu->name.'" ditambah '.$quantity.' menjadi '.$newStock.'.',
        );
    }

    public function opname(OpnameStockRequest $request, Menu $menu): RedirectResponse
    {
        $newStock = $request->integer('stock');
        $note = (string) $request->input('note');

        [$oldStock, $difference] = DB::transaction(function () use ($menu, $request, $newStock, $note) {
            $locked = $this->lockTrackedMenu($menu);

            $oldStock = $locked->stock;
            $difference = $newStock - $oldStock;

            $locked->update(['stock' => $newStock]);

            // Opname tanpa perubahan tidak perlu movement, karena tidak ada
            // stok yang berubah.
            if ($difference !== 0) {
                StockMovement::create([
                    'menu_id' => $locked->id,
                    'type' => StockMovement::TYPE_ADJUSTMENT,
                    'quantity' => $difference,
                    'balance_after' => $newStock,
                    'user_id' => $request->user()->id,
                    'note' => $note,
                ]);

                AuditLogger::log(
                    AuditLog::ACTION_STOCK_OPNAME,
                    'Stok "'.$locked->name.'" diopname dari '.$oldStock.' menjadi '.$newStock
                        .' (selisih '.($difference > 0 ? '+' : '').$difference.').',
                    $locked,
                    ['stock' => ['old' => $oldStock, 'new' => $newStock]],
                );
            }

            return [$oldStock, $difference];
        });

        $message = $difference === 0
            ? 'Stok "'.$menu->name.'" tetap '.$newStock.'.'
            : 'Stok "'.$menu->name.'" disesuaikan dari '.$oldStock.' menjadi '.$newStock
                .' (selisih '.($difference > 0 ? '+' : '').$difference.').';

        return back()->with('success', $message);
    }

    public function toggle(Request $request, Menu $menu): RedirectResponse
    {
        $enabled = DB::transaction(function () use ($menu, $request) {
            $locked = Menu::query()->lockForUpdate()->findOrFail($menu->id);

            $wasTracked = $locked->track_stock;

            if ($wasTracked) {
                $locked->update(['track_stock' => false]);

                AuditLogger::log(
                    AuditLog::ACTION_STOCK_TRACKING,
                    'Pelacakan stok "'.$locked->name.'" dinonaktifkan.',
                    $locked,
                    ['track_stock' => ['old' => true, 'new' => false]],
                );

                return false;
            }

            $locked->update(['track_stock' => true]);

            // Catat baseline agar total movement tetap sama dengan stok saat
            // pelacakan dimulai. Saat pertama diaktifkan, nilainya sama dengan
            // stok menu saat itu.
            $recorded = (int) $locked->stockMovements()->sum('quantity');
            $difference = $locked->stock - $recorded;
            $hasMovements = $locked->stockMovements()->exists();

            if ($difference !== 0 || ! $hasMovements) {
                StockMovement::create([
                    'menu_id' => $locked->id,
                    'type' => StockMovement::TYPE_INITIAL,
                    'quantity' => $difference,
                    'balance_after' => $locked->stock,
                    'user_id' => $request->user()->id,
                    'note' => 'Pelacakan stok diaktifkan',
                ]);
            }

            AuditLogger::log(
                AuditLog::ACTION_STOCK_TRACKING,
                'Pelacakan stok "'.$locked->name.'" diaktifkan.',
                $locked,
                ['track_stock' => ['old' => false, 'new' => true]],
            );

            return true;
        });

        return back()->with(
            'success',
            'Pelacakan stok "'.$menu->name.'" '.($enabled ? 'diaktifkan' : 'dinonaktifkan').'.',
        );
    }

    private function lockTrackedMenu(Menu $menu): Menu
    {
        $locked = Menu::query()->lockForUpdate()->findOrFail($menu->id);

        if (! $locked->track_stock) {
            throw ValidationException::withMessages([
                'stock' => 'Aktifkan pelacakan stok menu ini terlebih dahulu.',
            ]);
        }

        return $locked;
    }

    /**
     * @return Collection<int, Menu>
     */
    private function filteredMenus(Request $request, bool $onlyTracked): Collection
    {
        $tenantId = $request->integer('tenant') ?: null;
        $categoryId = $request->integer('kategori') ?: null;
        $search = trim((string) $request->query('q', ''));

        return Menu::query()
            ->with(['category.tenant'])
            ->when($onlyTracked, fn ($query) => $query->where('track_stock', true))
            ->when($tenantId, fn ($query) => $query->whereHas(
                'category',
                fn ($category) => $category->where('tenant_id', $tenantId),
            ))
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($request->boolean('habis'), fn ($query) => $query->where('stock', '<=', 0))
            ->when($request->boolean('menipis'), fn ($query) => $query->where('stock', '<=', self::LOW_STOCK_THRESHOLD))
            ->get()
            ->sort(function (Menu $a, Menu $b) {
                return [
                    (int) ($a->category->tenant?->sort_order ?? PHP_INT_MAX),
                    $a->category_id,
                    $a->name,
                ] <=> [
                    (int) ($b->category->tenant?->sort_order ?? PHP_INT_MAX),
                    $b->category_id,
                    $b->name,
                ];
            })
            ->values();
    }

    /**
     * @param  Collection<int, Menu>  $menus
     * @return Collection<int, array<string, mixed>>
     */
    private function dailyReport(Collection $menus, Carbon $date): Collection
    {
        $menuIds = $menus->pluck('id');

        if ($menuIds->isEmpty()) {
            return collect();
        }

        $start = $date->copy()->startOfDay();
        $end = $date->copy()->endOfDay();

        // Stok awal = total seluruh movement sebelum tanggal laporan.
        $opening = StockMovement::query()
            ->whereIn('menu_id', $menuIds)
            ->where('created_at', '<', $start)
            ->selectRaw('menu_id, COALESCE(SUM(quantity), 0) as qty')
            ->groupBy('menu_id')
            ->pluck('qty', 'menu_id');

        $dayMovements = StockMovement::query()
            ->whereIn('menu_id', $menuIds)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('menu_id, type, COALESCE(SUM(quantity), 0) as qty')
            ->groupBy('menu_id', 'type')
            ->get()
            ->groupBy('menu_id');

        return $menus->map(function (Menu $menu) use ($opening, $dayMovements) {
            $byType = $dayMovements->get($menu->id, collect())->keyBy('type');

            $in = (int) ($byType->get(StockMovement::TYPE_INITIAL)?->qty ?? 0)
                + (int) ($byType->get(StockMovement::TYPE_RESTOCK)?->qty ?? 0);
            $sold = -1 * (int) ($byType->get(StockMovement::TYPE_SALE)?->qty ?? 0);
            $adjustment = (int) ($byType->get(StockMovement::TYPE_ADJUSTMENT)?->qty ?? 0);
            $openingQty = (int) ($opening[$menu->id] ?? 0);

            return [
                'menu' => $menu,
                'tenant_name' => $menu->category->tenant?->name ?? '-',
                'category_name' => $menu->category->name,
                'opening' => $openingQty,
                'in' => $in,
                'sold' => $sold,
                'adjustment' => $adjustment,
                'closing' => $openingQty + $in - $sold + $adjustment,
                'current' => $menu->stock,
            ];
        })->values();
    }

    /**
     * @param  Collection<int, Menu>  $menus
     * @return array<string, mixed>
     */
    private function weeklyReport(Collection $menus, Carbon $date): array
    {
        $start = $date->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $end = $date->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();
        $menuIds = $menus->pluck('id');

        $totals = $menuIds->isEmpty()
            ? collect()
            : StockMovement::query()
                ->whereIn('menu_id', $menuIds)
                ->whereBetween('created_at', [$start, $end])
                ->selectRaw('type, COALESCE(SUM(quantity), 0) as qty')
                ->groupBy('type')
                ->pluck('qty', 'type');

        return [
            'start' => $start,
            'end' => $end,
            'in' => (int) ($totals[StockMovement::TYPE_INITIAL] ?? 0)
                + (int) ($totals[StockMovement::TYPE_RESTOCK] ?? 0),
            'sold' => -1 * (int) ($totals[StockMovement::TYPE_SALE] ?? 0),
            'adjustment' => (int) ($totals[StockMovement::TYPE_ADJUSTMENT] ?? 0),
        ];
    }

    private function resolveDate(mixed $value): Carbon
    {
        if (is_string($value) && $value !== '' && Carbon::hasFormat($value, 'Y-m-d')) {
            return Carbon::createFromFormat('Y-m-d', $value, 'Asia/Jakarta')->startOfDay();
        }

        return now('Asia/Jakarta')->startOfDay();
    }
}
