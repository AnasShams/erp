<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Average cost rounded to 2 places made stock value drift from the ledger. 4 places removes most of it. */
return new class extends Migration
{
    private const COLUMNS = [
        'products'          => 'cost_price',
        'stock_moves'       => 'unit_cost',
        'sales_order_lines' => 'unit_cost',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->decimal($column, 14, 4)->default(0)->change());
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->decimal($column, 14, 2)->default(0)->change());
        }
    }
};
