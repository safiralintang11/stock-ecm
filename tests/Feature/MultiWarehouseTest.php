<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiWarehouseTest extends TestCase
{
    use RefreshDatabase;

    protected User $super;
    protected User $adminBali;
    protected User $gudangBali;
    protected User $adminSby;
    protected User $gudangSby;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $make = fn (string $email, string $role, ?string $code) => User::create([
            'name' => $email, 'email' => $email, 'password' => 'password',
            'role' => $role, 'warehouse_id' => $code ? $this->warehouseId($code) : null, 'is_active' => true,
        ]);

        $this->super = $make('super@test', 'super_admin', null);
        $this->adminBali = $make('admin.bali@test', 'admin', 'BALI');
        $this->gudangBali = $make('gudang.bali@test', 'gudang', 'BALI');
        $this->adminSby = $make('admin.sby@test', 'admin', 'SBY');
        $this->gudangSby = $make('gudang.sby@test', 'gudang', 'SBY');

        $this->product = Product::create([
            'name' => 'Produk A', 'sku' => 'PRD001', 'carton_qty' => 12,
            'unit' => 'PCS', 'min_stock' => 5, 'status' => 'active',
        ]);
    }

    protected function stockIn(User $user, int $qty): void
    {
        $this->actingAs($user)->post(route('main-stocks.store'), [
            'product_id' => $this->product->id, 'qty' => $qty, 'trx_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
    }

    protected function transfer(User $user, int $qty)
    {
        return $this->actingAs($user)->post(route('stock-transfers.store'), [
            'product_id' => $this->product->id, 'qty' => $qty, 'trx_date' => today()->toDateString(),
        ]);
    }

    public function test_same_sku_has_separate_stock_per_warehouse(): void
    {
        $this->stockIn($this->gudangBali, 100);
        $this->stockIn($this->gudangSby, 30);

        $this->assertDatabaseHas('main_stocks', ['product_id' => $this->product->id, 'warehouse_id' => $this->warehouseId('BALI'), 'qty' => 100]);
        $this->assertDatabaseHas('main_stocks', ['product_id' => $this->product->id, 'warehouse_id' => $this->warehouseId('SBY'), 'qty' => 30]);

        // Display harian di tanggal yang sama juga terpisah per gudang
        $this->transfer($this->gudangBali, 12)->assertSessionHasNoErrors();
        $this->transfer($this->gudangSby, 12)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('display_stocks', ['warehouse_id' => $this->warehouseId('BALI'), 'closing_qty' => 12]);
        $this->assertDatabaseHas('display_stocks', ['warehouse_id' => $this->warehouseId('SBY'), 'closing_qty' => 12]);
        $this->assertDatabaseHas('main_stocks', ['warehouse_id' => $this->warehouseId('BALI'), 'qty' => 88]);
        $this->assertDatabaseHas('main_stocks', ['warehouse_id' => $this->warehouseId('SBY'), 'qty' => 18]);
    }

    public function test_transfer_cannot_use_stock_of_another_warehouse(): void
    {
        $this->stockIn($this->gudangSby, 100);

        // Gudang Bali belum punya stok: tidak boleh memakai stok Surabaya
        $this->transfer($this->gudangBali, 12)->assertSessionHasErrors('qty');

        $this->assertDatabaseCount('stock_transfers', 0);
        $this->assertDatabaseHas('main_stocks', ['warehouse_id' => $this->warehouseId('SBY'), 'qty' => 100]);
    }

    public function test_location_users_only_see_their_own_warehouse_data(): void
    {
        $this->stockIn($this->gudangSby, 100);
        $this->transfer($this->gudangSby, 12);

        $this->actingAs($this->gudangBali)->get(route('stock-transfers.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('transfers.total', 0)
                ->where('balances.'.$this->product->id, 0)
                ->where('warehouse.code', 'BALI'));

        $this->actingAs($this->adminSby)->get(route('stock-transfers.index'))
            ->assertInertia(fn ($page) => $page
                ->where('transfers.total', 1)
                ->where('balances.'.$this->product->id, 88));

        $this->actingAs($this->gudangBali)->get(route('reports.stock-history'))
            ->assertInertia(fn ($page) => $page->where('histories.total', 0));
    }

    public function test_super_admin_switches_warehouse_and_writes_to_the_selected_one(): void
    {
        $this->actingAs($this->super)
            ->post(route('warehouse.switch'), ['warehouse_id' => $this->warehouseId('JKT')])
            ->assertSessionHasNoErrors();

        $this->stockIn($this->super, 50);
        $this->assertDatabaseHas('main_stocks', ['warehouse_id' => $this->warehouseId('JKT'), 'qty' => 50]);

        $this->actingAs($this->super)->get(route('main-stocks.index'))
            ->assertInertia(fn ($page) => $page
                ->where('warehouse.code', 'JKT')
                ->where('products.0.main_qty', 50));

        $this->actingAs($this->super)->post(route('warehouse.switch'), ['warehouse_id' => $this->warehouseId('BALI')]);

        $this->actingAs($this->super)->get(route('main-stocks.index'))
            ->assertInertia(fn ($page) => $page
                ->where('warehouse.code', 'BALI')
                ->where('products.0.main_qty', 0));
    }

    public function test_only_super_admin_can_switch_warehouse(): void
    {
        $this->actingAs($this->adminBali)
            ->post(route('warehouse.switch'), ['warehouse_id' => $this->warehouseId('SBY')])
            ->assertForbidden();
    }

    public function test_user_without_warehouse_cannot_write_stock(): void
    {
        $orphan = User::create([
            'name' => 'Tanpa Gudang', 'email' => 'orphan@test', 'password' => 'password',
            'role' => 'gudang', 'warehouse_id' => null, 'is_active' => true,
        ]);

        $this->actingAs($orphan)->post(route('main-stocks.store'), [
            'product_id' => $this->product->id, 'qty' => 10, 'trx_date' => today()->toDateString(),
        ])->assertSessionHasErrors('warehouse');

        $this->assertDatabaseCount('main_stocks', 0);
    }

    public function test_location_admin_manages_only_users_of_own_warehouse(): void
    {
        $this->actingAs($this->adminBali)->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('users.total', 2)); // admin & gudang Bali

        // Tidak boleh mengubah user gudang lain
        $this->actingAs($this->adminBali)->put(route('users.update', $this->gudangSby), [
            'name' => 'Diubah', 'email' => $this->gudangSby->email, 'role' => 'gudang', 'is_active' => true,
        ])->assertForbidden();

        $this->actingAs($this->adminBali)->delete(route('users.destroy', $this->gudangSby))->assertForbidden();

        // User baru otomatis masuk Gudang Bali walau mengirim gudang lain
        $this->actingAs($this->adminBali)->post(route('users.store'), [
            'name' => 'Baru', 'email' => 'baru@test', 'password' => 'password123',
            'role' => 'gudang', 'warehouse_id' => $this->warehouseId('SBY'), 'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'baru@test', 'warehouse_id' => $this->warehouseId('BALI')]);

        // Admin lokasi tidak boleh membuat Super Admin
        $this->actingAs($this->adminBali)->post(route('users.store'), [
            'name' => 'Nakal', 'email' => 'nakal@test', 'password' => 'password123',
            'role' => 'super_admin', 'is_active' => true,
        ])->assertSessionHasErrors('role');
    }

    public function test_super_admin_creates_location_users_with_required_warehouse(): void
    {
        $this->actingAs($this->super)->post(route('users.store'), [
            'name' => 'Admin JKT', 'email' => 'admin.jkt@test', 'password' => 'password123',
            'role' => 'admin', 'warehouse_id' => '', 'is_active' => true,
        ])->assertSessionHasErrors('warehouse_id');

        $this->actingAs($this->super)->post(route('users.store'), [
            'name' => 'Admin JKT', 'email' => 'admin.jkt@test', 'password' => 'password123',
            'role' => 'admin', 'warehouse_id' => $this->warehouseId('JKT'), 'is_active' => true,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'admin.jkt@test', 'role' => 'admin', 'warehouse_id' => $this->warehouseId('JKT')]);
    }

    public function test_last_super_admin_cannot_be_deleted_or_demoted(): void
    {
        $other = User::create([
            'name' => 'Super 2', 'email' => 'super2@test', 'password' => 'password',
            'role' => 'super_admin', 'is_active' => true,
        ]);

        $other->delete();

        $this->actingAs($this->super)->put(route('users.update', $this->super), [
            'name' => 'Super', 'email' => $this->super->email, 'role' => 'gudang',
            'warehouse_id' => $this->warehouseId('BALI'), 'is_active' => true,
        ])->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $this->super->id, 'role' => 'super_admin']);
    }

    public function test_product_used_in_another_warehouse_cannot_be_deleted(): void
    {
        $this->stockIn($this->gudangSby, 10);

        // Admin Bali tidak melihat transaksi Surabaya, tapi produk tetap tidak boleh dihapus
        $this->actingAs($this->adminBali)->delete(route('products.destroy', $this->product))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $this->product->id]);
    }

    public function test_audit_log_is_limited_to_own_warehouse_for_location_admin(): void
    {
        $this->actingAs($this->adminSby)->post(route('stock-adjustments.store'), [
            'product_id' => $this->product->id, 'scope' => 'main', 'qty' => 5,
            'reason' => 'Koreksi', 'trx_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->warehouseId('SBY'), AuditLog::where('action', 'Stock Adjustment')->value('warehouse_id'));

        $this->actingAs($this->adminBali)->get(route('audit-logs.index'))
            ->assertInertia(fn ($page) => $page->where('logs.total', 0));

        $this->actingAs($this->adminSby)->get(route('audit-logs.index'))
            ->assertInertia(fn ($page) => $page->where('logs.total', 1));

        $this->actingAs($this->super)->get(route('audit-logs.index'))
            ->assertInertia(fn ($page) => $page->where('logs.total', 1));

        $this->actingAs($this->super)->get(route('audit-logs.index', ['warehouse_id' => $this->warehouseId('BALI')]))
            ->assertInertia(fn ($page) => $page->where('logs.total', 0));
    }

    public function test_gudang_role_cannot_open_admin_menus(): void
    {
        $this->actingAs($this->gudangBali)->get(route('users.index'))->assertForbidden();
        $this->actingAs($this->gudangBali)->get(route('stock-adjustments.index'))->assertForbidden();
        $this->actingAs($this->adminBali)->get(route('stock-adjustments.index'))->assertOk();
    }
}
