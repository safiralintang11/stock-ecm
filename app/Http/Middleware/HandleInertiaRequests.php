<?php

namespace App\Http\Middleware;

use App\Models\Warehouse;
use App\Support\WarehouseContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $current = app(WarehouseContext::class)->warehouse();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'role_label' => $user->roleLabel(),
                    'warehouse_id' => $user->warehouse_id,
                    'is_admin' => $user->isAdmin(),
                    'is_super_admin' => $user->isSuperAdmin(),
                ] : null,
            ],
            // Gudang aktif + daftar gudang (untuk pemilih gudang Super Admin & form user)
            'warehouse' => $current ? ['id' => $current->id, 'code' => $current->code, 'name' => $current->name] : null,
            'warehouses' => fn () => $user ? Warehouse::orderBy('id')->get(['id', 'code', 'name']) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'import_failures' => fn () => $request->session()->get('import_failures', []),
            ],
        ];
    }
}
