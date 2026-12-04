<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $wh = Warehouse::pluck('id', 'code');

        // [email, nama, role, kode gudang]
        $accounts = [
            ['monica@stockecm.test', 'Monica', User::ROLE_SUPER_ADMIN, null],
            ['admin.bali@stockecm.test', 'Admin Bali', User::ROLE_ADMIN, 'BALI'],
            ['admin.jakarta@stockecm.test', 'Admin Jakarta', User::ROLE_ADMIN, 'JKT'],
            ['admin.surabaya@stockecm.test', 'Admin Surabaya', User::ROLE_ADMIN, 'SBY'],
            ['gudang.bali@stockecm.test', 'Gudang Bali', User::ROLE_GUDANG, 'BALI'],
            ['gudang.jakarta@stockecm.test', 'Gudang Jakarta', User::ROLE_GUDANG, 'JKT'],
            ['gudang.surabaya@stockecm.test', 'Gudang Surabaya', User::ROLE_GUDANG, 'SBY'],
            ['novan@stockecm.test', 'Novan', User::ROLE_GUDANG, 'SBY'],
            ['fan@stockecm.test', 'Fan', User::ROLE_GUDANG, 'SBY'],
        ];

        foreach ($accounts as [$email, $name, $role, $code]) {
            User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'role' => $role,
                    'warehouse_id' => $code ? $wh[$code] : null,
                    'is_active' => true,
                ]
            );
        }
    }
}
