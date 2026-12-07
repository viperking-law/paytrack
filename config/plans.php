<?php

declare(strict_types=1);

return [
    'starter' => [
        'code' => 'starter',
        'name' => 'Starter',
        'price_monthly_eur' => '5.00',
        'active_invoice_limit' => 10,
        'features' => [
            'invoices.create',
            'invoices.issue',
            'invoices.pdf',
            'reminders.manual',
            'payments.record',
        ],
    ],
    'professional' => [
        'code' => 'professional',
        'name' => 'Professional',
        'price_monthly_eur' => '12.00',
        'active_invoice_limit' => null, // unlimited
        'features' => [
            'invoices.create',
            'invoices.issue',
            'invoices.pdf',
            'reminders.manual',
            'reminders.scheduled',
            'pdf.branding',
            'uploads.manage',
            'reports.view',
            'payments.record',
        ],
    ],
    'business' => [
        'code' => 'business',
        'name' => 'Business',
        'price_monthly_eur' => '25.00',
        'active_invoice_limit' => null, // unlimited
        'features' => [
            'invoices.create',
            'invoices.issue',
            'invoices.pdf',
            'reminders.manual',
            'reminders.scheduled',
            'reminders.advanced',
            'pdf.branding',
            'uploads.manage',
            'reports.view',
            'reports.advanced',
            'team.manage',
            'payments.record',
        ],
    ],
];
