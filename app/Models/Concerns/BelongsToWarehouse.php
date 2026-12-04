<?php

namespace App\Models\Concerns;

use App\Models\Warehouse;
use App\Support\WarehouseContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data stok per gudang:
 * - setiap query otomatis difilter ke gudang aktif (WarehouseContext),
 * - setiap record baru otomatis diisi warehouse_id gudang aktif.
 * Pakai withoutGlobalScope('warehouse') hanya untuk pengecekan lintas gudang.
 */
trait BelongsToWarehouse
{
    public static function bootBelongsToWarehouse(): void
    {
        static::addGlobalScope('warehouse', function (Builder $query) {
            $context = app(WarehouseContext::class);

            if ($context->isActive()) {
                $query->where($query->getModel()->qualifyColumn('warehouse_id'), $context->id());
            }
        });

        static::creating(function ($model) {
            if (empty($model->warehouse_id)) {
                $model->warehouse_id = app(WarehouseContext::class)->requireId();
            }
        });
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}
