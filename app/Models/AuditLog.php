<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'user_id',
    'action',
    'subject_type',
    'subject_id',
    'description',
    'changes',
])]
class AuditLog extends Model
{
    public const ACTION_MENU_PRICE = 'menu.price';

    public const ACTION_STOCK_RESTOCK = 'stock.restock';

    public const ACTION_STOCK_OPNAME = 'stock.opname';

    public const ACTION_STOCK_TRACKING = 'stock.tracking';

    public const ACTION_TENANT_CREATE = 'tenant.create';

    public const ACTION_TENANT_UPDATE = 'tenant.update';

    public const ACTION_TENANT_STATUS = 'tenant.status';

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, string>
     */
    public static function actionLabels(): array
    {
        return [
            self::ACTION_MENU_PRICE => 'Harga menu',
            self::ACTION_STOCK_RESTOCK => 'Stok masuk',
            self::ACTION_STOCK_OPNAME => 'Opname stok',
            self::ACTION_STOCK_TRACKING => 'Pelacakan stok',
            self::ACTION_TENANT_CREATE => 'Tenant baru',
            self::ACTION_TENANT_UPDATE => 'Ubah tenant',
            self::ACTION_TENANT_STATUS => 'Status tenant',
        ];
    }

    public function actionLabel(): string
    {
        return self::actionLabels()[$this->action] ?? $this->action;
    }

    public function badgeClass(): string
    {
        return match ($this->action) {
            self::ACTION_STOCK_RESTOCK, self::ACTION_TENANT_CREATE => 'on',
            self::ACTION_MENU_PRICE, self::ACTION_STOCK_OPNAME, self::ACTION_TENANT_UPDATE => 'warn',
            default => '',
        };
    }
}
