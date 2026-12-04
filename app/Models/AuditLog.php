<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'warehouse_id',
        'action',
        'module',
        'sku',
        'before',
        'after',
        'reason',
        'ip_address',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Audit log yang boleh dilihat user: Super Admin semua (opsional filter gudang),
     * Admin lokasi hanya gudangnya.
     */
    public function scopeVisibleTo($query, User $user, ?string $warehouseFilter = null)
    {
        if (! $user->isSuperAdmin()) {
            return $query->where('warehouse_id', $user->warehouse_id ?? 0);
        }

        return $query->when($warehouseFilter !== null && $warehouseFilter !== '', fn ($q) => $q->where('warehouse_id', $warehouseFilter));
    }
}
