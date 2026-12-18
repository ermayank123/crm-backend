
<?php

return [

    'industries' => [
        'all' => 'All Industries',
        'it' => 'IT',
        'auto' => 'Automobile',
        'mfg' => 'Manufacturing',
    ],

    'modules' => [
        'leads' => 'CRM & Sales',
        'contacts' => 'CRM & Sales',
        'accounts' => 'CRM & Sales',
        'opportunities' => 'CRM & Sales',

        'quotations' => 'Quotations',
        'orders' => 'Orders',
        'projects' => 'Delivery',

        'products' => 'Products',
        'suppliers' => 'Procurement',
        'purchase-orders' => 'Procurement',
        'stock' => 'Inventory',
        'work-orders' => 'Manufacturing',
        'inspections' => 'Quality',
        'ncr' => 'Quality',
        'assets' => 'Maintenance',
        'shipments' => 'Logistics',

        'invoices' => 'Finance',
        'tickets' => 'Support',
    ],

    // Industry-specific Ops modules
    'industry_modules' => [
        'it' => [
            'projects',
            'tickets',
            'assets',
        ],

        'auto' => [
            'products',
            'suppliers',
            'purchase-orders',
            'stock',
            'work-orders',
            'inspections',
            'ncr',
            'assets',
            'shipments',
        ],

        'mfg' => [
            'products',
            'suppliers',
            'purchase-orders',
            'stock',
            'work-orders',
            'inspections',
            'ncr',
            'assets',
            'shipments',
        ],
    ],

    'roles' => [
        'admin' => '*',

        'sales' => [
            'CRM & Sales',
            'Quotations',
            'Orders',
            'Finance',
            'Support',
            'Delivery',
        ],

        'ops' => [
            'Products',
            'Procurement',
            'Inventory',
            'Manufacturing',
            'Quality',
            'Maintenance',
            'Logistics',
            'Delivery',
            'Support',
        ],
    ],

    'reports' => [
        'admin' => ['sales', 'inventory', 'production', 'finance'],
        'sales' => ['sales'],
        'ops' => ['inventory', 'production'],
    ],

];
