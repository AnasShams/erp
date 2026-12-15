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

    'use_memberships' => (bool) env('ERP_USE_MEMBERSHIPS', false),

    // Which chart-of-accounts code each posting role uses. Change a code here, not in the services.
    // These are the defaults; a company overrides them in companies.settings['accounts'].
    'accounts' => [
        'cash'            => '1000',
        'bank'            => '1010',
        'receivable'      => '1100',
        'inventory'       => '1200',
        'payable'         => '2000',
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
            'invoice.pay', 'invoice.void', 'payment.reverse', 'journal.create', 'journal.reverse',
        ]),
    ],
];

// The owner is whoever signed the organisation up: everything the admin and every working role can do.
// Small businesses need one person who can both manage users and run transactions. Not assignable from the user form.
$config['roles']['owner'] = 'Owner';
$config['permissions']['owner'] = array_values(array_unique(array_merge(...array_values($config['permissions']))));

return $config;
