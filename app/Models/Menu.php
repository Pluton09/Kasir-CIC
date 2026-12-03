<?php

namespace App\Models;

use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['category_id', 'name', 'price', 'tenant_price', 'is_active', 'track_stock', 'stock'])]
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'tenant_price' => 'integer',
            'is_active' => 'boolean',
            'track_stock' => 'boolean',
            'stock' => 'integer',
        ];
    }

    /**
     * Harga jual kasir dari harga tenant + margin tenant. Dibulatkan ke atas
     * ke kelipatan Rp 500 agar hasilnya mudah dibayar tunai.
     */
    public static function priceFromTenantPrice(int $tenantPrice, int $marginPercent): int
    {
        $marginPercent = max(0, $marginPercent);
        $raw = $tenantPrice * (100 + $marginPercent) / 100;

        return (int) (ceil($raw / 500) * 500);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Menu yang boleh dipesan: menunya aktif, kategorinya aktif,
     * dan tenant pemilik kategori juga aktif.
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereHas('category', fn (Builder $category) => $category
                ->where('is_active', true)
                ->whereHas('tenant', fn (Builder $tenant) => $tenant->where('is_active', true)));
    }
}
