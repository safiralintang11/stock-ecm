<?php

namespace Tests;

use App\Models\Warehouse;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * ID gudang dari kode (BALI / JKT / SBY) — dibuat oleh migrasi multi gudang.
     */
    protected function warehouseId(string $code = 'SBY'): int
    {
        return (int) Warehouse::where('code', $code)->value('id');
    }
}
