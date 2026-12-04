<?php

namespace App\Http\Controllers;

use App\Exports\Templates\UsersTemplate;
use App\Exports\UsersExport;
use App\Http\Controllers\Concerns\HandlesExcelImport;
use App\Http\Requests\UserRequest;
use App\Imports\UsersImport;
use App\Models\User;
use App\Services\Stock\StockEngine;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class UserController extends Controller
{
    use HandlesExcelImport;

    public function __construct(protected StockEngine $engine)
    {
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $warehouseId = trim((string) $request->input('warehouse_id', ''));
        $actor = $request->user();

        $users = User::query()
            ->with('warehouse:id,code,name')
            ->visibleTo($actor)
            ->when($actor->isSuperAdmin() && $warehouseId !== '', fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'role_label' => $u->roleLabel(),
                'warehouse_id' => $u->warehouse_id,
                'warehouse' => $u->warehouse?->name,
                'is_active' => $u->is_active,
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => ['search' => $search, 'warehouse_id' => $warehouseId],
        ]);
    }

    public function store(UserRequest $request)
    {
        $data = $request->validated();
        $user = User::create($data);

        $this->engine->writeAudit('Create User', 'Users', null, null, $this->auditData($user));

        return redirect()->route('users.index')->with('success', 'User berhasil ditambahkan.');
    }

    public function update(UserRequest $request, User $user)
    {
        $before = $this->auditData($user);

        $data = $request->validated();
        if (empty($data['password'])) {
            unset($data['password']);
        }

        if ($user->isSuperAdmin() && ($data['role'] ?? null) !== User::ROLE_SUPER_ADMIN && $this->superAdminCount() <= 1) {
            return back()->with('error', 'Minimal harus ada satu Super Admin.');
        }

        $user->update($data);

        $this->engine->writeAudit('Update User', 'Users', null, $before, $this->auditData($user->fresh()));

        return redirect()->route('users.index')->with('success', 'User berhasil diperbarui.');
    }

    public function destroy(Request $request, User $user)
    {
        abort_unless($request->user()->canManageUser($user), 403, 'Anda tidak dapat mengelola user dari gudang lain.');

        if ($user->id === auth()->id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        if ($user->isSuperAdmin() && $this->superAdminCount() <= 1) {
            return back()->with('error', 'Minimal harus ada satu Super Admin.');
        }

        $before = $this->auditData($user);
        $user->delete();

        $this->engine->writeAudit('Delete User', 'Users', null, $before, null);

        return redirect()->route('users.index')->with('success', 'User berhasil dihapus.');
    }

    protected function superAdminCount(): int
    {
        return User::where('role', User::ROLE_SUPER_ADMIN)->count();
    }

    protected function auditData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->roleLabel(),
            'is_active' => (bool) $user->is_active,
        ];
    }

    public function export(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        return Excel::download(
            new UsersExport($search, $request->user()),
            'users-'.now()->format('Ymd-His').'.xlsx'
        );
    }

    public function template()
    {
        return Excel::download(new UsersTemplate(), 'template-users.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv']]);

        $import = new UsersImport($request->user());
        $error = $this->importFile($import, $request->file('file'));

        if ($error) {
            return redirect()->back()->with('error', $error);
        }

        return $this->importRedirect($import, "Import user selesai: {$import->successCount} user baru dibuat.");
    }
}