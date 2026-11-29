<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

/*
 | Every route below names the ONE permission it needs ("can:xxx").
 | Permissions per role live in config/erp.php.
 */
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Master data: many roles may look, only admin may change
    Route::resource('partners', PartnerController::class)->only('index')->middleware('can:partner.view');
    Route::resource('partners', PartnerController::class)->only(['create', 'store', 'edit', 'update', 'destroy'])->middleware('can:partner.manage');
    Route::resource('products', ProductController::class)->only('index')->middleware('can:product.view');
    Route::resource('products', ProductController::class)->only(['create', 'store', 'edit', 'update', 'destroy'])->middleware('can:product.manage');

    Route::get('stock', [StockController::class, 'index'])->name('stock.index')->middleware('can:stock.view');
    Route::get('stock/adjust', [StockController::class, 'adjust'])->name('stock.adjust')->middleware('can:stock.adjust');
    Route::post('stock/adjust', [StockController::class, 'storeAdjustment'])->name('stock.adjust.store')->middleware('can:stock.adjust');

    // Sales
    Route::get('sales', [SalesOrderController::class, 'index'])->name('sales.index')->middleware('can:sales.view');
    Route::get('sales/create', [SalesOrderController::class, 'create'])->name('sales.create')->middleware('can:sales.create');
    Route::post('sales', [SalesOrderController::class, 'store'])->name('sales.store')->middleware('can:sales.create');
    Route::get('sales/{order}', [SalesOrderController::class, 'show'])->name('sales.show')->middleware('can:sales.view');
    Route::delete('sales/{order}', [SalesOrderController::class, 'destroy'])->name('sales.destroy')->middleware('can:sales.cancel');
    Route::post('sales/{order}/confirm', [SalesOrderController::class, 'confirm'])->name('sales.confirm')->middleware('can:sales.confirm');
    Route::post('sales/{order}/deliver', [SalesOrderController::class, 'deliver'])->name('sales.deliver')->middleware('can:sales.deliver');
    Route::post('sales/{order}/invoice', [SalesOrderController::class, 'invoice'])->name('sales.invoice')->middleware('can:sales.invoice');
    Route::post('sales/{order}/cancel', [SalesOrderController::class, 'cancel'])->name('sales.cancel')->middleware('can:sales.cancel');
    Route::post('sales/{order}/return', [SalesOrderController::class, 'returnDelivery'])->name('sales.return')->middleware('can:sales.return');

    // Purchasing
    Route::get('purchases', [PurchaseOrderController::class, 'index'])->name('purchases.index')->middleware('can:purchase.view');
    Route::get('purchases/create', [PurchaseOrderController::class, 'create'])->name('purchases.create')->middleware('can:purchase.create');
    Route::post('purchases', [PurchaseOrderController::class, 'store'])->name('purchases.store')->middleware('can:purchase.create');
    Route::get('purchases/{order}', [PurchaseOrderController::class, 'show'])->name('purchases.show')->middleware('can:purchase.view');
    Route::delete('purchases/{order}', [PurchaseOrderController::class, 'destroy'])->name('purchases.destroy')->middleware('can:purchase.cancel');
    Route::post('purchases/{order}/confirm', [PurchaseOrderController::class, 'confirm'])->name('purchases.confirm')->middleware('can:purchase.confirm');
    Route::post('purchases/{order}/receive', [PurchaseOrderController::class, 'receive'])->name('purchases.receive')->middleware('can:purchase.receive');
    Route::post('purchases/{order}/bill', [PurchaseOrderController::class, 'bill'])->name('purchases.bill')->middleware('can:purchase.bill');
    Route::post('purchases/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchases.cancel')->middleware('can:purchase.cancel');
    Route::post('purchases/{order}/reverse-receipt', [PurchaseOrderController::class, 'reverseReceipt'])->name('purchases.reverse-receipt')->middleware('can:purchase.reverse_receipt');

    // Invoices and bills. Which ones you may see (customer / vendor) is decided in InvoiceController.
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay')->middleware('can:invoice.pay');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void')->middleware('can:invoice.void');
    Route::post('payments/{payment}/reverse', [InvoiceController::class, 'reversePayment'])->name('payments.reverse')->middleware('can:payment.reverse');

    // Accounting
    Route::prefix('accounting')->name('accounting.')->group(function () {
        Route::get('accounts', [AccountingController::class, 'accounts'])->name('accounts')->middleware('can:accounting.view');
        Route::get('journal', [AccountingController::class, 'journal'])->name('journal')->middleware('can:accounting.view');
        Route::get('journal/create', [AccountingController::class, 'create'])->name('journal.create')->middleware('can:journal.create');
        Route::post('journal', [AccountingController::class, 'store'])->name('journal.store')->middleware('can:journal.create');
        Route::get('journal/{entry}', [AccountingController::class, 'show'])->name('journal.show')->middleware('can:accounting.view');
        Route::post('journal/{entry}/reverse', [AccountingController::class, 'reverse'])->name('journal.reverse')->middleware('can:journal.reverse');
        Route::get('trial-balance', [AccountingController::class, 'trialBalance'])->name('trial')->middleware('can:accounting.view');
    });

    // Administration
    Route::resource('users', UserController::class)->except(['show', 'destroy'])->middleware('can:user.manage');
    Route::get('roles', [RoleController::class, 'index'])->name('roles.index')->middleware('can:user.manage');
    Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index')->middleware('can:audit.view');
});
