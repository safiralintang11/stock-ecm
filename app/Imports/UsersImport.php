<?php

namespace App\Imports;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UsersImport extends BaseImport
{
    protected function processRow(mixed $row): void
    {
        $name = $this->strCell($row, 'nama');
        $email = $this->strCell($row, 'email');
        $password = $this->strCell($row, 'password') ?? 'password';
        $role = strtolower($this->strCell($row, 'role') ?? User::ROLE_GUDANG);
        $role = str_replace([' ', '-'], '_', $role);

        $aktif = strtolower((string) $this->cell($row, 'aktif'));
        $isActive = in_array($aktif, ['1', 'true', 'yes', 'ya', 'aktif', 'active']);

        if (! in_array($aktif, ['1', '0', 'true', 'false', 'yes', 'no', 'ya', 'tidak', 'aktif', 'nonaktif', 'active', 'inactive'])) {
            throw ValidationException::withMessages(['aktif' => 'Kolom Aktif harus diisi 1 (aktif) atau 0 (nonaktif).']);
        }

        $roles = $this->user->isSuperAdmin() ? User::ROLES : [User::ROLE_ADMIN, User::ROLE_GUDANG];

        Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => $role,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in($roles)],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.min' => 'Password minimal 8 karakter.',
            'role.in' => 'Role harus '.implode(' / ', $roles).'.',
        ])->validate();

        $warehouseId = $this->resolveWarehouse($row, $role);

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'warehouse_id' => $warehouseId,
            'is_active' => $isActive,
        ]);
    }

    /**
     * Super Admin: tanpa gudang. Admin lokasi: selalu gudangnya sendiri.
     * Super Admin mengimpor admin/gudang: kolom "Gudang" (BALI / JKT / SBY) wajib.
     */
    protected function resolveWarehouse(mixed $row, string $role): ?int
    {
        if ($role === User::ROLE_SUPER_ADMIN) {
            return null;
        }

        if (! $this->user->isSuperAdmin()) {
            return $this->user->warehouse_id;
        }

        $label = $this->strCell($row, 'gudang');
        $warehouse = Warehouse::findByLabel($label);

        if (! $warehouse) {
            throw ValidationException::withMessages([
                'gudang' => $label
                    ? "Gudang '{$label}' tidak ditemukan. Gunakan BALI, JKT, atau SBY."
                    : 'Kolom Gudang wajib diisi untuk role admin/gudang (BALI, JKT, atau SBY).',
            ]);
        }

        return $warehouse->id;
    }
}
