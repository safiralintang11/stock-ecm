<?php

namespace App\Http\Middleware;

use App\Models\StockHistory;
use App\Models\Warehouse;
use App\Support\WarehouseContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan gudang aktif untuk request:
 * - Admin/Gudang lokasi → gudang miliknya (tidak bisa diganti).
 * - Super Admin → gudang pilihan di header (session), default gudang dengan aktivitas terakhir.
 */
class SetWarehouseContext
{
    public const SESSION_KEY = 'active_warehouse_id';

    public function __construct(protected WarehouseContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            $this->context->set(null);

            return $next($request);
        }

        if (! $user->isSuperAdmin()) {
            $this->context->set($user->warehouse_id ?: WarehouseContext::NONE);

            return $next($request);
        }

        $selected = (int) $request->session()->get(self::SESSION_KEY);

        if (! $selected || ! Warehouse::whereKey($selected)->exists()) {
            $selected = $this->defaultWarehouseId();
            $request->session()->put(self::SESSION_KEY, $selected);
        }

        $this->context->set($selected ?: WarehouseContext::NONE);

        return $next($request);
    }

    protected function defaultWarehouseId(): int
    {
        $latest = StockHistory::withoutGlobalScope('warehouse')->orderByDesc('id')->value('warehouse_id');

        return (int) ($latest ?: Warehouse::orderBy('id')->value('id'));
    }
}
