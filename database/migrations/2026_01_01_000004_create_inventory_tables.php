<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('code');
            $table->unique(['company_id', 'code']);
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('sku');
            $table->unique(['company_id', 'sku']);
            $table->string('name');
            $table->string('unit')->default('pcs');
            $table->decimal('cost_price', 14, 2)->default(0);   // weighted average cost
            $table->decimal('sale_price', 14, 2)->default(0);
            $table->decimal('reorder_level', 14, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // The stock ledger. Quantity on hand is never stored, it is SUM(quantity).
        // Positive = stock in, negative = stock out.
        Schema::create('stock_moves', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->ulid('product_id');
            $table->foreign(['company_id', 'product_id'])->references(['company_id', 'id'])->on('products');
            $table->ulid('warehouse_id');
            $table->foreign(['company_id', 'warehouse_id'])->references(['company_id', 'id'])->on('warehouses');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->string('type');                // receipt | delivery | adjustment
            $table->nullableUlidMorphs('reference');   // the document that caused the move
            $table->string('note')->nullable();
            $table->ulid('user_id')->nullable(); // no FK: users are platform data
            $table->timestamps();
            $table->index(['company_id', 'product_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_moves');
        Schema::dropIfExists('products');
        Schema::dropIfExists('warehouses');
    }
};
