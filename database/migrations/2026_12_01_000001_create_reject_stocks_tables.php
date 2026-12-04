<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reject_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->enum('from_location', ['main', 'display'])->default('main');
            $table->unsignedInteger('qty')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'from_location']);
        });

        Schema::create('stock_rejects', function (Blueprint $table) {
            $table->id();
            $table->string('trx_no');
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('qty');
            $table->enum('from_location', ['main', 'display']);
            $table->date('reject_date');
            $table->foreignId('user_id')->constrained();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['trx_no', 'product_id']);
            $table->index(['reject_date', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_rejects');
        Schema::dropIfExists('reject_stocks');
    }
};