<?php

/* Default roles. A Super Admin can change these in Admin > Roles. */
return [
    'super-admin' => ['name' => 'Super Admin', 'description' => 'Everything. Protected.', 'protected' => true, 'permissions' => ['*']],
    'finance' => ['name' => 'Finance', 'description' => 'Payments, subscriptions and reports.', 'protected' => false, 'permissions' => ['customers.view', 'reports.export']],
    'support' => ['name' => 'Support', 'description' => 'Support and customers.', 'protected' => false, 'permissions' => ['customers.view', 'customers.suspend', 'help.manage', 'content.manage']],
    'marketing' => ['name' => 'Marketing', 'description' => 'Marketing and content.', 'protected' => false, 'permissions' => ['settings.view', 'help.manage', 'content.manage', 'newsletters.manage', 'notifications.manage', 'tracking.manage']],
    'content' => ['name' => 'Content', 'description' => 'Website content and legal text.', 'protected' => false, 'permissions' => ['settings.view', 'legal.view', 'legal.edit', 'help.manage', 'content.manage']],
];
