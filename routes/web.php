<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\EinvoiceController;
use App\Http\Controllers\ClientAccessController;
use App\Http\Controllers\PeriodController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\FirmClientController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\InvitationAcceptController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\PlatformAuthController;
use App\Http\Controllers\PlatformController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Platform owner portal: its own guard, password plus authenticator code, never mixed with tenant sessions.
Route::post('billing/webhook', [BillingController::class, 'webhook'])->name('billing.webhook');

Route::get('locale/{locale}', function (string $locale) {
    abort_unless(array_key_exists($locale, \App\Support\Locale::SUPPORTED), 404);

    return back()->withCookie(cookie()->forever('locale', $locale));
})->name('locale');

Route::prefix('platform')->name('platform.')->group(function () {
    Route::get('login', [PlatformAuthController::class, 'showLogin'])->name('login');
    Route::post('login', [PlatformAuthController::class, 'login'])->name('login.post');
    Route::get('challenge', [PlatformAuthController::class, 'challenge'])->name('challenge');
    Route::post('challenge', [PlatformAuthController::class, 'verify'])->name('challenge.post');
    Route::get('setup', [PlatformAuthController::class, 'setup'])->name('setup');
    Route::post('setup', [PlatformAuthController::class, 'enrol'])->name('setup.post');

    Route::middleware(['auth:platform', 'platform'])->group(function () {
        Route::post('logout', [PlatformAuthController::class, 'logout'])->name('logout');
        Route::get('/', [PlatformController::class, 'organizations'])->name('organizations');
        Route::get('organizations/{organization}', [PlatformController::class, 'organization'])->name('organization');
        Route::post('organizations/{organization}/status', [PlatformController::class, 'status'])->name('organization.status')->middleware('platform:manage');
        Route::post('organizations/{organization}/subscription', [PlatformController::class, 'subscription'])->name('organization.subscription')->middleware('platform:manage');
        Route::post('organizations/{organization}/support/{grant}/enter', [SupportController::class, 'enter'])->name('support.enter');
        Route::get('plans', [PlatformController::class, 'plans'])->name('plans');
        Route::post('plans/{plan}', [PlatformController::class, 'updatePlan'])->name('plans.update')->middleware('platform:manage');
        Route::get('users', [PlatformController::class, 'users'])->name('users');
        Route::get('audit', [PlatformController::class, 'audit'])->name('audit');
    });
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1');

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email')->middleware('throttle:5,1');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'form'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update')->middleware('throttle:5,1');
});

/*
 | Every route below names the ONE permission it needs ("can:xxx").
 | Permissions per role live in config/erp.php.
 */
Route::post('/support/exit', [SupportController::class, 'exit'])->name('support.exit')->middleware(['auth:platform', 'platform']);
Route::middleware(['auth', 'active'])->post('/logout', [AuthController::class, 'logout'])->name('logout');

// Invitation links work signed out (new people) or signed in (existing accounts).
Route::get('invitations/accept/{token}', [InvitationAcceptController::class, 'show'])->name('invitations.show');
Route::post('invitations/accept/{token}', [InvitationAcceptController::class, 'accept'])->name('invitations.accept')->middleware('throttle:10,1');

Route::get('verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:10,1'])->name('verification.verify');
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])->middleware('throttle:3,1')->name('verification.send');
});

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
    Route::post('organizations', [OrganizationController::class, 'switch'])->name('organizations.switch');
});

Route::middleware(['auth', 'active', 'verified', 'company'])->group(function () {
    Route::post('company', [CompanyController::class, 'switch'])->name('company.switch');
    Route::post('ai/chat', [AiController::class, 'chat'])->name('ai.chat')->middleware('throttle:12,1');
    Route::post('ai/confirm/{id}', [AiController::class, 'confirm'])->name('ai.confirm')->middleware('throttle:20,1');
    Route::get('/', DashboardController::class)->name('dashboard');

    // Master data: many roles may look, only admin may change
    Route::resource('partners', PartnerController::class)->only('index')->middleware('can:partner.view');
    Route::resource('partners', PartnerController::class)->only(['create', 'store', 'edit', 'update', 'destroy'])->middleware('can:partner.manage');
    Route::resource('products', ProductController::class)->only('index')->middleware('can:product.view');
    Route::resource('products', ProductController::class)->only(['create', 'store', 'edit', 'update', 'destroy'])->middleware('can:product.manage');

    Route::middleware('feature:module.inventory')->group(function () {
        Route::get('stock', [StockController::class, 'index'])->name('stock.index')->middleware('can:stock.view');
        Route::get('stock/adjust', [StockController::class, 'adjust'])->name('stock.adjust')->middleware('can:stock.adjust');
        Route::post('stock/adjust', [StockController::class, 'storeAdjustment'])->name('stock.adjust.store')->middleware('can:stock.adjust');
    });

    Route::middleware('feature:module.sales')->group(function () {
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
    });

    Route::middleware('feature:module.purchases')->group(function () {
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
    });

    // Invoices and bills. Which ones you may see (customer / vendor) is decided in InvoiceController.
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay')->middleware('can:invoice.pay');
    Route::get('invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->name('invoices.credit')->middleware('can:invoice.void');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void')->middleware('can:invoice.void');
    Route::post('payments/{payment}/reverse', [InvoiceController::class, 'reversePayment'])->name('payments.reverse')->middleware('can:payment.reverse');

    Route::middleware('feature:module.accounting')->group(function () {
        // Accounting
        Route::prefix('accounting')->name('accounting.')->group(function () {
            Route::get('accounts', [AccountingController::class, 'accounts'])->name('accounts')->middleware('can:accounting.view');
            Route::get('journal', [AccountingController::class, 'journal'])->name('journal')->middleware('can:accounting.view');
            Route::get('journal/create', [AccountingController::class, 'create'])->name('journal.create')->middleware('can:journal.create');
            Route::post('journal', [AccountingController::class, 'store'])->name('journal.store')->middleware('can:journal.create');
            Route::get('journal/{entry}', [AccountingController::class, 'show'])->name('journal.show')->middleware('can:accounting.view');
            Route::post('journal/{entry}/reverse', [AccountingController::class, 'reverse'])->name('journal.reverse')->middleware('can:journal.reverse');
            Route::get('periods', [PeriodController::class, 'index'])->name('periods')->middleware('can:period.close');
            Route::post('periods', [PeriodController::class, 'store'])->name('periods.store')->middleware('can:period.close');
            Route::get('bank', [BankController::class, 'index'])->name('bank')->middleware('can:bank.reconcile');
            Route::post('bank/import', [BankController::class, 'import'])->name('bank.import')->middleware('can:bank.reconcile');
            Route::post('bank/auto-match', [BankController::class, 'autoMatch'])->name('bank.auto')->middleware('can:bank.reconcile');
            Route::post('bank/{line}/match', [BankController::class, 'match'])->name('bank.match')->middleware('can:bank.reconcile');
            Route::post('bank/{line}/unmatch', [BankController::class, 'unmatch'])->name('bank.unmatch')->middleware('can:bank.reconcile');
            Route::get('profit-loss', [AccountingController::class, 'profitLoss'])->name('pl')->middleware('can:accounting.view');
            Route::get('balance-sheet', [AccountingController::class, 'balanceSheet'])->name('bs')->middleware('can:accounting.view');
            Route::get('ageing', [AccountingController::class, 'ageing'])->name('ageing');
            Route::get('vat', [AccountingController::class, 'vat'])->name('vat')->middleware('can:accounting.view');
            Route::get('trial-balance', [AccountingController::class, 'trialBalance'])->name('trial')->middleware('can:accounting.view');
        });
    });

    // Administration
    Route::get('companies', [CompanyController::class, 'index'])->name('companies.index')->middleware('can:user.manage');
    Route::post('companies', [CompanyController::class, 'store'])->name('companies.store')->middleware('can:user.manage');
    Route::get('einvoice', [EinvoiceController::class, 'show'])->name('einvoice.show')->middleware('can:user.manage');
    Route::post('einvoice/begin', [EinvoiceController::class, 'begin'])->name('einvoice.begin')->middleware('can:user.manage');
    Route::post('einvoice/check', [EinvoiceController::class, 'check'])->name('einvoice.check')->middleware('can:user.manage');
    Route::post('einvoice/renew', [EinvoiceController::class, 'renew'])->name('einvoice.renew')->middleware('can:user.manage');
    Route::post('einvoice/restart', [EinvoiceController::class, 'restart'])->name('einvoice.restart')->middleware('can:user.manage');
    Route::post('einvoice/send', [EinvoiceController::class, 'send'])->name('einvoice.send')->middleware('can:user.manage');
    Route::post('einvoice/documents/{document}/retry', [EinvoiceController::class, 'retry'])->name('einvoice.retry')->middleware('can:invoice.void');
    Route::post('einvoice/complete', [EinvoiceController::class, 'complete'])->name('einvoice.complete')->middleware('can:user.manage');
    Route::put('companies/{company}/seller', [CompanyController::class, 'seller'])->name('companies.seller')->middleware('can:user.manage');
    Route::put('companies/{company}/bank', [CompanyController::class, 'bank'])->name('companies.bank')->middleware('can:user.manage');
    Route::put('companies/{company}/tax', [CompanyController::class, 'tax'])->name('companies.tax')->middleware('can:user.manage');
    Route::put('companies/{company}/users', [CompanyController::class, 'access'])->name('companies.access')->middleware('can:user.manage');
    Route::resource('users', UserController::class)->except(['show', 'destroy'])->middleware('can:user.manage');
    Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription.show')->middleware('can:user.manage');
    Route::post('billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout')->middleware('can:user.manage');
    Route::get('billing/receipt/{payment}', [BillingController::class, 'receipt'])->name('billing.receipt')->middleware('can:user.manage');
    Route::get('billing/return/{payment}', [BillingController::class, 'return'])->name('billing.return')->middleware('can:user.manage');
    Route::get('support', [SupportController::class, 'index'])->name('support.index')->middleware('can:user.manage');
    Route::post('support', [SupportController::class, 'store'])->name('support.store')->middleware('can:user.manage');
    Route::post('support/{grant}/revoke', [SupportController::class, 'revoke'])->name('support.revoke')->middleware('can:user.manage');
    Route::get('access', [ClientAccessController::class, 'index'])->name('access.index')->middleware('can:user.manage');
    Route::post('access/requests/{accessRequest}/approve', [ClientAccessController::class, 'approve'])->name('access.approve')->middleware('can:user.manage');
    Route::post('access/requests/{accessRequest}/reject', [ClientAccessController::class, 'reject'])->name('access.reject')->middleware('can:user.manage');
    Route::post('access/grants/{grant}/revoke', [ClientAccessController::class, 'revoke'])->name('access.revoke')->middleware('can:user.manage');
    Route::post('access/code', [ClientAccessController::class, 'rotateCode'])->name('access.code')->middleware('can:user.manage');
    Route::get('clients', [FirmClientController::class, 'index'])->name('clients.index')->middleware('can:client.access');
    Route::post('clients/request', [FirmClientController::class, 'request'])->name('clients.request')->middleware(['can:user.manage', 'throttle:10,1']);
    Route::put('clients/{grant}/staff', [FirmClientController::class, 'staff'])->name('clients.staff')->middleware('can:user.manage');
    Route::post('clients/leave', [FirmClientController::class, 'leave'])->name('clients.leave');
    Route::post('clients/{grant}/open', [FirmClientController::class, 'open'])->name('clients.open')->middleware('can:client.access');
    Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index')->middleware('can:user.manage');
    Route::post('invitations', [InvitationController::class, 'store'])->name('invitations.store')->middleware('can:user.manage');
    Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('invitations.resend')->middleware('can:user.manage');
    Route::post('invitations/{invitation}/revoke', [InvitationController::class, 'revoke'])->name('invitations.revoke')->middleware('can:user.manage');
    Route::get('roles', [RoleController::class, 'index'])->name('roles.index')->middleware('can:user.manage');
    Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index')->middleware('can:audit.view');
});
