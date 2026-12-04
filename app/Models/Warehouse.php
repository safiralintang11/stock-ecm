<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    protected $fillable = [
        'code',
        'name',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    /**
     * Cari gudang dari kode (BALI/JKT/SBY) atau nama ("Gudang Bali" / "Bali").
     */
    public static function findByLabel(?string $label): ?self
    {
        $label = trim((string) $label);

        if ($label === '') {
            return null;
        }

        return static::query()
            ->where('code', strtoupper($label))
            ->orWhere('name', $label)
            ->orWhere('name', 'Gudang '.$label)
            ->first();
    }
}
