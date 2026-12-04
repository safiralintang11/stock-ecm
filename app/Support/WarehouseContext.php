<?php

namespace App\Support;

use App\Models\Warehouse;
use Illuminate\Validation\ValidationException;

/**
 * Gudang aktif untuk request saat ini.
 *
 * - Admin/Gudang lokasi: selalu gudang miliknya.
 * - Super Admin: gudang yang dipilih di header (disimpan di session).
 * - null: tanpa filter (console/seeder) — query stok tidak dibatasi.
 * - NONE (0): user tanpa gudang — tidak melihat data apa pun & tidak bisa menulis.
 */
class WarehouseContext
{
    public const NONE = 0;

    protected ?int $id = null;

    protected ?Warehouse $warehouse = null;

    public function set(?int $id): void
    {
        $this->id = $id;
        $this->warehouse = null;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function isActive(): bool
    {
        return $this->id !== null;
    }

    public function warehouse(): ?Warehouse
    {
        if (! $this->id) {
            return null;
        }

        return $this->warehouse ??= Warehouse::find($this->id);
    }

    /**
     * Gudang untuk menulis data stok. Gagal jika user belum terhubung ke gudang.
     */
    public function requireId(): int
    {
        if (! $this->id) {
            throw ValidationException::withMessages([
                'warehouse' => 'Akun Anda belum terhubung ke gudang. Hubungi Super Admin.',
            ]);
        }

        return $this->id;
    }

    /**
     * Jalankan callback dengan gudang tertentu (seeder, proses latar belakang).
     */
    public function using(?int $id, callable $callback): mixed
    {
        $previous = $this->id;
        $this->set($id);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }
}
