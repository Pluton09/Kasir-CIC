<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Catat perubahan penting (harga, stok, tenant) agar bisa ditelusuri.
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public static function log(
        string $action,
        string $description,
        ?Model $subject = null,
        array $changes = [],
    ): AuditLog {
        return AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'changes' => $changes === [] ? null : $changes,
        ]);
    }
}
