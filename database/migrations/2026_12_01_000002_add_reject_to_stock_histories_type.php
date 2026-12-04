<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Relax the enum so the new REJECT type can be recorded.
        // The column stays a string; existing values are unchanged.
        Schema::table('stock_histories', function (Blueprint $table) {
            $table->string('type', 30)->change();
        });
    }

    public function down(): void
    {
        Schema::table('stock_histories', function (Blueprint $table) {
            $table->enum('type', [
                'INITIAL_STOCK',
                'STOCK_IN',
                'STOCK_TRANSFER',
                'STOCK_DISPLAY',
                'OUT',
                'ADJUSTMENT',
                'REJECT',
            ])->change();
        });
    }
};