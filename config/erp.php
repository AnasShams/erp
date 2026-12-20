<?php

/*
 | Who may do what.
 |
 | Every action belongs to ONE role. To move an action to another role, move its
 | line below. "*.view" permissions only let a role look at a screen.
 | The admin manages users, customers/suppliers and products, and can look at
 | everything, but deliberately cannot run business transactions (segregation of duties).
 */

$allViews = [
    'partner.view', 'product.view', 'stock.view', 'sales.view',
    'purchase.view', 'invoice.view_customer', 'invoice.view_vendor', 'accounting.view',
];

$config = [
    // Phase 1 switch: true = roles and organisations come from the memberships tables, false = the old users.role column.
    // Read here (not with env() in code) so it still works once the config is cached.
    'platform_owner' => ['email' => env('PLATFORM_OWNER_EMAIL'), 'password' => env('PLATFORM_OWNER_PASSWORD')],

    // Password of the demo accounts the seeder creates. Set DEMO_PASSWORD to something strong anywhere the site is public.
    'demo_password' => env('DEMO_PASSWORD', 'password'),

    // The product name shown on every page, in emails and in authenticator apps.
    'brand' => env('APP_BRAND', 'ERP'),

    // shortcut: ZATCA needs a reason on zero-rated and exempt lines; one default each, per-product reasons when a customer needs them.
    'zatca' => [
        'zero_reason'   => ['VATEX-SA-32', 'Export of goods'],
        'exempt_reason' => ['VATEX-SA-29', 'Financial services mentioned in Article 29 of the VAT Regulations'],
    ],

    'use_memberships' => (bool) env('ERP_USE_MEMBERSHIPS', false),

    // Which chart-of-accounts code each posting role uses. Change a code here, not in the services.
    // These are the defaults; a company overrides them in companies.settings['accounts'].
    'accounts' => [
        'cash'            => '1000',
        'bank'            => '1010',
        'receivable'      => '1100',
        'inventory'       => '1200',
        'payable'         => '2000',
        'vat_output'      => '2100',
        'vat_input'       => '1300',
        'sales'           => '4000',
        'cogs'            => '5000',
        'inventory_adj'   => '5100',
    ],

    'roles' => [
        'admin'      => 'Administrator',
        'sales'      => 'Sales',
        'purchasing' => 'Purchasing',
        'warehouse'  => 'Warehouse',
        'accountant' => 'Accountant',
    ],

    'permission_labels' => [
        'partner.view'            => 'View customers and suppliers',
        'partner.manage'          => 'Create, edit, delete customers and suppliers',
        'product.view'            => 'View products and stock levels',
        'product.manage'          => 'Create, edit, delete products',
        'stock.view'              => 'View the stock ledger',
        'stock.adjust'            => 'Adjust stock manually',
        'sales.view'              => 'View sales orders',
        'sales.create'            => 'Create sales orders',
        'sales.confirm'           => 'Confirm sales orders',
        'sales.deliver'           => 'Deliver goods',
        'sales.invoice'           => 'Create customer invoices',
        'sales.return'            => 'Reverse a delivery',
        'sales.cancel'            => 'Cancel or delete sales orders',
        'purchase.view'           => 'View purchase orders',
        'purchase.create'         => 'Create purchase orders',
        'purchase.confirm'        => 'Confirm purchase orders',
        'purchase.receive'        => 'Receive goods',
        'purchase.bill'           => 'Create vendor bills',
        'purchase.reverse_receipt' => 'Reverse a goods receipt',
        'purchase.cancel'         => 'Cancel or delete purchase orders',
        'invoice.view_customer'   => 'View customer invoices',
        'invoice.view_vendor'     => 'View vendor bills',
        'invoice.pay'             => 'Record payments',
        'invoice.void'            => 'Void invoices and bills',
        'payment.reverse'         => 'Reverse payments',
        'accounting.view'         => 'View accounts, journal, trial balance',
        'journal.create'          => 'Post manual journal entries',
        'journal.reverse'         => 'Reverse manual journal entries',
        'user.manage'             => 'Manage companies and users, see roles',
        'audit.view'              => 'View the audit log',
        'client.access'           => 'Open client organisations granted to your firm',
        'period.close'            => 'Close and reopen accounting periods',
        'bank.reconcile'          => 'Import bank statements and match them to the books',
    ],

    'permissions' => [
        'admin' => array_merge($allViews, ['partner.manage', 'product.manage', 'user.manage', 'audit.view']),

        'sales' => [
            'sales.view', 'partner.view', 'product.view', 'invoice.view_customer',
            'sales.create', 'sales.confirm', 'sales.invoice', 'sales.cancel',
        ],

        'purchasing' => [
            'purchase.view', 'partner.view', 'product.view', 'invoice.view_vendor',
            'purchase.create', 'purchase.confirm', 'purchase.bill', 'purchase.cancel',
        ],

        'warehouse' => [
            'sales.view', 'purchase.view', 'product.view', 'stock.view',
            'sales.deliver', 'sales.return', 'purchase.receive', 'purchase.reverse_receipt', 'stock.adjust',
        ],

        'accountant' => array_merge($allViews, [
            'invoice.pay', 'invoice.void', 'payment.reverse', 'journal.create', 'journal.reverse', 'client.access', 'period.close', 'bank.reconcile',
        ]),
    ],
];

// The owner is whoever signed the organisation up: everything the admin and every working role can do.
// Small businesses need one person who can both manage users and run transactions. Not assignable from the user form.
// What a plan can switch on or limit. Code asks for these keys only; which plan gets what is data (plan_entitlements).
$config['entitlements'] = [
    'module.sales'      => ['Sales orders and customer invoices', 'bool'],
    'module.purchases'  => ['Purchase orders and vendor bills', 'bool'],
    'module.inventory'  => ['Stock ledger and adjustments', 'bool'],
    'module.accounting' => ['Chart of accounts, journal, trial balance', 'bool'],
    'max_users'         => ['People in the organisation', 'limit'],
    'max_companies'     => ['Companies', 'limit'],
    'firm.max_clients'  => ['Managed client organisations (firms, Phase 6)', 'limit'],
    'max_storage_mb'    => ['Storage in MB (no uploads exist yet)', 'limit'],
    'ai.chat'           => ['AI assistant', 'bool'],
    'ai.max_messages'   => ['AI assistant messages per month', 'limit'],
];

// Starting values, copied into the database once. Edit them in the platform portal afterwards, not here.
$all = ['module.sales' => 'true', 'module.purchases' => 'true', 'module.inventory' => 'true', 'module.accounting' => 'true'];
$config['plans'] = [
    'starter'  => ['Starter',  1, ['module.sales' => 'true', 'module.purchases' => 'true', 'module.inventory' => 'true', 'module.accounting' => 'false', 'max_users' => '3', 'max_companies' => '1', 'firm.max_clients' => '0', 'max_storage_mb' => '500', 'ai.chat' => 'false', 'ai.max_messages' => '0']],
    'business' => ['Business', 2, $all + ['max_users' => '25', 'max_companies' => '5', 'firm.max_clients' => '0', 'max_storage_mb' => '5000', 'ai.chat' => 'true', 'ai.max_messages' => '100']],
    'firm'     => ['Firm',     3, $all + ['max_users' => '100', 'max_companies' => '50', 'firm.max_clients' => '100', 'max_storage_mb' => '20000', 'ai.chat' => 'true', 'ai.max_messages' => '300']],
];
// What a client can hand to a firm. The client ticks one or more; "view" templates give looking only.
$config['access_templates'] = [
    'accounting' => ['Accounting (books, journal, payments)', ['accounting.view', 'journal.create', 'journal.reverse', 'invoice.view_customer', 'invoice.view_vendor', 'invoice.pay', 'invoice.void', 'payment.reverse', 'partner.view', 'product.view']],
    'sales'      => ['Sales and invoicing', ['sales.view', 'sales.create', 'sales.confirm', 'sales.invoice', 'sales.cancel', 'partner.view', 'product.view', 'invoice.view_customer', 'invoice.pay']],
    'purchases'  => ['Purchases and expenses', ['purchase.view', 'purchase.create', 'purchase.confirm', 'purchase.bill', 'purchase.cancel', 'partner.view', 'product.view', 'invoice.view_vendor', 'invoice.pay']],
    'inventory'  => ['Inventory', ['stock.view', 'stock.adjust', 'product.view', 'product.manage']],
    'reports'    => ['Reports (look at everything, change nothing)', $allViews],
];
// Never grantable to an outsider, whatever the template says.
$config['external_forbidden'] = ['user.manage', 'audit.view', 'client.access'];

$config['trial'] = ['days' => 14, 'plan' => 'business', 'grace_days' => 7];

$config['roles']['owner'] = 'Owner';
$config['permissions']['owner'] = array_values(array_unique(array_merge(...array_values($config['permissions']))));

// The AI assistant talks to any OpenAI-compatible chat endpoint. Defaults point at Google's free Gemini tier;
// switching provider is three environment variables, no code. No key = the assistant is switched off.
$config['ai'] = [
    'base_url' => rtrim(env('AI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/'),
    'api_key'  => env('AI_API_KEY'),
    'model'    => env('AI_MODEL', 'gemini-3.5-flash-lite'),
    'timeout'  => 30,
];

return $config;
