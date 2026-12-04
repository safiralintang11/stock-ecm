<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi gudang: Bali, Jakarta, Surabaya.
 * - Master Produk tetap satu (shared); saldo & transaksi stok dipisah per gudang.
 * - Data lama dipindahkan ke Gudang Surabaya.
 * - Role users: super_admin | admin | gudang (+ warehouse_id untuk admin/gudang).
 */
return new class extends Migration
{
    /** Tabel stok yang wajib punya gudang. */
    private array $stockTables = [
        'main_stocks',
        'display_stocks',
        'stock_transfers',
        'stock_outs',
        'stock_adjustments',
        'stock_histories',
        'reject_stocks',
        'stock_rejects',
    ];

    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        $now = now();
        DB::table('warehouses')->insert([
            ['code' => 'BALI', 'name' => 'Gudang Bali', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'JKT', 'name' => 'Gudang Jakarta', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'SBY', 'name' => 'Gudang Surabaya', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $surabaya = DB::table('warehouses')->where('code', 'SBY')->value('id');

        // ---- Users: role string + gudang ----
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('gudang')->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });

        // Admin lama tetap akses penuh (Super Admin); gudang lama → Gudang Surabaya
        DB::table('users')->where('role', 'admin')->update(['role' => 'super_admin']);
        DB::table('users')->where('role', 'gudang')->update(['warehouse_id' => $surabaya]);

        // ---- Tabel stok: warehouse_id wajib, data lama → Surabaya ----
        foreach ($this->stockTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('warehouse_id')->nullable()->after('id');
            });

            DB::table($tableName)->update(['warehouse_id' => $surabaya]);

            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('warehouse_id')->nullable(false)->change();
            });

            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->foreign('warehouse_id', "{$tableName}_warehouse_id_foreign")
                    ->references('id')->on('warehouses')->restrictOnDelete();
                $table->index('warehouse_id', "{$tableName}_warehouse_id_index");
            });
        }

        // Audit log: gudang opsional (aksi Super Admin tanpa konteks gudang)
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
        DB::table('audit_logs')->update(['warehouse_id' => $surabaya]);

        // ---- Unique per gudang ----
        // Index product_id dibuat dulu agar foreign key product_id tetap punya index
        Schema::table('main_stocks', function (Blueprint $table) {
            $table->index('product_id', 'main_stocks_product_idx');
        });
        Schema::table('main_stocks', function (Blueprint $table) {
            $table->dropUnique(['product_id']);
            $table->unique(['warehouse_id', 'product_id'], 'main_stocks_wh_product_unique');
        });

        Schema::table('display_stocks', function (Blueprint $table) {
            $table->index('product_id', 'display_stocks_product_idx');
        });
        Schema::table('display_stocks', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'stock_date']);
            $table->unique(['warehouse_id', 'product_id', 'stock_date'], 'display_stocks_wh_product_date_unique');
        });

        Schema::table('reject_stocks', function (Blueprint $table) {
            $table->index('product_id', 'reject_stocks_product_idx');
        });
        Schema::table('reject_stocks', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'from_location']);
            $table->unique(['warehouse_id', 'product_id', 'from_location'], 'reject_stocks_wh_product_loc_unique');
        });
    }

    public function down(): void
    {
        Schema::table('reject_stocks', function (Blueprint $table) {
            $table->dropUnique('reject_stocks_wh_product_loc_unique');
            $table->unique(['product_id', 'from_location']);
        });
        Schema::table('reject_stocks', function (Blueprint $table) {
            $table->dropIndex('reject_stocks_product_idx');
        });

        Schema::table('display_stocks', function (Blueprint $table) {
            $table->dropUnique('display_stocks_wh_product_date_unique');
            $table->unique(['product_id', 'stock_date']);
        });
        Schema::table('display_stocks', function (Blueprint $table) {
            $table->dropIndex('display_stocks_product_idx');
        });

        Schema::table('main_stocks', function (Blueprint $table) {
            $table->dropUnique('main_stocks_wh_product_unique');
            $table->unique(['product_id']);
        });
        Schema::table('main_stocks', function (Blueprint $table) {
            $table->dropIndex('main_stocks_product_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
        });

        foreach ($this->stockTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropForeign(['warehouse_id']);
                $table->dropIndex("{$tableName}_warehouse_id_index");
                $table->dropColumn('warehouse_id');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
        });

        DB::table('users')->where('role', 'super_admin')->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'gudang'])->default('gudang')->change();
        });

        Schema::dropIfExists('warehouses');
    }
};
