<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Users: one per role. Password for all of them is "password".
        foreach (['admin' => 'Admin', 'sales' => 'Sam Sales', 'purchasing' => 'Paula Purchasing', 'warehouse' => 'Wally Warehouse', 'accountant' => 'Alex Accountant'] as $role => $name) {
            User::create(['name' => $name, 'email' => "{$role}@erp.test", 'password' => 'password', 'role' => $role]);
        }

        Warehouse::create(['code' => 'MAIN', 'name' => 'Main Warehouse']);
        Warehouse::create(['code' => 'SEC', 'name' => 'Secondary Warehouse']);

        // Chart of accounts. The codes below are used by the services, do not renumber them.
        foreach ([
            ['1000', 'Cash', 'asset'],
            ['1010', 'Bank', 'asset'],
            ['1100', 'Accounts Receivable', 'asset'],
            ['1200', 'Inventory', 'asset'],
            ['2000', 'Accounts Payable', 'liability'],
            ['3000', "Owner's Equity", 'equity'],
            ['4000', 'Sales Revenue', 'revenue'],
            ['5000', 'Cost of Goods Sold', 'expense'],
            ['5100', 'Inventory Adjustments', 'expense'],
            ['6000', 'General Expenses', 'expense'],
        ] as [$code, $name, $type]) {
            Account::create(compact('code', 'name', 'type'));
        }

        Partner::create(['name' => 'Acme Retail Ltd', 'type' => 'customer', 'email' => 'buyer@acme.test', 'phone' => '+1 555 0100']);
        Partner::create(['name' => 'Northwind Traders', 'type' => 'customer', 'email' => 'orders@northwind.test']);
        Partner::create(['name' => 'Globex Supplies', 'type' => 'supplier', 'email' => 'sales@globex.test']);
        Partner::create(['name' => 'Initech Wholesale', 'type' => 'both', 'email' => 'hello@initech.test']);

        $products = [
            ['LAP-001', 'Laptop 14"', 'pcs', 650, 899, 5, 20],
            ['MOU-001', 'Wireless Mouse', 'pcs', 8, 19.99, 20, 100],
            ['KEY-001', 'Mechanical Keyboard', 'pcs', 35, 79, 10, 50],
        ];

        $stock = app(StockService::class);
        $accounting = app(AccountingService::class);
        $warehouse = Warehouse::where('code', 'MAIN')->first();
        $openingValue = 0;

        foreach ($products as [$sku, $name, $unit, $cost, $price, $reorder, $qty]) {
            $product = Product::create([
                'sku' => $sku, 'name' => $name, 'unit' => $unit,
                'cost_price' => $cost, 'sale_price' => $price, 'reorder_level' => $reorder,
            ]);
            $stock->move($product, $warehouse->id, $qty, 'adjustment', null, $cost, 'Opening stock');
            $openingValue += $qty * $cost;
        }

        // Opening balances: stock owned by the business, funded by the owner, plus some cash.
        $accounting->post('Opening balances', [
            ['account' => '1200', 'debit' => $openingValue],
            ['account' => '1000', 'debit' => 5000],
            ['account' => '1010', 'debit' => 25000],
            ['account' => '3000', 'credit' => $openingValue + 30000],
        ]);
    }
}
