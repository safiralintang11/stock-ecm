<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'warehouse_id',
        'is_active',
    ];

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_GUDANG = 'gudang';

    public const ROLES = [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN, self::ROLE_GUDANG];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /**
     * Admin = Super Admin atau Admin lokasi (akses menu administrasi).
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN], true);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * User yang terlihat di menu Users: Super Admin semua, Admin lokasi hanya gudangnya.
     */
    public function scopeVisibleTo($query, User $actor)
    {
        if ($actor->isSuperAdmin()) {
            return $query;
        }

        return $query->where('warehouse_id', $actor->warehouse_id ?? 0)
            ->where('role', '!=', self::ROLE_SUPER_ADMIN);
    }

    /**
     * Label tampilan, mis. "Super Admin", "Admin Bali", "Gudang Surabaya".
     */
    public function roleLabel(): string
    {
        if ($this->isSuperAdmin()) {
            return 'Super Admin';
        }

        $place = $this->warehouse ? preg_replace('/^Gudang\s+/i', '', $this->warehouse->name) : '-';

        return ($this->role === self::ROLE_ADMIN ? 'Admin ' : 'Gudang ').$place;
    }

    /**
     * Apakah user ini boleh mengelola user lain (Super Admin: semua kecuali dirinya
     * tetap dicek di controller; Admin lokasi: hanya admin/gudang di gudangnya).
     */
    public function canManageUser(User $other): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->role === self::ROLE_ADMIN
            && ! $other->isSuperAdmin()
            && $other->warehouse_id !== null
            && $other->warehouse_id === $this->warehouse_id;
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class);
    }

    public function stockHistories()
    {
        return $this->hasMany(StockHistory::class);
    }
}
