<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('number');
            $table->unique(['company_id', 'number']);
            $table->ulid('partner_id');
            $table->foreign(['company_id', 'partner_id'])->references(['company_id', 'id'])->on('partners');
            $table->ulid('warehouse_id');
            $table->foreign(['company_id', 'warehouse_id'])->references(['company_id', 'id'])->on('warehouses');
            $table->date('order_date');
            $table->string('status')->default('draft'); // draft | confirmed | delivered | invoiced | cancelled
            $table->text('notes')->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->ulid('user_id')->nullable(); // no FK: users are platform data
            $table->timestamps();
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->ulid('sales_order_id');
            $table->foreign(['company_id', 'sales_order_id'])->references(['company_id', 'id'])->on('sales_orders')->cascadeOnDelete();
            $table->ulid('product_id');
            $table->foreign(['company_id', 'product_id'])->references(['company_id', 'id'])->on('products');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('unit_cost', 14, 2)->default(0); // frozen at delivery, used for COGS
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('number');
            $table->unique(['company_id', 'number']);
            $table->ulid('partner_id');
            $table->foreign(['company_id', 'partner_id'])->references(['company_id', 'id'])->on('partners');
            $table->ulid('warehouse_id');
            $table->foreign(['company_id', 'warehouse_id'])->references(['company_id', 'id'])->on('warehouses');
            $table->date('order_date');
            $table->string('status')->default('draft'); // draft | confirmed | received | billed | cancelled
            $table->text('notes')->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->ulid('user_id')->nullable(); // no FK: users are platform data
            $table->timestamps();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->ulid('purchase_order_id');
            $table->foreign(['company_id', 'purchase_order_id'])->references(['company_id', 'id'])->on('purchase_orders')->cascadeOnDelete();
            $table->ulid('product_id');
            $table->foreign(['company_id', 'product_id'])->references(['company_id', 'id'])->on('products');
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('line_total', 14, 2);
            $table->timestamps();
        });

        // Customer invoices and vendor bills share one table, split by "type".
        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->string('number');
            $table->unique(['company_id', 'number']);
            $table->string('type');                       // customer | vendor
            $table->ulid('partner_id');
            $table->foreign(['company_id', 'partner_id'])->references(['company_id', 'id'])->on('partners');
            $table->ulid('sales_order_id')->nullable();
            $table->foreign(['company_id', 'sales_order_id'])->references(['company_id', 'id'])->on('sales_orders');
            $table->ulid('purchase_order_id')->nullable();
            $table->foreign(['company_id', 'purchase_order_id'])->references(['company_id', 'id'])->on('purchase_orders');
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->decimal('total', 14, 2);
            $table->decimal('paid', 14, 2)->default(0);
            $table->string('status')->default('posted');  // posted | paid
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->unique(['company_id', 'id']);
            $table->ulid('invoice_id');
            $table->foreign(['company_id', 'invoice_id'])->references(['company_id', 'id'])->on('invoices')->cascadeOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 14, 2);
            $table->string('method');                     // cash | bank
            $table->string('reference')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('sales_order_lines');
        Schema::dropIfExists('sales_orders');
    }
};
