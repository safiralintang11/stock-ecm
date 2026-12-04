<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetWarehouseContext;
use App\Models\Warehouse;
use Illuminate\Http\Request;

class WarehouseSwitchController extends Controller
{
    /**
     * Super Admin memilih gudang aktif (Bali / Jakarta / Surabaya).
     */
    public function __invoke(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat berpindah gudang.');

        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
        ]);

        $request->session()->put(SetWarehouseContext::SESSION_KEY, (int) $data['warehouse_id']);

        $name = Warehouse::whereKey($data['warehouse_id'])->value('name');

        return back()->with('success', "Sekarang mengelola {$name}.");
    }
}
